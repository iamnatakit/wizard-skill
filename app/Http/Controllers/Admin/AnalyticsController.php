<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{AnalyticsSetting,AuditLog,PageVisit};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
class AnalyticsController extends Controller {
 private function filters(Request $request): array {
  $data=$request->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','source'=>'nullable|string|max:100','device'=>'nullable|in:desktop,mobile,tablet']);
  $from=Carbon::parse($data['from']??now()->subDays(29)->toDateString())->startOfDay();
  $to=Carbon::parse($data['to']??now()->toDateString())->endOfDay();
  abort_if($from->gt($to)||$from->diffInDays($to)>366,422,'เลือกช่วงเวลาไม่เกิน 366 วัน');
  return [$from,$to,$data];
 }
 private function query($from,$to,$data) {
  return PageVisit::whereBetween('visited_at',[$from,$to])->when($data['source']??null,fn($q,$v)=>$q->where('source',$v))->when($data['device']??null,fn($q,$v)=>$q->where('device',$v));
 }
 public function index(Request $request) {
  [$from,$to,$filters]=$this->filters($request);$q=$this->query($from,$to,$filters);
  $daily=(clone $q)->selectRaw('DATE(visited_at) as day, COUNT(*) as views, COUNT(DISTINCT visitor_key) as visitors')->groupByRaw('DATE(visited_at)')->get()->keyBy('day');
  $days=[];for($day=$from->copy();$day->lte($to);$day->addDay()) $days[]=['date'=>$day->toDateString(),'views'=>(int)($daily->get($day->toDateString())?->views??0),'visitors'=>(int)($daily->get($day->toDateString())?->visitors??0)];
  return view('admin.analytics',['settings'=>AnalyticsSetting::current(),'from'=>$from->toDateString(),'to'=>$to->toDateString(),'filters'=>$filters,'views'=>(clone $q)->count(),'visitors'=>(clone $q)->distinct()->count('visitor_key'),'sessions'=>(clone $q)->distinct()->count('visit_key'),'online'=>PageVisit::where('visited_at','>=',now()->subMinutes(5))->distinct()->count('visitor_key'),'days'=>$days,'pages'=>(clone $q)->selectRaw('path,COUNT(*) as total,COUNT(DISTINCT visitor_key) as visitors')->groupBy('path')->orderByDesc('total')->limit(15)->get(),'sources'=>(clone $q)->selectRaw('source,COUNT(*) as total')->groupBy('source')->orderByDesc('total')->limit(15)->get(),'devices'=>(clone $q)->selectRaw('device,COUNT(*) as total')->groupBy('device')->get(),'campaigns'=>(clone $q)->whereNotNull('campaign')->selectRaw('campaign,COUNT(*) as total')->groupBy('campaign')->orderByDesc('total')->limit(10)->get(),'recent'=>(clone $q)->latest('visited_at')->paginate(25)->withQueryString()]);
 }
 public function settings(Request $request) {
  $data=$request->validate(['enabled'=>'required|boolean','retention_days'=>'required|integer|min:7|max:730']);$settings=AnalyticsSetting::current();$settings->update($data);AuditLog::record('analytics.settings_updated',$settings,$data);
  return back()->with('success','บันทึกการตั้งค่าสถิติแล้ว');
 }
 public function export(Request $request) {
  [$from,$to,$filters]=$this->filters($request);$q=$this->query($from,$to,$filters);
  return response()->streamDownload(function()use($q){$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['เวลา','หน้าเว็บ','แหล่งที่มา','Medium','Campaign','อุปกรณ์']);foreach($q->orderBy('id')->cursor() as $row){$cells=[$row->visited_at->format('Y-m-d H:i:s'),$row->path,$row->source,$row->medium,$row->campaign,$row->device];fputcsv($out,array_map(fn($v)=>preg_match('/^[\s]*[=+@-]/u',(string)$v)?"'".$v:$v,$cells));}fclose($out);},'wizard-visitors.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store']);
 }
}
