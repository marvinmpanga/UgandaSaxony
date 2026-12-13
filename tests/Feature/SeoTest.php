<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Filament\Resources\ArticleResource\Pages\CreateArticle;
use App\Filament\Resources\ArticleResource\Pages\EditArticle;
use App\Filament\Resources\PartnerResource\Pages\CreatePartner;
use App\Filament\Resources\ResourceResource\Pages\CreateResource;
use App\Models\Article;
use App\Models\Page;
use App\Models\Partner;
use App\Models\ResourceItem;
use App\Models\User;
use Database\Seeders\PageSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use RalphJSmit\Laravel\SEO\Support\SEOData;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed([RoleAndPermissionSeeder::class, PageSeeder::class]);
    }

    public function test_homepage_renders_server_side_seo_metadata_and_organization_json_ld(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeaderMissing('X-Robots-Tag')
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/PageView')
                ->where('seo.title', 'Uganda–Saxony Partnership | Building partnerships for sustainable development')
                ->where('seo.robots', 'index, follow')
                ->where('seo.canonical', url('/'))
            );

        $html = $response->getContent();
        $this->assertIsString($html);

        $this->assertStringContainsString(
            '<title data-inertia="">Uganda–Saxony Partnership | Building partnerships for sustainable development</title>',
            $html,
        );
        $this->assertSame(1, substr_count($html, '<title'));
        $this->assertStringNotContainsString('Uganda–Saxony Partnership | Building partnerships for sustainable development |', $html);
        $this->assertStringNotContainsString('Uganda–Saxony Partnership - Uganda–Saxony Partnership', $html);
        $this->assertStringContainsString('<meta data-inertia="robots" name="robots" content="index, follow" />', $html);
        $this->assertStringContainsString('<link data-inertia="canonical" rel="canonical" href="'.url('/').'" />', $html);
        $this->assertStringContainsString('<meta data-inertia="og:type" property="og:type" content="website" />', $html);
        $this->assertStringContainsString('<meta data-inertia="og:image" property="og:image" content="'.url('/images/legacy/hero-1.jpg').'" />', $html);
        $this->assertStringContainsString('<meta data-inertia="twitter:card" name="twitter:card" content="summary_large_image" />', $html);
        $this->assertStringContainsString('<link rel="icon" href="/favicon.ico" sizes="any" />', $html);
        $this->assertStringContainsString('<link rel="manifest" href="/site.webmanifest" />', $html);

        $schemas = $this->extractJsonLd($html);
        $types = array_column($schemas, '@type');

        $this->assertContains('Organization', $types);
        $this->assertContains('WebSite', $types);

        $organization = collect($schemas)->firstWhere('@type', 'Organization');
        $this->assertSame('Uganda–Saxony Partnership', $organization['name'] ?? null);
        $this->assertSame(url('/'), $organization['url'] ?? null);
        $this->assertSame(url('/images/legacy/logo.png'), $organization['logo'] ?? null);
    }

    public function test_home_slug_redirects_permanently_to_root(): void
    {
        $response = $this->get('/home');

        $response->assertStatus(301)
            ->assertRedirect('/');
    }

    public function test_inner_pages_render_canonical_urls_and_contextual_json_ld(): void
    {
        $expectedTypes = [
            'about-us' => 'AboutPage',
            'contact-us' => 'ContactPage',
            'events' => 'CollectionPage',
            'partner-schools' => 'CollectionPage',
        ];

        foreach ($expectedTypes as $slug => $expectedType) {
            $response = $this->get("/{$slug}");
            $response->assertOk();

            $html = $response->getContent();
            $this->assertIsString($html);

            $canonical = route('pages.show', $slug);
            $this->assertStringContainsString(
                '<link data-inertia="canonical" rel="canonical" href="'.$canonical.'" />',
                $html,
            );

            $schemas = $this->extractJsonLd($html);
            $types = array_column($schemas, '@type');

            $this->assertContains($expectedType, $types);
            $this->assertContains('BreadcrumbList', $types);
        }
    }

    public function test_event_detail_renders_news_article_metadata_and_filament_seo_overrides(): void
    {
        $admin = User::where('email', 'admin@ugandasaxony.org')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'title' => 'Kampala Vocational Summit',
                'slug' => 'kampala-vocational-summit',
                'tag' => 'Delegation Visit',
                'location' => 'Kampala, Uganda',
                'excerpt' => 'Vocational leaders from Uganda and Saxony meet for joint training planning.',
                'body' => '<p>Full report from the summit.</p>',
                'status' => 'published',
                'published_at' => Carbon::parse('2026-06-15 10:00:00'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::where('slug', 'kampala-vocational-summit')->firstOrFail();
        $this->assertSame(1, $article->seo()->count());

        $response = $this->get('/events/kampala-vocational-summit');
        $response->assertOk();

        $html = $response->getContent();
        $this->assertIsString($html);

        $this->assertStringContainsString(
            '<title data-inertia="">Kampala Vocational Summit | Events | Uganda–Saxony Partnership</title>',
            $html,
        );
        $this->assertStringContainsString('<meta data-inertia="og:type" property="og:type" content="article" />', $html);
        $this->assertStringContainsString('<meta data-inertia="article:published_time"', $html);
        $this->assertStringContainsString('<meta data-inertia="article:section" property="article:section" content="Delegation Visit" />', $html);

        $schemas = $this->extractJsonLd($html);
        $types = array_column($schemas, '@type');

        $this->assertContains('NewsArticle', $types);
        $this->assertContains('BreadcrumbList', $types);

        Livewire::test(EditArticle::class, ['record' => $article->id])
            ->fillForm([
                'seo.title' => 'Custom Summit SEO Title',
                'seo.description' => 'Custom SEO summary for the Kampala Vocational Summit.',
                'seo.canonical_url' => 'https://example.org/custom-summit',
                'seo.robots' => 'noindex, follow',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $article->seo()->count());

        $updatedHtml = $this->get('/events/kampala-vocational-summit')->getContent();
        $this->assertIsString($updatedHtml);

        $this->assertStringContainsString(
            '<title data-inertia="">Custom Summit SEO Title | Uganda–Saxony Partnership</title>',
            $updatedHtml,
        );
        $this->assertStringContainsString(
            '<meta data-inertia="description" name="description" content="Custom SEO summary for the Kampala Vocational Summit." />',
            $updatedHtml,
        );
        $this->assertStringContainsString(
            '<link data-inertia="canonical" rel="canonical" href="https://example.org/custom-summit" />',
            $updatedHtml,
        );
        $this->assertStringContainsString(
            '<meta data-inertia="robots" name="robots" content="noindex, follow" />',
            $updatedHtml,
        );
    }

    public function test_partner_detail_renders_schema_by_category_strips_html_and_supports_custom_seo(): void
    {
        $school = Partner::create([
            'name' => 'Gulu Model Primary School',
            'slug' => 'gulu-model-primary-school',
            'category' => 'Primary Schools',
            'country' => 'Uganda',
            'location' => 'Gulu City',
            'website_url' => 'www.gulumodel.example',
            'description' => '<p>Inclusive <strong>education</strong> &amp; sustainability partnerships.</p>',
            'in_partnership' => true,
            'is_active' => true,
        ]);

        $schoolHtml = $this->get("/partners/{$school->slug}")->assertOk()->getContent();
        $this->assertIsString($schoolHtml);

        $this->assertStringContainsString(
            '<meta data-inertia="description" name="description" content="Inclusive education &amp; sustainability partnerships." />',
            $schoolHtml,
        );

        $schoolSchemas = $this->extractJsonLd($schoolHtml);
        $schoolSchema = collect($schoolSchemas)->firstWhere('@type', 'EducationalOrganization');

        $this->assertNotNull($schoolSchema);
        $this->assertSame(['https://www.gulumodel.example'], $schoolSchema['sameAs'] ?? null);

        $admin = User::where('email', 'admin@ugandasaxony.org')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test(CreatePartner::class)
            ->fillForm([
                'name' => 'Kampala Civic Network',
                'slug' => 'kampala-civic-network',
                'category' => 'Non Government Organisations',
                'country' => 'Uganda',
                'location' => 'Kampala',
                'description' => '<p>Civil society partner.</p>',
                'seo.title' => 'Kampala Civic Network Profile',
                'seo.description' => 'Partner NGO profile in Uganda.',
                'in_partnership' => true,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $ngo = Partner::where('slug', 'kampala-civic-network')->firstOrFail();
        $this->assertSame(1, $ngo->seo()->count());

        $ngoHtml = $this->get('/partners/kampala-civic-network')->assertOk()->getContent();
        $this->assertIsString($ngoHtml);

        $this->assertStringContainsString(
            '<title data-inertia="">Kampala Civic Network Profile | Uganda–Saxony Partnership</title>',
            $ngoHtml,
        );
        $this->assertStringContainsString(
            '<meta data-inertia="description" name="description" content="Partner NGO profile in Uganda." />',
            $ngoHtml,
        );

        $ngoSchemas = $this->extractJsonLd($ngoHtml);
        $this->assertContains('Organization', array_column($ngoSchemas, '@type'));
        $this->assertContains('BreadcrumbList', array_column($ngoSchemas, '@type'));
    }

    public function test_resource_centre_index_and_detail_render_seo_metadata_and_associated_media(): void
    {
        $indexHtml = $this->get('/resource-centre')->assertOk()->getContent();
        $this->assertIsString($indexHtml);

        $this->assertStringContainsString('<title data-inertia="">Resource Centre | Uganda–Saxony Partnership</title>', $indexHtml);
        $indexSchemas = $this->extractJsonLd($indexHtml);
        $this->assertContains('CollectionPage', array_column($indexSchemas, '@type'));

        $admin = User::where('email', 'admin@ugandasaxony.org')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test(CreateResource::class)
            ->fillForm([
                'title' => 'Partnership Handbook 2026',
                'slug' => 'partnership-handbook-2026',
                'category' => 'Guides & Reports',
                'excerpt' => 'Practical guide for Ugandan and Saxon partners.',
                'body' => '<p>Detailed handbook guidelines.</p>',
                'seo.title' => '2026 Handbook SEO',
                'seo.description' => 'Download the 2026 Uganda–Saxony partnership handbook.',
                'status' => 'published',
                'sort_order' => 1,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $resource = ResourceItem::where('slug', 'partnership-handbook-2026')->firstOrFail();
        $this->assertSame(1, $resource->seo()->count());
        $resource->update(['attachment_path' => 'resources/documents/handbook.pdf']);

        $detailHtml = $this->get('/resource-centre/partnership-handbook-2026')->assertOk()->getContent();
        $this->assertIsString($detailHtml);

        $this->assertStringContainsString('<title data-inertia="">2026 Handbook SEO | Uganda–Saxony Partnership</title>', $detailHtml);
        $this->assertStringContainsString(
            '<meta data-inertia="description" name="description" content="Download the 2026 Uganda–Saxony partnership handbook." />',
            $detailHtml,
        );

        $schemas = $this->extractJsonLd($detailHtml);
        $articleSchema = collect($schemas)->firstWhere('@type', 'Article');

        $this->assertNotNull($articleSchema);
        $this->assertSame(
            url('/storage/resources/documents/handbook.pdf'),
            $articleSchema['associatedMedia']['contentUrl'] ?? null,
        );
    }

    public function test_private_routes_feeds_and_error_pages_enforce_noindex(): void
    {
        $loginResponse = $this->get('/login');
        $loginResponse->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $loginHtml = $loginResponse->getContent();
        $this->assertIsString($loginHtml);
        $this->assertStringContainsString('<meta data-inertia="robots" name="robots" content="noindex, nofollow" />', $loginHtml);
        $this->assertStringNotContainsString('rel="canonical"', $loginHtml);

        $admin = User::where('email', 'admin@ugandasaxony.org')->firstOrFail();
        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/events/feed')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $notFoundResponse = $this->get('/definitely-missing-seo-page');
        $notFoundResponse->assertNotFound()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $notFoundHtml = $notFoundResponse->getContent();
        $this->assertIsString($notFoundHtml);
        $this->assertStringContainsString('<meta data-inertia="robots" name="robots" content="noindex, nofollow" />', $notFoundHtml);
        $this->assertStringNotContainsString('rel="canonical"', $notFoundHtml);
    }

    public function test_sitemap_xml_includes_only_indexable_public_urls(): void
    {
        Page::factory()->create([
            'title' => 'Internal Draft Page',
            'slug' => 'internal-draft-page',
            'status' => ContentStatus::Draft,
        ]);

        Article::create([
            'title' => 'Published Event Story',
            'slug' => 'published-event-story',
            'status' => 'published',
            'published_at' => now(),
        ]);

        Article::create([
            'title' => 'Draft Event Story',
            'slug' => 'draft-event-story',
            'status' => 'draft',
        ]);

        $trashedArticle = Article::create([
            'title' => 'Trashed Event Story',
            'slug' => 'trashed-event-story',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $trashedArticle->delete();

        Partner::create([
            'name' => 'Active Partner School',
            'slug' => 'active-partner-school',
            'category' => 'Primary Schools',
            'is_active' => true,
        ]);

        Partner::create([
            'name' => 'Inactive Partner School',
            'slug' => 'inactive-partner-school',
            'category' => 'Primary Schools',
            'is_active' => false,
        ]);

        ResourceItem::create([
            'title' => 'Published Resource Guide',
            'slug' => 'published-resource-guide',
            'status' => 'published',
            'published_at' => now(),
        ]);

        ResourceItem::create([
            'title' => 'Draft Resource Guide',
            'slug' => 'draft-resource-guide',
            'status' => 'draft',
        ]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);

        $locs = [];

        foreach ($xml->url as $urlNode) {
            $locs[] = (string) $urlNode->loc;
        }

        $this->assertContains(url('/'), $locs);
        $this->assertContains(route('pages.show', 'about-us'), $locs);
        $this->assertContains(route('resources.index'), $locs);
        $this->assertContains(route('events.show', 'published-event-story'), $locs);
        $this->assertContains(route('partners.show', 'active-partner-school'), $locs);
        $this->assertContains(route('resources.show', 'published-resource-guide'), $locs);

        $this->assertNotContains(route('pages.show', 'home'), $locs);
        $this->assertNotContains(route('pages.show', 'internal-draft-page'), $locs);
        $this->assertNotContains(route('events.show', 'draft-event-story'), $locs);
        $this->assertNotContains(route('events.show', 'trashed-event-story'), $locs);
        $this->assertNotContains(route('partners.show', 'inactive-partner-school'), $locs);
        $this->assertNotContains(route('resources.show', 'draft-resource-guide'), $locs);
        $this->assertNotContains(route('login'), $locs);
        $this->assertNotContains(url('/admin'), $locs);
    }

    public function test_robots_txt_respects_indexing_configuration(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));

        $body = (string) $response->getContent();
        $this->assertStringContainsString('User-agent: *', $body);
        $this->assertStringContainsString('Disallow: /admin', $body);
        $this->assertStringContainsString('Disallow: /login', $body);
        $this->assertStringContainsString('Disallow: /events/feed', $body);
        $this->assertStringContainsString('Sitemap: '.route('sitemap'), $body);

        config()->set('partnership.seo.allow_indexing', false);

        $disabledRobots = $this->get('/robots.txt')->assertOk();
        $this->assertSame("User-agent: *\nDisallow: /\n", $disabledRobots->getContent());

        $disabledHome = $this->get('/')->assertOk();
        $disabledHome->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString(
            '<meta data-inertia="robots" name="robots" content="noindex, nofollow" />',
            (string) $disabledHome->getContent(),
        );
    }

    public function test_verification_meta_tags_render_only_when_configured(): void
    {
        $defaultHtml = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('google-site-verification', $defaultHtml);
        $this->assertStringNotContainsString('msvalidate.01', $defaultHtml);

        config()->set('partnership.seo.google_site_verification', 'google-verify-123');
        config()->set('partnership.seo.bing_site_verification', 'bing-verify-456');

        $verifiedHtml = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<meta name="google-site-verification" content="google-verify-123" />', $verifiedHtml);
        $this->assertStringContainsString('<meta name="msvalidate.01" content="bing-verify-456" />', $verifiedHtml);
    }

    public function test_json_ld_escapes_script_closing_tags_safely(): void
    {
        $article = Article::create([
            'title' => 'Breakout </script><script>alert(1)</script> Event',
            'slug' => 'breakout-script-event',
            'excerpt' => '<script>evil()</script>Safe summary text.',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $html = (string) $this->get("/events/{$article->slug}")->assertOk()->getContent();

        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $html);

        $schemas = $this->extractJsonLd($html);
        $newsArticle = collect($schemas)->firstWhere('@type', 'NewsArticle');

        $this->assertNotNull($newsArticle);
        $this->assertSame('Breakout </script><script>alert(1)</script> Event', $newsArticle['headline'] ?? null);
    }

    public function test_favicon_and_web_manifest_exist_and_are_valid(): void
    {
        $faviconPath = public_path('favicon.ico');
        $manifestPath = public_path('site.webmanifest');

        $this->assertFileExists($faviconPath);
        $this->assertGreaterThan(0, filesize($faviconPath));

        $this->assertFileExists($manifestPath);
        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        $this->assertIsArray($manifest);
        $this->assertSame('Uganda–Saxony Partnership', $manifest['name'] ?? null);
        $this->assertSame('#20534f', $manifest['theme_color'] ?? null);
    }

    public function test_google_site_verification_html_file_exists_in_public_directory(): void
    {
        $verificationFile = public_path('google4976d811065acb15.html');

        $this->assertFileExists($verificationFile);
        $this->assertSame(
            'google-site-verification: google4976d811065acb15.html',
            file_get_contents($verificationFile),
        );
    }

    public function test_ralphjsmit_laravel_seo_package_renders_tags_and_schema_directly_for_models(): void
    {
        $page = Page::where('slug', 'about-us')->firstOrFail();

        $article = Article::create([
            'title' => 'Package Integration Event',
            'slug' => 'package-integration-event',
            'excerpt' => 'Direct SEO tag rendering via ralphjsmit/laravel-seo.',
            'status' => 'published',
            'published_at' => Carbon::parse('2026-07-01 09:00:00'),
        ]);

        $partner = Partner::create([
            'name' => 'Package Test School',
            'slug' => 'package-test-school',
            'category' => 'Primary Schools',
            'description' => 'Test school description.',
            'is_active' => true,
        ]);

        $resource = ResourceItem::create([
            'title' => 'Package Test Resource',
            'slug' => 'package-test-resource',
            'excerpt' => 'Test resource excerpt.',
            'status' => 'published',
            'published_at' => Carbon::parse('2026-07-02 09:00:00'),
        ]);

        $this->assertInstanceOf(SEOData::class, $page->getDynamicSEOData());
        $this->assertInstanceOf(SEOData::class, $article->getDynamicSEOData());
        $this->assertInstanceOf(SEOData::class, $partner->getDynamicSEOData());
        $this->assertInstanceOf(SEOData::class, $resource->getDynamicSEOData());

        $rendered = (string) seo()->for($article);

        $this->assertStringContainsString('<title>Package Integration Event | Events | Uganda–Saxony Partnership</title>', $rendered);
        $this->assertStringContainsString('<meta name="description" content="Direct SEO tag rendering via ralphjsmit/laravel-seo.">', $rendered);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('events.show', $article->slug).'">', $rendered);
        $this->assertStringContainsString('application/ld+json', $rendered);
        $this->assertStringContainsString('NewsArticle', $rendered);
    }

    /**
     * Extract and decode all application/ld+json blocks from rendered HTML.
     *
     * @return list<array<string, mixed>>
     */
    private function extractJsonLd(string $html): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('//script[@type="application/ld+json"]');
        $schemas = [];

        if ($nodes === false) {
            return $schemas;
        }

        foreach ($nodes as $node) {
            $decoded = json_decode($node->textContent, true);

            if (is_array($decoded)) {
                $schemas[] = $decoded;
            }
        }

        return $schemas;
    }
}
