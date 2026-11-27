<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessSource extends Model
{
    use HasFactory;

    public const TYPE_WEBSITE = 'website';

    public const TYPE_SOCIAL_MEDIA = 'social_media';

    public const TYPE_GOOGLE_BUSINESS = 'google_business';

    public const TYPE_DOCUMENT = 'document';

    public const TYPE_IMAGE = 'image';

    public const STATUS_PENDING = 'pending';

    protected $fillable = [
        'type',
        'url',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'status',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
