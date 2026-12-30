<?php

namespace App\Mail;

use App\Models\EmailLog;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

/** An email from Admin > Email, exactly as written into the sent log. */
class TemplatedEmail extends Mailable
{
    public function __construct(public EmailLog $log)
    {
        $this->withSymfonyMessage(function (Email $message): void {
            if ($this->log->text) {
                $message->text($this->log->text);
            }
        });
    }

    public function envelope(): Envelope
    {
        $address = fn (array $list) => array_map(fn ($a) => new Address($a), $list);

        return new Envelope(
            from: new Address($this->log->from_address, $this->log->from_name),
            to: $address($this->log->to ?? []),
            cc: $address($this->log->cc ?? []),
            bcc: $address($this->log->bcc ?? []),
            replyTo: $this->log->reply_to ? [new Address($this->log->reply_to)] : [],
            subject: $this->log->subject,
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: (string) $this->log->html);
    }

    /** The template it came from, for tests and listeners. */
    public function templateKey(): ?string
    {
        return $this->log->template_key;
    }
}
