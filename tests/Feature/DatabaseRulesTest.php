<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Member;
use App\Models\Note;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** What the app relies on the database itself to do, whichever database that is. */
class DatabaseRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_member_deletes_their_bills_and_unlinks_the_rest(): void
    {
        [$member, $kept] = Member::factory()->count(2)->create();
        $invoice = Invoice::factory()->create(['member_id' => $member->id]);
        $followUp = Invoice::factory()->create(['member_id' => $kept->id, 'parent_invoice_id' => $invoice->id]);
        $item = InvoiceItem::factory()->create(['invoice_id' => $invoice->id]);
        $payment = Payment::factory()->create(['member_id' => $member->id, 'invoice_id' => $invoice->id]);
        $refund = Payment::factory()->create(['member_id' => $member->id, 'invoice_id' => $invoice->id, 'refund_of_id' => $payment->id]);
        $note = Note::factory()->create(['member_id' => $member->id, 'item_scope' => 'Member', 'visibility' => 'Admin', 'priority' => 'Low', 'name' => 'Call']);
        DB::table('member_relationships')->insert([
            ['member_id' => $kept->id, 'related_member_id' => $member->id, 'relationship_type' => 'spouse'],
            ['member_id' => $member->id, 'related_member_id' => $kept->id, 'relationship_type' => 'spouse'],
        ]);

        $this->assertSame(1, DB::table('members')->where('id', $member->id)->delete());

        foreach ([$member, $invoice, $item, $payment, $refund] as $gone) {
            $this->assertModelMissing($gone);
        }
        $this->assertDatabaseCount('member_relationships', 0);
        $this->assertModelExists($kept);
        $this->assertNull($note->fresh()->member_id);
        $this->assertNull($followUp->fresh()->parent_invoice_id);
    }

    public function test_deleting_a_payment_deletes_its_refunds_but_not_the_invoice(): void
    {
        $invoice = Invoice::factory()->create();
        $ids = ['invoice_id' => $invoice->id, 'member_id' => $invoice->member_id];
        $payment = Payment::factory()->create($ids);
        $refund = Payment::factory()->create($ids + ['refund_of_id' => $payment->id]);
        $second = Payment::factory()->create($ids + ['refund_of_id' => $refund->id]);
        $other = Payment::factory()->create($ids);

        $payment->delete();

        $this->assertModelMissing($refund);
        $this->assertModelMissing($second);
        $this->assertModelExists($other);
        $this->assertModelExists($invoice);
    }

    public function test_links_to_missing_rows_are_refused(): void
    {
        $this->expectException(QueryException::class);

        DB::table('member_relationships')->insert([
            'member_id' => Member::factory()->create()->id, 'related_member_id' => 999999, 'relationship_type' => 'spouse',
        ]);
    }

    public function test_only_filled_in_values_have_to_be_unique(): void
    {
        Member::factory()->count(2)->create(['calendar_token' => null]);
        Event::factory()->count(2)->create();
        Member::factory()->create(['calendar_token' => 'same']);

        $this->expectException(QueryException::class);
        Member::factory()->create(['calendar_token' => 'same']);
    }

    public function test_hebrew_is_stored_and_found(): void
    {
        $member = Member::factory()->create(['last_name' => 'כהן־לוי']);

        $this->assertSame('כהן־לוי', $member->fresh()->last_name);
        $this->assertSame($member->id, Member::where('last_name', 'like', '%כהן%')->sole()->id);
        $this->assertSame($member->id, Member::whereRaw("last_name like ? escape '!'", ['%לוי%'])->sole()->id);
    }

    public function test_long_lists_of_ids_can_be_looked_up(): void
    {
        $member = Member::factory()->create();
        $ids = range($member->id, $member->id + 2999);

        $this->assertSame([$member->id], Member::whereIn('id', collect($ids))->pluck('id')->all());
        $this->assertSame(0, Member::whereNotIn('id', $ids)->count());
    }
}
