<?php

namespace App\Services\Email;

use App\Jobs\SendEmail;
use App\Mail\TemplatedEmail;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Services\Content\OwnAddresses;
use App\Services\Logging\ServerLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/**
 * Every email the system sends goes through here (Admin > Email): the
 * editable template, the sender, the recipients, the sent log and the mail
 * server. Sending never fails the page or form that asked for it: problems
 * are written to the sent log and the server log.
 */
class Emails
{
    /** Settings and their values before anyone changes them. */
    public const DEFAULTS = [
        'enabled' => true,
        'from_name' => 'Naoero Airlines',
        'from_address' => null,
        'reply_to' => null,
        'alert_to' => [],
        'alert_cc' => [],
        'alert_bcc' => [],
        'redirect_to' => null,
        'footer' => "Naoero Airlines · Yaren District, Republic of Naoero\nThis email was sent by Naoero Airlines. Please do not share any codes or passwords in it.",
        'server' => null,
    ];

    private const MAX_RECIPIENTS = 50;

    /** @var array<string, mixed>|null */
    private ?array $settings = null;

    public function __construct(private ServerLog $log) {}

    // ---------------------------------------------------------------- settings

    /** @return array<string, mixed> */
    public function settings(): array
    {
        if ($this->settings !== null) {
            return $this->settings;
        }
        $stored = Schema::hasTable('email_settings') ? DB::table('email_settings')->pluck('value', 'key')->all() : [];
        $out = self::DEFAULTS;
        foreach ($stored as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                $out[$key] = json_decode((string) $value, true);
            }
        }
        $out['from_address'] = $out['from_address'] ?: config('mail.from.address');

        return $this->settings = $out;
    }

    public function setting(string $key): mixed
    {
        return $this->settings()[$key] ?? null;
    }

    /** Saves some settings; the others keep their values. */
    public function saveSettings(array $values): void
    {
        $now = now();
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                DB::table('email_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_at' => $now, 'created_at' => $now]);
            }
        }
        $this->settings = null;
    }

    // --------------------------------------------------------------- templates

    /** Adds the catalog's emails that have no editable copy yet. */
    public static function ensureTemplates(): void
    {
        $have = EmailTemplate::pluck('key')->all();
        foreach (EmailCatalog::all() as $key => $entry) {
            if (! in_array($key, $have, true)) {
                EmailTemplate::create(['key' => $key, ...self::defaultsFor($entry)]);
            }
        }
    }

    /** The catalog's starting wording for an email. */
    public static function defaultsFor(array $entry): array
    {
        return [
            'is_active' => $entry['active'],
            'reply_to' => $entry['reply_to'],
            'subject' => $entry['subject'],
            'heading' => $entry['heading'],
            'body' => $entry['body'],
            'button_label' => $entry['button_label'],
            'button_url' => $entry['button_url'],
        ];
    }

    public function template(string $key): ?EmailTemplate
    {
        $template = EmailTemplate::where('key', $key)->first();
        if (! $template && ($entry = EmailCatalog::find($key))) {
            $template = EmailTemplate::create(['key' => $key, ...self::defaultsFor($entry)]);
        }

        return $template;
    }

    // ----------------------------------------------------------------- sending

    /**
     * Sends an email in the background. $customer is the person the email is
     * about (customer emails go to them). Returns the sent log entry, or null
     * when nothing was sent (switched off, nobody to send to, or an error).
     *
     * @param  array<string, mixed>  $data  placeholder values
     * @param  string|list<string>|null  $customer
     * @param  array<string, mixed>  $context  kept in the sent log (ids, page)
     * @param  list<string>  $fallbackTo  staff alerts: used when neither the email nor the settings name anyone
     * @param  bool  $now  send straight away instead of through the queue (server alerts: the queue may be what is down)
     */
    public function send(string $key, array $data = [], string|array|null $customer = null, array $context = [], array $fallbackTo = [], bool $now = false): ?EmailLog
    {
        try {
            $template = $this->template($key);
            if (! $template) {
                $this->log->warn('email', 'unknown email', ['key' => $key]);

                return null;
            }
            if (! $template->is_active || ! $this->setting('enabled')) {
                return null;
            }
            $recipients = $this->recipients($template, (array) $customer, $fallbackTo);
            if ($recipients['to'] === []) {
                $this->log->info('email', 'email not sent: nobody to send it to', ['key' => $key]);

                return null;
            }
            $entry = $this->write($template, [...EmailCatalog::COMMON, 'date' => now()->format('j M Y, H:i'), ...$data], $recipients, $context);
            if ($now) {
                $this->deliverNow($entry);
            } else {
                SendEmail::dispatch($entry->id)->afterCommit();
            }

            return $entry;
        } catch (Throwable $e) {
            $this->log->warn('email', 'email could not be queued', ['key' => $key, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Sends a test of an email straight away, with sample values, to the
     * given address only. Returns [sent, message].
     *
     * @return array{0: bool, 1: string}
     */
    public function sendTest(EmailTemplate $template, string $to, ?int $staffId = null, ?array $draft = null): array
    {
        $template = $draft ? (clone $template)->fill($draft) : $template;
        $entry = $this->write($template, EmailCatalog::samples($template->key), ['to' => [$to], 'cc' => [], 'bcc' => []], ['test' => true], test: true, staffId: $staffId);

        return $this->deliverNow($entry);
    }

    /** Sends a short test email (Settings tab): checks the whole mail set-up. */
    public function sendServerTest(string $to, ?int $staffId = null): array
    {
        $data = [...EmailCatalog::COMMON, 'date' => now()->format('j M Y, H:i')];
        $html = $this->layout([
            'heading' => 'Your email set-up works',
            'html' => EmailBody::html("This is a test email from **Admin > Email**.\n\nIf you can read this, emails from Naoero Airlines are being delivered.\n\nSent {{date}}.", $data),
        ]);
        $settings = $this->settings();
        $entry = EmailLog::create([
            'template_key' => null, 'status' => 'queued', 'is_test' => true, 'sent_by' => $staffId,
            'from_address' => $settings['from_address'], 'from_name' => $settings['from_name'], 'reply_to' => $settings['reply_to'],
            'to' => [$to], 'cc' => [], 'bcc' => [], 'subject' => 'Test email from Naoero Airlines',
            'html' => $html, 'text' => "This is a test email from Admin > Email.\n\nIf you can read this, emails from Naoero Airlines are being delivered.", 'context' => ['test' => true],
        ]);

        return $this->deliverNow($entry);
    }

    /** Sends an email from the sent log again, to the same people. */
    public function resend(EmailLog $original, ?int $staffId = null): array
    {
        $copy = $original->replicate(['status', 'error', 'attempts', 'sent_at']);
        $copy->fill(['status' => 'queued', 'sent_by' => $staffId, 'context' => [...($original->context ?? []), 'resent_from' => $original->id]]);
        $copy->save();

        return $this->deliverNow($copy);
    }

    /**
     * Sends an entry of the sent log (the queued job). Throws when the mail
     * server refused, so the job tries again.
     */
    public function deliver(int $logId, bool $final = true): void
    {
        $entry = EmailLog::find($logId);
        if (! $entry || $entry->status === 'sent') {
            return;
        }
        $entry->increment('attempts');
        try {
            $this->applyServer();
            Mail::mailer(config('mail.default'))->send(new TemplatedEmail($entry));
        } catch (Throwable $e) {
            $entry->update(['status' => $final ? 'failed' : 'retrying', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
            $this->log->warn('email', 'email not sent', ['key' => $entry->template_key, 'log' => $entry->id, 'error' => $e->getMessage()]);
            $this->log->flush();

            throw $e;
        }
        $entry->update(['status' => 'sent', 'error' => null, 'sent_at' => now()]);
        if ($entry->template_key && ! $entry->is_test) {
            EmailTemplate::where('key', $entry->template_key)->update(['last_sent_at' => now()]);
        }
    }

    /** @return array{0: bool, 1: string} */
    private function deliverNow(EmailLog $entry): array
    {
        try {
            $this->deliver($entry->id);
        } catch (Throwable $e) {
            return [false, 'Not sent: '.mb_substr($e->getMessage(), 0, 300)];
        }

        return [true, 'Sent to '.implode(', ', $entry->fresh()->to ?? []).'.'];
    }

    // --------------------------------------------------------------- rendering

    /**
     * The finished email for a template and values.
     *
     * @return array{subject: string, heading: string, html: string, text: string, from_name: string, from_address: string, reply_to: ?string, button_label: string, button_url: ?string}
     */
    public function render(EmailTemplate $template, array $data): array
    {
        $settings = $this->settings();
        $definition = $template->definition();
        $buttonUrl = EmailBody::fill($template->button_url, $data);
        $buttonUrl = preg_match('#^(https?:|mailto:|tel:)#i', $buttonUrl) ? $buttonUrl : null;
        $buttonLabel = EmailBody::fill($template->button_label, $data);
        $replyTo = EmailBody::fill($template->reply_to ?: $settings['reply_to'], $data);
        $heading = EmailBody::fill($template->heading, $data);
        $bodyHtml = EmailBody::html($template->body, $data);
        $panel = $definition['panel'] ?? null;

        $html = $this->layout([
            'heading' => $heading,
            'html' => $bodyHtml,
            'panel' => $panel ? view($panel, ['data' => $data])->render() : null,
            'buttonLabel' => $buttonUrl ? ($buttonLabel ?: 'Open') : null,
            'buttonUrl' => $buttonUrl,
        ]);
        $text = trim(($heading ? $heading."\n\n" : '').EmailBody::text($template->body, $data)
            .($panel && isset($data['code']) ? "\n\nCode: {$data['code']}" : '')
            .($buttonUrl ? "\n\n".($buttonLabel ?: 'Open').": {$buttonUrl}" : '')
            ."\n\n--\n".$settings['footer']);

        return [
            'subject' => mb_substr(EmailBody::fill($template->subject, $data), 0, 300) ?: 'Naoero Airlines',
            'heading' => $heading,
            'html' => app(OwnAddresses::class)->localise($html),
            'text' => app(OwnAddresses::class)->localise($text),
            'from_name' => $template->from_name ?: $settings['from_name'],
            'from_address' => $template->from_address ?: $settings['from_address'],
            'reply_to' => filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : null,
            'button_label' => $buttonLabel,
            'button_url' => $buttonUrl === null ? null : app(OwnAddresses::class)->localise($buttonUrl),
        ];
    }

    /** The branded email around a body. */
    public function layout(array $parts): string
    {
        return view('emails.layout', [
            'heading' => $parts['heading'] ?? null,
            'bodyHtml' => $parts['html'] ?? '',
            'panelHtml' => $parts['panel'] ?? null,
            'buttonLabel' => $parts['buttonLabel'] ?? null,
            'buttonUrl' => $parts['buttonUrl'] ?? null,
            'footer' => $this->setting('footer'),
            'logoUrl' => rtrim((string) config('app.url'), '/').'/assets/logo.png',
        ])->render();
    }

    /**
     * Who an email goes to. Staff alerts: the email's own To (or the default
     * alert recipients). Customer emails: the person, plus any extra To.
     *
     * @return array{to: list<string>, cc: list<string>, bcc: list<string>}
     */
    public function recipients(EmailTemplate $template, array $customer = [], array $fallbackTo = []): array
    {
        $settings = $this->settings();
        $own = fn (string $field) => self::clean($template->{$field} ?? []);
        if ($template->isForCustomer()) {
            $to = [...self::clean($customer), ...$own('to')];
            $cc = $own('cc');
            $bcc = $own('bcc');
        } elseif ($own('to') !== []) {
            [$to, $cc, $bcc] = [$own('to'), $own('cc'), $own('bcc')];
        } else {
            $to = self::clean($settings['alert_to']) ?: self::clean($fallbackTo);
            $cc = [...$own('cc'), ...self::clean($settings['alert_cc'])];
            $bcc = [...$own('bcc'), ...self::clean($settings['alert_bcc'])];
        }
        $to = array_values(array_unique($to));
        $cc = array_values(array_diff(array_unique($cc), $to));
        $bcc = array_values(array_diff(array_unique($bcc), $to, $cc));

        return ['to' => array_slice($to, 0, self::MAX_RECIPIENTS), 'cc' => array_slice($cc, 0, self::MAX_RECIPIENTS), 'bcc' => array_slice($bcc, 0, self::MAX_RECIPIENTS)];
    }

    /**
     * A form's fields as the {{details}} table: readable labels ("departureDate"
     * becomes "Departure date"), empty fields and files left out.
     *
     * @return array<string, string>
     */
    public static function details(array $input): array
    {
        $out = [];
        foreach ($input as $key => $value) {
            if (is_object($value) || $value === null || $value === '' || $value === []) {
                continue;
            }
            $label = ucfirst(mb_strtolower(trim((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|[_-]+/', ' ', (string) $key))));
            $value = is_array($value) ? implode(', ', array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : null, Arr::flatten($value)))) : (is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value);
            if ($value !== '' && count($out) < 40) {
                $out[$label] = mb_substr($value, 0, 3000);
            }
        }

        return $out;
    }

    /** @return list<string> valid, lower-case addresses */
    public static function clean(mixed $addresses): array
    {
        $list = is_array($addresses) ? $addresses : preg_split('/[\s,;]+/', (string) $addresses);

        return array_values(array_unique(array_filter(
            array_map(fn ($a) => mb_strtolower(trim((string) $a)), $list),
            fn ($a) => $a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL),
        )));
    }

    private function write(EmailTemplate $template, array $data, array $recipients, array $context, bool $test = false, ?int $staffId = null): EmailLog
    {
        $email = $this->render($template, $data);
        $subject = $email['subject'];
        $redirect = $test ? null : self::clean($this->setting('redirect_to'));
        if ($redirect) {
            // Test mode: everything goes to the test address only; the real recipients are kept in the log.
            $context['intended'] = $recipients;
            $recipients = ['to' => $redirect, 'cc' => [], 'bcc' => []];
            $subject = '[Test mode] '.$subject;
        }

        return EmailLog::create([
            'template_key' => $template->key,
            'status' => 'queued',
            'from_address' => $email['from_address'],
            'from_name' => $email['from_name'],
            'reply_to' => $email['reply_to'],
            'to' => $recipients['to'],
            'cc' => $recipients['cc'],
            'bcc' => $recipients['bcc'],
            'subject' => $test ? '[Test] '.$subject : $subject,
            'html' => $email['html'],
            'text' => $email['text'],
            'context' => $context ?: null,
            'is_test' => $test,
            'sent_by' => $staffId,
        ]);
    }

    // ------------------------------------------------------------- mail server

    /**
     * Uses the mail server saved in Admin > Email, if any; otherwise the
     * server in the .env file.
     */
    public function applyServer(): void
    {
        $server = $this->setting('server');
        if (! is_array($server) || empty($server['mailer'])) {
            return;
        }
        if ($server['mailer'] === 'log') {
            config(['mail.default' => 'log']);

            return;
        }
        $password = null;
        if (! empty($server['password'])) {
            try {
                $password = Crypt::decryptString($server['password']);
            } catch (Throwable) {
                $password = null;
            }
        }
        $encryption = $server['encryption'] ?? 'ssl';
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $server['host'] ?? null,
            'mail.mailers.smtp.port' => (int) ($server['port'] ?? 465),
            'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.require_tls' => $encryption === 'tls',
            'mail.mailers.smtp.auto_tls' => $encryption !== 'none',
            'mail.mailers.smtp.username' => $server['username'] ?? null,
            'mail.mailers.smtp.password' => $password,
            'mail.mailers.smtp.timeout' => (int) ($server['timeout'] ?? 20),
        ]);
        app('mail.manager')->purge('smtp');
    }

    /** What the Settings tab shows about the mail server in use (never the password). */
    public function serverSummary(): array
    {
        $saved = $this->setting('server');
        $this->applyServer();
        $mailer = (string) config('mail.default');
        $smtp = config('mail.mailers.smtp', []);
        $port = (int) ($smtp['port'] ?? 0);
        $scheme = $smtp['scheme'] ?? null;

        return [
            'source' => is_array($saved) && ! empty($saved['mailer']) ? 'admin' : 'env',
            'mailer' => $mailer,
            'sending' => ! in_array($mailer, ['log', 'array'], true),
            'host' => $mailer === 'smtp' ? ($smtp['host'] ?? null) : null,
            'port' => $mailer === 'smtp' ? $port : null,
            'encryption' => $mailer !== 'smtp' ? null : ($scheme === 'smtps' || $port === 465 ? 'ssl' : (($smtp['require_tls'] ?? false) ? 'tls' : 'starttls if offered')),
            'username' => $mailer === 'smtp' ? ($smtp['username'] ?? null) : null,
            'has_password' => $mailer === 'smtp' && ! empty($smtp['password']),
        ];
    }

    /**
     * Connects and signs in to the mail server, without sending anything.
     *
     * @return array{0: bool, 1: string}
     */
    public function testConnection(): array
    {
        try {
            $this->applyServer();
            $mailer = (string) config('mail.default');
            if ($mailer !== 'smtp') {
                return [false, "Emails are not being sent: the mailer is \"{$mailer}\". Choose SMTP and save the server details."];
            }
            $transport = Mail::mailer('smtp')->getSymfonyTransport();
            if ($transport instanceof SmtpTransport) {
                $transport->start();
                $transport->stop();
            }

            return [true, 'Connected and signed in to '.config('mail.mailers.smtp.host').'.'];
        } catch (Throwable $e) {
            return [false, 'Could not connect: '.mb_substr($e->getMessage(), 0, 300)];
        }
    }
}
