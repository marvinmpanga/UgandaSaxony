<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Services\SeoService;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use RalphJSmit\Laravel\SEO\Support\HasSEO;
use RalphJSmit\Laravel\SEO\Support\SEOData;

#[Fillable([
    'title',
    'slug',
    'status',
    'is_homepage',
    'show_in_nav',
    'nav_order',
    'meta_title',
    'meta_description',
    'published_at',
    'scheduled_publish_at',
    'created_by',
    'updated_by',
    'published_by',
])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasSEO, SoftDeletes;

    public function getDynamicSEOData(): SEOData
    {
        return app(SeoService::class)->seoDataForPage($this);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ContentStatus::class,
            'is_homepage' => 'boolean',
            'show_in_nav' => 'boolean',
            'nav_order' => 'integer',
            'published_at' => 'datetime',
            'scheduled_publish_at' => 'datetime',
        ];
    }

    /**
     * Sections belonging to this page, ordered for rendering.
     */
    public function sections(): HasMany
    {
        return $this->hasMany(PageSection::class)->orderBy('sort_order');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * Scope query to only published pages.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ContentStatus::Published->value);
    }
}
