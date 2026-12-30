<?php

namespace App\Models;

use App\Services\Email\EmailCatalog;
use Illuminate\Database\Eloquent\Model;

/**
 * The editable copy of one email in EmailCatalog (Admin > Email).
 *
 * @property string $key
 * @property bool $is_active
 * @property list<string>|null $to
 * @property list<string>|null $cc
 * @property list<string>|null $bcc
 */
class EmailTemplate extends Model
{
    protected $fillable = [
        'key', 'is_active', 'from_name', 'from_address', 'reply_to', 'to', 'cc', 'bcc',
        'subject', 'heading', 'body', 'button_label', 'button_url', 'updated_by', 'last_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'to' => 'array',
            'cc' => 'array',
            'bcc' => 'array',
            'last_sent_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /** The catalog entry: name, audience, description, placeholders… */
    public function definition(): array
    {
        return EmailCatalog::find($this->key) ?? [
            'category' => 'Other', 'group' => 'Other', 'name' => $this->key, 'audience' => EmailCatalog::STAFF,
            'description' => '', 'trigger' => '', 'placeholders' => [], 'panel' => null, 'active' => false,
            'subject' => $this->subject, 'heading' => null, 'body' => $this->body, 'button_label' => null, 'button_url' => null, 'reply_to' => null,
        ];
    }

    public function isForCustomer(): bool
    {
        return ($this->definition()['audience'] ?? null) === EmailCatalog::CUSTOMER;
    }
}
