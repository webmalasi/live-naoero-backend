<?php

namespace App\Jobs;

use App\Models\EmailLog;
use App\Services\Email\Emails;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one email already written into the sent log (see Emails::send).
 * Tried again when the mail server was briefly unavailable; marked failed,
 * with the reason, after the last try.
 */
class SendEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds between attempts */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $emailLogId) {}

    public function handle(Emails $emails): void
    {
        $emails->deliver($this->emailLogId, final: $this->attempts() >= $this->tries);
    }

    public function failed(?Throwable $e): void
    {
        EmailLog::whereKey($this->emailLogId)->where('status', '!=', 'sent')
            ->update(['status' => 'failed', 'error' => mb_substr((string) $e?->getMessage(), 0, 2000)]);
    }
}
