<?php

namespace Tests\Feature;

use App\Models\HtmlPage;
use App\Models\HtmlTemplate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicWebsiteTest extends TestCase
{
    use RefreshDatabase;

    private function page(array $attributes = []): HtmlPage
    {
        return HtmlPage::create(array_merge([
            'title' => 'About Us',
            'slug' => 'about',
            'content' => '<p>Our story</p>',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ], $attributes));
    }

    public function test_a_published_page_is_served_without_login(): void
    {
        $template = HtmlTemplate::create([
            'name' => 'Main',
            'header' => '<header>Beth Shalom</header>',
            'footer' => '<footer>Contact us</footer>',
            'css' => 'body{color:#123456}',
        ]);
        $this->page(['template_id' => $template->id]);

        $this->get('/about')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('<p>Our story</p>', false)
            ->assertSee('<header>Beth Shalom</header>', false)
            ->assertSee('<footer>Contact us</footer>', false)
            ->assertSee('body{color:#123456}', false);
    }

    public function test_a_published_page_with_no_date_is_served(): void
    {
        $this->page(['published_at' => null]);

        $this->get('/about')->assertOk();
    }

    public function test_drafts_archived_and_future_pages_return_404(): void
    {
        $this->page(['slug' => 'draft', 'status' => 'draft']);
        $this->page(['slug' => 'old', 'status' => 'archived']);
        $this->page(['slug' => 'soon', 'published_at' => now()->addDay()]);

        $this->get('/draft')->assertNotFound();
        $this->get('/old')->assertNotFound();
        $this->get('/soon')->assertNotFound();
        $this->get('/no-such-page')->assertNotFound();
    }

    public function test_a_scheduled_page_appears_once_its_date_arrives(): void
    {
        $this->page(['published_at' => now()->addHour()]);

        $this->get('/about')->assertNotFound();

        $this->travel(2)->hours();

        $this->get('/about')->assertOk();
    }

    public function test_seo_meta_is_rendered_in_head(): void
    {
        $this->page(['meta_description' => 'Shabbat & holidays', 'meta_keywords' => 'synagogue, shabbat']);

        $html = $this->get('/about')->assertOk()->getContent();
        $head = substr($html, 0, strpos($html, '</head>'));

        $this->assertStringContainsString('<title>About Us</title>', $head);
        $this->assertStringContainsString('<meta name="description" content="Shabbat &amp; holidays">', $head);
        $this->assertStringContainsString('<meta name="keywords" content="synagogue, shabbat">', $head);
    }

    public function test_navigation_lists_live_pages_marked_for_navigation_in_sort_order(): void
    {
        $this->page(['title' => 'Contact', 'slug' => 'contact', 'sort_order' => 3]);
        $this->page(['title' => 'About Us', 'slug' => 'about', 'sort_order' => 2]);
        $this->page(['title' => 'Welcome', 'slug' => 'welcome-home', 'sort_order' => 1]);
        $this->page(['title' => 'Hidden', 'slug' => 'hidden', 'show_in_nav' => false]);
        $this->page(['title' => 'Draft', 'slug' => 'draft', 'status' => 'draft']);
        $this->page(['title' => 'Later', 'slug' => 'later', 'published_at' => now()->addDay()]);

        $html = $this->get('/about')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<nav class="site-nav".*Welcome.*About Us.*Contact.*</nav>#s', $html);
        $this->assertStringContainsString('<li class="current"><a href="'.url('/about').'" aria-current="page">About Us</a></li>', $html);
        foreach (['Hidden', 'Draft', 'Later'] as $title) {
            $this->assertStringNotContainsString('>'.$title.'</a>', $html);
        }
    }

    public function test_navigation_placeholder_places_the_menu_and_a_hand_written_nav_is_not_doubled(): void
    {
        $placed = HtmlTemplate::create(['name' => 'Placed', 'header' => '<header><div id="menu">{{site_navigation}}</div></header>']);
        $handWritten = HtmlTemplate::create(['name' => 'Own nav', 'header' => '<header><nav><a href="/x">X</a></nav></header>']);
        $this->page(['template_id' => $placed->id]);
        $this->page(['title' => 'Contact', 'slug' => 'contact', 'template_id' => $handWritten->id]);

        $this->get('/about')->assertOk()
            ->assertSee('<div id="menu"><nav class="site-nav"', false)
            ->assertDontSee('{{site_navigation}}', false);

        $this->get('/contact')->assertOk()->assertDontSee('class="site-nav"', false);
    }

    public function test_home_page_setting_serves_the_page_at_the_root(): void
    {
        $this->page(['title' => 'Shalom', 'slug' => 'shalom', 'content' => '<p>Welcome home</p>']);

        $this->get('/')->assertOk()->assertDontSee('Welcome home');

        Setting::set('website_home_page', 'shalom');

        $this->get('/')->assertOk()->assertSee('<p>Welcome home</p>', false);
    }

    public function test_home_page_that_is_not_live_falls_back_to_the_welcome_screen(): void
    {
        $this->page(['slug' => 'shalom', 'status' => 'draft', 'content' => '<p>Welcome home</p>']);
        Setting::set('website_home_page', 'shalom');

        $this->get('/')->assertOk()->assertDontSee('Welcome home');
    }

    public function test_path_prefix_moves_pages_under_a_folder(): void
    {
        $this->page();
        Setting::set('website_path_prefix', 'site');
        Setting::set('website_home_page', 'about');

        $this->get('/site/about')->assertOk()->assertSee('<p>Our story</p>', false);
        $this->get('/site')->assertOk()->assertSee('<p>Our story</p>', false);
        $this->get('/about')->assertNotFound();
        // With a folder, "/" stays the welcome screen.
        $this->get('/')->assertOk()->assertDontSee('Our story');
    }

    public function test_application_routes_still_win_over_pages(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('site-nav');
    }

    public function test_slugs_that_clash_with_app_addresses_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post('/admin/html-pages', ['title' => 'Login help', 'slug' => 'login', 'status' => 'draft'])
            ->assertSessionHasErrors('slug');

        // A blank slug is generated from the title and checked too.
        $this->actingAs($admin)
            ->post('/admin/html-pages', ['title' => 'Admin', 'status' => 'draft'])
            ->assertSessionHasErrors('slug');

        $this->actingAs($admin)
            ->post('/admin/html-pages', ['title' => 'Our Story', 'status' => 'draft'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('html_pages', ['slug' => 'our-story']);
    }

    public function test_publish_keeps_a_scheduled_date(): void
    {
        $when = now()->addWeek()->startOfMinute();
        $page = $this->page(['status' => 'draft', 'published_at' => $when]);

        $this->actingAs(User::factory()->admin()->create())
            ->post("/admin/html-pages/{$page->id}/publish")
            ->assertSessionHasNoErrors();

        $page->refresh();
        $this->assertSame('published', $page->status);
        $this->assertTrue($page->published_at->equalTo($when));
        $this->get('/about')->assertNotFound();
    }

    public function test_website_folder_setting_is_normalized_and_cannot_be_an_app_address(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put('/admin/settings', ['settings' => ['website_path_prefix' => '/Site/']])
            ->assertSessionHasNoErrors();
        $this->assertSame('site', Setting::get('website_path_prefix'));

        $this->actingAs($admin)
            ->put('/admin/settings', ['settings' => ['website_path_prefix' => 'admin']])
            ->assertSessionHasErrors('settings.website_path_prefix');
    }
}
