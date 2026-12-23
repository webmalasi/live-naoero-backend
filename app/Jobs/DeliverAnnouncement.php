<?php

namespace App\Jobs;

use App\Services\Logging\ServerLog;
use App\Services\Notifications\CustomerAnnouncements;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends a general notification to every customer once it is live (CustomerAnnouncements::fanOut). */
class DeliverAnnouncement implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public function __construct(public readonly int $announcementId) {}

    public function handle(CustomerAnnouncements $announcements, ServerLog $log): void
    {
        try {
            $count = $announcements->fanOut($this->announcementId);
            $log->info('notifications', 'general notification sent', ['announcement' => $this->announcementId, 'customers' => $count]);
        } finally {
            $log->flush();
        }
    }
}
