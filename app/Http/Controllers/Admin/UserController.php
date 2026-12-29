<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{User,AuditLog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
class UserController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['q'=>'nullable|string|max:200','status'=>'nullable|in:pending,active,suspended','role'=>'nullable|in:admin,sales,user']);
        $query = User::query()->withCount('tokens');
        if ($q = $request->string('q')->trim()->value()) $query->where(fn ($b) => $b->where('name', 'like', '%'.$q.'%')->orWhere('email', 'like', '%'.$q.'%')->orWhere('phone', 'like', '%'.$q.'%'));
        if (in_array($request->status, ['pending','active','suspended'])) $query->where('status', $request->status);
        if (in_array($request->role, ['admin','sales','user'])) $query->where('role', $request->role);
        return view('admin.users', ['users' => $query->latest()->paginate(20)->withQueryString()]);
    }
    public function create() { return view('admin.user-form', ['user' => new User(['status' => 'pending', 'role' => 'user'])]); }
    public function show(User $user) { return view('admin.user-form', ['user' => $user->load('tokens', 'lead')]); }
    private function validated(Request $request, ?User $user): array
    {
        if (is_string($request->input('email'))) $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        return $request->validate([
            'name' => 'required|string|max:150', 'email' => ['required','email','max:190',Rule::unique('users')->ignore($user?->id)],
            'phone' => 'nullable|string|max:40', 'line_id' => 'nullable|string|max:100', 'company' => 'nullable|string|max:190',
            'role' => 'required|in:admin,sales,user', 'status' => 'required|in:pending,active,suspended',
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(12)->letters()->numbers()],
        ]);
    }
    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        $user = new User(collect($data)->except(['role','status'])->all());
        $user->role = $data['role']; $user->status = $data['status']; $user->save();
        AuditLog::record('user.created', $user, ['role' => $user->role, 'status' => $user->status]);
        return redirect()->route('admin.users.show', $user)->with('success', 'เพิ่มผู้ใช้แล้ว');
    }
    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        DB::transaction(function () use ($request, $user, $data) {
            $admins = User::where('role', 'admin')->where('status', 'active')->lockForUpdate()->get();
            $losingAdmin = $data['role'] !== 'admin' || $data['status'] !== 'active';
            if ($user->id === $request->user()->id && $losingAdmin) throw ValidationException::withMessages(['role' => 'ไม่สามารถลดสิทธิ์หรือระงับบัญชีของตนเอง']);
            if ($user->isAdmin() && $losingAdmin && $admins->count() <= 1) throw ValidationException::withMessages(['role' => 'ต้องมี Administrator ที่ใช้งานได้อย่างน้อย 1 คน']);
            $user->fill(collect($data)->except(['role','status','password'])->all());
            $user->role = $data['role']; $user->status = $data['status'];
            if (!empty($data['password'])) {
                $user->password = $data['password'];
                $user->remember_token = Str::random(60);
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            $user->save();
            if ($user->status !== 'active') $user->tokens()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            AuditLog::record('user.updated', $user, ['role' => $user->role, 'status' => $user->status]);
        });
        return back()->with('success', 'บันทึกผู้ใช้แล้ว');
    }
}
