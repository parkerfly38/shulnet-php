<?php

namespace App\Services\Website;

use App\Models\HtmlPage;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * The congregation's public website: published HTML Publisher pages served without login.
 *
 * Pages live at /{slug}, or /{prefix}/{slug} when Settings → Website Content sets a path prefix.
 * The prefix is read at request time (not at route registration), so it works with route:cache.
 */
class PublicSite
{
    /** Token admins can put in a header, navigation or footer to place the generated menu. */
    public const NAV_PLACEHOLDER = '{{site_navigation}}';

    /** Path prefix with no slashes; '' serves pages at the site root. */
    public function prefix(): string
    {
        return trim((string) Setting::get('website_path_prefix', ''), "/ \t\n\r\0\x0B");
    }

    /** The live page chosen as the home page, or null to keep the default welcome screen. */
    public function homePage(): ?HtmlPage
    {
        $slug = trim((string) Setting::get('website_home_page', ''));

        return $slug === '' ? null : HtmlPage::live()->where('slug', $slug)->first();
    }

    /** Find the live page for a request path (without leading slash), honoring the prefix. */
    public function resolve(string $path): ?HtmlPage
    {
        $path = trim($path, '/');
        $prefix = $this->prefix();

        if ($prefix !== '') {
            if ($path === $prefix) {
                return $this->homePage();
            }
            if (! str_starts_with($path, $prefix.'/')) {
                return null;
            }
            $path = substr($path, strlen($prefix) + 1);
        }

        // Slugs are a single path segment.
        if ($path === '' || str_contains($path, '/')) {
            return null;
        }

        return HtmlPage::live()->where('slug', $path)->first();
    }

    /** Public URL of a page. The home page links to the site root. */
    public function url(HtmlPage $page, ?string $homeSlug = null): string
    {
        $prefix = $this->prefix();
        $homeSlug ??= (string) Setting::get('website_home_page', '');

        if ($homeSlug !== '' && $page->slug === $homeSlug) {
            return url($prefix === '' ? '/' : $prefix);
        }

        return url(($prefix === '' ? '' : $prefix.'/').$page->slug);
    }

    /** Live pages marked "Show in navigation", in menu order. */
    public function navigationPages(): Collection
    {
        return HtmlPage::live()
            ->where('show_in_nav', true)
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get(['id', 'title', 'slug']);
    }

    /**
     * The site menu as HTML. $href maps a page to its link; it defaults to the public URL
     * (the ZIP export passes one that links to the exported .html files).
     */
    public function navigationHtml(?HtmlPage $current = null, ?callable $href = null): string
    {
        $homeSlug = (string) Setting::get('website_home_page', '');
        $href ??= fn (HtmlPage $page) => $this->url($page, $homeSlug);

        $items = $this->navigationPages()->map(function (HtmlPage $page) use ($current, $href) {
            $isCurrent = $current && $current->id === $page->id;

            return sprintf(
                '<li%s><a href="%s"%s>%s</a></li>',
                $isCurrent ? ' class="current"' : '',
                e($href($page)),
                $isCurrent ? ' aria-current="page"' : '',
                e($page->title),
            );
        });

        if ($items->isEmpty()) {
            return '';
        }

        return '<nav class="site-nav" aria-label="Site"><ul>'.$items->implode('').'</ul></nav>';
    }

    /** Full HTML document for a page, with the generated menu. */
    public function render(HtmlPage $page): string
    {
        return $page->load('template')->compile($this->navigationHtml($page));
    }

    /**
     * First path segments the application already uses ("admin", "login", "give"...).
     * A page with one of these slugs could never be reached at the site root.
     */
    public static function reservedSlugs(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->reject(fn ($route) => $route->isFallback)
            ->map(fn ($route) => explode('/', trim($route->uri(), '/'))[0])
            ->reject(fn ($segment) => $segment === '' || str_starts_with($segment, '{'))
            ->merge(['storage', 'build'])
            ->map(fn ($segment) => strtolower($segment))
            ->unique()
            ->values()
            ->all();
    }
}
