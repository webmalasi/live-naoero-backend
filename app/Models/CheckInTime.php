<?php

namespace App\Models;

use App\Services\Content\CleansAdminText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CheckInTime extends Model
{
    use CleansAdminText;
    use HasFactory;

    protected $fillable = [
        'port',
        'airport_code',
        'opens',
        'closes',
        'is_highlighted',
        'notes',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_highlighted' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
    }

    /**
     * Fields the website and the app show as plain words or marked text.
     *
     * @return array{plain?: list<string>, marks?: list<string>}
     */
    protected function adminTextFields(): array
    {
        return [
            'plain' => ['notes'],
        ];
    }
}
