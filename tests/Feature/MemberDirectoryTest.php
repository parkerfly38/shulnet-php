<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Member;
use App\Models\MemberRelationship;
use App\Models\User;
use App\Services\MemberDirectory\DirectoryPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The member directory: who is in it, who can open it, and that hidden details never leave the server (issue #97). */
class MemberDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const HIDDEN = ['listed' => true, 'household' => false, 'phone1' => false, 'phone2' => false, 'email' => false, 'address' => false];

    private const SHOWN = ['listed' => true, 'household' => true, 'phone1' => true, 'phone2' => true, 'email' => true, 'address' => true];

    private Member $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        DirectoryPolicy::save(true, self::HIDDEN);
        $this->viewer = $this->person('Vera', 'Viewer', ['user_id' => User::factory()->create()->id]);
    }

    public function test_a_shown_entry_has_its_details_on_the_page_the_api_and_the_printed_copy(): void
    {
        $dana = $this->person('Dana', 'Levi', [], self::SHOWN);

        $entry = [
            'id' => $dana->id,
            'first_name' => 'Dana',
            'last_name' => 'Levi',
            'household' => [],
            'phone1' => '555-0001',
            'phone2' => '555-0002',
            'email' => 'dana@example.com',
            'address' => ['1 Dana Street', 'Apt 9', 'Springfield, NY 10001'],
        ];
        $this->actingAs($this->viewer->user)->get('/member/directory?search=dana')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('member/directory')->where('entries.data', [$entry])->where('canChoose', true));
        $this->api('dana')->assertOk()->assertJsonPath('data', [$entry]);
        $this->printed()->assertSee('555-0001')->assertSee('dana@example.com')->assertSee('1 Dana Street');
    }

    /** @return array<string, array{string, list<string>}> each field, and what gives it away */
    public static function fields(): array
    {
        return [
            'primary phone' => ['phone1', ['555-0001']],
            'secondary phone' => ['phone2', ['555-0002']],
            'email' => ['email', ['dana@example.com']],
            'address' => ['address', ['1 Dana Street', 'Apt 9', 'Springfield', '10001']],
            'household' => ['household', ['Sam', 'Mia']],
        ];
    }

    #[DataProvider('fields')]
    public function test_a_hidden_field_appears_nowhere(string $field, array $secrets): void
    {
        $dana = $this->person('Dana', 'Levi', [], [$field => false] + self::SHOWN);
        $this->relate($dana, $this->person('Sam', 'Levi', [], self::SHOWN), 'spouse');
        $this->relate($dana, $this->person('Mia', 'Levi', ['dob' => now()->subYears(9)]), 'child');

        $responses = [
            $this->actingAs($this->viewer->user)->get('/member/directory?search=dana')->assertOk()->assertSee('Dana'),
            $this->api('dana')->assertOk()->assertSee('Dana'),
        ];
        foreach ($responses as $response) {
            foreach ($secrets as $secret) {
                $response->assertDontSee($secret);
            }
        }

        // Sam's own entry is in the printed copy, so look only at Dana's.
        preg_match('/<bdi>Levi, Dana<\/bdi>.*?(?=<div class="entry">|<\/body>)/s', $this->printed()->getContent(), $entry);
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $entry[0]);
        }
    }

    public function test_search_does_not_find_a_member_by_hidden_details(): void
    {
        $this->person('Dana', 'Levi');

        foreach (['555-0001', 'dana@example.com', 'Springfield', '%', '_'] as $search) {
            $this->api($search)->assertOk()->assertJsonPath('total', 0);
        }
        $this->api('lev DAN')->assertJsonPath('total', 1);
        $this->api('Dana Cohen')->assertJsonPath('total', 0);
    }

    public function test_only_living_adult_members_who_are_listed_have_entries(): void
    {
        $this->person('Former', 'X', ['member_type' => 'former'], self::SHOWN);
        $this->person('Prospect', 'X', ['member_type' => 'prospect'], self::SHOWN);
        $this->person('Contact', 'X', ['member_type' => 'contact'], self::SHOWN);
        $this->person('Deceased', 'X', ['deceased' => true], self::SHOWN);
        $this->person('Child', 'X', ['dob' => now()->subYears(18)->addDay()], self::SHOWN);
        $this->person('Unlisted', 'X', [], ['listed' => false] + self::SHOWN);
        $this->person('Eighteen', 'X', ['dob' => now()->subYears(18)], self::SHOWN);
        $this->person('Undecided', 'X');

        $this->assertSame(['Eighteen', 'Undecided'], array_column($this->api('X')->json('data'), 'first_name'));
        $this->printed()->assertSee('Eighteen')->assertDontSee('Former')->assertDontSee('Unlisted')->assertDontSee('Deceased');
    }

    public function test_defaults_apply_until_the_member_chooses_and_not_after(): void
    {
        $this->person('Undecided', 'X');
        $this->person('Decided', 'X', [], self::HIDDEN);

        DirectoryPolicy::save(true, ['phone1' => true] + self::HIDDEN);
        $this->assertSame([null, '555-0001'], array_column($this->api('X')->json('data'), 'phone1'));

        DirectoryPolicy::save(true, ['listed' => false] + self::HIDDEN);
        $this->assertSame(['Decided'], array_column($this->api('X')->json('data'), 'first_name'));
    }

    public function test_a_household_names_only_people_who_may_be_named(): void
    {
        $dana = $this->person('Dana', 'Levi', [], self::SHOWN);
        $this->relate($dana, $this->person('Mia', 'Levi', ['dob' => now()->subYears(9), 'member_type' => 'contact']), 'daughter');
        $this->relate($this->person('Noa', 'Levi', ['dob' => now()->subYears(12)]), $dana, 'parent');
        $this->relate($dana, $this->person('Grown', 'Levi', ['dob' => now()->subYears(30)], self::SHOWN), 'son');
        $this->relate($dana, $this->person('Ageless', 'Levi'), 'child');
        $this->relate($dana, $this->person('Late', 'Levi', ['dob' => now()->subYears(5), 'deceased' => true]), 'child');
        $this->relate($dana, $this->person('Sister', 'Levi', [], self::SHOWN), 'sister');
        $spouse = $this->person('Sam', 'Levi');
        $this->relate($spouse, $dana, 'spouse');
        $this->relate($dana, $spouse, 'spouse');

        $this->assertSame(['Mia Levi', 'Noa Levi'], $this->api('dana')->json('data.0.household'));

        DirectoryPolicy::choose($spouse, self::SHOWN);
        $this->assertSame(['Sam Levi', 'Mia Levi', 'Noa Levi'], $this->api('dana')->json('data.0.household'));

        $spouse->update(['member_type' => 'former']);
        $this->assertSame(['Mia Levi', 'Noa Levi'], $this->api('dana')->json('data.0.household'));
    }

    public function test_only_logged_in_current_members_can_open_it(): void
    {
        $this->get('/member/directory')->assertRedirect('/login');
        $this->getJson('/api/member/directory')->assertUnauthorized();
        $this->getJson('/api/member/directory/choices')->assertUnauthorized();

        $former = $this->person('Former', 'X', ['member_type' => 'former', 'user_id' => User::factory()->create()->id]);
        $prospect = $this->person('Prospect', 'X', ['member_type' => 'prospect', 'user_id' => User::factory()->create()->id]);
        foreach ([$former->user, $prospect->user, User::factory()->create(), User::factory()->withRoles([UserRole::Parent])->create()] as $user) {
            $this->actingAs($user)->get('/member/directory')->assertRedirect('/dashboard');
            $this->actingAs($user, 'sanctum')->getJson('/api/member/directory')->assertForbidden();
            $this->actingAs($user, 'sanctum')->putJson('/api/member/directory/choices', self::SHOWN)->assertForbidden();
        }
    }

    public function test_it_is_closed_until_the_office_opens_it(): void
    {
        DirectoryPolicy::save(false, self::SHOWN);

        $this->actingAs($this->viewer->user)->get('/member/directory')->assertRedirect('/dashboard');
        $this->api()->assertForbidden();
        $this->actingAs($this->viewer->user)->get('/member/profile')->assertInertia(fn (Assert $page) => $page
            ->where('directory', null)->where('auth.user.member.can_view_directory', false));
    }

    public function test_a_member_chooses_on_their_profile_or_through_the_api(): void
    {
        $this->actingAs($this->viewer->user)->get('/member/profile')->assertInertia(fn (Assert $page) => $page
            ->where('directory', ['choices' => self::HIDDEN, 'chosen' => false])->where('auth.user.member.can_view_directory', true));

        $this->put('/member/directory/choices', ['email' => true] + self::HIDDEN)->assertRedirect()->assertSessionHas('success');
        $this->assertSame('vera@example.com', $this->api('vera')->json('data.0.email'));
        $this->assertNull($this->api('vera')->json('data.0.phone1'));

        $this->actingAs($this->viewer->user, 'sanctum');
        $this->putJson('/api/member/directory/choices', ['listed' => true])->assertJsonValidationErrors(['email', 'address']);
        $this->putJson('/api/member/directory/choices', self::SHOWN)->assertOk()->assertExactJson(['choices' => self::SHOWN, 'chosen' => true]);
        $this->getJson('/api/member/directory/choices')->assertOk()->assertExactJson(['choices' => self::SHOWN, 'chosen' => true]);
    }

    public function test_the_office_sets_defaults_and_chooses_for_a_member(): void
    {
        $dana = $this->person('Dana', 'Levi');
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/member-directory')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/member-directory')->where('enabled', true)->where('defaults', self::HIDDEN)->where('counts', ['eligible' => 2, 'chosen' => 0]));
        $this->put('/admin/member-directory', ['enabled' => false, 'defaults' => self::SHOWN])->assertSessionHas('success');
        $this->assertFalse(DirectoryPolicy::enabled());
        $this->assertSame(self::SHOWN, DirectoryPolicy::defaults());

        $this->put("/admin/members/{$dana->id}/directory-choices", ['listed' => false] + self::HIDDEN)->assertSessionHas('success');
        $this->get("/admin/members/{$dana->id}")->assertInertia(fn (Assert $page) => $page
            ->where('directory', ['choices' => ['listed' => false] + self::HIDDEN, 'chosen' => true]));
    }

    public function test_the_office_screens_need_the_members_permission_and_printing_is_logged(): void
    {
        $this->actingAs($this->viewer->user);
        $this->get('/admin/member-directory')->assertForbidden();
        $this->get('/admin/member-directory/print')->assertForbidden();
        $this->put("/admin/members/{$this->viewer->id}/directory-choices", self::SHOWN)->assertForbidden();

        $this->printed();
        $this->assertTrue(AuditLog::where('event', 'exported')->exists());
    }

    private function person(string $first, string $last, array $attributes = [], ?array $choices = null): Member
    {
        $member = Member::factory()->create($attributes + [
            'first_name' => $first, 'last_name' => $last, 'member_type' => 'member', 'dob' => null,
            'email' => strtolower($first).'@example.com', 'phone1' => '555-0001', 'phone2' => '555-0002',
            'address_line_1' => "1 {$first} Street", 'address_line_2' => 'Apt 9', 'city' => 'Springfield', 'state' => 'NY', 'zip' => '10001', 'country' => null,
        ])->refresh();
        if ($choices !== null) {
            DirectoryPolicy::choose($member, $choices);
        }

        return $member;
    }

    private function relate(Member $member, Member $related, string $type): void
    {
        MemberRelationship::create(['member_id' => $member->id, 'related_member_id' => $related->id, 'relationship_type' => $type]);
    }

    private function api(string $search = ''): TestResponse
    {
        return $this->actingAs($this->viewer->user->fresh(), 'sanctum')->getJson('/api/member/directory?'.http_build_query(['search' => $search]));
    }

    private function printed(): TestResponse
    {
        return $this->actingAs(User::factory()->admin()->create())->get('/admin/member-directory/print')->assertOk();
    }
}
