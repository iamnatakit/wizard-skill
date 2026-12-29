<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Lead,LeadActivity,User,AuditLog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadController extends Controller
{
    private function query(Request $request)
    {
        $request->validate(['q'=>'nullable|string|max:200','stage'=>['nullable',Rule::in(array_keys(Lead::STAGES))],'priority'=>['nullable',Rule::in(array_keys(Lead::PRIORITIES))],'source'=>'nullable|string|max:100','owner'=>'nullable|string|max:30']);
        $query = Lead::visibleTo($request->user());
        if ($q = $request->string('q')->trim()->value()) $query->where(fn ($b) => $b->where('name','like','%'.$q.'%')->orWhere('email','like','%'.$q.'%')->orWhere('phone','like','%'.$q.'%')->orWhere('company','like','%'.$q.'%')->orWhere('tags','like','%'.$q.'%'));
        if (array_key_exists((string) $request->stage, Lead::STAGES)) $query->where('stage',$request->stage);
        if (array_key_exists((string) $request->priority, Lead::PRIORITIES)) $query->where('priority',$request->priority);
        if ($request->filled('owner') && $request->user()->isAdmin()) $request->owner === 'unassigned' ? $query->whereNull('owner_id') : $query->where('owner_id', $request->integer('owner'));
        if ($request->filled('source')) $query->where('source', $request->string('source')->limit(100)->value());
        return $query;
    }
    private function staff() { return User::where('status','active')->whereIn('role',['admin','sales'])->orderBy('name')->get(); }
    private function authorizeLead(Request $request, Lead $lead): void { abort_unless($request->user()->isAdmin() || $lead->owner_id === $request->user()->id, 403); }
    public function index(Request $request)
    {
        return view('admin.leads', ['leads' => $this->query($request)->with('owner')->withMin(['followUps' => fn ($q) => $q->where('status','open')], 'due_at')->latest()->paginate(20)->withQueryString(), 'staff' => $this->staff(), 'sources' => Lead::visibleTo($request->user())->distinct()->pluck('source')]);
    }
    public function pipeline(Request $request)
    {
        $query = $this->query($request);
        $counts = (clone $query)->selectRaw('stage,COUNT(*) as total,SUM(value) as amount')->groupBy('stage')->get()->keyBy('stage');
        $columns = [];
        foreach (Lead::STAGES as $stage => $label) $columns[$stage] = (clone $query)->where('stage',$stage)->with('owner')->latest()->limit(40)->get();
        return view('admin.pipeline', compact('columns','counts'));
    }
    public function create() { return view('admin.lead-form', ['lead' => new Lead(['stage'=>'new','priority'=>'normal','value'=>0,'source'=>'manual']), 'staff' => $this->staff()]); }
    public function edit(Request $request, Lead $lead) { $this->authorizeLead($request,$lead); return view('admin.lead-form', ['lead'=>$lead,'staff'=>$this->staff()]); }
    public function show(Request $request, Lead $lead)
    {
        $this->authorizeLead($request,$lead);
        return view('admin.lead-show', ['lead'=>$lead->load(['owner','user','activities'=>fn($q)=>$q->with('user')->latest(),'followUps'=>fn($q)=>$q->with('owner')->orderBy('due_at')]), 'staff'=>$this->staff()]);
    }
    private function data(Request $request): array
    {
        if (is_string($request->input('email'))) $request->merge(['email'=>mb_strtolower($request->string('email')->trim()->value())]);
        $data = $request->validate([
            'name'=>'required|string|max:150','email'=>'nullable|email|max:190','phone'=>'nullable|string|max:40',
            'line_id'=>'nullable|string|max:100','company'=>'nullable|string|max:190','source'=>'required|string|max:100',
            'interest'=>'nullable|string|max:255','stage'=>['required',Rule::in(array_keys(Lead::STAGES))],
            'priority'=>['required',Rule::in(array_keys(Lead::PRIORITIES))], 'value'=>'required|numeric|min:0|max:9999999999',
            'tags'=>'nullable|string|max:255','notes'=>'nullable|string|max:10000','lost_reason'=>'nullable|string|max:2000',
            'owner_id'=>['nullable',Rule::exists('users','id')->where(fn($q)=>$q->where('status','active')->whereIn('role',['admin','sales']))],
        ]);
        if (!$request->user()->isAdmin()) $data['owner_id'] = $request->user()->id;
        return $data;
    }
    public function store(Request $request)
    {
        $data=$this->data($request);
        $lead=DB::transaction(function() use($data){
            $lead=Lead::create($data);
            $lead->activities()->create(['user_id'=>auth()->id(),'type'=>'system','body'=>'สร้าง Lead ใหม่']);
            AuditLog::record('lead.created',$lead);
            return $lead;
        });
        return redirect()->route('admin.leads.show',$lead)->with('success','เพิ่ม Lead แล้ว');
    }
    public function update(Request $request, Lead $lead)
    {
        $this->authorizeLead($request,$lead);
        $data=$this->data($request);
        DB::transaction(function() use($lead,$data){
            $previous=$lead->stage;
            $oldOwner=$lead->owner_id;
            $lead->update($data);
            if($oldOwner !== $lead->owner_id && $lead->owner_id) $lead->followUps()->where('status','open')->update(['owner_id'=>$lead->owner_id]);
            $body=$previous !== $lead->stage ? 'เปลี่ยนสถานะ: '.Lead::STAGES[$previous].' → '.Lead::STAGES[$lead->stage] : 'แก้ไขข้อมูล Lead';
            $lead->activities()->create(['user_id'=>auth()->id(),'type'=>'system','body'=>$body]);
            AuditLog::record('lead.updated',$lead,['stage'=>$lead->stage,'owner_id'=>$lead->owner_id]);
        });
        return redirect()->route('admin.leads.show',$lead)->with('success','บันทึก Lead แล้ว');
    }
    public function stage(Request $request, Lead $lead)
    {
        $this->authorizeLead($request,$lead);
        $data=$request->validate(['stage'=>['required',Rule::in(array_keys(Lead::STAGES))],'lost_reason'=>'nullable|string|max:2000']);
        DB::transaction(function() use($lead,$data){
            $previous=$lead->stage;
            $lead->update($data);
            $lead->activities()->create(['user_id'=>auth()->id(),'type'=>'system','body'=>'เปลี่ยนสถานะ: '.Lead::STAGES[$previous].' → '.Lead::STAGES[$lead->stage]]);
            AuditLog::record('lead.stage_changed',$lead,['from'=>$previous,'to'=>$lead->stage]);
        });
        return back()->with('success','อัปเดตสถานะแล้ว');
    }
    public function activity(Request $request, Lead $lead)
    {
        $this->authorizeLead($request,$lead);
        $data=$request->validate(['type'=>'required|in:note,call,email,line,meeting','body'=>'required|string|max:10000','contacted_at'=>'nullable|date']);
        $lead->activities()->create($data+['user_id'=>$request->user()->id]);
        AuditLog::record('lead.activity_added',$lead,['type'=>$data['type']]);
        return back()->with('success','บันทึกประวัติการติดต่อแล้ว');
    }
    public function archive(Request $request, Lead $lead)
    {
        abort_unless($request->user()->isAdmin(),403);
        DB::transaction(function() use($lead){
            $lead->followUps()->where('status','open')->update(['status'=>'cancelled']);
            $lead->delete(); AuditLog::record('lead.archived',$lead);
        });
        return redirect()->route('admin.leads.index')->with('success','เก็บ Lead เข้าคลังแล้ว');
    }
    public function archived() { return view('admin.archived', ['leads'=>Lead::onlyTrashed()->with('owner')->latest('deleted_at')->paginate(20)]); }
    public function restore(Lead $lead)
    {
        $lead->restore();
        AuditLog::record('lead.restored',$lead);
        return redirect()->route('admin.leads.show',$lead)->with('success','กู้คืน Lead แล้ว งานที่ถูกยกเลิกยังคงสถานะเดิม');
    }
    public function export(Request $request)
    {
        $query=$this->query($request);
        return response()->streamDownload(function() use($query){
            $out=fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF");
            $fields=['name','email','phone','line_id','company','source','interest','stage','priority','value','tags'];
            fputcsv($out,$fields);
            foreach($query->orderBy('id')->cursor() as $lead){
                $row=array_map(function($field) use($lead){$value=(string)$lead->$field; return preg_match('/^[=+@\-\t\r]/u',$value) ? "'".$value : $value;},$fields);
                fputcsv($out,$row);
            }
            fclose($out);
        },'leads-'.now()->format('Ymd').'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function import(Request $request)
    {
        $request->validate(['file'=>'required|file|max:2048|mimes:csv,txt']);
        $handle=fopen($request->file('file')->getRealPath(),'r');
        $headers=fgetcsv($handle);
        if(!$headers) throw ValidationException::withMessages(['file'=>'ไฟล์ CSV ว่าง']);
        $headers=array_map(fn($v)=>trim(ltrim($v,"\xEF\xBB\xBF")),$headers);
        if(!in_array('name',$headers,true)) throw ValidationException::withMessages(['file'=>'CSV ต้องมีหัวคอลัมน์ name']);
        $rows=[];$line=1;
        while(($row=fgetcsv($handle))!==false){
            $line++; if(count($rows)>=1000) throw ValidationException::withMessages(['file'=>'นำเข้าได้ไม่เกิน 1,000 แถวต่อครั้ง']);
            if($row === [null]) continue;
            if(count($row)!==count($headers)) throw ValidationException::withMessages(['file'=>"คอลัมน์ไม่ตรงกันที่แถว $line"]);
            $item=array_intersect_key(array_combine($headers,$row),array_flip(['name','email','phone','line_id','company','source','interest','value','tags']));
            $item=array_map(fn($v)=>trim($v)===''?null:trim($v),$item);
            if(!empty($item['email'])) $item['email']=mb_strtolower($item['email']);
            $item['source']=$item['source']??'csv'; $item['value']=$item['value']??0;
            $validator=Validator::make($item,['name'=>'required|string|max:150','email'=>'nullable|email|max:190','phone'=>'nullable|string|max:40','line_id'=>'nullable|string|max:100','company'=>'nullable|string|max:190','source'=>'required|string|max:100','interest'=>'nullable|string|max:255','value'=>'numeric|min:0|max:9999999999','tags'=>'nullable|string|max:255']);
            if($validator->fails()) throw ValidationException::withMessages(['file'=>"แถว $line: ".$validator->errors()->first()]);
            $rows[]=$item;
        }
        fclose($handle);
        $imported=DB::transaction(function() use($rows){
            $count=0;
            foreach($rows as $row){
                if(!empty($row['email']) && Lead::where('email',$row['email'])->exists()) continue;
                if(empty($row['email']) && !empty($row['phone']) && Lead::where('phone',$row['phone'])->exists()) continue;
                $lead=Lead::create($row);
                $lead->activities()->create(['user_id'=>auth()->id(),'type'=>'system','body'=>'นำเข้าจาก CSV']);
                AuditLog::record('lead.imported',$lead); $count++;
            }
            return $count;
        });
        return back()->with('success',"นำเข้า $imported รายการ ข้ามข้อมูลซ้ำ ".(count($rows)-$imported).' รายการ');
    }
}
