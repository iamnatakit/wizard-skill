<?php
namespace App\Http\Middleware;
use App\Models\{AnalyticsSetting,PageVisit};
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class TrackPageVisit {
 public function handle(Request $request, Closure $next) {
  $response=$next($request);
  if (!$request->isMethod('GET') || !$request->routeIs('home','skills.show') || $response->getStatusCode()!==200 || $request->user()?->isStaff()) return $response;
  $ua=$request->userAgent() ?? '';
  if ($ua==='' || preg_match('/bot|crawler|spider|slurp|headless|preview|monitor/i',$ua)) return $response;
  try {
   if (!AnalyticsSetting::current()->enabled) return $response;
   $visitor=$request->session()->get('analytics_visitor');
   if (!$visitor) {$visitor=(string) Str::uuid();$request->session()->put('analytics_visitor',$visitor);}
   if (!$request->session()->has('analytics_visit') || (int)$request->session()->get('analytics_last',0)<now()->timestamp-1800) $request->session()->put('analytics_visit',(string)Str::uuid());
   $request->session()->put('analytics_last',now()->timestamp);
   $host=strtolower(parse_url($request->header('referer',''),PHP_URL_HOST) ?: '');
   if ($host===strtolower($request->getHost())) $host='';
   $value=fn($key)=>is_string($request->query($key)) ? mb_substr(trim($request->query($key)),0,100) : null;
   $source=$value('utm_source') ?: ($host ?: 'direct');
   PageVisit::create(['visitor_key'=>hash_hmac('sha256',$visitor,config('app.key')),'visit_key'=>hash_hmac('sha256',$request->session()->get('analytics_visit'),config('app.key')),'path'=>'/'.ltrim($request->path(),'/'),'referrer_host'=>$host ? mb_substr($host,0,255) : null,'source'=>$source,'medium'=>$value('utm_medium'),'campaign'=>$value('utm_campaign'),'device'=>preg_match('/ipad|tablet/i',$ua)?'tablet':(preg_match('/mobile|iphone|android/i',$ua)?'mobile':'desktop'),'visited_at'=>now()]);
  } catch (\Throwable $error) {report($error);}
  return $response;
 }
}
