<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AiSetting, AuditLog};
use App\Services\KnowledgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};

class AiController extends Controller
{
    public function index()
    {
        return view('admin.ai-settings', [
            'settings'=>AiSetting::current(),
            'documents'=>DB::table('knowledge_chunks')->distinct()->count('source'),
            'chunks'=>DB::table('knowledge_chunks')->count(),
            'usage'=>DB::table('ai_daily_usages')->where('day', today()->toDateString())->value('requests') ?? 0,
            'files'=>Storage::disk('local')->files('knowledge'),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'chat_enabled'=>'required|boolean', 'openai_key'=>'nullable|string|max:1000',
            'chat_model'=>['required','string','max:100','regex:/^[a-zA-Z0-9._-]+$/D'],
            'daily_chat_limit'=>'required|integer|min:1|max:10000',
            'forget_openai_key'=>'nullable|boolean',
        ]);
        $settings = AiSetting::current();
        if (empty($data['openai_key'])) unset($data['openai_key']);
        if ($request->boolean('forget_openai_key')) { $data['openai_key'] = null; $data['chat_enabled'] = false; }
        unset($data['forget_openai_key']);
        if ($data['chat_enabled'] && empty($data['openai_key']) && !$settings->openai_key) {
            throw \Illuminate\Validation\ValidationException::withMessages(['openai_key'=>'กรอก OpenAI API Key ก่อนเปิดใช้แชตบอต']);
        }
        $settings->update($data);
        AuditLog::record('ai.settings_updated', $settings, ['chat_enabled'=>$settings->chat_enabled]);
        return back()->with('success','บันทึกการตั้งค่า AI แล้ว');
    }

    public function rebuild(KnowledgeService $knowledge)
    {
        try { $result = $knowledge->rebuild(); }
        catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) { return back()->withErrors(['knowledge'=>'กำลังอัปเดตฐานความรู้ กรุณารอสักครู่']); }
        AuditLog::record('ai.knowledge_rebuilt', AiSetting::current(), $result);
        return back()->with('success', "อัปเดตฐานความรู้แล้ว {$result['documents']} เอกสาร / {$result['chunks']} ส่วนข้อมูล");
    }

    public function upload(Request $request, KnowledgeService $knowledge)
    {
        $request->validate(['document'=>['required','file','max:1024', function ($attribute,$file,$fail) {
            if (strtolower($file->getClientOriginalExtension()) !== 'md' || str_contains(file_get_contents($file->getRealPath()), "\0")) $fail('ใช้ไฟล์ข้อความ Markdown .md เท่านั้น');
        }]]);
        $path = $request->file('document')->storeAs('knowledge', (string)\Illuminate\Support\Str::uuid().'.md', 'local');
        try { $knowledge->rebuild(); }
        catch (\Throwable $e) { Storage::disk('local')->delete($path); throw $e; }
        AuditLog::record('ai.knowledge_uploaded', AiSetting::current());
        return back()->with('success','เพิ่มเอกสารสินค้าในฐานความรู้แล้ว');
    }

    public function destroy(string $file, KnowledgeService $knowledge)
    {
        abort_unless(preg_match('/^[a-f0-9-]{36}\.md$/D', $file), 404);
        abort_unless(Storage::disk('local')->exists('knowledge/'.$file), 404);
        Storage::disk('local')->delete('knowledge/'.$file);
        $knowledge->rebuild();
        AuditLog::record('ai.knowledge_deleted', AiSetting::current());
        return back()->with('success','นำเอกสารออกจากฐานความรู้แล้ว');
    }
}
