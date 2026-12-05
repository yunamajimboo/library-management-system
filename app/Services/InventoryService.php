<?php

namespace App\Services;

use App\Exceptions\LibraryRuleException;
use App\Models\AuditLog;
use App\Models\Author;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Reservation;
use App\Support\Numbering;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    public function __construct(protected ReservationService $reservations) {}

    public function createBook(array $data, string|array|null $authors, int $copies, array $copyAttrs, ?int $userId): Book
    {
        return DB::transaction(function () use ($data, $authors, $copies, $copyAttrs, $userId) {
            $data['isbn'] = Book::normalizeIsbn($data['isbn'] ?? null);
            $book = Book::create($data + ['book_code' => Numbering::bookCode(), 'created_by' => $userId, 'updated_by' => $userId]);
            $this->syncAuthors($book, $authors);
            if ($copies > 0) {
                $this->addCopies($book, $copies, $copyAttrs, $userId);
            }

            return $book;
        });
    }

    public function syncAuthors(Book $book, string|array|null $authors): void
    {
        $ids = Author::resolveNames($authors);
        $sync = [];
        foreach ($ids as $i => $id) {
            $sync[$id] = ['position' => $i + 1];
        }
        $book->authors()->sync($sync);
    }

    /** Adds $count physical copies with auto-generated accession numbers (barcode = accession number unless given). */
    public function addCopies(Book $book, int $count, array $attrs, ?int $userId): array
    {
        if ($count < 1 || $count > 500) {
            throw new LibraryRuleException('Number of copies must be between 1 and 500.');
        }

        return DB::transaction(function () use ($book, $count, $attrs, $userId) {
            $created = [];
            for ($i = 0; $i < $count; $i++) {
                $acc = Numbering::accession();
                $copy = BookCopy::create([
                    'book_id' => $book->id,
                    'accession_number' => $acc,
                    'barcode' => $acc,
                    'shelf_id' => $attrs['shelf_id'] ?? $book->shelf_id,
                    'status' => BookCopy::AVAILABLE,
                    'condition' => 'good',
                    'acquisition_date' => $attrs['acquisition_date'] ?? now()->toDateString(),
                    'acquisition_cost' => $attrs['acquisition_cost'] ?? $book->replacement_cost,
                    'acquisition_source' => $attrs['acquisition_source'] ?? 'purchase',
                    'notes' => $attrs['notes'] ?? null,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
                $created[] = $copy;
                // A new copy serves the reservation queue first.
                $this->reservations->releaseHeldCopy(BookCopy::lockForUpdate()->find($copy->id), now());
            }
            AuditLog::record('copies_added', $book, "Added {$count} copy/copies to {$book->book_code}", null,
                ['accession_numbers' => collect($created)->pluck('accession_number')->all()]);

            return $created;
        });
    }

    /** Manual inventory adjustment (damaged, lost, repair, withdrawn, back to available). */
    public function setCopyStatus(BookCopy $copy, string $status, ?string $reason, ?int $userId, ?Carbon $at = null): BookCopy
    {
        $at ??= now();
        if (! in_array($status, BookCopy::MANUAL_STATUSES, true)) {
            throw new LibraryRuleException('That status can only be set through circulation.');
        }

        return DB::transaction(function () use ($copy, $status, $reason, $userId, $at) {
            $copy = BookCopy::lockForUpdate()->findOrFail($copy->id);
            if ($copy->status === BookCopy::BORROWED) {
                throw new LibraryRuleException('This copy is on loan. Process a return (marking it lost or damaged) instead.');
            }
            if ($copy->status === BookCopy::ON_HOLD) {
                throw new LibraryRuleException('This copy is on hold for a reservation. Cancel the reservation first.');
            }
            $old = $copy->status;
            $copy->update([
                'status' => $status,
                'condition' => $status === BookCopy::DAMAGED ? 'damaged' : ($status === BookCopy::AVAILABLE ? 'good' : $copy->condition),
                'is_active' => $status !== BookCopy::WITHDRAWN,
                'updated_by' => $userId,
            ]);
            AuditLog::record('inventory_adjusted', $copy, "{$copy->accession_number}: {$old} → {$status}".($reason ? " ({$reason})" : ''),
                ['status' => $old], ['status' => $status, 'reason' => $reason]);
            if ($status === BookCopy::AVAILABLE) {
                $this->reservations->releaseHeldCopy($copy, $at);
            }

            return $copy;
        });
    }
}
