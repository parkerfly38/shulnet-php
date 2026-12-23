<?php

namespace Tests\Feature;

use App\Models\ClassDefinition;
use App\Models\Exam;
use App\Models\ParentModel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The school add and edit forms: every field on the form is saved, and the browser goes to a page, not JSON. */
class SchoolFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public static function forms(): array
    {
        $person = ['first_name' => 'Rivka', 'last_name' => 'Stein', 'email' => 'rivka@example.com', 'address' => '1 Elm St', 'picture_url' => 'https://example.com/r.jpg'];

        return [
            'class' => ['class-definitions', ClassDefinition::class, fn () => [
                'name' => 'Aleph', 'class_number' => 'A-1', 'description' => 'First year', 'teacher_id' => Teacher::create(['last_name' => 'Katz'])->id,
                'capacity' => 12, 'start_date' => '2026-09-01', 'end_date' => '2027-06-01', 'location' => 'Room 3', 'fee' => 250.5,
            ]],
            'parent' => ['parents', ParentModel::class, fn () => $person + ['phone' => '555-0101', 'date_of_birth' => '1985-02-03']],
            'teacher' => ['teachers', Teacher::class, fn () => $person + [
                'title' => 'Dr.', 'middle_name' => 'L', 'phone' => '555-0100', 'position_title' => 'Lead', 'emploee_code' => 'T9',
                'qualifications' => 'MA', 'start_date' => '2025-08-01', 'end_date' => '2027-06-30',
            ]],
            'student' => ['students', Student::class, fn () => $person + [
                'middle_name' => 'L', 'gender' => 'female', 'hebrew_name' => 'רבקה', 'pronouns' => 'she/her', 'preferred_name' => 'Riki',
                'allergies' => 'Nuts', 'special_accomodations' => 'Front row', 'date_of_birth' => '2016-02-03', 'is_parent_email' => 1,
            ]],
            'exam' => ['exams', Exam::class, fn () => [
                'name' => 'Final', 'subject_id' => Subject::create(['name' => 'Hebrew'])->id, 'start_date' => '2026-12-06', 'end_date' => '2026-12-07',
            ]],
        ];
    }

    #[DataProvider('forms')]
    public function test_adding_saves_every_field(string $slug, string $model, callable $fields): void
    {
        $fields = $fields();

        $this->withHeader('X-Inertia', 'true')->post("/api/admin/$slug", $fields)
            ->assertSessionHasNoErrors()->assertRedirect(route("admin.school.$slug.index"));

        $this->assertDatabaseHas((new $model)->getTable(), $fields);
    }

    #[DataProvider('forms')]
    public function test_editing_saves_every_field(string $slug, string $model, callable $fields): void
    {
        $fields = $fields();
        $record = $model::create(isset($fields['name']) ? ['name' => 'Old'] : ['first_name' => 'Old']);

        // 303, so the browser follows with GET rather than repeating the PUT
        $this->withHeader('X-Inertia', 'true')->put("/api/admin/$slug/{$record->id}", $fields + self::parentList($slug))
            ->assertSessionHasNoErrors()->assertStatus(303)->assertRedirect(route("admin.school.$slug.show", $record->id));

        $this->assertDatabaseHas($record->getTable(), ['id' => $record->id] + $fields);
    }

    #[DataProvider('forms')]
    public function test_api_clients_still_get_json(string $slug, string $model, callable $fields): void
    {
        $fields = $fields();
        $id = $this->postJson("/api/admin/$slug", $fields)->assertCreated()->json('id');
        $this->putJson("/api/admin/$slug/$id", $fields + self::parentList($slug))->assertOk()->assertJsonPath('id', $id);
    }

    public function test_leaving_a_field_out_of_an_api_update_keeps_it(): void
    {
        $class = ClassDefinition::create(['name' => 'Aleph', 'location' => 'Room 3']);
        $this->putJson("/api/admin/class-definitions/{$class->id}", ['name' => 'Bet'])->assertOk();
        $this->assertSame(['Bet', 'Room 3'], [$class->fresh()->name, $class->fresh()->location]);
    }

    public function test_mistakes_are_sent_back_to_the_form(): void
    {
        $class = ClassDefinition::create(['name' => 'Aleph']);
        $this->withHeader('X-Inertia', 'true')->put("/api/admin/class-definitions/{$class->id}", [
            'name' => '', 'teacher_id' => 999, 'capacity' => -1, 'start_date' => '2027-01-02', 'end_date' => '2027-01-01',
        ])->assertRedirect()->assertSessionHasErrors(['name', 'teacher_id', 'capacity', 'end_date']);
    }

    public function test_the_class_list_includes_classes_without_a_teacher(): void
    {
        ClassDefinition::create(['name' => 'Aleph']);
        ClassDefinition::create(['name' => 'Bet', 'teacher_id' => Teacher::create(['first_name' => 'Dov', 'last_name' => 'Katz'])->id]);

        $this->getJson('/api/admin/class-definitions')->assertOk()
            ->assertJsonPath('data.0.teacher_name', null)->assertJsonPath('data.1.teacher_name', 'Dov Katz');
    }

    /** Student updates must say who the parents are. */
    private static function parentList(string $slug): array
    {
        return $slug === 'students' ? ['parent_ids' => []] : [];
    }

    public function test_a_student_update_must_list_the_parents(): void
    {
        $student = Student::create(['first_name' => 'Ari']);
        $parent = ParentModel::create(['first_name' => 'Rivka']);
        $student->parents()->attach($parent);

        foreach (["/api/admin/students/{$student->id}", "/api/school/students/{$student->id}"] as $url) {
            $this->putJson($url, ['first_name' => 'Avi'])->assertJsonValidationErrors('parent_ids');
            $this->putJson($url, ['first_name' => 'Avi', 'parent_ids' => null])->assertJsonValidationErrors('parent_ids');
        }
        $this->patchJson("/api/admin/students/{$student->id}", ['first_name' => 'Avi'])->assertJsonValidationErrors('parent_ids');
        $this->assertSame('Ari', $student->fresh()->first_name);
        $this->assertSame([$parent->id], $student->parents()->pluck('parents.id')->all());

        $url = "/api/admin/students/{$student->id}";
        $this->putJson($url, ['first_name' => 'Avi', 'parent_ids' => [$parent->id]])->assertOk()->assertJsonPath('parents.0.id', $parent->id);
        $this->putJson($url, ['parent_ids' => []])->assertOk()->assertJsonPath('parents', []);
    }
}
