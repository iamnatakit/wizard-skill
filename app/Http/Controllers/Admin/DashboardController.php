<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{Lead,FollowUp,User,AccessToken,AuditLog};
use Illuminate\Http\Request;
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $leads = Lead::visibleTo($request->user());
        $tasks = FollowUp::visibleTo($request->user())->whereHas('lead')->where('status', 'open');
        return view('admin.dashboard', [
            'webViewsToday' => $request->user()->isAdmin() ? \App\Models\PageVisit::where('visited_at','>=',today())->count() : null,
            'webVisitorsToday' => $request->user()->isAdmin() ? \App\Models\PageVisit::where('visited_at','>=',today())->distinct()->count('visitor_key') : null,
            'pendingOrders' => $request->user()->isAdmin() ? \App\Models\ShopOrder::where('status','awaiting_review')->count() : null,
            'leadCount' => (clone $leads)->count(),
            'pipelineValue' => (clone $leads)->whereNotIn('stage', ['won', 'lost'])->sum('value'),
            'wonValue' => (clone $leads)->where('stage', 'won')->sum('value'),
            'overdueCount' => (clone $tasks)->where('due_at', '<', now())->count(),
            'stages' => (clone $leads)->selectRaw('stage, COUNT(*) as total, SUM(value) as amount')->groupBy('stage')->get()->keyBy('stage'),
            'followUps' => (clone $tasks)->with('lead', 'owner')->orderBy('due_at')->limit(8)->get(),
            'latestLeads' => (clone $leads)->with('owner')->latest()->limit(6)->get(),
            'pendingUsers' => $request->user()->isAdmin() ? User::where('status', 'pending')->count() : null,
            'activeTokens' => $request->user()->isAdmin() ? AccessToken::whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->whereHas('user', fn ($q) => $q->where('status', 'active'))->count() : null,
        ]);
    }
}
