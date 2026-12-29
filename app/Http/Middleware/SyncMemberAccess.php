<?php
namespace App\Http\Middleware;
use App\Models\AccessToken;
use Closure;
use Illuminate\Http\Request;
class SyncMemberAccess
{
    public function handle(Request $request, Closure $next)
    {
        if ($id = $request->session()->get('member_token_id')) {
            $token = AccessToken::with('user')->find($id);
            if (!$token || !$token->usable() || $token->user_id !== $request->user()?->id) $request->session()->forget(['cashflow_unlocked', 'member_token_id']);
        } elseif ($request->session()->get('cashflow_unlocked')) {
            $request->session()->forget('cashflow_unlocked');
        }
        if ($request->user()?->status === 'suspended') {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        $response = $next($request);
        if ($request->user()) $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }
}
