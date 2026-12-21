<?php

namespace App\Models;

use App\Services\Website\PublicSite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class HtmlPage extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'content',
        'header',
        'footer',
        'navigation',
        'meta_description',
        'meta_keywords',
        'template_id',
        'status',
        'published_at',
        'published_path',
        'sort_order',
        'show_in_nav',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'show_in_nav' => 'boolean',
    ];

    /**
     * Get the template for this page
     */
    public function template()
    {
        return $this->belongsTo(HtmlTemplate::class, 'template_id');
    }

    /**
     * Pages the public website shows: published, and not scheduled for later.
     * A published page with no date is live; the Publish button stamps the date.
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function isLive(): bool
    {
        return $this->status === 'published' && ($this->published_at === null || $this->published_at->lte(now()));
    }

    /**
     * Generate slug from title
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($page) {
            if (empty($page->slug)) {
                $page->slug = Str::slug($page->title);
            }
        });
    }

    /**
     * Compile the full HTML for this page.
     *
     * $siteNavigation is the generated menu (see PublicSite::navigationHtml). It replaces
     * {{site_navigation}} wherever an admin put it. With no placeholder, it fills the
     * navigation slot when the page and template leave that slot empty and the header
     * has no <nav> of its own, so a hand-written menu is never doubled.
     */
    public function compile(?string $siteNavigation = null): string
    {
        $header = $this->header ?? $this->template?->header ?? '';
        $footer = $this->footer ?? $this->template?->footer ?? '';
        $navigation = $this->navigation ?? $this->template?->navigation ?? '';
        $css = $this->template?->css ?? '';
        $content = $this->content ?? '';

        $token = PublicSite::NAV_PLACEHOLDER;
        $usesToken = str_contains($header.$navigation.$footer.$content, $token);
        $menu = $siteNavigation ?? '';

        if ($siteNavigation !== null && $siteNavigation !== '' && ! $usesToken
            && trim($navigation) === '' && stripos($header, '<nav') === false) {
            $navigation = $siteNavigation;
        }

        [$header, $navigation, $footer, $content] = str_replace($token, $menu, [$header, $navigation, $footer, $content]);

        $html = '<!DOCTYPE html>';
        $html .= '<html lang="en">';
        $html .= '<head>';
        $html .= '<meta charset="UTF-8">';
        $html .= '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
        $html .= '<title>' . htmlspecialchars($this->title) . '</title>';

        if ($this->meta_description) {
            $html .= '<meta name="description" content="' . htmlspecialchars($this->meta_description) . '">';
        }

        if ($this->meta_keywords) {
            $html .= '<meta name="keywords" content="' . htmlspecialchars($this->meta_keywords) . '">';
        }

        if ($menu !== '') {
            // Plain defaults for the generated menu; template CSS comes after and can restyle it.
            $html .= '<style>.site-nav ul{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:1rem}.site-nav .current a{font-weight:bold}</style>';
        }

        if ($css) {
            $html .= '<style>' . $css . '</style>';
        }

        $html .= '</head>';
        $html .= '<body>';
        $html .= $header;
        $html .= $navigation;
        $html .= '<main>' . $content . '</main>';
        $html .= $footer;
        $html .= '</body>';
        $html .= '</html>';

        return $html;
    }
}
