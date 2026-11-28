<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Business extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_RESEARCHING = 'researching';

    public const STATUS_RESEARCH_COMPLETED = 'research_completed';

    public const STATUS_RESEARCH_PARTIAL = 'research_partial';

    public const STATUS_NEEDS_INFORMATION = 'needs_information';

    public const STATUS_IDENTITY_CONFIRMED = 'identity_confirmed';

    public const STATUS_FACTS_CONFIRMED = 'facts_confirmed';

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $fillable = [
        'name',
        'city',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'identity_confirmed_at' => 'datetime',
            'facts_confirmed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(BusinessSource::class);
    }

    public function facts(): HasMany
    {
        return $this->hasMany(BusinessFact::class);
    }

    public function website(): HasOne
    {
        return $this->hasOne(Website::class);
    }

    public function hasConfirmedIdentity(): bool
    {
        return $this->identity_confirmed_at !== null;
    }

    public function hasConfirmedFacts(): bool
    {
        return $this->facts_confirmed_at !== null && $this->status === self::STATUS_FACTS_CONFIRMED;
    }

    /**
     * Retrieve only owner-confirmed facts eligible for downstream website generation.
     *
     * @return Collection<int, BusinessFact>
     */
    public function confirmedFacts(): Collection
    {
        if ($this->relationLoaded('facts')) {
            return $this->facts
                ->where('status', BusinessFact::STATUS_CONFIRMED)
                ->sortBy([['field', 'asc'], ['id', 'asc']])
                ->values();
        }

        return $this->facts()
            ->with('source')
            ->where('status', BusinessFact::STATUS_CONFIRMED)
            ->orderBy('field')
            ->orderBy('id')
            ->get();
    }

    public function invalidateFactConfirmation(): void
    {
        if ($this->facts_confirmed_at === null && $this->status !== self::STATUS_FACTS_CONFIRMED) {
            return;
        }

        $this->facts_confirmed_at = null;

        if ($this->status === self::STATUS_FACTS_CONFIRMED) {
            $this->status = $this->hasConfirmedIdentity()
                ? self::STATUS_IDENTITY_CONFIRMED
                : self::STATUS_RESEARCH_PARTIAL;
        }

        $this->save();
    }
}
