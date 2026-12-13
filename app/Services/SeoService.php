<?php

namespace App\Services;

use App\Enums\SectionType;
use App\Models\Article;
use App\Models\Page;
use App\Models\Partner;
use App\Models\ResourceItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RalphJSmit\Laravel\SEO\Models\SEO;
use RalphJSmit\Laravel\SEO\SchemaCollection;
use RalphJSmit\Laravel\SEO\Support\SEOData;

/**
 * Builds canonical URLs, ralphjsmit/laravel-seo SEOData payloads, meta tags,
 * Open Graph / Twitter Card payloads, and JSON-LD schemas.
 */
class SeoService
{
    /**
     * Build site-wide default SEO metadata.
     *
     * @return array{
     *     title: string,
     *     description: string,
     *     canonical: ?string,
     *     robots: string,
     *     og: array{
     *         type: string,
     *         site_name: string,
     *         locale: string,
     *         title: string,
     *         description: string,
     *         url: ?string,
     *         image: string,
     *         image_alt: string,
     *     },
     *     twitter: array{
     *         card: string,
     *         site: ?string,
     *         title: string,
     *         description: string,
     *         image: string,
     *         image_alt: string,
     *     },
     *     json_ld: list<array<string, mixed>>,
     * }
     */
    public function default(): array
    {
        $title = $this->formatTitle((string) config('partnership.seo.default_title'));
        $description = (string) config('partnership.seo.default_description');
        $canonical = url('/');

        $seoData = $this->makeSeoData(
            title: $title,
            description: $description,
            canonicalUrl: $canonical,
            image: $this->defaultImage(),
            schemas: [$this->organizationSchema(), $this->websiteSchema($description)],
        );

        return $this->toInertiaPayload($seoData, $this->siteName());
    }

    /**
     * Build ralphjsmit/laravel-seo SEOData for a CMS page.
     */
    public function seoDataForPage(Page $page): SEOData
    {
        if (! $page->relationLoaded('sections')) {
            $page->loadMissing(['sections' => fn ($query) => $query->where('is_visible', true)->orderBy('sort_order')]);
        }

        $overrides = $this->resolveOverrides($page);
        $rawTitle = $overrides['title']
            ?? (filled($page->meta_title)
                ? (string) $page->meta_title
                : ($page->is_homepage ? (string) config('partnership.seo.default_title') : (string) $page->title));

        $title = $this->formatTitle($rawTitle);
        $description = $this->summarize($overrides['description'], $page->meta_description, $this->extractPageSummary($page));
        $defaultCanonical = $page->is_homepage ? url('/') : route('pages.show', $page->slug);
        $canonical = $overrides['canonical_url'] ?? $defaultCanonical;
        $image = $overrides['image'] !== null
            ? $this->absoluteUrl($overrides['image'])
            : ($page->is_homepage ? $this->defaultImage() : $this->absoluteUrl($this->extractPageImage($page)));

        if ($page->is_homepage) {
            $schemas = [
                $this->organizationSchema(),
                $this->websiteSchema($description),
            ];
        } else {
            $pageType = match ($page->slug) {
                'about-us' => 'AboutPage',
                'contact-us' => 'ContactPage',
                'events', 'gallery', 'partner-schools', 'partner-organisations' => 'CollectionPage',
                default => 'WebPage',
            };

            $schemas = [
                [
                    '@context' => 'https://schema.org',
                    '@type' => $pageType,
                    'name' => $title,
                    'description' => $description,
                    'url' => $canonical,
                    'isPartOf' => [
                        '@type' => 'WebSite',
                        'name' => $this->siteName(),
                        'url' => url('/'),
                    ],
                ],
                $this->breadcrumbSchema([
                    ['name' => 'Home', 'url' => url('/')],
                    ['name' => $page->title, 'url' => $canonical],
                ]),
            ];
        }

        return $this->makeSeoData(
            title: $title,
            description: $description,
            canonicalUrl: $canonical,
            image: $image,
            author: $overrides['author'],
            robots: $this->robotsDirective(customRobots: $overrides['robots']),
            schemas: $schemas,
        );
    }

    /**
     * Build SEO metadata and structured data for a CMS page.
     *
     * @return array<string, mixed>
     */
    public function forPage(Page $page): array
    {
        $imageAlt = $page->is_homepage ? $this->siteName() : $page->title;

        return $this->toInertiaPayload($this->seoDataForPage($page), $imageAlt);
    }

    /**
     * Build ralphjsmit/laravel-seo SEOData for a published event/news article.
     */
    public function seoDataForArticle(Article $article): SEOData
    {
        $overrides = $this->resolveOverrides($article);
        $title = $this->formatTitle($overrides['title'] ?? "{$article->title} | Events");
        $description = $this->summarize($overrides['description'], $article->excerpt, $article->body);
        $defaultUrl = route('events.show', $article->slug);
        $canonical = $overrides['canonical_url'] ?? $defaultUrl;
        $image = $this->absoluteUrl($overrides['image'] ?? $article->cover_image_url);
        $publishedTime = $article->published_at ?? $article->event_date;
        $modifiedTime = $article->updated_at;

        $articleSchema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'NewsArticle',
            'headline' => $article->title,
            'description' => $description,
            'image' => [$image],
            'url' => $canonical,
            'datePublished' => $publishedTime?->toAtomString(),
            'dateModified' => ($modifiedTime ?? $publishedTime)?->toAtomString(),
            'articleSection' => filled($article->tag) ? $article->tag : null,
            'author' => [
                '@type' => 'Organization',
                'name' => $overrides['author'] ?? $this->siteName(),
            ],
            'publisher' => $this->publisherSchema(),
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonical,
            ],
        ], fn (mixed $value): bool => $value !== null);

        return $this->makeSeoData(
            title: $title,
            description: $description,
            canonicalUrl: $canonical,
            image: $image,
            url: $defaultUrl,
            type: 'article',
            author: $overrides['author'],
            robots: $this->robotsDirective(customRobots: $overrides['robots']),
            publishedTime: $publishedTime,
            modifiedTime: $modifiedTime,
            section: filled($article->tag) ? $article->tag : null,
            schemas: [
                $articleSchema,
                $this->breadcrumbSchema([
                    ['name' => 'Home', 'url' => url('/')],
                    ['name' => 'Events & News', 'url' => route('pages.show', 'events')],
                    ['name' => $article->title, 'url' => $canonical],
                ]),
            ],
        );
    }

    /**
     * Build SEO metadata and NewsArticle schema for a published event/news article.
     *
     * @return array<string, mixed>
     */
    public function forArticle(Article $article): array
    {
        return $this->toInertiaPayload($this->seoDataForArticle($article), $article->title);
    }

    /**
     * Build ralphjsmit/laravel-seo SEOData for a partner profile.
     */
    public function seoDataForPartner(Partner $partner, ?bool $isSchool = null): SEOData
    {
        $category = strtolower((string) $partner->category);
        $resolvedIsSchool = $isSchool ?? (str_contains($category, 'school') || str_contains($category, 'vocational'));
        $overrides = $this->resolveOverrides($partner);

        return $this->buildPartnerSeoData(
            name: $partner->name,
            slug: $partner->slug,
            customTitle: $overrides['title'],
            customDescription: $overrides['description'],
            customCanonical: $overrides['canonical_url'],
            customImage: $overrides['image'],
            customAuthor: $overrides['author'],
            customRobots: $overrides['robots'],
            descriptionSource: $partner->description,
            logoPath: $partner->logo_image_url,
            websiteUrl: $partner->website_url,
            country: $partner->country,
            location: $partner->location,
            isSchool: $resolvedIsSchool,
            parentLabel: $resolvedIsSchool ? 'Partner Schools' : 'Partner Organisations',
            parentUrl: route('pages.show', $resolvedIsSchool ? 'partner-schools' : 'partner-organisations'),
        );
    }

    /**
     * Build SEO metadata and organization schema for a partner profile.
     *
     * @return array<string, mixed>
     */
    public function forPartner(Partner $partner, bool $isSchool): array
    {
        return $this->toInertiaPayload($this->seoDataForPartner($partner, $isSchool), $partner->name);
    }

    /**
     * Build SEO metadata for a fallback partner stored inside a directory page section.
     *
     * @param  array<string, mixed>  $partner
     * @return array<string, mixed>
     */
    public function forDirectoryPartner(array $partner, Page $sourcePage): array
    {
        $category = strtolower((string) ($partner['category'] ?? ''));
        $isSchool = str_contains($category, 'school') || str_contains($category, 'vocational');
        $name = (string) ($partner['name'] ?? '');

        $seoData = $this->buildPartnerSeoData(
            name: $name,
            slug: (string) ($partner['slug'] ?? ''),
            customTitle: null,
            customDescription: null,
            customCanonical: null,
            customImage: null,
            customAuthor: null,
            customRobots: null,
            descriptionSource: isset($partner['description']) ? (string) $partner['description'] : null,
            logoPath: isset($partner['logo_url']) ? (string) $partner['logo_url'] : null,
            websiteUrl: isset($partner['website_url']) ? (string) $partner['website_url'] : null,
            country: isset($partner['country']) ? (string) $partner['country'] : null,
            location: isset($partner['location']) ? (string) $partner['location'] : null,
            isSchool: $isSchool,
            parentLabel: $sourcePage->title,
            parentUrl: route('pages.show', $sourcePage->slug),
        );

        return $this->toInertiaPayload($seoData, $name);
    }

    /**
     * Build SEO metadata for the Resource Centre index page.
     *
     * @return array<string, mixed>
     */
    public function forResourceIndex(): array
    {
        $title = $this->formatTitle('Resource Centre');
        $description = 'Guides, reports, funding opportunities, and general information for the Uganda–Saxony Partnership.';
        $canonical = route('resources.index');

        $seoData = $this->makeSeoData(
            title: $title,
            description: $description,
            canonicalUrl: $canonical,
            image: $this->defaultImage(),
            schemas: [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => $title,
                    'description' => $description,
                    'url' => $canonical,
                    'isPartOf' => [
                        '@type' => 'WebSite',
                        'name' => $this->siteName(),
                        'url' => url('/'),
                    ],
                ],
                $this->breadcrumbSchema([
                    ['name' => 'Home', 'url' => url('/')],
                    ['name' => 'Resource Centre', 'url' => $canonical],
                ]),
            ],
        );

        return $this->toInertiaPayload($seoData, 'Resource Centre — '.$this->siteName());
    }

    /**
     * Build ralphjsmit/laravel-seo SEOData for a Resource Centre item.
     */
    public function seoDataForResource(ResourceItem $resource): SEOData
    {
        $overrides = $this->resolveOverrides($resource);
        $title = $this->formatTitle($overrides['title'] ?? "{$resource->title} | Resource Centre");
        $description = $this->summarize($overrides['description'], $resource->excerpt, $resource->body);
        $defaultUrl = route('resources.show', $resource->slug);
        $canonical = $overrides['canonical_url'] ?? $defaultUrl;
        $image = $this->absoluteUrl($overrides['image'] ?? $resource->cover_image_url);
        $publishedTime = $resource->published_at ?? $resource->created_at;
        $modifiedTime = $resource->updated_at;

        $schema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $resource->title,
            'description' => $description,
            'image' => [$image],
            'url' => $canonical,
            'datePublished' => $publishedTime?->toAtomString(),
            'dateModified' => ($modifiedTime ?? $publishedTime)?->toAtomString(),
            'articleSection' => filled($resource->category) ? $resource->category : null,
            'publisher' => $this->publisherSchema(),
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonical,
            ],
            'associatedMedia' => filled($resource->attachment_url)
                ? [
                    '@type' => 'MediaObject',
                    'contentUrl' => $this->absoluteUrl($resource->attachment_url),
                ]
                : null,
        ], fn (mixed $value): bool => $value !== null);

        return $this->makeSeoData(
            title: $title,
            description: $description,
            canonicalUrl: $canonical,
            image: $image,
            url: $defaultUrl,
            type: 'article',
            author: $overrides['author'],
            robots: $this->robotsDirective(customRobots: $overrides['robots']),
            publishedTime: $publishedTime,
            modifiedTime: $modifiedTime,
            section: filled($resource->category) ? $resource->category : null,
            schemas: [
                $schema,
                $this->breadcrumbSchema([
                    ['name' => 'Home', 'url' => url('/')],
                    ['name' => 'Resource Centre', 'url' => route('resources.index')],
                    ['name' => $resource->title, 'url' => $canonical],
                ]),
            ],
        );
    }

    /**
     * Build SEO metadata and Article schema for a Resource Centre item.
     *
     * @return array<string, mixed>
     */
    public function forResource(ResourceItem $resource): array
    {
        return $this->toInertiaPayload($this->seoDataForResource($resource), $resource->title);
    }

    /**
     * Build non-indexable SEO metadata for authentication pages.
     *
     * @return array<string, mixed>
     */
    public function forAuth(string $title = 'Staff Sign In'): array
    {
        $seoData = $this->makeSeoData(
            title: $this->formatTitle($title),
            description: (string) config('partnership.seo.default_description'),
            canonicalUrl: null,
            image: $this->defaultImage(),
            robots: $this->robotsDirective(indexable: false),
        );

        return $this->toInertiaPayload($seoData, $this->siteName());
    }

    /**
     * Build non-indexable SEO metadata for HTTP error pages.
     *
     * @return array<string, mixed>
     */
    public function forError(int $status): array
    {
        $label = match ($status) {
            404 => 'Page Not Found',
            403 => 'Access Denied',
            500 => 'Server Error',
            503 => 'Temporarily Unavailable',
            default => 'Error',
        };

        $seoData = $this->makeSeoData(
            title: $this->formatTitle("{$status} — {$label}"),
            description: (string) config('partnership.seo.default_description'),
            canonicalUrl: null,
            image: $this->defaultImage(),
            robots: $this->robotsDirective(indexable: false),
        );

        return $this->toInertiaPayload($seoData, $this->siteName());
    }

    /**
     * Resolve the robots meta directive respecting both page indexability and environment configuration.
     */
    public function robotsDirective(bool $indexable = true, ?string $customRobots = null): string
    {
        if (! $indexable || ! (bool) config('partnership.seo.allow_indexing', true)) {
            return 'noindex, nofollow';
        }

        if (filled($customRobots)) {
            return trim((string) $customRobots);
        }

        return (string) config('seo.robots.default', 'index, follow');
    }

    /**
     * Format a page title without duplicating the site name.
     */
    public function formatTitle(?string $title): string
    {
        $siteName = $this->siteName();
        $trimmed = trim((string) $title);

        if ($trimmed === '') {
            return (string) config('partnership.seo.default_title');
        }

        if (preg_match('/uganda[–-]saxony partnership/iu', $trimmed) === 1 || Str::contains($trimmed, $siteName, ignoreCase: true)) {
            return $trimmed;
        }

        return "{$trimmed} | {$siteName}";
    }

    /**
     * Extract a clean, plain-text description capped at 160 characters from the first populated candidate.
     */
    public function summarize(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (blank($candidate)) {
                continue;
            }

            $plain = html_entity_decode(strip_tags($candidate), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $clean = trim((string) preg_replace('/\s+/u', ' ', $plain));

            if ($clean !== '') {
                return Str::limit($clean, 160, '…', true);
            }
        }

        return (string) config('partnership.seo.default_description');
    }

    /**
     * Normalize a relative asset or storage path to a full URL, falling back to the site default image.
     */
    public function absoluteUrl(?string $path): string
    {
        if (blank($path)) {
            return $this->defaultImage();
        }

        $trimmed = trim((string) $path);

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        return url($trimmed);
    }

    /**
     * Normalize an external website URL for schema.org sameAs properties.
     */
    public function normalizeExternalUrl(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $trimmed = trim((string) $url);

        if (preg_match('#^(javascript|data|vbscript):#i', $trimmed) === 1) {
            return null;
        }

        if (preg_match('#^https?://#i', $trimmed) !== 1) {
            $trimmed = 'https://'.$trimmed;
        }

        return filter_var($trimmed, FILTER_VALIDATE_URL) !== false ? $trimmed : null;
    }

    /**
     * @param  list<array<string, mixed>>  $schemas
     */
    private function makeSeoData(
        string $title,
        string $description,
        ?string $canonicalUrl,
        string $image,
        ?string $url = null,
        string $type = 'website',
        ?string $author = null,
        ?string $robots = null,
        ?CarbonInterface $publishedTime = null,
        ?CarbonInterface $modifiedTime = null,
        ?string $section = null,
        array $schemas = [],
    ): SEOData {
        $schemaCollection = SchemaCollection::initialize();

        foreach ($schemas as $schema) {
            $schemaCollection->push($schema);
        }

        $twitterHandle = config('partnership.seo.twitter_handle');

        return new SEOData(
            title: $title,
            description: $description,
            author: $author ?? $this->siteName(),
            image: $image,
            url: $url ?? $canonicalUrl,
            enableTitleSuffix: false,
            published_time: $publishedTime,
            modified_time: $modifiedTime,
            section: $section,
            twitter_username: filled($twitterHandle) ? (string) $twitterHandle : null,
            schema: $schemaCollection,
            type: $type,
            site_name: $this->siteName(),
            favicon: (string) config('seo.favicon', '/favicon.ico'),
            locale: (string) config('partnership.seo.locale', 'en_US'),
            robots: $robots ?? $this->robotsDirective(),
            canonical_url: $canonicalUrl,
        );
    }

    /**
     * Convert ralphjsmit/laravel-seo SEOData into the Inertia head payload used by Blade and React.
     *
     * @return array<string, mixed>
     */
    private function toInertiaPayload(SEOData $seoData, string $imageAlt): array
    {
        $title = (string) ($seoData->title ?? config('partnership.seo.default_title'));
        $description = (string) ($seoData->description ?? config('partnership.seo.default_description'));
        $image = $this->absoluteUrl($seoData->image);
        $canonical = $seoData->canonical_url;
        $ogType = (string) ($seoData->type ?? 'website');

        $og = [
            'type' => $ogType,
            'site_name' => (string) ($seoData->site_name ?? $this->siteName()),
            'locale' => (string) ($seoData->locale ?? config('partnership.seo.locale', 'en_US')),
            'title' => (string) ($seoData->openGraphTitle ?? $title),
            'description' => $description,
            'url' => $canonical,
            'image' => $image,
            'image_alt' => $imageAlt,
        ];

        if ($ogType === 'article') {
            $og['published_time'] = $seoData->published_time?->toAtomString();
            $og['modified_time'] = $seoData->modified_time?->toAtomString();
            $og['section'] = $seoData->section;
        }

        /** @var list<array<string, mixed>> $jsonLd */
        $jsonLd = $seoData->schema ? $seoData->schema->values()->all() : [];

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => (string) ($seoData->robots ?? $this->robotsDirective()),
            'og' => $og,
            'twitter' => [
                'card' => 'summary_large_image',
                'site' => $seoData->twitter_username,
                'title' => $title,
                'description' => $description,
                'image' => $image,
                'image_alt' => $imageAlt,
            ],
            'json_ld' => $jsonLd,
        ];
    }

    /**
     * @return array{
     *     title: ?string,
     *     description: ?string,
     *     image: ?string,
     *     author: ?string,
     *     robots: ?string,
     *     canonical_url: ?string,
     * }
     */
    private function resolveOverrides(?Model $model): array
    {
        if ($model === null || ! method_exists($model, 'seo')) {
            return [
                'title' => null,
                'description' => null,
                'image' => null,
                'author' => null,
                'robots' => null,
                'canonical_url' => null,
            ];
        }

        $seo = $model->seo;

        if (! $seo instanceof SEO || ! $seo->exists) {
            return [
                'title' => null,
                'description' => null,
                'image' => null,
                'author' => null,
                'robots' => null,
                'canonical_url' => null,
            ];
        }

        return [
            'title' => filled($seo->title) ? (string) $seo->title : null,
            'description' => filled($seo->description) ? (string) $seo->description : null,
            'image' => filled($seo->image) ? (string) $seo->image : null,
            'author' => filled($seo->author) ? (string) $seo->author : null,
            'robots' => filled($seo->robots) ? (string) $seo->robots : null,
            'canonical_url' => filled($seo->canonical_url) ? (string) $seo->canonical_url : null,
        ];
    }

    private function buildPartnerSeoData(
        string $name,
        string $slug,
        ?string $customTitle,
        ?string $customDescription,
        ?string $customCanonical,
        ?string $customImage,
        ?string $customAuthor,
        ?string $customRobots,
        ?string $descriptionSource,
        ?string $logoPath,
        ?string $websiteUrl,
        ?string $country,
        ?string $location,
        bool $isSchool,
        string $parentLabel,
        string $parentUrl,
    ): SEOData {
        $title = $this->formatTitle($customTitle ?? "{$name} | Partners");
        $description = $this->summarize($customDescription, $descriptionSource);
        $defaultUrl = route('partners.show', $slug);
        $canonical = $customCanonical ?? $defaultUrl;
        $image = $this->absoluteUrl($customImage ?? $logoPath);
        $normalizedWebsite = $this->normalizeExternalUrl($websiteUrl);

        $address = array_filter([
            '@type' => 'PostalAddress',
            'addressLocality' => filled($location) ? $location : null,
            'addressCountry' => filled($country) ? $country : null,
        ], fn (mixed $value): bool => $value !== null);

        $partnerSchema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => $isSchool ? 'EducationalOrganization' : 'Organization',
            'name' => $name,
            'description' => $description,
            'url' => $canonical,
            'logo' => filled($logoPath) ? $this->absoluteUrl($logoPath) : null,
            'sameAs' => $normalizedWebsite !== null ? [$normalizedWebsite] : null,
            'address' => count($address) > 1 ? $address : null,
        ], fn (mixed $value): bool => $value !== null);

        return $this->makeSeoData(
            title: $title,
            description: $description,
            canonicalUrl: $canonical,
            image: $image,
            url: $defaultUrl,
            author: $customAuthor,
            robots: $this->robotsDirective(customRobots: $customRobots),
            schemas: [
                $partnerSchema,
                $this->breadcrumbSchema([
                    ['name' => 'Home', 'url' => url('/')],
                    ['name' => $parentLabel, 'url' => $parentUrl],
                    ['name' => $name, 'url' => $canonical],
                ]),
            ],
        );
    }

    private function siteName(): string
    {
        return (string) config('partnership.seo.site_name', 'Uganda–Saxony Partnership');
    }

    private function defaultImage(): string
    {
        $path = (string) config('partnership.seo.default_image', '/images/legacy/hero-1.jpg');

        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
            ? $path
            : url($path);
    }

    /**
     * @return array<string, mixed>
     */
    private function organizationSchema(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $this->siteName(),
            'url' => url('/'),
            'logo' => $this->absoluteUrl((string) config('partnership.seo.logo')),
            'description' => (string) config('partnership.seo.default_description'),
            'email' => (string) config('partnership.contact_recipient'),
            'sameAs' => array_values(array_filter((array) config('partnership.seo.social_profiles', []))),
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => 'Kampala',
                'addressCountry' => 'UG',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function websiteSchema(string $description): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $this->siteName(),
            'url' => url('/'),
            'description' => $description,
            'publisher' => $this->publisherSchema(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function publisherSchema(): array
    {
        return [
            '@type' => 'Organization',
            'name' => $this->siteName(),
            'logo' => [
                '@type' => 'ImageObject',
                'url' => $this->absoluteUrl((string) config('partnership.seo.logo')),
            ],
        ];
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    private function breadcrumbSchema(array $items): array
    {
        $listItems = [];

        foreach (array_values($items) as $index => $item) {
            $listItems[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $listItems,
        ];
    }

    private function extractPageSummary(Page $page): ?string
    {
        foreach ($page->sections as $section) {
            $content = $section->content ?? [];

            if (! is_array($content)) {
                continue;
            }

            foreach (['subheading', 'body', 'description'] as $key) {
                if (isset($content[$key]) && is_string($content[$key]) && trim($content[$key]) !== '') {
                    return $content[$key];
                }
            }

            if ($section->type === SectionType::Tabs && isset($content['tabs'][0]) && is_array($content['tabs'][0])) {
                $firstTab = $content['tabs'][0];

                if (isset($firstTab['intro']) && is_string($firstTab['intro']) && trim($firstTab['intro']) !== '') {
                    return $firstTab['intro'];
                }

                if (isset($firstTab['groups'][0]['body']) && is_string($firstTab['groups'][0]['body']) && trim($firstTab['groups'][0]['body']) !== '') {
                    return $firstTab['groups'][0]['body'];
                }
            }
        }

        return null;
    }

    private function extractPageImage(Page $page): ?string
    {
        foreach ($page->sections as $section) {
            $content = $section->content ?? [];

            if (! is_array($content)) {
                continue;
            }

            if (isset($content['image_url']) && is_string($content['image_url']) && trim($content['image_url']) !== '') {
                return $content['image_url'];
            }

            foreach (['slides', 'items', 'cards'] as $collectionKey) {
                if (! isset($content[$collectionKey]) || ! is_array($content[$collectionKey])) {
                    continue;
                }

                foreach ($content[$collectionKey] as $entry) {
                    if (is_array($entry) && isset($entry['image_url']) && is_string($entry['image_url']) && trim($entry['image_url']) !== '') {
                        return $entry['image_url'];
                    }
                }
            }
        }

        return null;
    }
}
