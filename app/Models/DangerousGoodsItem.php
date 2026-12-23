<?php

namespace App\Models;

use App\Services\Content\CleansAdminText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DangerousGoodsItem extends Model
{
    use CleansAdminText;
    use HasFactory;

    protected $fillable = [
        'item_name',
        'carry_on',
        'checked',
        'approval_required',
        'category',
        'icon',
        'details',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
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
            'plain' => ['details'],
        ];
    }
}
