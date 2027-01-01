<?php

namespace Tests\Feature;

use App\Models\HtmlPage;
use App\Models\HtmlTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HtmlTemplateRoutesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['roles' => ['admin']]);
    }

    public function test_template_address_without_edit_is_not_found_rather_than_an_error(): void
    {
        $template = HtmlTemplate::create(['name' => 'Main']);

        $this->actingAs($this->admin())
            ->get("/admin/html-templates/{$template->id}")
            ->assertNotFound();
    }

    public function test_banner_address_without_edit_is_not_found_rather_than_an_error(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin/banners/1')
            ->assertNotFound();
    }

    public function test_edit_page_gets_the_number_of_pages_using_the_template(): void
    {
        $template = HtmlTemplate::create(['name' => 'Main']);
        HtmlPage::create(['title' => 'About', 'slug' => 'about', 'template_id' => $template->id, 'status' => 'draft']);

        $this->actingAs($this->admin())
            ->get("/admin/html-templates/{$template->id}/edit")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('template.pages_count', 1));
    }
}
