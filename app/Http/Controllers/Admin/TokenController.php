<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{AccessToken,User,AuditLog};
use App\Services\TokenService;
use Illuminate\Http\Request;
class TokenController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['q'=>'nullable|string|max:200','state'=>'nullable|in:active,revoked,expired']);
        $query = AccessToken::with('user', 'issuer');
        if ($q = $request->string('q')->trim()->value()) $query->where(fn ($b) => $b->where('prefix','like','%'.$q.'%')->orWhereHas('user', fn ($u) => $u->where('name','like','%'.$q.'%')->orWhere('email','like','%'.$q.'%')));
        if ($request->state === 'revoked') $query->whereNotNull('revoked_at');
        if ($request->state === 'active') $query->whereNull('revoked_at')->where(fn ($b) => $b->whereNull('expires_at')->orWhere('expires_at','>',now()))->whereHas('user', fn ($u) => $u->where('status','active'));
        if ($request->state === 'expired') $query->where('expires_at','<=',now())->whereNull('revoked_at');
        return view('admin.tokens', ['tokens' => $query->latest()->paginate(20)->withQueryString(), 'users' => User::where('status','active')->orderBy('name')->get()]);
    }
    public function store(Request $request, TokenService $service)
    {
        $data = $request->validate(['user_id' => 'required|exists:users,id', 'name' => 'required|string|max:150', 'expires_at' => 'nullable|date|after:now', 'max_uses' => 'nullable|integer|min:1|max:100000']);
        [$token, $plain] = $service->issue(User::findOrFail($data['user_id']), $data);
        return back()->with('issued_token', $plain)->with('issued_for', $token->user->email)->with('success', 'ออก Token แล้ว คัดลอกเก็บไว้ก่อนออกจากหน้านี้');
    }
    public function revoke(AccessToken $token)
    {
        $token->update(['revoked_at' => now()]);
        AuditLog::record('token.revoked', $token);
        return back()->with('success', 'เพิกถอน Token แล้ว สิทธิ์จะถูกยกเลิกในการเรียกใช้งานครั้งถัดไป');
    }
}
