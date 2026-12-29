<?php

namespace App\Http\Controllers;

use App\Services\SkillCatalog;
use Illuminate\Http\Request;

class MemberController extends Controller
{
    public function unlock(Request $request, \App\Services\TokenService $tokens)
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:128']]);
        if (!$request->user()) return response()->json(['message' => 'กรุณาเข้าสู่ระบบบัญชีของคุณก่อนใส่ Token', 'login_url' => route('login')], 401);
        $token = $tokens->redeem($request->user(), $data['token']);
        $request->session()->regenerate();
        $request->session()->put(['cashflow_unlocked' => true, 'member_token_id' => $token->id]);
        return response()->json(['message' => 'ปลดล็อกเรียบร้อยแล้ว']);
    }

    public function skill(Request $request, string $id, SkillCatalog $catalog)
    {
        abort_unless($catalog->find($id), 404);
        abort_unless($request->session()->get('cashflow_unlocked'), 403, 'กรุณาใส่ Token ก่อนใช้งาน');
        $path = \Illuminate\Support\Facades\Storage::disk('local')->path('skills/'.$id.'.md');
        abort_unless(is_file($path), 404, 'ยังไม่ได้เพิ่มไฟล์ Skill นี้ในระบบ กรุณาติดต่อผู้ดูแลเว็บไซต์');
        return $request->boolean('copy')
            ? response()->json(['prompt' => file_get_contents($path)])
            : response()->download($path);
    }
    public function download(Request $request, string $type, SkillCatalog $catalog, ?string $key = null)
    {
        abort_unless($request->user() && $request->session()->get('cashflow_unlocked'), 403, 'กรุณาใส่ Token ก่อนใช้งาน');
        $relative = match ($type) {
            'pack' => $key === null ? 'downloads/wizard-skill-complete.zip' : null,
            'category' => $catalog->skills()->contains('category_folder', $key) ? 'downloads/category/'.$key.'.zip' : null,
            'ebook' => isset(config('downloads.ebooks')[$key ?? '']) ? 'downloads/ebook/'.config('downloads.ebooks')[$key] : null,
            default => null,
        };
        abort_unless($relative, 404);
        $path = \Illuminate\Support\Facades\Storage::disk('local')->path($relative);
        abort_unless(is_file($path), 404, 'ยังไม่มีไฟล์ดาวน์โหลดนี้ใน Local กรุณาติดต่อผู้ดูแล');
        return response()->download($path, basename($relative), ['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }}
