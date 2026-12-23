<?php

namespace App\Console\Commands;

use App\Jobs\DeliverAnnouncement;
use App\Services\Notifications\CustomerAnnouncements;
use Illuminate\Console\Command;

/**
 * General notifications on a timer: sends those whose start time has come,
 * and takes ended ones out of every inbox.
 */
class SendAnnouncements extends Command
{
    protected $signature = 'naoero:announcements';

    protected $description = 'Send general notifications whose start time has come and remove ended ones from inboxes';

    public function handle(CustomerAnnouncements $announcements): int
    {
        $removed = $announcements->removeEnded();
        $due = $announcements->due();
        foreach ($due as $id) {
            DeliverAnnouncement::dispatch($id);
        }
        $this->info('Sending '.count($due).' general notification(s); removed '.$removed.' ended notice(s).');

        return self::SUCCESS;
    }
}
