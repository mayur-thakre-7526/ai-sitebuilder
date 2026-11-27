<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessSource extends Model
{
    use HasFactory;

    public const TYPE_WEBSITE = 'website';

    public const TYPE_SOCIAL_MEDIA = 'social_media';

    public const TYPE_GOOGLE_BUSINESS = 'google_business';

    public const TYPE_DOCUMENT = 'document';

    public const TYPE_IMAGE = 'image';

    public const TYPE_WEB_SEARCH = 'web_search';

    public const TYPE_MANUAL = 'manual';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_FAILED = 'failed';

    public const IDENTITY_UNREVIEWED = 'unreviewed';

    public const IDENTITY_ACCEPTED = 'accepted';

    public const IDENTITY_REJECTED = 'rejected';

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'identity_status' => self::IDENTITY_UNREVIEWED,
    ];

    protected $fillable = [
        'type',
        'url',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'extracted_text',
        'error_message',
        'status',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (BusinessSource $source): void {
            if (! $source->wasChanged(['extracted_text', 'status', 'identity_status'])) {
                return;
            }

            $source->invalidateUnsupportedFacts();
        });

        static::deleting(function (BusinessSource $source): void {
            // Preserve BusinessFact rows while invalidating confirmed facts tied to the removed source.
            $source->facts()
                ->where('status', BusinessFact::STATUS_CONFIRMED)
                ->update([
                    'status' => BusinessFact::STATUS_PENDING,
                    'confirmed_at' => null,
                ]);

            $source->business?->invalidateFactConfirmation();
        });
    }

    public function invalidateUnsupportedFacts(): void
    {
        $sourceIsUsable = $this->status === self::STATUS_PROCESSED
            && $this->identity_status === self::IDENTITY_ACCEPTED
            && trim((string) $this->extracted_text) !== '';

        $normalizedSourceText = trim((string) preg_replace('/\s+/u', ' ', (string) $this->extracted_text));
        $invalidatedAny = false;

        foreach ($this->facts()->where('status', '!=', BusinessFact::STATUS_REJECTED)->get() as $fact) {
            $stillSupported = false;

            if ($sourceIsUsable) {
                $rawEvidence = trim((string) $fact->evidence);
                $rawEvidence = preg_replace('/^\[AI-extracted source text\]\s*/i', '', $rawEvidence) ?? $rawEvidence;
                $normalizedEvidence = trim((string) preg_replace('/\s+/u', ' ', $rawEvidence));

                $stillSupported = $normalizedEvidence !== ''
                    && mb_stripos($normalizedSourceText, $normalizedEvidence, 0, 'UTF-8') !== false;
            }

            if (! $stillSupported) {
                $fact->status = $this->identity_status === self::IDENTITY_ACCEPTED
                    ? BusinessFact::STATUS_PENDING
                    : BusinessFact::STATUS_REJECTED;
                $fact->confirmed_at = null;
                $fact->save();
                $invalidatedAny = true;
            }
        }

        if ($invalidatedAny || ! $sourceIsUsable) {
            $this->business?->invalidateFactConfirmation();
        }
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function facts(): HasMany
    {
        return $this->hasMany(BusinessFact::class, 'business_source_id');
    }
}
