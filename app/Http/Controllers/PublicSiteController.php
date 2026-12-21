<?php

namespace App\Http\Controllers;

use App\Models\HtmlPage;
use App\Services\Website\PublicSite;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Features;

/**
 * Serves published HTML Publisher pages as the congregation's public website (no login).
 */
class PublicSiteController extends Controller
{
    public function __construct(private readonly PublicSite $site) {}

    /** "/": the chosen home page, or the default welcome screen when none is set or it isn't live. */
    public function home()
    {
        if ($this->site->prefix() === '' && ($page = $this->site->homePage())) {
            return $this->respond($page);
        }

        return Inertia::render('welcome', [
            'canRegister' => Features::enabled(Features::registration()),
        ]);
    }

    /**
     * Fallback route: any GET that no application route matched. Live pages are served;
     * drafts, archived and future-scheduled pages 404 like any unknown address.
     */
    public function show(Request $request)
    {
        $page = $this->site->resolve($request->path());

        abort_unless($page, 404);

        return $this->respond($page);
    }

    private function respond(HtmlPage $page)
    {
        return response($this->site->render($page))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
