<?php
namespace App\Http\Controllers;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
class AccountController extends Controller
{
    public function show(Request $request) { return view('account.show', ['user' => $request->user(), 'tokens' => $request->user()->tokens()->latest()->get()]); }
    public function update(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'phone' => 'required|string|max:40', 'line_id' => 'nullable|string|max:100', 'company' => 'nullable|string|max:190']);
        DB::transaction(function () use ($request, $data) {
            $request->user()->update($data);
            $request->user()->lead?->update($data);
            AuditLog::record('user.profile_updated', $request->user());
        });
        return back()->with('success', 'บันทึกข้อมูลส่วนตัวแล้ว');
    }
    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()]]);
        $request->user()->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        $request->session()->regenerate();
        AuditLog::record('user.password_changed', $request->user());
        return back()->with('success', 'เปลี่ยนรหัสผ่านแล้ว');
    }
}
