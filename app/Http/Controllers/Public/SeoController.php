<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Page;
use App\Models\Partner;
use App\Models\ResourceItem;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;
use XMLWriter;

class SeoController extends Controller
{
    private const KEY_PAGE_SLUGS = [
        'about-us',
        'partner-schools',
        'partner-organisations',
        'events',
        'join-the-partnership',
        'contact-us',
    ];

    /**
     * Generate a dynamic XML sitemap for all indexable public pages, events, partners, and resources.
     */
    public function sitemap(): Response
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        $homePage = Page::query()
            ->published()
            ->where('is_homepage', true)
            ->first(['updated_at']);

        $latestArticleUpdate = Article::query()
            ->published()
            ->latest('updated_at')
            ->first(['updated_at'])?->updated_at;

        $homeLastMod = collect([$homePage?->updated_at, $latestArticleUpdate])
            ->filter()
            ->max();

        $this->writeUrlElement($xml, url('/'), $homeLastMod, 'weekly', '1.0');

        Page::query()
            ->published()
            ->where('is_homepage', false)
            ->orderBy('nav_order')
            ->orderBy('id')
            ->get(['slug', 'updated_at'])
            ->each(function (Page $page) use ($xml): void {
                $priority = in_array($page->slug, self::KEY_PAGE_SLUGS, true) ? '0.8' : '0.7';
                $this->writeUrlElement($xml, route('pages.show', $page->slug), $page->updated_at, 'monthly', $priority);
            });

        $latestResourceUpdate = ResourceItem::query()
            ->published()
            ->latest('updated_at')
            ->first(['updated_at'])?->updated_at;

        $this->writeUrlElement($xml, route('resources.index'), $latestResourceUpdate, 'weekly', '0.8');

        Article::query()
            ->published()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get(['slug', 'updated_at', 'published_at'])
            ->each(function (Article $article) use ($xml): void {
                $this->writeUrlElement(
                    $xml,
                    route('events.show', $article->slug),
                    $article->updated_at ?? $article->published_at,
                    'monthly',
                    '0.7',
                );
            });

        Partner::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['slug', 'updated_at'])
            ->each(function (Partner $partner) use ($xml): void {
                $this->writeUrlElement($xml, route('partners.show', $partner->slug), $partner->updated_at, 'monthly', '0.7');
            });

        ResourceItem::query()
            ->published()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['slug', 'updated_at', 'published_at'])
            ->each(function (ResourceItem $resource) use ($xml): void {
                $this->writeUrlElement(
                    $xml,
                    route('resources.show', $resource->slug),
                    $resource->updated_at ?? $resource->published_at,
                    'monthly',
                    '0.7',
                );
            });

        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Serve environment-aware robots.txt instructions and sitemap discovery.
     */
    public function robots(): Response
    {
        if (! (bool) config('partnership.seo.allow_indexing', true)) {
            $content = "User-agent: *\nDisallow: /\n";
        } else {
            $lines = [
                'User-agent: *',
                'Allow: /',
                'Disallow: /admin',
                'Disallow: /admin/',
                'Disallow: /login',
                'Disallow: /logout',
                'Disallow: /livewire/',
                'Disallow: /events/feed',
                '',
                'Sitemap: '.route('sitemap'),
            ];

            $content = implode("\n", $lines)."\n";
        }

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function writeUrlElement(
        XMLWriter $xml,
        string $loc,
        ?CarbonInterface $lastmod,
        string $changefreq,
        string $priority,
    ): void {
        $xml->startElement('url');
        $xml->writeElement('loc', $loc);

        if ($lastmod !== null) {
            $xml->writeElement('lastmod', $lastmod->toAtomString());
        }

        $xml->writeElement('changefreq', $changefreq);
        $xml->writeElement('priority', $priority);
        $xml->endElement();
    }
}
