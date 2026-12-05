<?php

namespace Tests\Feature;

use App\Exceptions\LibraryRuleException;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\Fine;
use App\Models\Reservation;
use App\Services\CirculationService;
use App\Services\FineService;
use App\Services\ReservationService;

class ReservationFineTest extends LibraryTestCase
{
    public function test_reservation_queue_holds_returned_copy_for_first_member(): void
    {
        $circ = app(CirculationService::class);
        $res = app(ReservationService::class);
        [$book, $c] = $this->book(1);
        $borrower = $this->member();
        $first = $this->member();
        $second = $this->member();
        $circ->checkout($borrower, [$c[0]->barcode], $this->admin->id);

        $r1 = $res->reserve($first, $book, $this->admin->id, now()->subMinutes(5));
        $r2 = $res->reserve($second, $book, $this->admin->id);
        $this->assertSame(2, $r2->queuePosition());

        $circ->returnItems([BorrowingDetail::first()->id => ['condition' => 'good']], $this->admin->id);
        $this->assertSame(BookCopy::ON_HOLD, $c[0]->fresh()->status);
        $this->assertSame(Reservation::READY, $r1->fresh()->status);
        $this->assertTrue(Alert::where('type', 'reservation_ready')->where('member_id', $first->id)->exists());

        // Someone else cannot take the held copy.
        try {
            $circ->checkout($second, [$c[0]->barcode], $this->admin->id);
            $this->fail('Hold not enforced');
        } catch (LibraryRuleException) {
        }
        $circ->checkout($first, [$c[0]->barcode], $this->admin->id);
        $this->assertSame(Reservation::FULFILLED, $r1->fresh()->status);
    }

    public function test_cannot_reserve_when_copy_available_and_expired_hold_passes_on(): void
    {
        $circ = app(CirculationService::class);
        $res = app(ReservationService::class);
        [$book, $c] = $this->book(1);
        try {
            $res->reserve($this->member(), $book, $this->admin->id);
            $this->fail('Should require unavailable book');
        } catch (LibraryRuleException) {
        }
        $circ->checkout($this->member(), [$c[0]->barcode], $this->admin->id);
        $a = $res->reserve($this->member(), $book, $this->admin->id, now()->subMinute());
        $b = $res->reserve($this->member(), $book, $this->admin->id);
        $circ->returnItems([BorrowingDetail::first()->id => ['condition' => 'good']], $this->admin->id);
        $res->processExpirations(now()->addDays(10));
        $this->assertSame(Reservation::EXPIRED, $a->fresh()->status);
        $this->assertSame(Reservation::READY, $b->fresh()->status);
    }

    public function test_partial_and_full_payments_allocate_oldest_first_and_block_overpayment(): void
    {
        $fines = app(FineService::class);
        $m = $this->member();
        $f1 = $fines->assess($m, 'other', 100, 'one', $this->admin->id, now()->subDays(2));
        $f2 = $fines->assess($m, 'other', 50, 'two', $this->admin->id, now());

        $p = $fines->pay($m, 120, 'cash', null, null, null, $this->admin->id);
        $this->assertSame(Fine::PAID, $f1->fresh()->status);
        $this->assertSame(Fine::PARTIAL, $f2->fresh()->status);
        $this->assertEquals(30.0, $m->outstandingBalance());

        try {
            $fines->pay($m, 31, 'cash', null, null, null, $this->admin->id);
            $this->fail('Overpayment allowed');
        } catch (LibraryRuleException) {
        }

        $fines->reversePayment($p, 'Bounced', $this->admin->id);
        $this->assertEquals(150.0, $m->outstandingBalance());
        $this->assertSame('reversed', $p->fresh()->status);

        $fines->waive($f2->fresh(), 50, 'Goodwill', $this->admin->id);
        $this->assertSame(Fine::WAIVED, $f2->fresh()->status);
    }

    public function test_audit_log_records_changes_and_is_append_only(): void
    {
        $m = $this->member();
        $m->update(['phone' => '0999']);
        $log = AuditLog::where('auditable_type', 'Member')->where('event', 'updated')->latest('id')->first();
        $this->assertSame('0999', $log->new_values['phone']);
        $this->assertSame($this->admin->id, $log->user_id);
        $this->expectException(\RuntimeException::class);
        $log->update(['description' => 'tamper']);
    }
}
