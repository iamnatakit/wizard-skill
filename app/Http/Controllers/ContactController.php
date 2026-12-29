<?php
namespace App\Http\Controllers;
use App\Models\{Lead,AuditLog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class ContactController extends Controller {
 public const TOPICS=['purchase'=>'สอบถามสินค้า / การสั่งซื้อ','download'=>'ปัญหา Token / ดาวน์โหลด','general'=>'สอบถามทั่วไป'];
 public function show(){return view('shop.contact');}
 public function store(Request $r){
  $email=$r->user()?->email??$r->input('email');if(is_string($email))$r->merge(['email'=>Str::lower(trim($email))]);
  $d=$r->validate(['name'=>'required|string|max:150','email'=>'required|email|max:190','phone'=>'nullable|string|max:40','line_id'=>'nullable|string|max:100','topic'=>'required|in:purchase,download,general','message'=>'required|string|min:10|max:5000','consent'=>'accepted','company_website'=>'prohibited']);
  DB::transaction(function()use($r,$d){
   $lead=$r->user()?Lead::where('user_id',$r->user()->id)->first():null;
   if(!$lead)$lead=Lead::create(['user_id'=>$r->user()?->id,'name'=>$d['name'],'email'=>$d['email'],'phone'=>$d['phone']??null,'line_id'=>$d['line_id']??null,'source'=>'website_contact','interest'=>self::TOPICS[$d['topic']],'stage'=>'new','priority'=>'normal','consented_at'=>now()]);
   $body='ติดต่อผ่านหน้าเว็บไซต์: '.self::TOPICS[$d['topic']]."\nผู้ติดต่อ: ".$d['name']."\nอีเมล: ".$d['email']."\nโทรศัพท์: ".($d['phone']??'—')."\nLINE: ".($d['line_id']??'—')."\n\n".$d['message'];
   $lead->activities()->create(['user_id'=>$r->user()?->id,'type'=>'note','body'=>$body,'contacted_at'=>now()]);$lead->touch();AuditLog::record('contact.submitted',$lead,['topic'=>$d['topic']]);
  });
  return redirect()->route('contact')->with('success','ส่งข้อความถึงผู้ดูแลแล้ว ทีมงานจะติดต่อกลับตามข้อมูลที่คุณแจ้งไว้');
 }
}
