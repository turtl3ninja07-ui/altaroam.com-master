<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use App\Models\Route;
use App\Models\User;
use App\Support\Perf\AdminCounts;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $c = AdminCounts::all();

        return view('admin.dashboard.index', [
            'counts' => [
                ['Δημοσιευμένες διαδρομές', $c['routes_published'], route('admin.routes.index', ['status' => 'published'])],
                ['Προς έλεγχο', $c['routes_pending'], route('admin.routes.index', ['status' => 'pending']), 'amber'],
                ['Καταφύγια', $c['refuges'], route('admin.refuges.index')],
                ['Οδηγοί', $c['guides'], route('admin.guides.index')],
                ['Δράσεις', $c['actions'], route('admin.actions.index')],
                ['EcoSystem φορείς', $c['organizations'], route('admin.organizations.index')],
                ['Χρήστες', $c['users'], route('admin.users.index')],
                ['Newsletter', $c['newsletter'], route('admin.newsletter.index')],
            ],
            'moderation' => [
                ['Αναφορές μονοπατιών', $c['trail_reports_pending'], route('admin.trail-reports.index', ['moderation_status' => 'pending'])],
                ['Σημεία νερού', $c['water_points_pending'], route('admin.water-points.index', ['status' => 'pending'])],
                ['Αναφορές νερού', $c['water_reports_pending'], route('admin.water-reports.index', ['moderation_status' => 'pending'])],
                ['Αναφορές χρηστών', $c['user_reports_open'], route('admin.user-reports.index', ['status' => 'open'])],
            ],
            'pendingRoutes' => Route::where('status', 'pending')->with('author')->latest('updated_at')->limit(10)->get(),
            'messages' => ContactMessage::latest('created_at')->limit(6)->get(),
            'signups' => User::latest('created_at')->limit(8)->get(),
            'subscribers' => NewsletterSubscriber::latest('subscribed_at')->limit(5)->get(),
        ]);
    }
}
