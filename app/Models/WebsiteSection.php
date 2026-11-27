<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteSection extends Model
{
    use HasFactory;

    public const TYPE_HERO = 'hero';

    public const TYPE_ABOUT = 'about';

    public const TYPE_SERVICES = 'services';

    public const TYPE_PRODUCTS = 'products';

    public const TYPE_PRICING = 'pricing';

    public const TYPE_GALLERY = 'gallery';

    public const TYPE_BUSINESS_HOURS = 'business_hours';

    public const TYPE_LOCATION = 'location';

    public const TYPE_CONTACT = 'contact';

    public const TYPE_SOCIAL_LINKS = 'social_links';

    public const ALLOWED_TYPES = [
        self::TYPE_HERO,
        self::TYPE_ABOUT,
        self::TYPE_SERVICES,
        self::TYPE_PRODUCTS,
        self::TYPE_PRICING,
        self::TYPE_GALLERY,
        self::TYPE_BUSINESS_HOURS,
        self::TYPE_LOCATION,
        self::TYPE_CONTACT,
        self::TYPE_SOCIAL_LINKS,
    ];

    public const ALLOWED_LAYOUTS = [
        self::TYPE_HERO => ['centered', 'split'],
        self::TYPE_ABOUT => ['simple', 'centered'],
        self::TYPE_SERVICES => ['cards', 'list'],
        self::TYPE_PRODUCTS => ['cards', 'list'],
        self::TYPE_PRICING => ['list', 'cards'],
        self::TYPE_GALLERY => ['cards', 'centered'],
        self::TYPE_BUSINESS_HOURS => ['simple', 'list'],
        self::TYPE_LOCATION => ['simple', 'split'],
        self::TYPE_CONTACT => ['simple', 'split'],
        self::TYPE_SOCIAL_LINKS => ['simple', 'list'],
    ];

    public const HEADING_MAP = [
        'business_name' => 'Welcome',
        'welcome' => 'Welcome',
        'about_us' => 'About Us',
        'our_services' => 'Our Services',
        'our_products' => 'Our Products',
        'our_menu' => 'Our Menu',
        'pricing' => 'Pricing',
        'gallery' => 'Gallery',
        'opening_hours' => 'Opening Hours',
        'visit_us' => 'Visit Us',
        'contact_us' => 'Contact Us',
        'connect_with_us' => 'Connect With Us',
    ];

    protected $attributes = [
        'is_visible' => true,
    ];

    protected $fillable = [
        'type',
        'content',
        'sort_order',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
