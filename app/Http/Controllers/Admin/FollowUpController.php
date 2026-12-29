<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{FollowUp,Lead,User,AuditLog};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class FollowUpController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['filter'=>'nullable|in:completed,cancelled,overdue,today']);
        $query=FollowUp::visibleTo($request->user())->whereHas('lead')->with('lead','owner');
        if(in_array($request->filter,['completed','cancelled'],true)) $query->where('status',$request->filter==='completed'?'done':'cancelled');
        else {
            $query->where('status','open');
            if($request->filter==='overdue') $query->where('due_at','<',now());
            if($request->filter==='today') $query->whereDate('due_at',today());
        }
        return view('admin.follow-ups',['tasks'=>$query->orderBy('due_at')->paginate(25)->withQueryString()]);
    }
    public function store(Request $request, Lead $lead)
    {
        abort_unless($request->user()->isAdmin() || $lead->owner_id===$request->user()->id,403);
        $data=$request->validate(['title'=>'required|string|max:190','description'=>'nullable|string|max:5000','due_at'=>'required|date', 'owner_id'=>['required',Rule::exists('users','id')->where(fn($q)=>$q->where('status','active')->whereIn('role',['admin','sales']))]]);
        if(!$request->user()->isAdmin()) $data['owner_id']=$request->user()->id;
        if($lead->owner_id && $lead->owner_id != $data['owner_id']) throw \Illuminate\Validation\ValidationException::withMessages(['owner_id'=>'งานติดตามต้องมอบหมายให้ผู้รับผิดชอบ Lead คนเดียวกัน กรุณาแก้ไขผู้รับผิดชอบ Lead ก่อน']);
        $task=\Illuminate\Support\Facades\DB::transaction(function() use($lead,$data){
            if(!$lead->owner_id) $lead->update(['owner_id'=>$data['owner_id']]);
            return $lead->followUps()->create($data);
        });
        AuditLog::record('follow_up.created',$task);
        return back()->with('success','สร้างงานติดตามแล้ว');
    }
    public function update(Request $request, FollowUp $task)
    {
        abort_unless($task->lead && ($request->user()->isAdmin() || ($task->owner_id===$request->user()->id && $task->lead->owner_id===$request->user()->id)),403);
        $data=$request->validate(['status'=>'required|in:open,done,cancelled','due_at'=>'sometimes|required|date']);
        $data['completed_at']=$data['status']==='done'?now():null;
        $task->update($data);
        AuditLog::record('follow_up.updated',$task,['status'=>$task->status]);
        return back()->with('success','อัปเดตงานติดตามแล้ว');
    }
}
