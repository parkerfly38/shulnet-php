<?php

namespace Tests\Feature;

use App\Exceptions\SignUpException;
use App\Mail\SignUpReminderMail;
use App\Models\ChartOfAccount;
use App\Models\Form;
use App\Models\FormSlot;
use App\Models\FormSlotClaim;
use App\Models\FormSubmission;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Note;
use App\Models\User;
use App\Services\InvoiceReminders\InvoiceKind;
use App\Services\SignUps\SlotClaims;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SignUpSheetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-04 15:00:00');
    }

    private function admin(): User
    {
        return User::factory()->create(['roles' => ['admin']]);
    }

    /** @return array{User, Member} */
    private function memberUser(array $attributes = []): array
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id, 'member_type' => 'member', ...$attributes]);

        return [$user->refresh(), $member];
    }

    private function account(string $code = '4300'): ChartOfAccount
    {
        return ChartOfAccount::create(['account_code' => $code, 'account_name' => 'Kiddush Sponsorships', 'account_type' => 'revenue', 'is_active' => true]);
    }

    private function sheet(array $attributes = [], array ...$slots): Form
    {
        $form = Form::create(['name' => 'Kiddush Sponsors', 'schema' => [], 'is_active' => true, 'is_sign_up' => true, ...$attributes]);

        foreach ($slots ?: [['price' => 0]] as $slot) {
            $form->slots()->create(['label' => 'Sponsor', 'date' => '2027-01-16', ...$slot]);
        }

        return $form;
    }

    private function signUp(User $user, Form $form, array $slotIds, array $more = [])
    {
        return $this->actingAs($user)->post("/member/sign-ups/{$form->id}", ['slot_ids' => $slotIds, 'payment_option' => 'invoice', ...$more]);
    }

    private function payload(array $more = []): array
    {
        return ['name' => 'Meal train', 'schema' => [], 'is_active' => true, 'is_sign_up' => true, 'slots' => [['label' => 'Dinner', 'date' => '2027-01-10']], ...$more];
    }

    // --- Taking slots

    public function test_a_slot_cannot_be_taken_twice(): void
    {
        $form = $this->sheet([], [], ['date' => '2027-01-23']);
        [$first, $second] = $form->slots->all();
        [$ann, $annMember] = $this->memberUser();
        [$ben] = $this->memberUser();

        $this->signUp($ann, $form, [$first->id])->assertSessionHas('success');
        // All or none: the open slot isn't taken either.
        $this->signUp($ben, $form, [$first->id, $second->id])->assertSessionHas('error');

        $claim = FormSlotClaim::sole();
        $this->assertSame($first->id, $claim->form_slot_id);
        $this->assertSame($annMember->id, $claim->member_id);
        $this->assertSame(1, FormSubmission::count());
    }

    public function test_the_database_refuses_a_second_claim(): void
    {
        $slot = $this->sheet()->slots->first();
        [, $ann] = $this->memberUser();
        [, $ben] = $this->memberUser();
        FormSlotClaim::create(['form_slot_id' => $slot->id, 'member_id' => $ann->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        FormSlotClaim::create(['form_slot_id' => $slot->id, 'member_id' => $ben->id]);
    }

    public function test_losing_a_race_leaves_no_invoice_behind(): void
    {
        $form = $this->sheet(['gl_account_id' => $this->account()->id], ['price' => 180]);
        $slot = $form->slots->first();
        [, $ann] = $this->memberUser();
        [, $ben] = $this->memberUser();

        // Ann's claim lands after Ben's check that the slot is open, and before his own claim.
        FormSubmission::created(function (FormSubmission $submission) use ($slot, $ann, $ben) {
            if ($submission->member_id === $ben->id) {
                FormSlotClaim::create(['form_slot_id' => $slot->id, 'member_id' => $ann->id]);
            }
        });

        try {
            app(SlotClaims::class)->take($form, $ben, [$slot->id]);
            $this->fail('The slot was taken twice.');
        } catch (SignUpException $e) {
            $this->assertStringContainsString('just taken', $e->getMessage());
        }

        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, FormSubmission::count());
    }

    public function test_paid_slots_are_invoiced_on_one_line_each_with_the_sheets_gl_account(): void
    {
        $this->account('4100');
        $account = $this->account('4300');
        $form = $this->sheet(['gl_account_id' => $account->id], ['price' => 180], ['date' => '2027-01-23', 'price' => 250.50], ['label' => 'Set up', 'price' => 0]);
        [$user, $member] = $this->memberUser();

        $this->signUp($user, $form, $form->slots->pluck('id')->all())->assertRedirect("/member/sign-ups/{$form->id}");

        $invoice = Invoice::with('items')->sole();
        $this->assertSame($member->id, $invoice->member_id);
        $this->assertEquals(430.50, (float) $invoice->total);
        $this->assertSame('open', $invoice->status);
        $this->assertSame('2027-01-16', $invoice->due_date->toDateString());
        $this->assertCount(2, $invoice->items);
        $this->assertSame([$account->id, $account->id], $invoice->items->pluck('gl_account_id')->all());
        $this->assertSame('Kiddush Sponsors - Sponsor, January 16, 2027', $invoice->items->first()->description);
        $this->assertSame(InvoiceKind::SignUp, InvoiceKind::of($invoice));
        $this->assertSame(3, FormSlotClaim::count());
        $this->assertSame(2, FormSlotClaim::where('invoice_id', $invoice->id)->count());
    }

    public function test_free_slots_make_no_invoice(): void
    {
        $form = $this->sheet();
        [$user] = $this->memberUser();

        $this->signUp($user, $form, [$form->slots->first()->id])->assertSessionHas('success');

        $this->assertSame(0, Invoice::count());
    }

    public function test_past_slots_closed_sheets_and_other_sheets_slots_are_refused(): void
    {
        [$user] = $this->memberUser();
        $past = $this->sheet([], ['date' => '2027-01-03']);
        $closed = $this->sheet(['is_active' => false]);
        $open = $this->sheet();

        $this->signUp($user, $past, [$past->slots->first()->id])->assertSessionHas('error');
        $this->signUp($user, $closed, [$closed->slots->first()->id])->assertSessionHas('error');
        $this->signUp($user, $open, [$open->slots->first()->id, $past->slots->first()->id])->assertSessionHas('error');
        $this->signUp($user, $open, [])->assertSessionHasErrors('slot_ids');

        $this->assertSame(0, FormSlotClaim::count());
    }

    public function test_questions_are_checked_and_only_their_answers_kept(): void
    {
        $form = $this->sheet(['schema' => [
            ['id' => 'field_1', 'type' => 'text', 'label' => 'In honor of', 'required' => true],
            ['id' => 'field_2', 'type' => 'multiselect', 'label' => 'Extras', 'required' => false, 'options' => ['Herring, pickled', 'Cholent']],
        ]]);
        [$user, $member] = $this->memberUser();
        $slots = [$form->slots->first()->id];

        $this->signUp($user, $form, $slots)->assertSessionHasErrors('answers.field_1');
        $this->signUp($user, $form, $slots, ['answers' => ['field_1' => 'Us', 'field_2' => ['Soup']]])->assertSessionHasErrors('answers.field_2');
        $this->signUp($user, $form, $slots, ['answers' => ['field_1' => 'Us', 'field_2' => ['Herring, pickled'], 'other' => 'x']])->assertSessionHasNoErrors();

        $submission = FormSubmission::sole();
        $this->assertSame($member->id, $submission->member_id);
        $this->assertEquals(['field_1' => 'Us', 'field_2' => ['Herring, pickled']], $submission->data);
    }

    // --- Cancelling

    public function test_cancelling_frees_the_slot_and_removes_only_its_charge(): void
    {
        $form = $this->sheet(['gl_account_id' => $this->account()->id], ['price' => 100], ['price' => 50]);
        [$user] = $this->memberUser();
        $this->signUp($user, $form, $form->slots->pluck('id')->all());
        [$first, $second] = FormSlotClaim::orderBy('id')->get()->all();

        $this->actingAs($user)->delete("/member/sign-ups/claims/{$first->id}")->assertSessionHas('success');
        $this->assertEquals(50, (float) Invoice::sole()->total);
        $this->assertSame(1, FormSubmission::count());

        $this->actingAs($user)->delete("/member/sign-ups/claims/{$second->id}")->assertSessionHas('success');
        $this->assertSame('cancelled', Invoice::sole()->status);
        $this->assertSame(0, FormSubmission::count());

        [$other] = $this->memberUser();
        $this->signUp($other, $form, [$form->slots->first()->id])->assertSessionHas('success');
    }

    public function test_members_cannot_cancel_paid_past_or_other_peoples_slots(): void
    {
        $form = $this->sheet(['gl_account_id' => $this->account()->id], ['price' => 100], ['date' => '2027-01-05']);
        [$user] = $this->memberUser();
        [$other] = $this->memberUser();
        [$free, $paid] = $form->slots->all(); // soonest first
        $this->signUp($user, $form, [$paid->id, $free->id]);
        $url = fn (FormSlot $slot) => '/member/sign-ups/claims/'.FormSlotClaim::where('form_slot_id', $slot->id)->value('id');

        $this->actingAs($other)->delete($url($free))->assertNotFound();

        Invoice::sole()->update(['amount_paid' => 100, 'status' => 'paid']);
        $this->actingAs($user)->delete($url($paid))->assertSessionHas('error');

        Carbon::setTestNow('2027-01-06 15:00:00');
        $this->actingAs($user)->delete($url($free))->assertSessionHas('error');

        $this->assertSame(2, FormSlotClaim::count());
    }

    public function test_the_office_can_fill_and_free_a_slot_and_a_paid_charge_stays(): void
    {
        $form = $this->sheet(['gl_account_id' => $this->account()->id, 'is_active' => false], ['price' => 100]);
        $slot = $form->slots->first();
        [, $member] = $this->memberUser();
        $admin = $this->admin();
        $url = "/admin/forms/{$form->id}/slots/{$slot->id}/claim";

        $this->actingAs($admin)->post($url, ['member_id' => $member->id])->assertSessionHas('success');
        $this->actingAs($admin)->post($url, ['member_id' => $member->id])->assertSessionHas('error');

        $invoice = Invoice::sole();
        $invoice->update(['amount_paid' => 100, 'status' => 'paid']);

        $this->actingAs($admin)->delete($url)->assertSessionHas('success', fn ($message) => str_contains($message, $invoice->invoice_number));
        $this->assertSame(0, FormSlotClaim::count());
        $this->assertEquals(100, (float) $invoice->fresh()->total);
        $this->assertSame(1, $invoice->items()->count());
    }

    public function test_a_slot_is_only_reached_through_its_own_sheet(): void
    {
        [, $member] = $this->memberUser();
        $slot = $this->sheet()->slots->first();
        $other = $this->sheet();

        $this->actingAs($this->admin())->post("/admin/forms/{$other->id}/slots/{$slot->id}/claim", ['member_id' => $member->id])->assertNotFound();
    }

    // --- Setting up sheets

    public function test_the_office_makes_and_edits_a_sheet(): void
    {
        $admin = $this->admin();
        $account = $this->account();

        $this->actingAs($admin)->post('/admin/forms', $this->payload(['slots' => [
            ['label' => 'Dinner', 'date' => '2027-01-10', 'start_time' => '18:00'],
            ['label' => 'Lunch', 'date' => '2027-01-09', 'price' => '12.50'],
        ]]))->assertSessionHasErrors('gl_account_id');
        $this->assertSame(0, Form::count());

        $this->actingAs($admin)->post('/admin/forms', $this->payload(['gl_account_id' => $account->id, 'reminder_days' => 2, 'slots' => [
            ['label' => 'Dinner', 'date' => '2027-01-10', 'start_time' => '18:00'],
            ['label' => 'Lunch', 'date' => '2027-01-09', 'price' => '12.50'],
        ]]))->assertSessionHasNoErrors();

        $form = Form::sole();
        $this->assertTrue($form->is_sign_up);
        [$lunch, $dinner] = $form->slots->all();

        $this->actingAs($admin)->put("/admin/forms/{$form->id}", $this->payload(['gl_account_id' => $account->id, 'slots' => [
            ['id' => $dinner->id, 'label' => 'Late dinner', 'date' => '2027-01-10', 'start_time' => '20:00'],
            ['label' => 'Breakfast', 'date' => '2027-01-11'],
        ]]))->assertSessionHasNoErrors();

        $this->assertSame(['Late dinner', 'Breakfast'], $form->slots()->pluck('label')->all());
        $this->assertNull(FormSlot::find($lunch->id));

        $this->actingAs($admin)->get("/admin/forms/{$form->id}")->assertInertia(fn (Assert $page) => $page
            ->component('forms/sign-up-sheet')->has('slots', 2)->where('slots.0.date', '2027-01-10'));
        $this->actingAs($admin)->get("/admin/forms/{$form->id}/edit")->assertInertia(fn (Assert $page) => $page
            ->component('forms/edit')->where('slots.0.date', '2027-01-10')->where('slots.0.is_taken', false));
    }

    public function test_taken_slots_are_locked_until_freed(): void
    {
        $form = $this->sheet([], ['label' => 'Dinner', 'start_time' => '18:00'], ['label' => 'Lunch', 'date' => '2027-01-17']);
        [$dinner, $lunch] = $form->slots->all();
        [$user] = $this->memberUser();
        $this->signUp($user, $form, [$dinner->id]);
        $admin = $this->admin();
        $same = ['id' => $dinner->id, 'label' => 'Dinner', 'date' => '2027-01-16', 'start_time' => '18:00', 'price' => ''];
        $save = fn (array $slots) => $this->actingAs($admin)->put("/admin/forms/{$form->id}", $this->payload(['slots' => $slots]));

        $save([['id' => $lunch->id, 'label' => 'Lunch', 'date' => '2027-01-17']])->assertSessionHasErrors('slots');
        $save([[...$same, 'date' => '2027-01-18']])->assertSessionHasErrors('slots');
        $this->assertSame(2, $form->slots()->count());

        $save([$same])->assertSessionHasNoErrors();
        $this->assertSame(1, $form->slots()->count());
        $this->assertSame(1, FormSlotClaim::count());

        $this->actingAs($admin)->delete("/admin/forms/{$form->id}")->assertSessionHas('error');
        $this->assertNotNull($form->fresh());
    }

    public function test_ordinary_forms_still_work_and_sheets_take_no_public_submissions(): void
    {
        $this->actingAs($this->admin())->post('/admin/forms', [
            'name' => 'Contact', 'is_active' => true, 'schema' => [['id' => 'field_1', 'type' => 'select', 'label' => 'Topic', 'required' => true, 'options' => ['Dues, fees', 'Other']]],
        ])->assertSessionHasNoErrors();
        $form = Form::sole();
        $this->assertFalse($form->is_sign_up);
        $this->actingAs($this->admin())->get("/admin/forms/{$form->id}")->assertInertia(fn (Assert $page) => $page->component('forms/show'));

        auth()->logout();
        $this->post("/forms/{$form->id}/submit", ['field_1' => 'Nope'])->assertSessionHasErrors('field_1');
        $this->post("/forms/{$form->id}/submit", ['field_1' => 'Dues, fees'])->assertSessionHas('success');
        $this->assertNull(FormSubmission::sole()->member_id);

        $this->post("/forms/{$this->sheet()->id}/submit")->assertNotFound();
    }

    public function test_only_staff_with_forms_manage_sheets(): void
    {
        $form = $this->sheet();
        [$user, $member] = $this->memberUser();

        $this->actingAs($user)->getJson("/admin/forms/{$form->id}")->assertForbidden();
        $this->actingAs($user)->postJson("/admin/forms/{$form->id}/slots/{$form->slots->first()->id}/claim", ['member_id' => $member->id])->assertForbidden();
    }

    // --- Member portal

    public function test_members_see_what_is_taken_but_not_by_whom_or_why(): void
    {
        [$ann, $annMember] = $this->memberUser(['last_name' => 'Zzyzxson']);
        [$ben] = $this->memberUser();
        $note = Note::create(['item_scope' => 'Member', 'name' => 'Confidentialname', 'visibility' => 'Admin', 'priority' => 'High', 'member_care_alert' => 'hospitalized', 'member_id' => $annMember->id]);
        $form = $this->sheet(['note_id' => $note->id], [], ['date' => '2027-01-23'], ['date' => '2027-01-02']);
        $this->signUp($ann, $form, [$form->slots[1]->id]);
        $this->sheet(['is_active' => false]);

        $this->actingAs($ben)->get('/member/sign-ups')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('member/sign-ups/index')->has('sheets', 1)->where('sheets.0.open_count', 1)->has('mine', 0));

        $response = $this->actingAs($ben)->get("/member/sign-ups/{$form->id}")->assertInertia(fn (Assert $page) => $page
            ->component('member/sign-ups/show')
            ->has('slots', 2)
            ->where('slots.0.is_taken', true)
            ->where('slots.1.is_taken', false)
            ->missing('form.note_id')
            ->has('mine', 0));
        $response->assertDontSee('Zzyzxson')->assertDontSee('Confidentialname')->assertDontSee('hospitalized');

        $this->actingAs($ann)->get('/member/sign-ups')->assertInertia(fn (Assert $page) => $page
            ->has('mine', 1)->where('mine.0.slot.date', '2027-01-16')->where('mine.0.can_cancel', true));
    }

    public function test_a_closed_sheet_is_only_shown_to_members_on_it(): void
    {
        $form = $this->sheet();
        [$ann] = $this->memberUser();
        [$ben] = $this->memberUser();
        $this->signUp($ann, $form, [$form->slots->first()->id]);
        $form->update(['is_active' => false]);

        $this->actingAs($ann)->get("/member/sign-ups/{$form->id}")->assertOk();
        $this->actingAs($ben)->get("/member/sign-ups/{$form->id}")->assertNotFound();
        $this->actingAs($ann)->delete('/member/sign-ups/claims/'.FormSlotClaim::sole()->id)->assertRedirect('/member/sign-ups');
    }

    // --- Care alerts

    public function test_a_meal_train_starts_from_a_care_alert(): void
    {
        $admin = $this->admin();
        [, $member] = $this->memberUser();
        $note = Note::create(['item_scope' => 'Member', 'name' => 'Surgery', 'visibility' => 'Admin', 'priority' => 'High', 'member_care_alert' => 'hospitalized', 'member_id' => $member->id]);

        $this->actingAs($admin)->get("/admin/forms/create?care_alert={$note->id}")->assertInertia(fn (Assert $page) => $page
            ->where('isSignUp', true)->where('careAlertId', $note->id)->where('careAlerts.0.id', $note->id));
        $this->actingAs($admin)->post('/admin/forms', $this->payload(['note_id' => $note->id]))->assertSessionHasNoErrors();

        $form = Form::sole();
        $this->actingAs($admin)->get("/admin/notes/{$note->id}")->assertInertia(fn (Assert $page) => $page->where('signUpSheets.0.id', $form->id));
        $this->actingAs($admin)->get("/admin/forms/{$form->id}")->assertInertia(fn (Assert $page) => $page->where('careAlert.name', 'Surgery'));

        $note->delete();
        $this->assertNull($form->fresh()->note_id);
    }

    public function test_staff_cannot_link_or_see_a_care_alert_they_have_no_access_to(): void
    {
        $staff = User::factory()->create(['roles' => ['synagogue_admin']]);
        // A cemetery note: outside a synagogue administrator's departments.
        $note = Note::create(['item_scope' => 'Member', 'name' => 'Secret', 'visibility' => 'Admin', 'priority' => 'High', 'member_care_alert' => 'mourning', 'department' => 'cemetery']);
        $this->assertFalse($note->isVisibleTo($staff));

        $this->actingAs($staff)->post('/admin/forms', $this->payload(['note_id' => $note->id]))->assertSessionHasErrors('note_id');

        // Already linked by someone else: hidden, but kept when saving.
        $form = $this->sheet(['note_id' => $note->id]);
        $this->actingAs($staff)->get("/admin/forms/{$form->id}")->assertInertia(fn (Assert $page) => $page->where('careAlert', null))->assertDontSee('Secret');
        $this->actingAs($staff)->put("/admin/forms/{$form->id}", $this->payload(['note_id' => $note->id]))->assertSessionHasNoErrors();
        $this->assertSame($note->id, $form->fresh()->note_id);
    }

    // --- Reminders

    public function test_reminders_go_once_on_the_day_the_sheet_asks_for(): void
    {
        Mail::fake();
        $form = $this->sheet(['reminder_days' => 2], ['label' => 'Dinner', 'date' => '2027-01-10'], ['label' => 'Dessert', 'date' => '2027-01-10'], ['date' => '2027-01-20']);
        [$user, $member] = $this->memberUser();
        $this->signUp($user, $form, $form->slots->pluck('id')->all());

        Carbon::setTestNow('2027-01-07 13:00:00');
        $this->artisan('signups:send-reminders')->assertSuccessful();
        Mail::assertNothingSent();

        // Closing the sheet doesn't stop reminders.
        $form->update(['is_active' => false]);
        Carbon::setTestNow('2027-01-08 13:00:00');
        $this->artisan('signups:send-reminders')->assertSuccessful();
        $this->artisan('signups:send-reminders')->assertSuccessful();

        Mail::assertSent(SignUpReminderMail::class, 1);
        Mail::assertSent(SignUpReminderMail::class, function (SignUpReminderMail $mail) use ($member) {
            $mail->assertSeeInHtml('Dinner')->assertSeeInHtml('Dessert')->assertSeeInHtml('Sunday, January 10, 2027')->assertDontSeeInHtml('January 20');

            return $mail->hasTo($member->email);
        });
        $this->assertSame(2, FormSlotClaim::whereNotNull('reminded_at')->count());
    }

    public function test_no_reminder_without_one_set_or_when_signing_up_late(): void
    {
        Mail::fake();
        [$user] = $this->memberUser();
        $none = $this->sheet([], ['date' => '2027-01-06']);
        $late = $this->sheet(['reminder_days' => 5], ['date' => '2027-01-06']);
        $this->signUp($user, $none, [$none->slots->first()->id]);
        $this->signUp($user, $late, [$late->slots->first()->id]);

        Carbon::setTestNow('2027-01-05 13:00:00');
        $this->artisan('signups:send-reminders')->assertSuccessful();

        Mail::assertNothingSent();
    }
}
