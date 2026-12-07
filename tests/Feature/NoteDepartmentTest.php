<?php

namespace Tests\Feature;

use App\Enums\NoteDepartment;
use App\Enums\UserRole;
use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NoteDepartmentTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Note> */
    private array $notes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->notes = [
            'general' => $this->note(null),
            'school' => $this->note(NoteDepartment::School),
            'cemetery' => $this->note(NoteDepartment::Cemetery),
            'gabbai' => $this->note(NoteDepartment::Gabbai),
        ];
    }

    private function note(?NoteDepartment $department, array $attributes = []): Note
    {
        return Note::create($attributes + [
            'item_scope' => 'Member',
            'name' => ($department?->value ?? 'general').' note',
            'note_text' => 'Details',
            'visibility' => 'Admin',
            'priority' => 'Medium',
            'department' => $department,
        ]);
    }

    private function userWith(UserRole ...$roles): User
    {
        return User::factory()->create(['roles' => $roles]);
    }

    private function visibleKeys(User $user): array
    {
        $ids = Note::visibleTo($user)->pluck('id')->all();

        return array_keys(array_filter($this->notes, fn ($note) => in_array($note->id, $ids)));
    }

    public static function visibilityProvider(): array
    {
        return [
            'admin sees everything' => [[UserRole::Admin], ['general', 'school', 'cemetery', 'gabbai']],
            'synagogue admin sees general only' => [[UserRole::SynagogueAdmin], ['general']],
            'school admin sees school' => [[UserRole::SchoolAdmin], ['school']],
            'cemetery admin sees cemetery' => [[UserRole::CemeteryAdmin], ['cemetery']],
            'gabbai sees gabbai' => [[UserRole::Gabbai], ['gabbai']],
            'board officer sees no department notes' => [[UserRole::BoardOfficer], []],
            'roles combine' => [[UserRole::SynagogueAdmin, UserRole::Gabbai], ['general', 'gabbai']],
        ];
    }

    #[DataProvider('visibilityProvider')]
    public function test_visibility_by_role(array $roles, array $expected): void
    {
        $user = $this->userWith(...$roles);

        $this->assertSame($expected, $this->visibleKeys($user));

        foreach ($this->notes as $key => $note) {
            $this->assertSame(in_array($key, $expected), $note->isVisibleTo($user), $key);
        }
    }

    public function test_assigned_and_authored_notes_are_always_visible(): void
    {
        $officer = $this->userWith(UserRole::BoardOfficer);
        $assigned = $this->note(NoteDepartment::School, ['user_id' => $officer->id]);

        $this->actingAs($officer);
        $authored = $this->note(null);

        $this->assertSame($officer->id, $authored->created_by);
        $this->assertEqualsCanonicalizing([$assigned->id, $authored->id], Note::visibleTo($officer)->pluck('id')->all());
    }

    public function test_department_staff_cannot_open_other_departments_notes(): void
    {
        $schoolAdmin = $this->userWith(UserRole::SchoolAdmin);
        $this->actingAs($schoolAdmin);

        $this->get("/admin/notes/{$this->notes['school']->id}")->assertOk();
        $this->get("/admin/notes/{$this->notes['general']->id}")->assertForbidden();
        $this->get("/admin/notes/{$this->notes['gabbai']->id}/edit")->assertForbidden();
        $this->get("/admin/notes/{$this->notes['cemetery']->id}/ics")->assertForbidden();
        $this->delete("/admin/notes/{$this->notes['cemetery']->id}")->assertForbidden();
        $this->getJson("/api/admin/notes/{$this->notes['general']->id}")->assertForbidden();
        $this->putJson("/api/admin/notes/{$this->notes['gabbai']->id}", ['name' => 'Changed'])->assertForbidden();
        $this->deleteJson("/api/admin/notes/{$this->notes['gabbai']->id}")->assertForbidden();

        $this->assertDatabaseHas('notes', ['id' => $this->notes['cemetery']->id]);
        $this->assertDatabaseHas('notes', ['id' => $this->notes['gabbai']->id, 'name' => 'gabbai note']);
    }

    public function test_list_and_statistics_only_cover_visible_notes(): void
    {
        $this->actingAs($this->userWith(UserRole::Gabbai))
            ->get('/admin/notes')
            ->assertInertia(fn ($page) => $page
                ->component('notes/index')
                ->where('stats.total', 1)
                ->has('notes.data', 1)
                ->where('notes.data.0.id', $this->notes['gabbai']->id));

        $this->getJson('/api/admin/notes')->assertJsonPath('total', 1);
    }

    public function test_new_notes_default_to_the_authors_department(): void
    {
        $this->assertSame(NoteDepartment::Cemetery, NoteDepartment::defaultFor($this->userWith(UserRole::CemeteryAdmin)));
        $this->assertNull(NoteDepartment::defaultFor($this->userWith(UserRole::SynagogueAdmin)));
        $this->assertNull(NoteDepartment::defaultFor($this->userWith(UserRole::Admin, UserRole::Gabbai)));

        $this->actingAs($this->userWith(UserRole::SchoolAdmin))
            ->get('/admin/notes/create')
            ->assertInertia(fn ($page) => $page->where('defaultDepartment', 'school'));

        $this->postJson('/api/admin/notes', [
            'item_scope' => 'Member',
            'name' => 'Parent called',
            'visibility' => 'Admin',
            'priority' => 'Low',
        ])->assertCreated()->assertJsonPath('data.department', 'school');
    }

    public function test_author_can_route_a_note_to_another_department_or_the_office(): void
    {
        $gabbai = $this->userWith(UserRole::Gabbai);
        $this->actingAs($gabbai);

        $this->post('/admin/notes', [
            'item_scope' => 'Member',
            'name' => 'Plot question from a mourner',
            'visibility' => 'Admin',
            'priority' => 'Medium',
            'department' => 'cemetery',
        ])->assertRedirect('/admin/notes');

        $this->post('/admin/notes', [
            'item_scope' => 'Member',
            'name' => 'For the office',
            'visibility' => 'Admin',
            'priority' => 'Medium',
            'department' => 'general',
        ])->assertRedirect('/admin/notes');

        $this->assertDatabaseHas('notes', ['name' => 'Plot question from a mourner', 'department' => 'cemetery', 'created_by' => $gabbai->id]);
        $this->assertDatabaseHas('notes', ['name' => 'For the office', 'department' => null, 'created_by' => $gabbai->id]);

        $cemeteryAdmin = $this->userWith(UserRole::CemeteryAdmin);
        $routed = Note::where('name', 'Plot question from a mourner')->first();
        $this->assertTrue($routed->isVisibleTo($cemeteryAdmin));
        $this->assertTrue($routed->isVisibleTo($gabbai));
    }

    public function test_invalid_department_is_rejected(): void
    {
        $this->actingAs($this->userWith(UserRole::Admin))
            ->postJson('/api/admin/notes', [
                'item_scope' => 'Member',
                'name' => 'Bad',
                'visibility' => 'Admin',
                'priority' => 'Low',
                'department' => 'finance',
            ])->assertJsonValidationErrors('department');
    }
}
