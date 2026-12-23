<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AgencyContact;
use App\Models\Career;
use App\Models\ContentPage;
use App\Models\Destination;
use App\Models\Fleet;
use App\Models\FlightSchedule;
use App\Models\GalleryItem;
use App\Models\Inquiry;
use App\Models\NewsletterSubscriber;
use App\Models\PageBanner;
use App\Models\Post;
use App\Models\SpecialOffer;
use App\Models\User;
use App\Services\Admin\DashboardInsights;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * The dashboard: takings, bookings, shop sales and customers over the chosen
 * period against the one before, what is waiting for staff, the booking
 * funnel, top routes and products, recent pages and the audit trail. Every
 * figure comes from real records (DashboardInsights).
 */
class DashboardController extends Controller
{
    public function index(Request $request, DashboardInsights $insights): View
    {
        $user = $request->user();
        $range = (int) $request->query('range', 30);
        $data = $insights->build($user, $range);

        $dbStatus = 'Connected';
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $dbStatus = 'Not connected';
        }

        // Website & App Pages: what the client can edit, and what changed last.
        $pageStats = [
            'total' => ContentPage::count(),
            'published' => ContentPage::where('is_published', true)->count(),
            'hidden' => ContentPage::where('is_published', false)->count(),
            'by_group' => ContentPage::query()->selectRaw('"group", count(*) as n')->groupBy('group')->pluck('n', 'group')->all(),
        ];
        $recentPages = ContentPage::query()->with('editor:id,name')->withCount('sections')->latest('updated_at')->take(6)->get();

        // Flight Network & Content Hub: a shortcut card per module, with its count.
        $aviationStats = [
            'total_destinations' => Destination::count(),
            'fleet_aircraft' => Fleet::where('is_active', true)->count(),
            'total_schedules' => FlightSchedule::where('is_active', true)->count(),
            'active_specials' => SpecialOffer::where('is_active', true)->count(),
            'total_gallery' => GalleryItem::where('is_active', true)->count(),
            'total_agencies' => AgencyContact::where('is_active', true)->count(),
            'total_posts' => Post::where('is_published', true)->count(),
            'new_inquiries' => Inquiry::where('status', 'new')->count(),
            'total_subscribers' => NewsletterSubscriber::where('is_active', true)->count(),
            'open_careers' => Career::where('is_active', true)->count(),
        ];

        return view('admin.dashboard', [
            'aviationStats' => $aviationStats,
            'insights' => $data,
            'ranges' => DashboardInsights::RANGES,
            'recentActivities' => ActivityLog::with('user')->latest()->take(8)->get(),
            'pageStats' => $pageStats,
            'recentPages' => $recentPages,
            'system' => [
                'db' => $dbStatus,
                'queue' => DashboardInsights::queue(),
                'staff' => User::where('status', 'active')->count(),
                'roles' => Role::count(),
                'banners' => PageBanner::where('is_active', true)->count(),
            ],
        ]);
    }
}
