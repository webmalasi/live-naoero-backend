<?php

use App\Services\Booking\BookingService;
use App\Services\Email\Emails;
use App\Services\Guests\GuestVisits;
use App\Services\Guests\IpLocations;
use App\Services\Logging\ServerLog;
use App\Services\Notifications\FlightEvents;
use App\Services\Shop\Inventory;
use App\Services\Shop\Purchasing;
use App\Services\Shop\ShopCheckout;
use App\Services\Support\Js;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('db:export-sql', function () {
    $this->info('Starting full database export...');
    $outputPath = 'E:/wamp64/www/naoero-airlines/docs/naoero_airlines_postgresql.sql';

    $tables = [
        'countries',
        'states',
        'cities',
        'dropdown_options',
        'posts',
        'destinations',
        'fleets',
        'special_offers',
        'flight_schedules',
        'team_members',
        'testimonials',
        'gallery_items',
        'faqs',
        'agency_contacts',
        'careers',
        'shop_banners',
        'shop_products',
        'site_settings',
        'notices',
        'users',
        'roles',
        'permissions',
        'model_has_roles',
        'model_has_permissions',
        'role_has_permissions',
        'inquiries',
        'gift_card_orders',
        'job_applications',
        'newsletter_subscribers',
        'activity_logs',
        'migrations',
    ];

    $sql = "-- ====================================================================\n";
    $sql .= "-- Naoero Airlines Database Full Export (PostgreSQL / SQL Dump)\n";
    $sql .= '-- Generated: '.date('Y-m-d H:i:s T')."\n";
    $sql .= "-- Database: naoero_airlines\n";
    $sql .= '-- Total Tables: '.count($tables)."\n";
    $sql .= "-- ====================================================================\n\n";
    $sql .= "SET statement_timeout = 0;\n";
    $sql .= "SET lock_timeout = 0;\n";
    $sql .= "SET client_encoding = 'UTF8';\n";
    $sql .= "SET standard_conforming_strings = on;\n";
    $sql .= "SET check_function_bodies = false;\n";
    $sql .= "SET xmloption = content;\n";
    $sql .= "SET client_min_messages = warning;\n";
    $sql .= "SET row_security = off;\n\n";

    $pdo = DB::connection()->getPdo();

    foreach ($tables as $table) {
        if (! Schema::hasTable($table)) {
            continue;
        }

        $this->line("Exporting table: {$table}");
        $sql .= "-- -------------------------------------------------------------\n";
        $sql .= "-- Table structure & data for: {$table}\n";
        $sql .= "-- -------------------------------------------------------------\n\n";

        // Fetch columns
        $colsStmt = $pdo->prepare("
            SELECT column_name, data_type, is_nullable, column_default
            FROM information_schema.columns
            WHERE table_schema = 'public' AND table_name = :table
            ORDER BY ordinal_position
        ");
        $colsStmt->execute(['table' => $table]);
        $columns = $colsStmt->fetchAll(PDO::FETCH_ASSOC);

        $sql .= "DROP TABLE IF EXISTS \"{$table}\" CASCADE;\n";
        $sql .= "CREATE TABLE \"{$table}\" (\n";
        $colDefs = [];
        foreach ($columns as $col) {
            $def = '    "'.$col['column_name'].'" '.$col['data_type'];
            if ($col['data_type'] === 'character varying') {
                $def = '    "'.$col['column_name'].'" VARCHAR(255)';
            } elseif ($col['data_type'] === 'timestamp without time zone') {
                $def = '    "'.$col['column_name'].'" TIMESTAMP';
            }
            if ($col['is_nullable'] === 'NO') {
                $def .= ' NOT NULL';
            }
            if ($col['column_default'] !== null) {
                $def .= ' DEFAULT '.$col['column_default'];
            }
            $colDefs[] = $def;
        }
        $sql .= implode(",\n", $colDefs);
        $sql .= "\n);\n\n";

        // Fetch all rows
        $rows = DB::table($table)->get();
        if ($rows->count() > 0) {
            $sql .= "-- Dumping data for table: {$table} (".$rows->count()." rows)\n";
            foreach ($rows as $row) {
                $rowArray = (array) $row;
                $colNames = array_map(fn ($k) => "\"{$k}\"", array_keys($rowArray));
                $values = array_map(function ($v) use ($pdo) {
                    if ($v === null) {
                        return 'NULL';
                    }
                    if (is_bool($v)) {
                        return $v ? 'TRUE' : 'FALSE';
                    }
                    if (is_numeric($v) && ! str_starts_with((string) $v, '0')) {
                        return (string) $v;
                    }

                    return $pdo->quote((string) $v);
                }, array_values($rowArray));

                $sql .= "INSERT INTO \"{$table}\" (".implode(', ', $colNames).') VALUES ('.implode(', ', $values).");\n";
            }
            $sql .= "\n";
        }
    }

    file_put_contents($outputPath, $sql);
    $sizeKb = round(filesize($outputPath) / 1024, 2);
    $this->info("Full database exported successfully to: {$outputPath} ({$sizeKb} KB)");
})->purpose('Export full PostgreSQL database schema and data to SQL file');

/*
| Mobile app API housekeeping: logs older than LOG_RETENTION_DAYS and
| booking drafts that expired over a day ago are deleted every night.
*/
Artisan::command('naoero:prune', function () {
    $days = max(1, (int) config('naoero.log_retention_days'));
    $cutoff = Js::dbTime(now()->subDays($days));
    $server = DB::table('server_logs')->where('logged_at', '<', $cutoff)->delete();
    $app = DB::table('app_logs')->where('received_at', '<', $cutoff)->delete();
    $drafts = DB::table('booking_drafts')->where('expires_at', '<', Js::dbTime(now()->subDay()))->delete();
    // The sent emails log (Admin > Email) is kept for 180 days.
    $emails = Schema::hasTable('email_logs') ? DB::table('email_logs')->where('created_at', '<', now()->subDays(180))->delete() : 0;
    $this->info("Deleted {$server} server log, {$app} app log, {$emails} sent email and {$drafts} draft rows.");
})->purpose('Delete old app API logs and expired booking drafts');

Schedule::command('naoero:prune')->dailyAt('03:15')->withoutOverlapping();

/*
| Shop: confirms payments whose result never reached us (searching NAB by
| the order number) and cancels unpaid orders past their 30 minutes,
| putting their merchandise back on sale.
*/
Artisan::command('naoero:shop-reconcile', function (ShopCheckout $checkout) {
    $pending = DB::table('shop_orders')->where('status', 'pending_payment')
        ->whereExists(fn ($q) => $q->from('shop_payment_attempts')->whereColumn('shop_payment_attempts.shop_order_id', 'shop_orders.id'))
        ->where('created_at', '>', Js::dbTime(now()->subDay()))->limit(50)->get();
    foreach ($pending as $order) {
        $checkout->reconcile($order);
    }
    $expired = $checkout->expireStale();
    app(ServerLog::class)->flush();
    $this->info("Checked {$pending->count()} unpaid orders, cancelled {$expired} expired.");
})->purpose('Confirm missed shop payments and expire unpaid shop orders');

Schedule::command('naoero:shop-reconcile')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->when(fn () => config('naoero.schedule_external'));

/*
| Flights: bookings paid at the airline whose answer never reached us (the
| app closed, the connection dropped) are confirmed here, so the booking,
| the payment record and the customer's "confirmed" notice are right.
*/
Artisan::command('naoero:booking-payments-reconcile', function (BookingService $bookings) {
    $result = $bookings->reconcilePayments();
    app(ServerLog::class)->flush();
    $this->info("Checked {$result['checked']} unpaid bookings, {$result['confirmed']} confirmed.");
})->purpose('Confirm flight payments whose result never reached us');

Schedule::command('naoero:booking-payments-reconcile')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->when(fn () => config('naoero.schedule_external'));

/*
| Shop inventory: a morning email (Admin > Email, "Daily low stock list") listing the
| merchandise that is low or sold out and what to reorder. Nothing is sent
| when everything is well stocked or no address is set.
*/
Artisan::command('naoero:shop-low-stock', function (Emails $emails) {
    $rows = DB::table('shop_product_variants as v')->join('shop_products as p', 'p.id', '=', 'v.shop_product_id')
        ->where('v.is_active', true)->where('p.is_active', true)->where('v.track_inventory', true)
        ->orderBy('p.title')->orderBy('v.sort_order')->select('v.*', 'p.title as product_title')->get()
        ->filter(fn ($v) => in_array(Inventory::status($v), ['low_stock', 'out_of_stock'], true));
    if ($rows->isEmpty()) {
        $this->info('0 item(s) low or sold out; nothing to send.');

        return;
    }
    $suggested = collect(Purchasing::suggestions())->keyBy(fn ($s) => $s['variant']->id);
    $details = [];
    foreach ($rows as $v) {
        $details[Inventory::label($v->product_title, $v->title)." [{$v->sku}]"] = Inventory::available($v).' available ('
            .(Inventory::status($v) === 'out_of_stock' ? 'SOLD OUT' : 'low').')'.(isset($suggested[$v->id]) ? ', reorder '.$suggested[$v->id]['suggested'] : '');
    }
    $sent = $emails->send('shop.low_stock.staff', [
        'count' => (string) $rows->count(),
        'details' => $details,
        'admin_link' => route('admin.inventory.index'),
    ], fallbackTo: config('naoero.shop.inventory_alert_emails', []));
    $this->info($sent ? "Sent the low-stock list ({$rows->count()} items) to ".implode(', ', $sent->to).'.' : "{$rows->count()} item(s) low or sold out; the email is switched off or has nobody to go to (Admin > Email).");
})->purpose('Email the shop items that are low or sold out');

Schedule::command('naoero:shop-low-stock')->dailyAt('08:00')->withoutOverlapping()->onOneServer();

/*
| Ops alerts from the server watchdog and the nightly backup (deploy/ops):
| saved in the server log (Admin > Server Logs) and emailed as set in
| Admin > Email ("Server alert"). Never fails: an alert must not crash.
*/
Artisan::command('naoero:ops-alert {level : error, warn or info} {message}', function (ServerLog $log, Emails $emails) {
    $level = in_array($this->argument('level'), ['error', 'warn', 'info'], true) ? $this->argument('level') : 'error';
    $message = mb_substr((string) $this->argument('message'), 0, 500);
    try {
        $log->log($level, 'ops', $message);
        $log->flush();
    } catch (Throwable) {
        // The database may be the thing that is down; the alert log file on the server still has it.
    }
    $emails->send('system.ops_alert', [
        'label' => $level === 'info' ? 'Resolved' : ($level === 'warn' ? 'Warning' : 'Alert'),
        'summary' => mb_substr($message, 0, 80),
        'message' => $message,
        'server' => (string) parse_url((string) config('app.url'), PHP_URL_HOST),
        'admin_link' => route('admin.system-logs.index'),
    ], fallbackTo: config('naoero.ops_alert_emails', []), now: true);
    $this->info("Recorded {$level}: {$message}");
})->purpose('Record a server watchdog or backup alert');

/*
| Flight events from Zenith: processes again events still waiting after 10
| minutes (a lost queue job). With --failed, events that failed in the last
| 3 days (e.g. Zenith unreachable) are retried too, up to 20 attempts; with
| an id, that one event.
*/
Artisan::command('naoero:zenith-events {id?} {--failed}', function (FlightEvents $events) {
    $ids = $this->argument('id')
        ? [$this->argument('id')]
        : DB::table('zenith_events')
            ->where(fn ($q) => $q->where('status', 'received')->where('received_at', '<', Js::dbTime(now()->subMinutes(10)))
                ->when($this->option('failed'), fn ($q) => $q->orWhere(fn ($f) => $f->where('status', 'failed')->whereNotNull('pnr')
                    ->where('attempts', '<', 20)->where('received_at', '>', Js::dbTime(now()->subDays(3))))))
            ->orderBy('received_at')->limit(200)->pluck('id')->all();
    foreach ($ids as $id) {
        DB::table('zenith_events')->where('id', $id)->where('status', 'failed')->update(['status' => 'received']);
        try {
            $events->process($id);
        } catch (Throwable $e) {
            $events->failed($id, $e);
        }
    }
    app(ServerLog::class)->flush();
    $this->info('Processed '.count($ids).' Zenith event(s).');
})->purpose('Process Zenith flight events that are still waiting or failed');

Schedule::command('naoero:zenith-events --failed')->everyTenMinutes()->withoutOverlapping()->onOneServer()->when(fn () => config('naoero.schedule_external'));

// What arrived from Zenith and what became of it. Run it inside the app
// container (docker exec naoero-laravel-app php artisan ...): the host has
// no route to the database.
Artisan::command('naoero:zenith-events-status {--hours=48 : How far back} {--pnr= : Only this booking}', function () {
    $since = Js::dbTime(now()->subHours(max(1, (int) $this->option('hours'))));
    $rows = DB::table('zenith_events as e')->where('e.received_at', '>=', $since)
        ->when($this->option('pnr'), fn ($q, $pnr) => $q->where('e.pnr', strtoupper($pnr)))
        ->orderBy('e.received_at')
        ->get(['e.id', 'e.received_at', 'e.event', 'e.address', 'e.is_test', 'e.key_status', 'e.status', 'e.pnr', 'e.processed_at', 'e.detail',
            DB::raw('(select count(*) from customer_notifications n where n.zenith_event_id = e.id) as notices'),
            DB::raw('(select count(*) from zenith_event_calls c where c.zenith_event_id = e.id) as calls')]);
    $this->table(['Received (UTC)', 'Event', 'Address', 'Env', 'Status', 'Booking', 'Calls', 'Notices', 'Processed', 'Detail'], $rows->map(fn ($e) => [
        substr((string) $e->received_at, 0, 19), $e->event, $e->address ?? '—', $e->is_test ? 'pre-prod' : 'prod',
        $e->status.($e->key_status !== 'valid' ? " (key {$e->key_status})" : ''), $e->pnr ?? '—', $e->calls, $e->notices,
        $e->processed_at ? substr((string) $e->processed_at, 11, 8) : '—', mb_strimwidth((string) $e->detail, 0, 90, '…'),
    ])->all());
    $failed = DB::table('failed_jobs')->where('payload', 'like', '%ProcessZenithEvent%')->count();
    $waiting = DB::table('jobs')->where('payload', 'like', '%ProcessZenithEvent%')->count();
    $this->line(count($rows)." event(s). Queue: {$waiting} waiting, {$failed} failed ProcessZenithEvent job(s).");
})->purpose('List the Zenith flight events received recently and what became of each');

/*
| Guest visits: reads nginx's record of every hit on /return-main into the
| database. The records are never pruned. The second command recovers older
| hits from an ordinary nginx access log.
*/
Artisan::command('naoero:guest-visits', function (GuestVisits $visits) {
    $this->info("Added {$visits->import()} guest visit(s).");
})->purpose('Store the new hits on /return-main');

Schedule::command('naoero:guest-visits')->everyMinute()->withoutOverlapping(10);

Artisan::command('naoero:guest-visits-recover {file} {--before= : Only hits before this time}', function (GuestVisits $visits) {
    $before = $this->option('before') ? CarbonImmutable::parse($this->option('before')) : null;
    $this->info("Added {$visits->importAccessLog($this->argument('file'), $before)} earlier hit(s).");
})->purpose('Store older hits on /return-main from an nginx access log');

// The databases that tell a guest's city, country and internet provider; new ones come out monthly.
Artisan::command('naoero:geoip-update', function (IpLocations $locations) {
    $this->info('Updated: '.$locations->update().'. Located '.$locations->locateMissing().' address(es).');
})->purpose('Download the IP location databases');

Schedule::command('naoero:geoip-update')->monthlyOn(3, '04:10')->withoutOverlapping();

/*
| General notifications to every customer: send those whose start time
| has come, take ended ones out of the inboxes (CustomerAnnouncements).
*/
Schedule::command('naoero:announcements')->everyMinute()->withoutOverlapping(10)->onOneServer()->when(fn () => config('naoero.schedule_external'));
