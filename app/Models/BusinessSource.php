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

    public const TYPE_WEB_SEARCH = 'web_search';

    public const TYPE_MANUAL = 'manual';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_FAILED = 'failed';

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

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
