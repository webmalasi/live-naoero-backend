<?php

namespace App\Models;

use App\Services\Content\CleansAdminText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class LegalDocument extends Model
{
    use CleansAdminText;
    use HasFactory;

    protected $fillable = [
        'slug',
        'title',
        'heading',
        'subheading',
        'badge_text',
        'banner_image',
        'pdf_url',
        'contact_email',
        'summary',
        'sections',
        'content',
        'last_reviewed_at',
        'next_review_at',
        'is_active',
    ];

    protected $casts = [
        'sections' => 'array',
        'last_reviewed_at' => 'date:Y-m-d',
        'next_review_at' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    /** Documents whose website page shows the one formatted body; the others show their parts (sections). */
    public const BODY_ON_WEBSITE = ['privacy-policy'];

    /** True when the website draws this document from its formatted body rather than its parts. */
    public function showsBodyOnWebsite(): bool
    {
        return in_array($this->slug, self::BODY_ON_WEBSITE, true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function findBySlug(string $slug): ?self
    {
        return static::where('slug', $slug)->first();
    }

    public function getBannerImageUrlAttribute(): ?string
    {
        if (empty($this->banner_image)) {
            return null;
        }

        if (str_starts_with($this->banner_image, 'http://') || str_starts_with($this->banner_image, 'https://')) {
            return $this->banner_image;
        }

        return url($this->banner_image);
    }

    public function getDownloadPdfUrlAttribute(): ?string
    {
        if (empty($this->pdf_url)) {
            return null;
        }

        if (str_starts_with($this->pdf_url, 'http://') || str_starts_with($this->pdf_url, 'https://')) {
            return $this->pdf_url;
        }

        return url($this->pdf_url);
    }

    /**
     * Fields the website and the app show as plain words or marked text.
     *
     * @return array{plain?: list<string>, marks?: list<string>}
     */
    protected function adminTextFields(): array
    {
        return [
            'plain' => ['subheading', 'summary'],
            'marks' => ['sections.*.content'],
        ];
    }
}
