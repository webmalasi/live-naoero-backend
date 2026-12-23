<?php

namespace App\Models;

use App\Services\Content\CleansAdminText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SpecialOffer extends Model
{
    use CleansAdminText;
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'origin',
        'destination',
        'price',
        'currency',
        'badge',
        'description',
        'terms',
        'image',
        'gallery',
        'caption',
        'hashtags',
        'location',
        'posted_at',
        'button_label',
        'button_url',
        'valid_from',
        'valid_until',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'gallery' => 'array',
        'posted_at' => 'date',
        'valid_from' => 'date',
        'valid_until' => 'date',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $appends = [
        'image_url',
        'images',
        'formatted_price',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($offer) {
            if (empty($offer->slug)) {
                $offer->slug = Str::slug($offer->title);
            } else {
                $offer->slug = Str::slug($offer->slug);
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('valid_until')->orWhere('valid_until', '>=', now()->toDateString());
            });
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('id', 'desc');
    }

    public function getImageUrlAttribute(): ?string
    {
        if (empty($this->image)) {
            return null;
        }

        if (Str::startsWith($this->image, ['http://', 'https://', '//'])) {
            return $this->image;
        }

        return asset('storage/'.ltrim($this->image, '/'));
    }

    /**
     * Every picture of the post, in order (the first is the cover): the
     * gallery, else the single picture of an older offer.
     *
     * @return list<string>
     */
    public function getImagesAttribute(): array
    {
        $paths = array_values(array_filter($this->gallery ?: [$this->image], fn ($path) => is_string($path) && $path !== ''));

        return array_map(fn (string $path) => self::pictureUrl($path), $paths);
    }

    /** The address of a stored picture (a path on the public disk) or of a picture elsewhere. */
    public static function pictureUrl(string $path): string
    {
        if (Str::startsWith($path, ['http://', 'https://', '//'])) {
            return $path;
        }

        return asset('storage/'.ltrim(Str::after($path, '/storage/'), '/'));
    }

    public function getFormattedPriceAttribute(): ?string
    {
        if ($this->price === null) {
            return null;
        }

        return "{$this->currency} $".number_format($this->price, 0);
    }

    /**
     * Fields the website and the app show as plain words or marked text.
     *
     * @return array{plain?: list<string>, marks?: list<string>}
     */
    protected function adminTextFields(): array
    {
        return [
            'plain' => ['badge', 'description'],
            'marks' => ['caption', 'terms'],
        ];
    }
}
