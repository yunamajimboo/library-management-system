<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->string('name', 100)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('authors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->text('bio')->nullable();
            $table->timestamps();
        });

        Schema::create('publishers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('address')->nullable();
            $table->string('contact')->nullable();
            $table->timestamps();
        });

        // Physical locations: library section / shelf / rack.
        Schema::create('shelves', function (Blueprint $table) {
            $table->id();
            $table->string('location', 100);
            $table->string('shelf_number', 20);
            $table->string('rack_number', 20);
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['location', 'shelf_number', 'rack_number']);
        });

        // Bibliographic record (title level).
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('book_code', 20)->unique();        // auto: BK-000001
            $table->string('isbn', 20)->nullable()->unique();  // normalised, digits/X only
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->foreignId('publisher_id')->nullable()->constrained('publishers')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('shelf_id')->nullable()->constrained('shelves')->restrictOnDelete(); // default location for new copies
            $table->unsignedSmallInteger('publication_year')->nullable();
            $table->string('edition', 50)->nullable();
            $table->string('language', 50)->nullable();
            $table->unsignedInteger('pages')->nullable();
            $table->text('description')->nullable();
            $table->string('cover_path')->nullable();
            $table->decimal('replacement_cost', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index('title');
            $table->index(['category_id', 'is_active']);
        });

        Schema::create('author_book', function (Blueprint $table) {
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('authors')->restrictOnDelete();
            $table->unsignedTinyInteger('position')->default(1);
            $table->primary(['book_id', 'author_id']);
        });

        // Individual physical copies. Every circulation record references one of these.
        Schema::create('book_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->restrictOnDelete();
            $table->string('accession_number', 30)->unique();  // auto: ACC-000001
            $table->string('barcode', 50)->unique();
            $table->foreignId('shelf_id')->nullable()->constrained('shelves')->restrictOnDelete();
            // available, borrowed, on_hold, damaged, lost, for_repair, withdrawn
            $table->string('status', 20)->default('available');
            $table->string('condition', 20)->default('good');  // good, fair, damaged
            $table->date('acquisition_date')->nullable();
            $table->decimal('acquisition_cost', 12, 2)->nullable();
            $table->string('acquisition_source', 30)->default('purchase'); // purchase, donation, transfer
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['book_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_copies');
        Schema::dropIfExists('author_book');
        Schema::dropIfExists('books');
        Schema::dropIfExists('shelves');
        Schema::dropIfExists('publishers');
        Schema::dropIfExists('authors');
        Schema::dropIfExists('categories');
    }
};
