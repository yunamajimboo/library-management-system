<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('borrowing_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_no', 30)->unique();   // BRW-2026-000001
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->dateTime('borrowed_at');
            // open, partial (some items returned), closed, cancelled
            $table->string('status', 20)->default('open');
            $table->string('notes')->nullable();
            $table->foreignId('processed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->index('borrowed_at');
            $table->index(['member_id', 'status']);
        });

        Schema::create('borrowing_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrowing_transaction_id')->constrained('borrowing_transactions')->restrictOnDelete();
            $table->foreignId('book_copy_id')->constrained('book_copies')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete(); // denormalised for fast member queries
            $table->dateTime('borrowed_at');
            $table->date('due_date');
            $table->dateTime('returned_at')->nullable();
            // borrowed, returned, lost, cancelled
            $table->string('status', 20)->default('borrowed');
            $table->unsignedSmallInteger('renewal_count')->default(0);
            // Generated column: set only while a copy is out, so a copy can never be on two open loans.
            $table->unsignedBigInteger('active_copy_id')->nullable()
                ->storedAs("CASE WHEN status = 'borrowed' THEN book_copy_id ELSE NULL END");
            $table->timestamps();
            $table->unique('active_copy_id');
            $table->index(['status', 'due_date']);
            $table->index('borrowed_at');
            $table->index('returned_at');
            $table->index(['member_id', 'status']);
        });

        Schema::create('return_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 30)->unique();        // RTN-2026-000001
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->dateTime('returned_at');
            $table->decimal('total_charges', 12, 2)->default(0);
            $table->string('notes')->nullable();
            $table->foreignId('processed_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index('returned_at');
        });

        Schema::create('return_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_transaction_id')->constrained('return_transactions')->restrictOnDelete();
            $table->foreignId('borrowing_detail_id')->unique()->constrained('borrowing_details')->restrictOnDelete();
            $table->foreignId('book_copy_id')->constrained('book_copies')->restrictOnDelete();
            $table->string('condition', 20);                  // good, damaged, lost, for_repair
            $table->unsignedInteger('overdue_days')->default(0);
            $table->unsignedInteger('chargeable_days')->default(0);
            $table->decimal('overdue_fine', 12, 2)->default(0);
            $table->decimal('condition_charge', 12, 2)->default(0);
            $table->string('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reservation_no', 30)->unique();   // RSV-2026-000001
            $table->foreignId('book_id')->constrained('books')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->dateTime('reserved_at');
            $table->date('expires_at');                        // stop waiting after this date
            // pending (in queue), ready (copy on hold), fulfilled, cancelled, expired
            $table->string('status', 20)->default('pending');
            $table->foreignId('book_copy_id')->nullable()->constrained('book_copies')->restrictOnDelete();
            $table->dateTime('ready_at')->nullable();
            $table->dateTime('hold_until')->nullable();
            $table->dateTime('notified_at')->nullable();
            $table->foreignId('borrowing_detail_id')->nullable()->constrained('borrowing_details')->restrictOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['book_id', 'status', 'reserved_at']);
            $table->index(['member_id', 'status']);
        });

        Schema::create('fines', function (Blueprint $table) {
            $table->id();
            $table->string('fine_no', 30)->unique();          // FIN-2026-000001
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->foreignId('borrowing_detail_id')->nullable()->constrained('borrowing_details')->restrictOnDelete();
            $table->foreignId('return_detail_id')->nullable()->constrained('return_details')->restrictOnDelete();
            $table->string('type', 20);                        // overdue, damaged, lost, other
            $table->string('description')->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->decimal('amount_waived', 12, 2)->default(0);
            // unpaid, partial, paid, waived, cancelled
            $table->string('status', 20)->default('unpaid');
            $table->date('assessed_on');
            $table->string('adjust_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('adjusted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['member_id', 'status']);
            $table->index(['status', 'assessed_on']);
            $table->index('type');
        });

        Schema::create('fine_payments', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no', 30)->unique();       // OR-2026-000001
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->dateTime('paid_at');
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->default('cash');     // cash, card, bank_transfer, e_wallet, other
            $table->string('reference', 100)->nullable();
            $table->string('notes')->nullable();
            $table->string('status', 20)->default('valid');    // valid, reversed
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->timestamps();
            $table->index('paid_at');
            $table->index(['member_id', 'status']);
        });

        // A payment can settle several fines; a fine can be paid in several instalments.
        Schema::create('fine_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fine_payment_id')->constrained('fine_payments')->restrictOnDelete();
            $table->foreignId('fine_id')->constrained('fines')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['fine_payment_id', 'fine_id']);
        });

        // In-app alerts (and record of e-mails sent to members).
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);       // due_soon, overdue, reservation_ready, membership_expiring, unpaid_fines, low_inventory, high_demand
            $table->string('severity', 10)->default('info'); // info, warning, danger
            $table->string('title');
            $table->text('message');
            $table->foreignId('member_id')->nullable()->constrained('members')->restrictOnDelete();
            $table->foreignId('book_id')->nullable()->constrained('books')->restrictOnDelete();
            $table->string('url')->nullable();
            $table->string('dedupe_key', 150)->unique();
            $table->dateTime('emailed_at')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['read_at', 'created_at']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('fine_payment_allocations');
        Schema::dropIfExists('fine_payments');
        Schema::dropIfExists('fines');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('return_details');
        Schema::dropIfExists('return_transactions');
        Schema::dropIfExists('borrowing_details');
        Schema::dropIfExists('borrowing_transactions');
    }
};
