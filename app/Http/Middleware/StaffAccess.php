<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class StaffAccess
{
    public function handle(Request $request, Closure $next, string $role = 'staff')
    {
        abort_unless($request->user()?->isStaff(), 403);
        if ($role === 'admin') abort_unless($request->user()->isAdmin(), 403);
        return $next($request);
    }
}
