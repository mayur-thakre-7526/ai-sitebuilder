<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Website extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const THEME_CLASSIC = 'classic';

    public const THEME_PROFESSIONAL = 'professional';

    public const THEME_MODERN = 'modern';

    public const ALLOWED_THEMES = [
        self::THEME_CLASSIC,
        self::THEME_PROFESSIONAL,
        self::THEME_MODERN,
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $fillable = [
        'slug',
        'theme',
        'facts_snapshot',
        'facts_hash',
    ];

    protected function casts(): array
    {
        return [
            'facts_snapshot' => 'array',
            'published_content' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(WebsiteSection::class)->orderBy('sort_order');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED
            && is_array($this->published_content)
            && count($this->published_content) > 0;
    }

    public static function generateUniqueSlug(string $businessName, ?int $ignoreWebsiteId = null): string
    {
        $base = Str::slug($businessName);
        if ($base === '') {
            $base = 'business-site';
        }

        $base = mb_substr($base, 0, 140, 'UTF-8');
        $slug = $base;
        $counter = 2;

        while (static::query()
            ->when($ignoreWebsiteId !== null, fn ($query) => $query->where('id', '!=', $ignoreWebsiteId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
