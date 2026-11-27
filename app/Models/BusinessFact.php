<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessFact extends Model
{
    use HasFactory;

    public const ORIGIN_BUSINESS_INPUT = 'business_input';

    public const ORIGIN_EXTRACTED_SOURCE = 'extracted_source';

    public const ORIGIN_USER_PROVIDED = 'user_provided';

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFLICTING = 'conflicting';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_REJECTED = 'rejected';

    public const ALLOWED_FIELDS = [
        'business_name',
        'city',
        'category',
        'address',
        'phone',
        'email',
        'website',
        'opening_hours',
        'description',
        'services',
        'products',
        'pricing',
        'social_links',
    ];

    public const SINGLE_VALUE_FIELDS = [
        'business_name',
        'city',
        'category',
        'address',
        'phone',
        'email',
        'website',
        'opening_hours',
        'description',
    ];

    public const MULTI_VALUE_FIELDS = [
        'services',
        'products',
        'pricing',
        'social_links',
    ];

    protected $fillable = [
        'business_source_id',
        'field',
        'value',
        'evidence',
        'origin',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(BusinessSource::class, 'business_source_id');
    }

    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'business_name' => 'Business Name',
            'city' => 'City',
            'category' => 'Category',
            'address' => 'Address',
            'phone' => 'Primary Phone',
            'email' => 'Primary Email',
            'website' => 'Website',
            'opening_hours' => 'Opening Hours',
            'description' => 'Description',
            'services' => 'Services',
            'products' => 'Products',
            'pricing' => 'Pricing',
            'social_links' => 'Social Links',
            default => ucfirst(str_replace('_', ' ', $field)),
        };
    }
}
