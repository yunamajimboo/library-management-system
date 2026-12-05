<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100)->unique();
            $table->unsignedSmallInteger('max_books')->default(3);
            $table->unsignedSmallInteger('loan_days')->default(14);
            $table->unsignedSmallInteger('max_renewals')->default(1);
            $table->unsignedSmallInteger('max_reservations')->default(3);
            $table->unsignedSmallInteger('validity_months')->default(12);
            $table->decimal('fine_per_day', 10, 2)->nullable();       // null = use system default
            $table->unsignedSmallInteger('grace_days')->nullable();   // null = use system default
            $table->decimal('membership_fee', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('member_code', 20)->unique();      // auto: MEM-000001
            $table->foreignId('membership_type_id')->constrained('membership_types')->restrictOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('id_number', 50)->nullable();       // student / employee number
            $table->string('email')->nullable()->unique();
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->string('department', 100)->nullable();
            $table->date('joined_at');
            $table->date('expires_at');
            $table->string('status', 20)->default('active');   // active, suspended, inactive
            $table->string('status_reason')->nullable();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['last_name', 'first_name']);
            $table->index('status');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
        Schema::dropIfExists('membership_types');
    }
};
