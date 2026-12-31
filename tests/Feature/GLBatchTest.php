<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exports\GLBatchExport;
use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\GLBatch;
use App\Models\GLBatchEntry;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\GLBatches\BatchAccounts;
use App\Services\GLBatches\UnpostedEntries;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Batches for the accounting software (issue #99): balanced, complete, and never the same money twice. */
class GLBatchTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    private ChartOfAccount $bank;

    private ChartOfAccount $dues;

    private ChartOfAccount $school;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 17:00:00');
        Setting::set('site_timezone', 'America/New_York');
        $this->member = Member::factory()->create(['first_name' => 'Dina', 'last_name' => 'Levi']);
        $this->bank = $this->account('1000', 'Checking', 'asset');
        $this->dues = $this->account('4000', 'Dues');
        $this->school = $this->account('4100', 'Tuition');
        BatchAccounts::save(['default' => $this->bank->id], null);
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Admin], 'name' => 'Rivka Office']));
    }

    private function account(string $code, string $name, string $type = 'revenue'): ChartOfAccount
    {
        return ChartOfAccount::create(['account_code' => $code, 'account_name' => $name, 'account_type' => $type, 'is_active' => true]);
    }

    /** @param  list<array{0: ?ChartOfAccount, 1: float}>  $lines */
    private function invoice(array $lines, float $tax = 0, float $paid = 0): Invoice
    {
        $sum = array_sum(array_column($lines, 1));
        $invoice = Invoice::create([
            'member_id' => $this->member->id, 'invoice_number' => Invoice::generateInvoiceNumber(), 'invoice_date' => '2026-12-01',
            'due_date' => '2026-12-31', 'status' => 'open', 'subtotal' => $sum, 'tax_amount' => $tax, 'total' => $sum + $tax, 'amount_paid' => $paid,
        ]);
        foreach ($lines as $i => [$account, $amount]) {
            $invoice->items()->create(['description' => "Line $i", 'gl_account_id' => $account?->id, 'quantity' => 1, 'unit_price' => $amount, 'total' => $amount, 'amount_paid' => 0, 'sort_order' => $i]);
        }

        return $invoice;
    }

    private function pay(Invoice $invoice, float $amount, string $at = '2026-12-10 15:00:00', array $attributes = []): Payment
    {
        $payment = Payment::create($attributes + [
            'invoice_id' => $invoice->id, 'member_id' => $this->member->id, 'amount' => $amount,
            'payment_method' => 'check', 'status' => 'completed', 'paid_at' => $at,
        ]);
        if ($amount > 0) {
            $invoice->refresh()->applyPayment($payment);
        } else {
            // As RefundLedger does.
            $invoice->refresh()->decrement('amount_paid', -$amount);
        }

        return $payment;
    }

    private function make(string $start = '2026-12-01', string $end = '2026-12-24', array $extra = [])
    {
        return $this->post('/admin/gl-batch', ['start_date' => $start, 'end_date' => $end] + $extra);
    }

    private function batch(string $start = '2026-12-01', string $end = '2026-12-24'): GLBatch
    {
        $this->make($start, $end)->assertSessionHasNoErrors();

        return GLBatch::latest('id')->first();
    }

    /** @return list<list<string>> without the headings */
    private function csv(GLBatch $batch): array
    {
        $text = $this->get("/admin/gl-batch/{$batch->id}/quickbooks")->assertOk()->getContent();
        $rows = array_map(fn (string $line) => str_getcsv($line, escape: ''), explode("\n", trim($text)));
        $this->assertSame(['Journal No.', 'Journal Date', 'Account Name', 'Description', 'Debits', 'Credits'], array_shift($rows));

        return $rows;
    }

    /** @return array<string, int> net cents by account code */
    private function net(GLBatch $batch): array
    {
        return $batch->entries()->get()->flatMap(fn (GLBatchEntry $e) => $e->lines)->groupBy('code')->map->sum('cents')->sortKeys()->all();
    }

    public function test_the_quickbooks_file_has_one_balanced_journal_per_day(): void
    {
        $invoice = $this->invoice([[$this->dues, 600], [$this->school, 400]]);
        $this->pay($invoice, 500);
        $this->pay($invoice, 100, '2026-12-10 16:00:00');
        $this->pay($invoice, 50, '2026-12-12 16:00:00');
        $this->school->update(['quickbooks_name' => 'Income:Hebrew School, Tuition']);

        $rows = $this->csv($this->batch());

        $this->assertSame([
            ['GL-00001-1', '12/10/2026', 'Checking', 'ShulNET GL-00001: Checking (2)', '600.00', ''],
            ['GL-00001-1', '12/10/2026', 'Dues', 'ShulNET GL-00001: Dues (2)', '', '360.00'],
            ['GL-00001-1', '12/10/2026', 'Income:Hebrew School, Tuition', 'ShulNET GL-00001: Tuition (2)', '', '240.00'],
        ], array_slice($rows, 0, 3));
        $this->assertSame(['GL-00001-2', '12/12/2026', 'Checking', 'ShulNET GL-00001: Checking (1)', '50.00', ''], $rows[3]);
        $this->assertStringNotContainsString('Levi', json_encode($rows));
        $this->assertSame(1, AuditLog::where('event', 'exported')->count());
    }

    public function test_odd_cents_and_discounts_still_balance(): void
    {
        $this->pay($this->invoice([[$this->dues, 33.33], [$this->school, 33.33], [$this->dues, 33.34], [$this->school, -10]]), 10.01);

        $net = $this->net($this->batch());

        $this->assertSame(0, array_sum($net));
        $this->assertSame(1001, $net['1000']);
    }

    public function test_the_same_money_is_never_in_two_batches(): void
    {
        $invoice = $this->invoice([[$this->dues, 100]]);
        $this->pay($invoice, 60);
        $first = $this->batch();

        $this->make()->assertSessionHasErrors('batch');
        $this->assertSame(1, GLBatch::count());

        // Recorded late, inside dates already covered.
        $this->pay($invoice, 40, '2026-12-11 00:00:00');
        $this->assertSame(['1000' => 4000, '4000' => -4000], $this->net($this->batch()));

        $this->expectException(UniqueConstraintViolationException::class);
        $first->entries()->create(['source' => $first->entries[0]->source, 'entry_date' => '2026-12-10', 'amount' => 1, 'method' => 'check', 'lines' => []]);
    }

    public function test_days_follow_the_synagogue_clock_and_include_the_whole_last_day(): void
    {
        $invoice = $this->invoice([[$this->dues, 100]]);
        $this->pay($invoice, 1, '2026-12-01 04:30:00'); // November 30, 11:30 PM
        $this->pay($invoice, 2, '2026-12-11 03:00:00'); // December 10, 10 PM
        $this->pay($invoice, 4, '2026-12-10 00:00:00'); // typed as December 10
        $this->pay($invoice, 8, '2026-12-11 05:30:00'); // December 11

        $batch = $this->batch('2026-12-01', '2026-12-10');

        $this->assertSame(600, $this->net($batch)['1000']);
        $this->assertSame(['2026-12-10'], $batch->entries->map(fn ($e) => $e->entry_date->toDateString())->unique()->values()->all());
    }

    public function test_money_that_did_not_arrive_is_left_out(): void
    {
        $invoice = $this->invoice([[$this->dues, 100]]);
        foreach (['pending', 'failed', 'reversed', 'processing'] as $status) {
            Payment::create(['invoice_id' => $invoice->id, 'member_id' => $this->member->id, 'amount' => 10, 'payment_method' => 'ach', 'status' => $status, 'paid_at' => '2026-12-10 12:00:00']);
        }

        $this->make()->assertSessionHasErrors(['batch' => 'There is nothing new to put in a batch for these dates.']);
    }

    public function test_refunds_take_money_back_out(): void
    {
        $payment = $this->pay($this->invoice([[$this->dues, 60], [$this->school, 40]]), 100);
        $this->pay($payment->invoice, -50, '2026-12-10 18:00:00', ['refund_of_id' => $payment->id]);

        $batch = $this->batch();

        $this->assertSame(['1000' => 5000, '4000' => -3000, '4100' => -2000], $this->net($batch));
        $this->assertSame(['100.00', '50.00'], [$this->csv($batch)[0][4], collect($this->csv($batch))->firstWhere(fn ($r) => $r[2] === 'Checking' && $r[5] !== '')[5]]);
    }

    public function test_a_payment_the_bank_returns_after_posting_is_corrected_once(): void
    {
        $payment = $this->pay($this->invoice([[$this->dues, 100]]), 100);
        $first = $this->batch('2026-12-01', '2026-12-20');
        $payment->invoice->refresh()->reversePayment($payment, 'NSF');

        // Returned today, so a batch that ends earlier leaves it for later.
        $this->make('2026-12-21', '2026-12-23')->assertSessionHasErrors('batch');
        $second = $this->batch('2026-12-21', '2026-12-24');

        $this->assertSame(['1000' => -10000, '4000' => 10000], $this->net($second));
        $this->assertSame('2026-12-24', $second->entries[0]->entry_date->toDateString());
        $this->make('2026-12-21')->assertSessionHasErrors('batch');

        // The correction only makes sense while the original is posted.
        $this->delete("/admin/gl-batch/{$first->id}")->assertSessionHasErrors('batch');
        $this->delete("/admin/gl-batch/{$second->id}")->assertSessionHasNoErrors();
        $this->delete("/admin/gl-batch/{$first->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, GLBatchEntry::count());
    }

    public function test_a_returned_payment_takes_its_posted_refund_with_it(): void
    {
        $payment = $this->pay($this->invoice([[$this->dues, 100]]), 100);
        $this->pay($payment->invoice, -30, '2026-12-11 18:00:00', ['refund_of_id' => $payment->id]);
        $this->batch('2026-12-01', '2026-12-20');
        $payment->update(['status' => Payment::STATUS_REVERSED]);

        $this->assertSame(['1000' => -7000, '4000' => 7000], $this->net($this->batch('2026-12-21')));
    }

    public function test_deleting_posted_money_is_corrected_in_the_next_batch(): void
    {
        $payment = $this->pay($this->invoice([[$this->dues, 100]]), 100);
        $this->batch('2026-12-01', '2026-12-20');
        $payment->invoice->delete();

        $correction = $this->batch('2026-12-21', '2026-12-22');

        $this->assertSame([UnpostedEntries::undoOf("payment:{$payment->id}")], $correction->entries->pluck('source')->all());
        $this->assertSame('2026-12-22', $correction->entries[0]->entry_date->toDateString());
    }

    public function test_income_without_an_account_stops_the_batch_until_there_is_one(): void
    {
        $invoice = $this->invoice([[$this->dues, 90], [null, 10]], tax: 5);
        $this->pay($invoice, 105);

        $this->make()->assertSessionHasErrors('batch');
        $this->get('/admin/gl-batch?start_date=2026-12-01&end_date=2026-12-24')
            ->assertInertia(fn (Assert $page) => $page->has('preview.problems', 1)
                ->where('preview.problems.0', fn (string $problem) => str_contains($problem, $invoice->invoice_number)));

        $other = $this->account('4950', 'Other');
        BatchAccounts::save(['default' => $this->bank->id], $other->id);
        $this->assertSame(['1000' => 10500, '4000' => -9000, '4950' => -1500], $this->net($this->batch()));
    }

    public function test_a_batch_needs_a_deposit_account(): void
    {
        BatchAccounts::save([], null);
        $this->pay($this->invoice([[$this->dues, 100]]), 100);

        $this->make()->assertSessionHasErrors('batch');
        $this->assertSame(0, GLBatch::count());
    }

    public function test_payment_methods_can_go_to_their_own_account(): void
    {
        $clearing = $this->account('1060', 'Stripe Clearing', 'asset');
        $this->put('/admin/gl-batch/accounts', ['deposits' => ['default' => $this->bank->id, 'stripe' => $clearing->id, 'cash' => null], 'unassigned' => null])->assertSessionHasNoErrors();
        $this->put('/admin/gl-batch/accounts', ['deposits' => ['default' => $this->dues->id]])->assertSessionHasErrors('deposits.default');
        $invoice = $this->invoice([[$this->dues, 100]]);
        $this->pay($invoice, 70, attributes: ['payment_method' => 'stripe']);
        $this->pay($invoice, 30);

        $this->assertSame(['1000' => 3000, '1060' => 7000, '4000' => -10000], $this->net($this->batch()));
        $this->delete("/admin/chart-of-accounts/{$clearing->id}")->assertSessionHas('error');
    }

    public function test_gifts_without_an_invoice_and_invoices_paid_by_hand_are_included(): void
    {
        $campaign = FundraisingCampaign::create(['name' => 'Roof', 'slug' => 'roof', 'goal_amount' => 1000, 'starts_on' => '2026-01-01', 'status' => 'active', 'gl_account_id' => $this->school->id]);
        $gift = ['campaign_id' => $campaign->id, 'member_id' => $this->member->id, 'method' => 'check', 'received_on' => '2026-12-24'];
        Gift::create($gift + ['amount' => 25]);
        Gift::create($gift + ['amount' => 99, 'settlement_status' => Gift::SETTLEMENT_PENDING]);
        $this->invoice([[$this->dues, 80]], paid: 80);
        // Part typed on the invoice, part a real payment.
        $this->pay($this->invoice([[$this->dues, 50]], paid: 20), 30);

        $this->assertSame(['1000' => 15500, '4000' => -13000, '4100' => -2500], $this->net($this->batch()));
    }

    public function test_a_batch_does_not_change_when_the_records_do(): void
    {
        $invoice = $this->invoice([[$this->dues, 100]]);
        $this->pay($invoice, 100);
        $batch = $this->batch();
        $before = $this->csv($batch);

        $invoice->items()->update(['gl_account_id' => $this->school->id]);

        $this->assertSame($before, $this->csv($batch));
    }

    public function test_an_entered_batch_cannot_be_voided_and_a_voided_one_releases_its_payments(): void
    {
        $this->pay($this->invoice([[$this->dues, 100]]), 100);
        $batch = $this->batch();

        $this->put("/admin/gl-batch/{$batch->id}/posted", ['posted' => true]);
        $this->assertSame('posted', $batch->refresh()->status());
        $this->delete("/admin/gl-batch/{$batch->id}")->assertSessionHasErrors('batch');

        $this->put("/admin/gl-batch/{$batch->id}/posted", ['posted' => false]);
        $this->delete("/admin/gl-batch/{$batch->id}")->assertSessionHasNoErrors();
        $this->assertSame('voided', $batch->refresh()->status());
        $this->get("/admin/gl-batch/{$batch->id}")->assertOk();
        $this->get("/admin/gl-batch/{$batch->id}/quickbooks")->assertNotFound();
        $this->put("/admin/gl-batch/{$batch->id}/posted", ['posted' => true])->assertSessionHasErrors('batch');

        $this->assertSame('GL-00002', $this->batch()->number);
    }

    public function test_the_page_offers_the_next_dates_and_points_out_late_records(): void
    {
        $this->get('/admin/gl-batch')->assertInertia(fn (Assert $page) => $page->component('admin/gl-batch/index')
            ->where('dates', ['start_date' => '2026-11-01', 'end_date' => '2026-11-30']));

        $invoice = $this->invoice([[$this->dues, 100]]);
        $this->pay($invoice, 50);
        $batch = $this->batch('2026-12-01', '2026-12-15');
        $this->pay($invoice, 10, '2026-12-05 00:00:00');

        $this->get('/admin/gl-batch')->assertInertia(fn (Assert $page) => $page
            ->where('dates', ['start_date' => '2026-12-16', 'end_date' => '2026-12-23'])
            ->where('preview.earlier', 1)->where('preview.count', 0)
            ->where('batches.data.0.number', $batch->number));
        $this->get("/admin/gl-batch/{$batch->id}")->assertInertia(fn (Assert $page) => $page->has('entries', 1)->has('accounts', 2));
    }

    public function test_numbers_have_no_gaps_when_the_database_skips_ids(): void
    {
        $this->pay($this->invoice([[$this->dues, 100]]), 100);
        $batch = ['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'total_debits' => 1, 'entry_count' => 1, 'created_by_name' => 'Rivka Office'];
        GLBatch::create($batch + ['number' => 'GL-00007']);
        // Uses up an ID, as a failed attempt does on MySQL and SQL Server.
        GLBatch::create($batch + ['number' => 'GL-SPECIAL']);

        $this->assertSame('GL-00008', $this->batch()->number);
    }

    public function test_bad_dates_and_numbers_are_refused(): void
    {
        $this->pay($this->invoice([[$this->dues, 100]]), 100);

        $this->make('2026-12-10', '2026-12-01')->assertSessionHasErrors('end_date');
        $this->make('2026-12-01', '2026-12-25')->assertSessionHasErrors('end_date');
        $this->make(extra: ['number' => 'has spaces'])->assertSessionHasErrors('number');
        $this->make(extra: ['number' => '2026-12-001'])->assertSessionHasNoErrors();
        $this->make(extra: ['number' => '2026-12-001'])->assertSessionHasErrors('number');
    }

    public function test_more_lines_than_quickbooks_takes_are_refused(): void
    {
        $lines = [];
        for ($i = 0; $i < 500; $i++) {
            $lines[] = [$this->account("5$i", "Fund $i"), 1];
        }
        $invoice = $this->invoice($lines);
        $this->pay($invoice, 500, '2026-12-10 15:00:00');
        $this->pay($invoice, 500, '2026-12-11 15:00:00');

        $this->make()->assertSessionHasErrors('batch');
        $this->make('2026-12-01', '2026-12-10')->assertSessionHasNoErrors();
    }

    public function test_the_details_file_downloads_and_names_are_never_formulas(): void
    {
        $this->member->update(['first_name' => '=1+1', 'last_name' => '']);
        $this->pay($this->invoice([[$this->dues, 100]]), 100);
        $batch = $this->batch();

        $this->get("/admin/gl-batch/{$batch->id}/details")->assertOk()->assertDownload('GL-00001-details.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'gl').'.xlsx';
        file_put_contents($path, \Maatwebsite\Excel\Facades\Excel::raw(new GLBatchExport($batch), Excel::XLSX));
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame([100, 100], [$sheet->getCell('F2')->getValue(), $sheet->getCell('G3')->getValue()]);
        $this->assertSame(['s', '=1+1'], [$sheet->getCell('J2')->getDataType(), $sheet->getCell('J2')->getValue()]);
    }

    public function test_only_finance_staff_get_in(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Gabbai]]));

        $this->get('/admin/gl-batch')->assertForbidden();
        $this->make()->assertForbidden();
    }
}
