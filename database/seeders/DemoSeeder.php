<?php

namespace Database\Seeders;

use App\Exceptions\LibraryRuleException;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\Category;
use App\Models\Fine;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Publisher;
use App\Models\Role;
use App\Models\Shelf;
use App\Models\User;
use App\Services\AlertService;
use App\Services\CirculationService;
use App\Services\FineService;
use App\Services\InventoryService;
use App\Services\ReservationService;
use App\Support\Numbering;
use Carbon\Carbon;
use Faker\Factory;
use Illuminate\Database\Seeder;

/**
 * Sample data: staff for every role, ~120 titles / ~350 copies, ~150 members
 * and ~11 months of borrowing, returns, fines, payments and reservations, all
 * created through the real services so every rule and inventory update applies.
 */
class DemoSeeder extends Seeder
{
    public function run(InventoryService $inventory, CirculationService $circ, FineService $fines,
        ReservationService $reservations, AlertService $alerts): void
    {
        $faker = Factory::create();
        mt_srand(42);
        $faker->seed(42);

        foreach (['librarian' => 'Lara Librarian', 'assistant' => 'Andy Assistant', 'management' => 'Morgan Manager'] as $code => $name) {
            User::firstOrCreate(['username' => $code], ['name' => $name, 'email' => "{$code}@library.local", 'password' => 'password',
                'role_id' => Role::where('code', $code)->value('id')]);
        }
        $staff = User::pluck('id')->all();

        $start = now()->subMonths(11)->startOfMonth()->setTime(9, 0);
        $publishers = collect(['Penguin Random House', 'HarperCollins', 'Oxford University Press', 'Pearson', "O'Reilly Media",
            'MIT Press', 'Rex Book Store', 'Wiley', 'Springer', 'Scholastic'])->map(fn ($p) => Publisher::firstOrCreate(['name' => $p]));
        $categories = Category::all();
        $shelves = Shelf::all();
        $words = ['Principles', 'Introduction', 'Foundations', 'Advanced', 'Modern', 'Essentials', 'Handbook', 'Guide', 'History', 'Theory'];

        // Books and copies, acquired over the period for collection-growth trends.
        for ($i = 0; $i < 120; $i++) {
            $cat = $categories->random();
            $title = $faker->randomElement($words).' of '.ucwords($faker->words(mt_rand(1, 3), true));
            $cost = $faker->randomFloat(2, 150, 2500);
            $acq = $start->copy()->addDays(mt_rand(-200, 300))->min(now());
            $authors = collect(range(1, mt_rand(1, 2)))->map(fn () => $faker->name())->all();
            $book = $inventory->createBook([
                'isbn' => '978'.str_pad((string) mt_rand(0, 9999999999), 10, '0', STR_PAD_LEFT),
                'title' => $title,
                'publisher_id' => $publishers->random()->id,
                'category_id' => $cat->id,
                'shelf_id' => $shelves->random()->id,
                'publication_year' => mt_rand(1985, 2026),
                'edition' => $faker->randomElement(['1st', '2nd', '3rd', null]),
                'language' => 'English',
                'pages' => mt_rand(90, 900),
                'replacement_cost' => $cost,
                'description' => $faker->paragraph(),
            ], $authors, 0, [], $staff[0]);
            $inventory->addCopies($book, mt_rand(1, 5), ['acquisition_date' => $acq->toDateString(), 'acquisition_cost' => $cost], $staff[0]);
        }

        // Members across all types.
        $types = MembershipType::all()->keyBy('code');
        $weights = ['STU' => 60, 'FAC' => 15, 'EMP' => 15, 'EXT' => 10];
        for ($i = 0; $i < 150; $i++) {
            $code = $this->weighted($weights);
            $joined = $start->copy()->addDays(mt_rand(-120, 250))->min(now()->subDays(5));
            Member::create([
                'member_code' => Numbering::memberCode(),
                'membership_type_id' => $types[$code]->id,
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'id_number' => $code === 'EXT' ? null : strtoupper($code).'-'.mt_rand(10000, 99999),
                'email' => "member{$i}@example.com",
                'phone' => $faker->numerify('09#########'),
                'address' => $faker->address(),
                'department' => $faker->randomElement(['Engineering', 'Arts', 'Science', 'Business', 'Education', null]),
                'joined_at' => $joined->toDateString(),
                'expires_at' => now()->addDays(mt_rand(-20, 400))->toDateString(),
                'status' => mt_rand(1, 100) <= 4 ? Member::SUSPENDED : Member::ACTIVE,
            ]);
        }
        // Keep memberships valid during the simulated history, then restore realistic expiries at the end.
        $finalExpiry = Member::pluck('expires_at', 'id');
        Member::query()->update(['expires_at' => now()->addYears(2)->toDateString()]);

        $members = Member::where('status', Member::ACTIVE)->pluck('id')->all();
        $popular = Book::inRandomOrder()->limit(25)->pluck('id')->all();

        // Day-by-day simulation.
        for ($day = $start->copy(); $day->lte(now()->startOfDay()); $day->addDay()) {
            if ($day->isSunday()) {
                continue;
            }
            $at = fn () => $day->copy()->setTime(mt_rand(8, 16), mt_rand(0, 59))->min(now()->subMinute());
            $daysLeft = now()->startOfDay()->diffInDays($day->copy()->startOfDay(), true);

            // Returns: loans due around today, some late.
            $due = BorrowingDetail::where('status', BorrowingDetail::BORROWED)->where('borrowed_at', '<', $day)
                ->where('due_date', '<=', $day->copy()->addDays(3))->inRandomOrder()->limit(14)->get();
            foreach ($due as $loan) {
                // Some borrowers are forgetful; recent ones stay overdue so today's picture has overdue loans.
                $forgetful = $loan->id % 6 === 0;
                if ($forgetful && ($daysLeft < 40 || $loan->due_date->gt($day->copy()->subDays(25)))) {
                    continue;
                }
                if (mt_rand(1, 100) <= 70 || $loan->due_date->lt($day->copy()->subDays(mt_rand(1, 20)))) {
                    $r = mt_rand(1, 1000);
                    $cond = $r <= 965 ? 'good' : ($r <= 980 ? 'damaged' : ($r <= 993 ? 'for_repair' : 'lost'));
                    try {
                        $circ->returnItems([$loan->id => ['condition' => $cond]], $staff[array_rand($staff)], null, $at());
                    } catch (LibraryRuleException) {
                    }
                }
            }

            // Repairs come back to the shelf after a while.
            BookCopy::whereIn('status', [BookCopy::FOR_REPAIR])->where('updated_at', '<', now())->inRandomOrder()->limit(mt_rand(0, 1))->get()
                ->each(fn ($c) => mt_rand(1, 6) === 1 && $inventory->setCopyStatus($c, BookCopy::AVAILABLE, 'Repaired', $staff[0], $at()));

            // Payments for some outstanding fines.
            foreach (Fine::whereIn('status', [Fine::UNPAID, Fine::PARTIAL])->where('assessed_on', '<', $day->copy()->subDays(3))
                ->inRandomOrder()->limit(mt_rand(0, 2))->get() as $fine) {
                $bal = $fine->balance();
                $amt = mt_rand(1, 100) <= 75 ? $bal : round($bal / 2, 2);
                try {
                    $fines->pay($fine->member, $amt, array_rand(\App\Models\FinePayment::METHODS), null, null, [$fine->id], $staff[array_rand($staff)], $at());
                } catch (LibraryRuleException) {
                }
            }

            // Checkouts.
            $n = mt_rand(4, 12) + ($day->isSaturday() ? -3 : 0);
            for ($k = 0; $k < $n; $k++) {
                $member = Member::find($members[array_rand($members)]);
                $bookId = mt_rand(1, 100) <= 45 ? $popular[array_rand($popular)] : null;
                $q = BookCopy::where('status', BookCopy::AVAILABLE)->where('is_active', true)->where('acquisition_date', '<=', $day);
                $bookId ? $q->where('book_id', $bookId) : $q->inRandomOrder();
                $copies = $q->limit(mt_rand(1, 2))->pluck('barcode')->all();
                if (! $copies) {
                    if ($bookId && mt_rand(1, 3) === 1) {
                        try {
                            $reservations->reserve($member, Book::find($bookId), $staff[array_rand($staff)], $at());
                        } catch (LibraryRuleException) {
                        }
                    }

                    continue;
                }
                try {
                    $circ->checkout($member, $copies, $staff[array_rand($staff)], null, $at());
                } catch (LibraryRuleException) {
                }
            }

            // Members collect ready reservations.
            foreach (\App\Models\Reservation::with('copy', 'member')->where('status', 'ready')->where('ready_at', '<', $day)->limit(5)->get() as $res) {
                if (mt_rand(1, 100) <= 75) {
                    try {
                        $circ->checkout($res->member, [$res->copy->barcode], $staff[array_rand($staff)], null, $at());
                    } catch (LibraryRuleException) {
                    }
                }
            }
            $reservations->processExpirations($day->copy()->setTime(18, 0));
        }

        foreach ($finalExpiry as $id => $exp) {
            Member::whereKey($id)->update(['expires_at' => $exp]);
        }
        // History-time alerts are stale; start the alert inbox fresh.
        \App\Models\Alert::query()->update(['read_at' => now()]);
        \App\Models\Alert::whereIn('type', ['due_soon', 'overdue', 'membership_expiring', 'unpaid_fines', 'low_inventory', 'high_demand'])->delete();
        $alerts->generate();
    }

    protected function weighted(array $weights): string
    {
        $r = mt_rand(1, array_sum($weights));
        foreach ($weights as $k => $w) {
            if (($r -= $w) <= 0) {
                return $k;
            }
        }

        return array_key_first($weights);
    }
}
