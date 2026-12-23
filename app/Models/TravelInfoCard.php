<?php

namespace App\Models;

use App\Services\Content\CleansAdminText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class TravelInfoCard extends Model
{
    use CleansAdminText;
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'description',
        'icon',
        'route_url',
        'has_link',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'has_link' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($card) {
            if (empty($card->slug)) {
                $card->slug = Str::slug($card->title);
            }
        });
    }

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
            'plain' => ['description'],
        ];
    }
}
