<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Services\Auth\AdminAccess;
use App\Services\Email\EmailBody;
use App\Services\Email\EmailCatalog;
use App\Services\Email\Emails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

/**
 * Admin > Email: every email alert and customer email the system sends
 * (sender, recipients, wording, on/off), the sent emails log, and the email
 * settings (default sender and alert recipients, test mode, mail server).
 */
class EmailController extends Controller
{
    private const TABS = ['emails', 'log', 'settings'];

    public function __construct(private Emails $emails) {}

    public function index(Request $request): View
    {
        Emails::ensureTemplates();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'emails';
        $settings = $this->emails->settings();

        $sent30 = EmailLog::where('is_test', false)->where('status', 'sent')->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('template_key, count(*) as total')->groupBy('template_key')->pluck('total', 'template_key');
        $templates = EmailTemplate::all()->keyBy('key');
        $groups = [];
        foreach (EmailCatalog::all() as $key => $entry) {
            if ($template = $templates[$key] ?? null) {
                $groups[$entry['category']][] = [
                    'template' => $template,
                    'entry' => $entry,
                    'recipients' => $this->emails->recipients($template),
                    'sent30' => (int) ($sent30[$key] ?? 0),
                ];
            }
        }

        $week = now()->subDays(7);
        $stats = [
            'sent7' => EmailLog::where('is_test', false)->where('status', 'sent')->where('created_at', '>=', $week)->count(),
            'failed7' => EmailLog::where('status', 'failed')->where('created_at', '>=', $week)->count(),
            'waiting' => EmailLog::whereIn('status', ['queued', 'retrying'])->count(),
            'active' => $templates->where('is_active', true)->count(),
            'total' => $templates->count(),
        ];

        $logs = null;
        $filters = ['status' => $request->query('status'), 'email' => $request->query('email'), 'search' => trim((string) $request->query('search'))];
        if ($tab === 'log') {
            $logs = EmailLog::query()
                ->select(['id', 'template_key', 'status', 'to', 'cc', 'bcc', 'subject', 'error', 'is_test', 'attempts', 'sent_at', 'created_at'])
                ->when(in_array($filters['status'], ['sent', 'failed', 'queued', 'retrying'], true), fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['status'] === 'test', fn ($q) => $q->where('is_test', true))
                ->when($filters['email'], fn ($q, $key) => $q->where('template_key', $key))
                ->when($filters['search'] !== '', function ($q) use ($filters) {
                    $like = '%'.mb_strtolower($filters['search']).'%';
                    $q->where(fn ($w) => $w->whereRaw('lower(subject) like ?', [$like])->orWhereRaw('lower(cast("to" as text)) like ?', [$like]));
                })
                ->latest('id')->paginate(25)->withQueryString();
        }

        return view('admin.emails.index', [
            'tab' => $tab,
            'groups' => $groups,
            'stats' => $stats,
            'settings' => $settings,
            'server' => $this->emails->serverSummary(),
            'savedServer' => is_array($settings['server']) ? $settings['server'] : null,
            'logs' => $logs,
            'filters' => $filters,
            'catalog' => EmailCatalog::all(),
            'canManage' => AdminAccess::allows($request->user(), 'admin.emails.settings', 'PUT'),
            'canServer' => AdminAccess::allows($request->user(), 'admin.emails.server', 'PUT'),
        ]);
    }

    public function show(Request $request, EmailTemplate $template): View
    {
        $entry = $template->definition();
        $samples = EmailCatalog::samples($template->key);

        return view('admin.emails.show', [
            'template' => $template,
            'entry' => $entry,
            'samples' => $samples,
            'defaults' => Emails::defaultsFor($entry),
            'settings' => $this->emails->settings(),
            'preview' => $this->emails->render($template, $samples),
            'recent' => EmailLog::where('template_key', $template->key)->latest('id')->limit(8)->get(['id', 'status', 'to', 'subject', 'is_test', 'created_at']),
            'canManage' => AdminAccess::allows($request->user(), 'admin.emails.templates.update', 'PUT'),
        ]);
    }

    public function update(Request $request, EmailTemplate $template): RedirectResponse
    {
        $template->update([...$this->validated($request), 'updated_by' => $request->user()->id]);
        ActivityLog::log('updated', 'email', "Updated the email \"{$template->definition()['name']}\"");

        return redirect()->route('admin.emails.templates.show', $template)->with('success', 'Email saved.');
    }

    public function toggle(Request $request, EmailTemplate $template): RedirectResponse|JsonResponse
    {
        $template->update(['is_active' => ! $template->is_active, 'updated_by' => $request->user()->id]);
        $name = $template->definition()['name'];
        ActivityLog::log('updated', 'email', ($template->is_active ? 'Switched on' : 'Switched off')." the email \"{$name}\"");
        if ($request->expectsJson()) {
            return response()->json(['active' => $template->is_active]);
        }

        return back()->with('success', "\"{$name}\" is now ".($template->is_active ? 'on' : 'off').'.');
    }

    /** The email as it would look with the form's current (unsaved) wording. */
    public function preview(Request $request, EmailTemplate $template): JsonResponse
    {
        $draft = (clone $template)->fill($this->validated($request, forPreview: true));
        $email = $this->emails->render($draft, EmailCatalog::samples($template->key));
        $recipients = $this->emails->recipients($draft, $draft->isForCustomer() ? ['customer@example.com'] : []);

        return response()->json([
            'subject' => $email['subject'],
            'html' => $email['html'],
            'from' => trim($email['from_name'].' <'.$email['from_address'].'>'),
            'replyTo' => $email['reply_to'],
            'recipients' => $recipients,
            'unknown' => array_values(array_diff(
                EmailBody::placeholdersIn($draft->subject, $draft->heading, $draft->body, $draft->button_label, $draft->button_url, $draft->reply_to),
                array_keys(EmailCatalog::samples($template->key)),
                ['details'],
            )),
        ]);
    }

    public function test(Request $request, EmailTemplate $template): RedirectResponse|JsonResponse
    {
        $to = $request->validate(['test_to' => ['required', 'email:filter', 'max:190']])['test_to'];
        $draft = $request->boolean('use_draft') ? $this->validated($request, forPreview: true) : null;
        [$ok, $message] = $this->emails->sendTest($template, $to, $request->user()->id, $draft);
        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $message], $ok ? 200 : 422);
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }

    public function reset(Request $request, EmailTemplate $template): RedirectResponse
    {
        $template->update([...Emails::defaultsFor($template->definition()), 'is_active' => $template->is_active,
            'from_name' => null, 'from_address' => null, 'to' => null, 'cc' => null, 'bcc' => null, 'updated_by' => $request->user()->id]);
        ActivityLog::log('updated', 'email', "Reset the email \"{$template->definition()['name']}\" to its original wording");

        return redirect()->route('admin.emails.templates.show', $template)->with('success', 'Back to the original wording and recipients.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'from_name' => ['required', 'string', 'max:120'],
            'from_address' => ['required', 'email:filter', 'max:190'],
            'reply_to' => ['nullable', 'email:filter', 'max:190'],
            'alert_to' => ['nullable', 'array', 'max:50'],
            'alert_to.*' => ['email:filter', 'max:190'],
            'alert_cc' => ['nullable', 'array', 'max:50'],
            'alert_cc.*' => ['email:filter', 'max:190'],
            'alert_bcc' => ['nullable', 'array', 'max:50'],
            'alert_bcc.*' => ['email:filter', 'max:190'],
            'redirect_to' => ['nullable', 'email:filter', 'max:190'],
            'footer' => ['nullable', 'string', 'max:1000'],
        ], [], $this->attributeNames());
        $this->emails->saveSettings([
            'enabled' => $request->boolean('enabled'),
            'from_name' => trim($data['from_name']),
            'from_address' => mb_strtolower(trim($data['from_address'])),
            'reply_to' => filled($data['reply_to'] ?? null) ? mb_strtolower(trim($data['reply_to'])) : null,
            'alert_to' => Emails::clean($data['alert_to'] ?? []),
            'alert_cc' => Emails::clean($data['alert_cc'] ?? []),
            'alert_bcc' => Emails::clean($data['alert_bcc'] ?? []),
            'redirect_to' => filled($data['redirect_to'] ?? null) ? mb_strtolower(trim($data['redirect_to'])) : null,
            'footer' => trim((string) ($data['footer'] ?? '')),
        ]);
        ActivityLog::log('updated', 'email', 'Updated the email settings (sender and default alert recipients)');

        return redirect()->route('admin.emails.index', ['tab' => 'settings'])->with('success', 'Email settings saved.');
    }

    public function server(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mailer' => ['required', 'in:env,smtp,log'],
            'host' => ['required_if:mailer,smtp', 'nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required_if:mailer,smtp', 'nullable', 'integer', 'between:1,65535'],
            'encryption' => ['nullable', 'in:ssl,tls,none'],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:300'],
            'timeout' => ['nullable', 'integer', 'between:5,120'],
        ]);
        if ($data['mailer'] === 'env') {
            $this->emails->saveSettings(['server' => null]);
            ActivityLog::log('updated', 'email', 'Mail server: back to the server settings file');

            return redirect()->route('admin.emails.index', ['tab' => 'settings'])->with('success', 'Using the mail server from the server settings file again.');
        }
        $old = $this->emails->setting('server');
        $password = filled($data['password'] ?? null) ? Crypt::encryptString($data['password']) : ($old['password'] ?? null);
        $this->emails->saveSettings(['server' => [
            'mailer' => $data['mailer'],
            'host' => $data['host'] ?? null,
            'port' => isset($data['port']) ? (int) $data['port'] : null,
            'encryption' => $data['encryption'] ?? 'ssl',
            'username' => $data['username'] ?? null,
            'password' => $password,
            'timeout' => (int) ($data['timeout'] ?? 20),
        ]]);
        ActivityLog::log('updated', 'email', 'Mail server changed ('.($data['mailer'] === 'log' ? 'sending paused' : $data['host']).')');

        return redirect()->route('admin.emails.index', ['tab' => 'settings'])->with('success', 'Mail server saved. Use "Test connection" to check it.');
    }

    public function serverTest(Request $request): RedirectResponse
    {
        $to = $request->input('test_to');
        if (filled($to)) {
            $to = $request->validate(['test_to' => ['email:filter', 'max:190']])['test_to'];
            [$ok, $message] = $this->emails->sendServerTest($to, $request->user()->id);
        } else {
            [$ok, $message] = $this->emails->testConnection();
        }

        return redirect()->route('admin.emails.index', ['tab' => 'settings'])->with($ok ? 'success' : 'error', $message);
    }

    /** One sent email, for the viewer on the Sent log tab. */
    public function log(EmailLog $log): JsonResponse
    {
        $definition = $log->template_key ? EmailCatalog::find($log->template_key) : null;

        return response()->json([
            'id' => $log->id,
            'name' => $definition['name'] ?? ($log->is_test ? 'Test email' : 'Email'),
            'status' => $log->status,
            'subject' => $log->subject,
            'from' => trim($log->from_name.' <'.$log->from_address.'>'),
            'replyTo' => $log->reply_to,
            'to' => $log->to ?? [],
            'cc' => $log->cc ?? [],
            'bcc' => $log->bcc ?? [],
            'intended' => $log->context['intended'] ?? null,
            'error' => $log->error,
            'attempts' => $log->attempts,
            'created' => $log->created_at?->timezone(config('app.timezone'))->format('j M Y, H:i:s'),
            'sent' => $log->sent_at?->timezone(config('app.timezone'))->format('j M Y, H:i:s'),
            'html' => $log->html,
        ]);
    }

    public function resend(Request $request, EmailLog $log): RedirectResponse
    {
        [$ok, $message] = $this->emails->resend($log, $request->user()->id);
        ActivityLog::log('created', 'email', "Resent email #{$log->id} ({$log->subject})");

        return back()->with($ok ? 'success' : 'error', $message);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $forPreview = false): array
    {
        $required = $forPreview ? 'nullable' : 'required';
        $data = $request->validate([
            'is_active' => ['nullable', 'boolean'],
            'from_name' => ['nullable', 'string', 'max:120'],
            'from_address' => ['nullable', 'email:filter', 'max:190'],
            'reply_to' => ['nullable', 'string', 'max:190', function ($attribute, $value, $fail) {
                if (! preg_match('/^\{\{\s*[a-z0-9_]+\s*\}\}$/i', $value) && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $fail('Reply to must be an email address or a placeholder such as {{email}}.');
                }
            }],
            'to' => ['nullable', 'array', 'max:50'],
            'to.*' => ['email:filter', 'max:190'],
            'cc' => ['nullable', 'array', 'max:50'],
            'cc.*' => ['email:filter', 'max:190'],
            'bcc' => ['nullable', 'array', 'max:50'],
            'bcc.*' => ['email:filter', 'max:190'],
            'subject' => [$required, 'string', 'max:250'],
            'heading' => ['nullable', 'string', 'max:250'],
            'body' => [$required, 'string', 'max:20000'],
            'button_label' => ['nullable', 'string', 'max:80'],
            'button_url' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail) {
                if (! preg_match('#^(\{\{\s*[a-z0-9_]+\s*\}\}|https?://|mailto:|tel:)#i', $value)) {
                    $fail('The button link must start with https://, mailto:, tel: or a placeholder such as {{admin_link}}.');
                }
            }],
        ], [], $this->attributeNames());
        $list = fn (string $field) => ($clean = Emails::clean($data[$field] ?? [])) === [] ? null : $clean;

        return [
            'is_active' => $request->boolean('is_active'),
            'from_name' => filled($data['from_name'] ?? null) ? trim($data['from_name']) : null,
            'from_address' => filled($data['from_address'] ?? null) ? mb_strtolower(trim($data['from_address'])) : null,
            'reply_to' => filled($data['reply_to'] ?? null) ? trim($data['reply_to']) : null,
            'to' => $list('to'),
            'cc' => $list('cc'),
            'bcc' => $list('bcc'),
            'subject' => trim((string) ($data['subject'] ?? '')),
            'heading' => filled($data['heading'] ?? null) ? trim($data['heading']) : null,
            'body' => (string) ($data['body'] ?? ''),
            'button_label' => filled($data['button_label'] ?? null) ? trim($data['button_label']) : null,
            'button_url' => filled($data['button_url'] ?? null) ? trim($data['button_url']) : null,
        ];
    }

    private function attributeNames(): array
    {
        return [
            'to.*' => 'To address', 'cc.*' => 'CC address', 'bcc.*' => 'BCC address',
            'alert_to.*' => 'To address', 'alert_cc.*' => 'CC address', 'alert_bcc.*' => 'BCC address',
            'redirect_to' => 'test mode address', 'from_address' => 'From address',
        ];
    }
}
