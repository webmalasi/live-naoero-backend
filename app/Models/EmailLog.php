<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One email sent (or tried) by the system: Admin > Email > Sent log. */
class EmailLog extends Model
{
    protected $fillable = [
        'template_key', 'status', 'from_address', 'from_name', 'reply_to', 'to', 'cc', 'bcc', 'subject',
        'html', 'text', 'error', 'context', 'is_test', 'attempts', 'sent_by', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'bcc' => 'array',
            'context' => 'array',
            'is_test' => 'boolean',
            'sent_at' => 'datetime',
        ];
    }
}
