<?php

namespace Tests\Feature;

use App\Exceptions\LibraryRuleException;
use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\BorrowingTransaction;
use App\Models\Fine;
use App\Models\SystemSetting;
use App\Services\CirculationService;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

class CirculationTest extends LibraryTestCase
{
    protected CirculationService $circ;

    protected function setUp(): void
    {
        parent::setUp();
        $this->circ = app(CirculationService::class);
    }

    public function test_checkout_multiple_books_updates_inventory_and_due_date(): void
    {
        $m = $this->member('STU');
        [, $a] = $this->book(1);
        [, $b] = $this->book(1);
        $txn = $this->circ->checkout($m, [$a[0]->barcode, $b[0]->barcode], $this->admin->id);

        $this->assertCount(2, $txn->details);
        $this->assertSame(BookCopy::BORROWED, $a[0]->fresh()->status);
        $this->assertSame(today()->addDays(14)->toDateString(), $txn->details[0]->due_date->toDateString());
        $this->assertSame('open', $txn->status);
    }

    public function test_cannot_borrow_unavailable_copy_or_same_copy_twice(): void
    {
        [, $c] = $this->book(1);
        $this->circ->checkout($this->member(), [$c[0]->barcode], $this->admin->id);
        $this->expectException(LibraryRuleException::class);
        $this->circ->checkout($this->member(), [$c[0]->barcode], $this->admin->id);
    }

    public function test_database_prevents_two_open_loans_for_one_copy(): void
    {
        [, $c] = $this->book(1);
        $txn = $this->circ->checkout($this->member(), [$c[0]->barcode], $this->admin->id);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('borrowing_details')->insert(['borrowing_transaction_id' => $txn->id, 'book_copy_id' => $c[0]->id, 'member_id' => $txn->member_id,
            'borrowed_at' => now(), 'due_date' => today(), 'status' => 'borrowed', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_borrowing_limit_per_membership_type(): void
    {
        $m = $this->member('EXT'); // max 2
        [, $c] = $this->book(3);
        try {
            $this->circ->checkout($m, collect($c)->pluck('barcode')->all(), $this->admin->id);
            $this->fail('Limit not enforced');
        } catch (LibraryRuleException $e) {
            $this->assertStringContainsString('limit', implode(' ', $e->errors));
        }
        $this->assertSame(0, BorrowingDetail::count());
        $this->assertSame(BookCopy::AVAILABLE, $c[0]->fresh()->status); // nothing partially saved
    }

    public function test_overdue_books_and_unpaid_fines_block_borrowing(): void
    {
        $m = $this->member();
        [, $c] = $this->book(2);
        $this->circ->checkout($m, [$c[0]->barcode], $this->admin->id, null, now()->subDays(30));
        try {
            $this->circ->checkout($m, [$c[1]->barcode], $this->admin->id);
            $this->fail('Overdue not enforced');
        } catch (LibraryRuleException $e) {
            $this->assertStringContainsString('overdue', implode(' ', $e->errors));
        }
        $loan = BorrowingDetail::first();
        $this->circ->returnItems([$loan->id => ['condition' => 'good']], $this->admin->id);
        $this->assertGreaterThan(0, $m->outstandingBalance());
        $this->expectException(LibraryRuleException::class);
        $this->circ->checkout($m, [$c[1]->barcode], $this->admin->id);
    }

    public function test_suspended_and_expired_members_cannot_borrow(): void
    {
        [, $c] = $this->book(1);
        foreach ([$this->member('STU', ['status' => 'suspended']), $this->member('STU', ['expires_at' => today()->subDay()])] as $m) {
            try {
                $this->circ->checkout($m, [$c[0]->barcode], $this->admin->id);
                $this->fail('Should be blocked');
            } catch (LibraryRuleException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_return_calculates_overdue_fine_with_grace_period(): void
    {
        // Student: 14 days, system fine 5/day, grace 1 day. Borrowed 20 days ago => 6 days overdue, 5 chargeable = 25.
        $m = $this->member();
        [, $c] = $this->book(1, 1000);
        $this->circ->checkout($m, [$c[0]->barcode], $this->admin->id, null, now()->subDays(20));
        $rtn = $this->circ->returnItems([BorrowingDetail::first()->id => ['condition' => 'good']], $this->admin->id);

        $d = $rtn->details->first();
        $this->assertSame(6, $d->overdue_days);
        $this->assertSame(5, $d->chargeable_days);
        $this->assertEquals(25.00, (float) $d->overdue_fine);
        $this->assertEquals(25.00, $m->outstandingBalance());
        $this->assertSame(BookCopy::AVAILABLE, $c[0]->fresh()->status);
    }

    public function test_fine_rate_changes_in_settings_are_used(): void
    {
        SystemSetting::where('key', 'fine_per_day')->update(['value' => '10']);
        SystemSetting::where('key', 'grace_days')->update(['value' => '0']);
        Settings::flush();
        $m = $this->member();
        [, $c] = $this->book(1, 1000);
        $this->circ->checkout($m, [$c[0]->barcode], $this->admin->id, null, now()->subDays(17)); // 3 days overdue
        $rtn = $this->circ->returnItems([BorrowingDetail::first()->id => ['condition' => 'good']], $this->admin->id);
        $this->assertEquals(30.00, (float) $rtn->total_charges);
    }

    public function test_lost_and_damaged_returns_update_copy_and_charge(): void
    {
        $m = $this->member('FAC');
        [, $c] = $this->book(2, 800);
        $this->circ->checkout($m, collect($c)->pluck('barcode')->all(), $this->admin->id);
        $ids = BorrowingDetail::orderBy('id')->pluck('id');
        $rtn = $this->circ->returnItems([$ids[0] => ['condition' => 'lost'], $ids[1] => ['condition' => 'damaged', 'charge' => 120]], $this->admin->id);

        $this->assertSame(BookCopy::LOST, $c[0]->fresh()->status);
        $this->assertSame(BookCopy::DAMAGED, $c[1]->fresh()->status);
        $this->assertSame('lost', BorrowingDetail::find($ids[0])->status);
        // lost = 800 replacement + 50 processing; damaged = override 120
        $this->assertEquals(970.00, (float) $rtn->total_charges);
        $this->assertSame(2, Fine::whereIn('type', ['lost', 'damaged'])->count());
    }

    public function test_partial_return_keeps_transaction_partially_open(): void
    {
        $m = $this->member('FAC');
        [, $c] = $this->book(2);
        $txn = $this->circ->checkout($m, collect($c)->pluck('barcode')->all(), $this->admin->id);
        $this->circ->returnItems([$txn->details[0]->id => ['condition' => 'good']], $this->admin->id);
        $this->assertSame(BorrowingTransaction::PARTIAL, $txn->fresh()->status);
        $this->circ->returnItems([$txn->details[1]->id => ['condition' => 'good']], $this->admin->id);
        $this->assertSame(BorrowingTransaction::CLOSED, $txn->fresh()->status);
    }

    public function test_cannot_return_a_loan_twice(): void
    {
        [, $c] = $this->book(1);
        $txn = $this->circ->checkout($this->member(), [$c[0]->barcode], $this->admin->id);
        $this->circ->returnItems([$txn->details[0]->id => ['condition' => 'good']], $this->admin->id);
        $this->expectException(LibraryRuleException::class);
        $this->circ->returnItems([$txn->details[0]->id => ['condition' => 'good']], $this->admin->id);
    }

    public function test_cancel_checkout_restores_inventory_and_keeps_history(): void
    {
        [, $c] = $this->book(1);
        $txn = $this->circ->checkout($this->member(), [$c[0]->barcode], $this->admin->id);
        $this->circ->cancel($txn, 'Scanned wrong book', $this->admin->id);
        $this->assertSame(BookCopy::AVAILABLE, $c[0]->fresh()->status);
        $this->assertSame('cancelled', $txn->fresh()->status);
        $this->assertSame(1, BorrowingDetail::where('status', 'cancelled')->count());
    }

    public function test_renewal_rules(): void
    {
        $m = $this->member(); // 1 renewal
        [$book, $c] = $this->book(1);
        $txn = $this->circ->checkout($m, [$c[0]->barcode], $this->admin->id, null, now()->subDays(5));
        $d = $this->circ->renew($txn->details[0], $this->admin->id);
        $this->assertSame(today()->addDays(14)->toDateString(), $d->due_date->toDateString());
        $this->expectException(LibraryRuleException::class);
        $this->circ->renew($d, $this->admin->id);
    }

    public function test_historical_records_cannot_be_deleted(): void
    {
        [, $c] = $this->book(1);
        $txn = $this->circ->checkout($this->member(), [$c[0]->barcode], $this->admin->id);
        $this->expectException(\RuntimeException::class);
        $txn->delete();
    }
}
