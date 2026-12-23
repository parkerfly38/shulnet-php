<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Deed;
use App\Models\Gravesite;
use App\Models\Interment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Plot details and capacity belong to gravesites; deeds no longer have those columns. */
class IntermentPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin]]));
    }

    /** A deed to one double gravesite, which has two places. */
    private function deed(string $number, int $occupied, bool $active = true): Deed
    {
        $deed = Deed::factory()->create(['deed_number' => $number, 'occupied' => $occupied, 'is_active' => $active]);
        $deed->gravesites()->attach(Gravesite::factory()->create([
            'gravesite_type' => 'double', 'cemetery_name' => 'Beth Israel', 'section' => 'A', 'row' => '3', 'block' => null, 'plot_number' => '12',
        ]));

        return $deed;
    }

    private function interment(Deed $deed): Interment
    {
        return Interment::factory()->create([
            'deed_id' => $deed->id, 'gravesite_id' => $deed->gravesites()->first()->id, 'member_id' => null,
            'date_of_birth' => '1940-01-01', 'date_of_death' => '2025-01-01', 'interment_date' => '2025-01-02',
        ]);
    }

    public function test_the_edit_page_offers_its_own_deed_and_active_deeds_with_room(): void
    {
        $own = $this->deed('A-own-full', 2);
        $this->deed('B-room', 1);
        $this->deed('C-full', 2);
        $this->deed('D-inactive', 0, false);

        $this->get(route('interments.edit', $this->interment($own)))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('deeds', 2)
            ->where('deeds.0.deed_number', 'A-own-full')->where('deeds.0.available_space', 0)
            ->where('deeds.1.deed_number', 'B-room')->where('deeds.1.available_space', 1));
    }

    public function test_saving_without_changing_a_full_deed_works(): void
    {
        $deed = $this->deed('A-1', 2);
        $interment = $this->interment($deed);

        // Browsers send the deed as text.
        $this->put(route('interments.update', $interment), [
            'deed_id' => (string) $deed->id, 'first_name' => 'Miriam', 'last_name' => 'Levy', 'date_of_death' => '2025-01-01', 'interment_date' => '2025-01-02',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Miriam', $interment->fresh()->first_name);
        $this->assertSame(2, (int) $deed->fresh()->occupied);
    }

    public function test_the_interment_page_shows_where_the_gravesite_is(): void
    {
        $this->get(route('interments.show', $this->interment($this->deed('A-1', 1))))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('interment.gravesite.full_location', 'Beth Israel, Section A, Row 3, Plot 12'));
    }
}
