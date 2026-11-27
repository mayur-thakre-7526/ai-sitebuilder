<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Business extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_RESEARCHING = 'researching';

    public const STATUS_RESEARCH_COMPLETED = 'research_completed';

    public const STATUS_RESEARCH_PARTIAL = 'research_partial';

    public const STATUS_NEEDS_INFORMATION = 'needs_information';

    protected $fillable = [
        'name',
        'city',
        'description',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(BusinessSource::class);
    }
}
