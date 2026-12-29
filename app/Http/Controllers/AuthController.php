<?php
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login() { return view('auth.login'); }
    public function register() { return view('auth.register'); }
    public function setup(Request $request)
    {
        $this->canSetup($request);
        return view('auth.setup');
    }
    private function canSetup(Request $request): void
    {
        abort_unless(in_array($request->ip(), ['127.0.0.1', '::1'], true) && !User::where('role', 'admin')->exists(), 404);
    }
    public function storeSetup(Request $request)
    {
        $this->canSetup($request);
        if (is_string($request->input('email'))) $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        $data = $request->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:190|unique:users,email', 'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()]]);
        $user = Cache::lock('crm-initial-admin', 10)->block(3, function () use ($request, $data) {
            $this->canSetup($request);
            return DB::transaction(function () use ($data) {
                $user = new User($data);
                $user->role = 'admin';
                $user->status = 'active';
                $user->save();
                AuditLog::record('admin.initialized', $user);
                return $user;
            });
        });
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('admin.dashboard')->with('success', 'สร้างบัญชี Administrator เรียบร้อยแล้ว');
    }
    public function authenticate(Request $request)
    {
        if (is_string($request->input('email'))) $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'login:'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) throw ValidationException::withMessages(['email' => 'ลองเข้าสู่ระบบมากเกินไป กรุณารอ '.RateLimiter::availableIn($key).' วินาที']);
        if (!Auth::attempt($data, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง']);
        }
        if ($request->user()->status === 'suspended') {
            Auth::logout();
            throw ValidationException::withMessages(['email' => 'บัญชีถูกระงับ กรุณาติดต่อผู้ดูแล']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();
        return redirect()->intended(route($request->user()->isStaff() ? 'admin.dashboard' : 'account'));
    }
    public function storeRegistration(Request $request)
    {
        if (is_string($request->input('email'))) $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'email' => 'required|email|max:190|unique:users,email',
            'phone' => 'required|string|max:40', 'line_id' => 'nullable|string|max:100', 'company' => 'nullable|string|max:190',
            'interest' => 'nullable|string|max:255', 'source' => 'nullable|string|max:100',
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()], 'consent' => 'accepted',
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = User::create(collect($data)->only(['name', 'email', 'phone', 'line_id', 'company', 'password'])->all());
            $lead = Lead::where('email', $user->email)->whereNull('user_id')->first();
            if (!$lead) $lead = new Lead();
            $lead->fill(collect($data)->only(['name', 'email', 'phone', 'line_id', 'company', 'interest'])->all());
            $lead->user_id = $user->id;
            $lead->source = $data['source'] ?? 'website';
            $lead->consented_at = now();
            $lead->save();
            $lead->activities()->create(['type' => 'system', 'body' => 'สมัครสมาชิกผ่านหน้าเว็บไซต์ รอผู้ดูแลตรวจสอบ']);
            AuditLog::record('user.registered', $user);
            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('account')->with('success', 'ลงทะเบียนเรียบร้อยแล้ว ผู้ดูแลจะตรวจสอบข้อมูลและออก Token ให้คุณ');
    }
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('home');
    }
}
