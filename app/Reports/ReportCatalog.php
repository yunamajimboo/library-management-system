<?php

namespace App\Reports;

use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\Fine;
use App\Models\Member;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every report: metadata + a rows() builder. Rows are arrays keyed by column; "_url" is the drill-down link.
 * Column spec: ['label' => .., 'type' => text|int|money|date|pct, 'sum' => bool]
 */
class ReportCatalog
{
    public const GROUPS = [
        'inventory' => 'Inventory reports',
        'circulation' => 'Circulation reports',
        'members' => 'Member reports',
        'financial' => 'Financial reports',
        'management' => 'Management reports',
    ];

    public static function all(): array
    {
        $i = fn ($label, $sum = true) => ['label' => $label, 'type' => 'int', 'sum' => $sum];
        $m = fn ($label, $sum = true) => ['label' => $label, 'type' => 'money', 'sum' => $sum];
        $t = fn ($label) => ['label' => $label, 'type' => 'text'];
        $d = fn ($label) => ['label' => $label, 'type' => 'date'];

        return [
            // A. Inventory
            'inventory' => ['group' => 'inventory', 'title' => 'Complete book inventory', 'dates' => false, 'groupable' => ['category', 'publisher'],
                'desc' => 'Every title with copy counts by status.',
                'columns' => ['code' => $t('Book ID'), 'title' => $t('Title'), 'authors' => $t('Authors'), 'isbn' => $t('ISBN'), 'category' => $t('Category'),
                    'publisher' => $t('Publisher'), 'total' => $i('Copies'), 'available' => $i('Available'), 'borrowed' => $i('Borrowed'),
                    'on_hold' => $i('On hold'), 'damaged' => $i('Damaged'), 'repair' => $i('For repair'), 'lost' => $i('Lost')]],
            'available' => ['group' => 'inventory', 'title' => 'Available books', 'dates' => false, 'groupable' => ['category', 'location'],
                'desc' => 'Copies on the shelf and ready to lend.',
                'columns' => ['accession' => $t('Accession no.'), 'title' => $t('Title'), 'authors' => $t('Authors'), 'category' => $t('Category'), 'location' => $t('Location'), 'copies' => $i('Copies')]],
            'borrowed' => ['group' => 'inventory', 'title' => 'Borrowed books', 'dates' => false, 'groupable' => ['category', 'member_type'],
                'desc' => 'Copies currently out on loan.',
                'columns' => ['accession' => $t('Accession no.'), 'title' => $t('Title'), 'category' => $t('Category'), 'member' => $t('Borrower'),
                    'member_type' => $t('Member type'), 'borrowed' => $d('Borrowed'), 'due' => $d('Due'), 'copies' => $i('Copies')]],
            'damaged' => ['group' => 'inventory', 'title' => 'Damaged books', 'dates' => false, 'groupable' => ['status', 'category'],
                'desc' => 'Copies marked damaged or for repair.',
                'columns' => ['accession' => $t('Accession no.'), 'title' => $t('Title'), 'category' => $t('Category'), 'status' => $t('Status'),
                    'since' => $d('Status since'), 'location' => $t('Location'), 'value' => $m('Replacement cost'), 'copies' => $i('Copies')]],
            'lost' => ['group' => 'inventory', 'title' => 'Lost books', 'dates' => false, 'groupable' => ['category'],
                'desc' => 'Copies recorded as lost.',
                'columns' => ['accession' => $t('Accession no.'), 'title' => $t('Title'), 'category' => $t('Category'), 'since' => $d('Lost since'),
                    'last_borrower' => $t('Last borrower'), 'value' => $m('Replacement cost'), 'copies' => $i('Copies')]],
            'by_category' => ['group' => 'inventory', 'title' => 'Books by category', 'dates' => false, 'groupable' => [],
                'desc' => 'Titles, copies, availability and value per category.',
                'columns' => ['category' => $t('Category'), 'titles' => $i('Titles'), 'copies' => $i('Copies'), 'available' => $i('Available'),
                    'borrowed' => $i('Borrowed'), 'unavailable' => $i('Damaged / lost / repair'), 'value' => $m('Acquisition value')]],
            'by_author_publisher' => ['group' => 'inventory', 'title' => 'Books by author and publisher', 'dates' => false, 'groupable' => ['author', 'publisher'],
                'desc' => 'One row per author and title, groupable by author or publisher.',
                'columns' => ['author' => $t('Author'), 'publisher' => $t('Publisher'), 'title' => $t('Title'), 'year' => $t('Year'), 'copies' => $i('Copies')]],
            'valuation' => ['group' => 'inventory', 'title' => 'Inventory valuation', 'dates' => false, 'groupable' => ['category'], 'financial' => true,
                'desc' => 'Acquisition cost and replacement value of copies in the collection (lost and withdrawn excluded).',
                'columns' => ['code' => $t('Book ID'), 'title' => $t('Title'), 'category' => $t('Category'), 'copies' => $i('Copies'),
                    'cost' => $m('Acquisition cost'), 'replacement' => $m('Replacement value')]],

            // B. Circulation
            'daily_borrowing' => ['group' => 'circulation', 'title' => 'Daily borrowing', 'dates' => 'month', 'groupable' => [],
                'desc' => 'Books borrowed per day.', 'columns' => ['date' => $d('Date'), 'transactions' => $i('Transactions'), 'books' => $i('Books borrowed'), 'members' => $i('Members', false)]],
            'monthly_borrowing' => ['group' => 'circulation', 'title' => 'Monthly borrowing', 'dates' => 'year', 'groupable' => [],
                'desc' => 'Books borrowed per month.', 'columns' => ['month' => $t('Month'), 'transactions' => $i('Transactions'), 'books' => $i('Books borrowed'), 'members' => $i('Members', false)]],
            'daily_returning' => ['group' => 'circulation', 'title' => 'Daily returning', 'dates' => 'month', 'groupable' => [],
                'desc' => 'Books returned per day.', 'columns' => ['date' => $d('Date'), 'transactions' => $i('Return transactions'), 'books' => $i('Books returned'),
                    'late' => $i('Returned late'), 'damaged_lost' => $i('Damaged / lost'), 'charges' => $m('Charges assessed')]],
            'monthly_returning' => ['group' => 'circulation', 'title' => 'Monthly returning', 'dates' => 'year', 'groupable' => [],
                'desc' => 'Books returned per month.', 'columns' => ['month' => $t('Month'), 'transactions' => $i('Return transactions'), 'books' => $i('Books returned'),
                    'late' => $i('Returned late'), 'damaged_lost' => $i('Damaged / lost'), 'charges' => $m('Charges assessed')]],
            'current_loans' => ['group' => 'circulation', 'title' => 'Currently borrowed books', 'dates' => false, 'groupable' => ['member_type', 'category', 'state'],
                'desc' => 'All open loans with due dates.', 'columns' => ['txn' => $t('Transaction'), 'member' => $t('Member'), 'member_type' => $t('Member type'),
                    'title' => $t('Title'), 'accession' => $t('Accession no.'), 'category' => $t('Category'), 'borrowed' => $d('Borrowed'), 'due' => $d('Due'),
                    'state' => $t('State'), 'books' => $i('Books')]],
            'overdue' => ['group' => 'circulation', 'title' => 'Overdue books', 'dates' => false, 'groupable' => ['member_type', 'category'],
                'desc' => 'Loans past their due date with the fine accrued so far.', 'columns' => ['member' => $t('Member'), 'member_code' => $t('Member ID'),
                    'member_type' => $t('Member type'), 'phone' => $t('Phone'), 'title' => $t('Title'), 'accession' => $t('Accession no.'), 'category' => $t('Category'),
                    'due' => $d('Due'), 'days' => $i('Days overdue', false), 'fine' => $m('Accrued fine'), 'books' => $i('Books')]],
            'borrowing_history' => ['group' => 'circulation', 'title' => 'Borrowing history', 'dates' => 'month', 'groupable' => ['member', 'category', 'status'],
                'desc' => 'Every book borrowed in the period and what happened to it.', 'columns' => ['txn' => $t('Transaction'), 'date' => $d('Borrowed'),
                    'member' => $t('Member'), 'title' => $t('Title'), 'accession' => $t('Accession no.'), 'category' => $t('Category'), 'due' => $d('Due'),
                    'returned' => $d('Returned'), 'status' => $t('Status'), 'books' => $i('Books')]],
            'most_borrowed' => ['group' => 'circulation', 'title' => 'Most borrowed books', 'dates' => 'year', 'groupable' => ['category'],
                'desc' => 'Titles ranked by number of loans in the period.', 'columns' => ['rank' => $i('Rank', false), 'title' => $t('Title'), 'authors' => $t('Authors'),
                    'category' => $t('Category'), 'copies' => $i('Copies', false), 'loans' => $i('Times borrowed'), 'members' => $i('Different members', false)]],
            'least_borrowed' => ['group' => 'circulation', 'title' => 'Least borrowed books', 'dates' => 'year', 'groupable' => ['category'],
                'desc' => 'Active titles ranked from fewest loans (including never borrowed) in the period.', 'columns' => ['title' => $t('Title'), 'authors' => $t('Authors'),
                    'category' => $t('Category'), 'copies' => $i('Copies'), 'loans' => $i('Times borrowed'), 'last' => $d('Last borrowed (ever)')]],

            // C. Members
            'active_members' => ['group' => 'members', 'title' => 'Active members', 'dates' => 'year', 'groupable' => ['type', 'department'],
                'desc' => 'Members in good standing with their borrowing in the period.', 'columns' => ['code' => $t('Member ID'), 'name' => $t('Name'), 'type' => $t('Type'),
                    'department' => $t('Department'), 'joined' => $d('Joined'), 'expires' => $d('Expires'), 'loans' => $i('Loans in period'), 'on_loan' => $i('On loan now')]],
            'inactive_members' => ['group' => 'members', 'title' => 'Inactive members', 'dates' => 'year', 'groupable' => ['reason', 'type'],
                'desc' => 'Suspended, deactivated or expired accounts, and active members with no borrowing in the period.',
                'columns' => ['code' => $t('Member ID'), 'name' => $t('Name'), 'type' => $t('Type'), 'reason' => $t('Reason'), 'expires' => $d('Expires'),
                    'last' => $d('Last borrowed'), 'members' => $i('Members')]],
            'most_active' => ['group' => 'members', 'title' => 'Most active borrowers', 'dates' => 'year', 'groupable' => ['type'],
                'desc' => 'Members ranked by books borrowed in the period.', 'columns' => ['rank' => $i('Rank', false), 'code' => $t('Member ID'), 'name' => $t('Name'),
                    'type' => $t('Type'), 'loans' => $i('Books borrowed'), 'titles' => $i('Different titles', false), 'late' => $i('Returned late')]],
            'member_history' => ['group' => 'members', 'title' => 'Member borrowing history', 'dates' => 'year', 'groupable' => ['member'], 'member_filter' => true, 'default_group' => 'member',
                'desc' => 'Loans per member in the period. Enter a member ID to see one member.', 'columns' => ['member' => $t('Member'), 'txn' => $t('Transaction'),
                    'date' => $d('Borrowed'), 'title' => $t('Title'), 'due' => $d('Due'), 'returned' => $d('Returned'), 'late_days' => $i('Days late', false),
                    'status' => $t('Status'), 'charges' => $m('Charges'), 'books' => $i('Books')]],
            'members_overdue' => ['group' => 'members', 'title' => 'Members with overdue books', 'dates' => false, 'groupable' => ['type'],
                'desc' => 'Who to contact about overdue books.', 'columns' => ['code' => $t('Member ID'), 'name' => $t('Name'), 'type' => $t('Type'),
                    'phone' => $t('Phone'), 'email' => $t('E-mail'), 'books' => $i('Overdue books'), 'oldest' => $d('Oldest due date'), 'fine' => $m('Accrued fines')]],
            'members_fines' => ['group' => 'members', 'title' => 'Members with outstanding fines', 'dates' => false, 'groupable' => ['type'], 'financial' => true,
                'desc' => 'Members who owe the library.', 'columns' => ['code' => $t('Member ID'), 'name' => $t('Name'), 'type' => $t('Type'), 'phone' => $t('Phone'),
                    'fines' => $i('Open fines'), 'amount' => $m('Assessed'), 'paid' => $m('Paid / waived'), 'balance' => $m('Balance'), 'oldest' => $d('Oldest fine')]],

            // D. Financial
            'daily_collection' => ['group' => 'financial', 'title' => 'Daily fine collection', 'dates' => 'month', 'groupable' => [], 'financial' => true,
                'desc' => 'Valid payments received per day.', 'columns' => ['date' => $d('Date'), 'payments' => $i('Payments'), 'cash' => $m('Cash'), 'non_cash' => $m('Card / transfer / e-wallet'),
                    'amount' => $m('Total collected'), 'reversed' => $m('Reversed')]],
            'monthly_collection' => ['group' => 'financial', 'title' => 'Monthly fine collection', 'dates' => 'year', 'groupable' => [], 'financial' => true,
                'desc' => 'Valid payments received per month.', 'columns' => ['month' => $t('Month'), 'payments' => $i('Payments'), 'cash' => $m('Cash'), 'non_cash' => $m('Card / transfer / e-wallet'),
                    'amount' => $m('Total collected'), 'reversed' => $m('Reversed')]],
            'outstanding' => ['group' => 'financial', 'title' => 'Outstanding penalties', 'dates' => false, 'groupable' => ['type', 'member'], 'financial' => true,
                'desc' => 'All unpaid and partly paid fines.', 'columns' => ['fine_no' => $t('Fine no.'), 'assessed' => $d('Assessed'), 'member' => $t('Member'),
                    'type' => $t('Type'), 'description' => $t('Description'), 'age' => $i('Age (days)', false), 'amount' => $m('Amount'), 'paid' => $m('Paid / waived'), 'balance' => $m('Balance')]],
            'lost_damaged_charges' => ['group' => 'financial', 'title' => 'Lost and damaged book charges', 'dates' => 'year', 'groupable' => ['type', 'status'], 'financial' => true,
                'desc' => 'Charges for lost and damaged books assessed in the period.', 'columns' => ['fine_no' => $t('Fine no.'), 'assessed' => $d('Assessed'),
                    'member' => $t('Member'), 'type' => $t('Type'), 'book' => $t('Book'), 'status' => $t('Status'), 'amount' => $m('Amount'), 'paid' => $m('Paid'), 'balance' => $m('Balance')]],

            // E. Management
            'monthly_performance' => ['group' => 'management', 'title' => 'Monthly library performance', 'dates' => 'year', 'groupable' => [],
                'desc' => 'Key activity per month.', 'columns' => self::perfColumns('month', 'Month')],
            'annual_performance' => ['group' => 'management', 'title' => 'Annual library performance', 'dates' => 'years', 'groupable' => [],
                'desc' => 'Key activity per year.', 'columns' => self::perfColumns('year', 'Year')],
            'inventory_movement' => ['group' => 'management', 'title' => 'Inventory movement', 'dates' => 'year', 'groupable' => ['movement', 'category'],
                'desc' => 'Copies acquired, damaged, lost, repaired and withdrawn in the period, with who recorded it.', 'columns' => ['date' => $d('Date'),
                    'movement' => $t('Movement'), 'accession' => $t('Accession no.'), 'title' => $t('Title'), 'category' => $t('Category'), 'detail' => $t('Detail'),
                    'by' => $t('Recorded by'), 'copies' => $i('Copies')]],
            'utilization' => ['group' => 'management', 'title' => 'Book utilization', 'dates' => 'year', 'groupable' => ['category'],
                'desc' => 'How much of the available copy-days each title spent on loan in the period.', 'columns' => ['title' => $t('Title'), 'category' => $t('Category'),
                    'copies' => $i('Copies'), 'loans' => $i('Loans'), 'loan_days' => $i('Days on loan'), 'utilization' => ['label' => 'Utilization %', 'type' => 'pct']]],
            'growth' => ['group' => 'management', 'title' => 'Library growth and collection trends', 'dates' => 'year', 'groupable' => [],
                'desc' => 'New titles, copies and members per month with running totals.', 'columns' => ['month' => $t('Month'), 'titles' => $i('New titles'),
                    'copies' => $i('Copies acquired'), 'spend' => $m('Acquisition spend'), 'members' => $i('New members'), 'total_copies' => $i('Collection size', false),
                    'total_members' => $i('Members (cumulative)', false)]],
        ];
    }

    protected static function perfColumns(string $key, string $label): array
    {
        $i = fn ($l) => ['label' => $l, 'type' => 'int', 'sum' => true];

        return [$key => ['label' => $label, 'type' => 'text'], 'borrowed' => $i('Books borrowed'), 'returned' => $i('Books returned'),
            'late' => $i('Returned late'), 'members_served' => ['label' => 'Members served', 'type' => 'int'], 'new_members' => $i('New members'),
            'reservations' => $i('Reservations'), 'acquired' => $i('Copies acquired'), 'lost' => $i('Lost / damaged'),
            'fines' => ['label' => 'Fines assessed', 'type' => 'money', 'sum' => true], 'collected' => ['label' => 'Collected', 'type' => 'money', 'sum' => true]];
    }

    // ---------------------------------------------------------------- row builders

    public function rows(string $key, Carbon $from, Carbon $to, array $filters): Collection
    {
        $method = 'r'.str_replace('_', '', ucwords($key, '_'));

        return collect($this->{$method}($from, $to, $filters));
    }

    protected function copyCountsByBook()
    {
        return DB::table('book_copies')->where('is_active', true)->selectRaw("book_id, count(*) total,
            SUM(status='available') available, SUM(status='borrowed') borrowed, SUM(status='on_hold') on_hold,
            SUM(status='damaged') damaged, SUM(status='for_repair') repair, SUM(status='lost') lost")->groupBy('book_id');
    }

    protected function authorsByBook(): Collection
    {
        return DB::table('author_book')->join('authors', 'authors.id', '=', 'author_book.author_id')->orderBy('position')
            ->get(['book_id', 'name'])->groupBy('book_id')->map(fn ($g) => $g->pluck('name')->join(', '));
    }

    protected function category(array $f)
    {
        return fn ($q) => ! empty($f['category']) ? $q->where('books.category_id', $f['category']) : $q;
    }

    protected function rInventory($from, $to, $f)
    {
        $authors = $this->authorsByBook();

        return DB::table('books')->where('books.is_active', true)->tap($this->category($f))
            ->leftJoin('categories', 'categories.id', '=', 'books.category_id')->leftJoin('publishers', 'publishers.id', '=', 'books.publisher_id')
            ->leftJoinSub($this->copyCountsByBook(), 'cc', 'cc.book_id', '=', 'books.id')
            ->orderBy('books.title')->get(['books.id', 'books.book_code', 'books.title', 'books.isbn', 'categories.name as category', 'publishers.name as publisher',
                'cc.total', 'cc.available', 'cc.borrowed', 'cc.on_hold', 'cc.damaged', 'cc.repair', 'cc.lost'])
            ->map(fn ($r) => ['code' => $r->book_code, 'title' => $r->title, 'authors' => $authors[$r->id] ?? '', 'isbn' => $r->isbn, 'category' => $r->category,
                'publisher' => $r->publisher, 'total' => (int) $r->total, 'available' => (int) $r->available, 'borrowed' => (int) $r->borrowed,
                'on_hold' => (int) $r->on_hold, 'damaged' => (int) $r->damaged, 'repair' => (int) $r->repair, 'lost' => (int) $r->lost,
                '_url' => route('books.show', $r->id)]);
    }

    protected function copyBase(array $statuses, array $f)
    {
        return DB::table('book_copies')->join('books', 'books.id', '=', 'book_copies.book_id')->leftJoin('categories', 'categories.id', '=', 'books.category_id')
            ->leftJoin('shelves', 'shelves.id', '=', 'book_copies.shelf_id')->whereIn('book_copies.status', $statuses)->where('book_copies.is_active', true)
            ->tap($this->category($f))->orderBy('books.title')->orderBy('book_copies.accession_number');
    }

    protected function loc($r): string
    {
        return $r->location ? "{$r->location} · S{$r->shelf_number} R{$r->rack_number}" : '';
    }

    protected function rAvailable($from, $to, $f)
    {
        $authors = $this->authorsByBook();

        return $this->copyBase(['available'], $f)->get(['book_copies.id', 'book_copies.book_id', 'accession_number', 'books.title', 'categories.name as category',
            'shelves.location', 'shelves.shelf_number', 'shelves.rack_number'])
            ->map(fn ($r) => ['accession' => $r->accession_number, 'title' => $r->title, 'authors' => $authors[$r->book_id] ?? '', 'category' => $r->category,
                'location' => $this->loc($r), 'copies' => 1, '_url' => route('copies.show', $r->id)]);
    }

    protected function loanBase(array $f)
    {
        return DB::table('borrowing_details as bd')->join('book_copies as c', 'c.id', '=', 'bd.book_copy_id')->join('books', 'books.id', '=', 'c.book_id')
            ->leftJoin('categories', 'categories.id', '=', 'books.category_id')->join('members as m', 'm.id', '=', 'bd.member_id')
            ->join('membership_types as mt', 'mt.id', '=', 'm.membership_type_id')->join('borrowing_transactions as bt', 'bt.id', '=', 'bd.borrowing_transaction_id')
            ->tap($this->category($f));
    }

    protected function rBorrowed($from, $to, $f)
    {
        return $this->loanBase($f)->where('bd.status', 'borrowed')->orderBy('bd.due_date')
            ->get(['c.id', 'c.accession_number', 'books.title', 'categories.name as category', 'm.first_name', 'm.last_name', 'mt.name as type', 'bd.borrowed_at', 'bd.due_date'])
            ->map(fn ($r) => ['accession' => $r->accession_number, 'title' => $r->title, 'category' => $r->category, 'member' => "{$r->first_name} {$r->last_name}",
                'member_type' => $r->type, 'borrowed' => substr($r->borrowed_at, 0, 10), 'due' => $r->due_date, 'copies' => 1, '_url' => route('copies.show', $r->id)]);
    }

    /** Date a copy last changed status (from the audit trail), falling back to updated_at. */
    protected function statusSince(Collection $copyIds): Collection
    {
        return DB::table('audit_logs')->where('auditable_type', 'BookCopy')->whereIn('auditable_id', $copyIds)->where('new_values', 'like', '%"status"%')
            ->selectRaw('auditable_id, MAX(created_at) at')->groupBy('auditable_id')->pluck('at', 'auditable_id');
    }

    protected function rDamaged($from, $to, $f)
    {
        $rows = $this->copyBase(['damaged', 'for_repair'], $f)->get(['book_copies.id', 'accession_number', 'books.title', 'categories.name as category', 'book_copies.status',
            'book_copies.updated_at', 'shelves.location', 'shelves.shelf_number', 'shelves.rack_number', 'book_copies.acquisition_cost', 'books.replacement_cost']);
        $since = $this->statusSince($rows->pluck('id'));

        return $rows->map(fn ($r) => ['accession' => $r->accession_number, 'title' => $r->title, 'category' => $r->category, 'status' => BookCopy::STATUSES[$r->status],
            'since' => substr($since[$r->id] ?? $r->updated_at, 0, 10), 'location' => $this->loc($r),
            'value' => (float) ($r->acquisition_cost ?: $r->replacement_cost), 'copies' => 1, '_url' => route('copies.show', $r->id)]);
    }

    protected function rLost($from, $to, $f)
    {
        $rows = $this->copyBase(['lost'], $f)->get(['book_copies.id', 'accession_number', 'books.title', 'categories.name as category', 'book_copies.updated_at',
            'book_copies.acquisition_cost', 'books.replacement_cost', 'shelves.location', 'shelves.shelf_number', 'shelves.rack_number']);
        $since = $this->statusSince($rows->pluck('id'));
        $last = DB::table('borrowing_details as bd')->join('members as m', 'm.id', '=', 'bd.member_id')->whereIn('bd.book_copy_id', $rows->pluck('id'))
            ->orderBy('bd.borrowed_at')->get(['bd.book_copy_id', 'm.first_name', 'm.last_name'])->keyBy('book_copy_id');

        return $rows->map(fn ($r) => ['accession' => $r->accession_number, 'title' => $r->title, 'category' => $r->category,
            'since' => substr($since[$r->id] ?? $r->updated_at, 0, 10),
            'last_borrower' => isset($last[$r->id]) ? $last[$r->id]->first_name.' '.$last[$r->id]->last_name : '',
            'value' => (float) ($r->acquisition_cost ?: $r->replacement_cost), 'copies' => 1, '_url' => route('copies.show', $r->id)]);
    }

    protected function rByCategory($from, $to, $f)
    {
        return DB::table('categories')->leftJoin('books', fn ($j) => $j->on('books.category_id', '=', 'categories.id')->where('books.is_active', true))
            ->leftJoin('book_copies as c', fn ($j) => $j->on('c.book_id', '=', 'books.id')->where('c.is_active', true))
            ->groupBy('categories.id', 'categories.name')->orderBy('categories.name')
            ->selectRaw("categories.id, categories.name, COUNT(DISTINCT books.id) titles, COUNT(c.id) copies, SUM(c.status='available') available,
                SUM(c.status='borrowed') borrowed, SUM(c.status IN ('damaged','lost','for_repair')) unavailable, SUM(COALESCE(c.acquisition_cost,0)) value")->get()
            ->map(fn ($r) => ['category' => $r->name, 'titles' => (int) $r->titles, 'copies' => (int) $r->copies, 'available' => (int) $r->available,
                'borrowed' => (int) $r->borrowed, 'unavailable' => (int) $r->unavailable, 'value' => (float) $r->value,
                '_url' => route('books.index', ['category' => $r->id])]);
    }

    protected function rByAuthorPublisher($from, $to, $f)
    {
        return DB::table('author_book')->join('authors', 'authors.id', '=', 'author_book.author_id')->join('books', 'books.id', '=', 'author_book.book_id')
            ->leftJoin('publishers', 'publishers.id', '=', 'books.publisher_id')->leftJoinSub($this->copyCountsByBook(), 'cc', 'cc.book_id', '=', 'books.id')
            ->where('books.is_active', true)->tap($this->category($f))->orderBy('authors.name')->orderBy('books.title')
            ->get(['books.id', 'authors.name as author', 'publishers.name as publisher', 'books.title', 'books.publication_year', 'cc.total'])
            ->map(fn ($r) => ['author' => $r->author, 'publisher' => $r->publisher ?? '—', 'title' => $r->title, 'year' => (string) $r->publication_year,
                'copies' => (int) $r->total, '_url' => route('books.show', $r->id)]);
    }

    protected function rValuation($from, $to, $f)
    {
        return DB::table('books')->join('book_copies as c', 'c.book_id', '=', 'books.id')->leftJoin('categories', 'categories.id', '=', 'books.category_id')
            ->where('c.is_active', true)->whereNotIn('c.status', ['lost', 'withdrawn'])->tap($this->category($f))
            ->groupBy('books.id', 'books.book_code', 'books.title', 'categories.name', 'books.replacement_cost')->orderBy('books.title')
            ->selectRaw('books.id, books.book_code, books.title, categories.name category, COUNT(c.id) copies, SUM(COALESCE(c.acquisition_cost,0)) cost,
                SUM(COALESCE(NULLIF(c.acquisition_cost,0), books.replacement_cost)) replacement')->get()
            ->map(fn ($r) => ['code' => $r->book_code, 'title' => $r->title, 'category' => $r->category, 'copies' => (int) $r->copies,
                'cost' => (float) $r->cost, 'replacement' => (float) $r->replacement, '_url' => route('books.show', $r->id)]);
    }

    // ---- periods

    protected function periods(Carbon $from, Carbon $to, string $unit): Collection
    {
        $fmt = ['day' => 'Y-m-d', 'month' => 'Y-m', 'year' => 'Y'][$unit];
        $start = $unit === 'day' ? $from->copy()->startOfDay() : ($unit === 'month' ? $from->copy()->startOfMonth() : $from->copy()->startOfYear());

        return collect(CarbonPeriod::create($start, "1 {$unit}", $to))->map(fn ($d) => $d->format($fmt));
    }

    protected function sqlFmt(string $unit): string
    {
        return ['day' => '%Y-%m-%d', 'month' => '%Y-%m', 'year' => '%Y'][$unit];
    }

    protected function borrowingBy(Carbon $from, Carbon $to, string $unit)
    {
        $fmt = $this->sqlFmt($unit);
        $data = DB::table('borrowing_details as bd')->where('bd.status', '!=', 'cancelled')->whereBetween('bd.borrowed_at', [$from, $to])
            ->selectRaw("DATE_FORMAT(bd.borrowed_at, '{$fmt}') p, COUNT(DISTINCT bd.borrowing_transaction_id) t, COUNT(*) b, COUNT(DISTINCT bd.member_id) m")
            ->groupBy('p')->get()->keyBy('p');

        return $this->periods($from, $to, $unit)->map(function ($p) use ($data, $unit) {
            $r = $data[$p] ?? null;
            [$a, $b] = $this->range($p, $unit);

            return [($unit === 'day' ? 'date' : 'month') => $unit === 'month' ? Carbon::parse($p.'-01')->format('M Y') : $p,
                'transactions' => (int) ($r->t ?? 0), 'books' => (int) ($r->b ?? 0), 'members' => (int) ($r->m ?? 0),
                '_url' => route('borrowings.index', ['from' => $a, 'to' => $b])];
        });
    }

    protected function range(string $p, string $unit): array
    {
        $d = Carbon::parse($unit === 'month' ? $p.'-01' : ($unit === 'year' ? $p.'-01-01' : $p));

        return match ($unit) {
            'day' => [$d->toDateString(), $d->toDateString()],
            'month' => [$d->toDateString(), $d->copy()->endOfMonth()->toDateString()],
            'year' => [$d->toDateString(), $d->copy()->endOfYear()->toDateString()],
        };
    }

    protected function rDailyBorrowing($from, $to, $f)
    {
        return $this->borrowingBy($from, $to, 'day');
    }

    protected function rMonthlyBorrowing($from, $to, $f)
    {
        return $this->borrowingBy($from, $to, 'month');
    }

    protected function returningBy(Carbon $from, Carbon $to, string $unit)
    {
        $fmt = $this->sqlFmt($unit);
        $data = DB::table('return_details as rd')->join('return_transactions as rt', 'rt.id', '=', 'rd.return_transaction_id')
            ->whereBetween('rt.returned_at', [$from, $to])
            ->selectRaw("DATE_FORMAT(rt.returned_at, '{$fmt}') p, COUNT(DISTINCT rt.id) t, COUNT(*) b, SUM(rd.overdue_days > 0) late,
                SUM(rd.condition IN ('damaged','lost')) dl, SUM(rd.overdue_fine + rd.condition_charge) ch")->groupBy('p')->get()->keyBy('p');

        return $this->periods($from, $to, $unit)->map(function ($p) use ($data, $unit) {
            $r = $data[$p] ?? null;
            [$a, $b] = $this->range($p, $unit);

            return [($unit === 'day' ? 'date' : 'month') => $unit === 'month' ? Carbon::parse($p.'-01')->format('M Y') : $p,
                'transactions' => (int) ($r->t ?? 0), 'books' => (int) ($r->b ?? 0), 'late' => (int) ($r->late ?? 0), 'damaged_lost' => (int) ($r->dl ?? 0),
                'charges' => (float) ($r->ch ?? 0), '_url' => route('returns.index', ['from' => $a, 'to' => $b])];
        });
    }

    protected function rDailyReturning($from, $to, $f)
    {
        return $this->returningBy($from, $to, 'day');
    }

    protected function rMonthlyReturning($from, $to, $f)
    {
        return $this->returningBy($from, $to, 'month');
    }

    protected function rCurrentLoans($from, $to, $f)
    {
        return $this->loanBase($f)->where('bd.status', 'borrowed')->orderBy('bd.due_date')
            ->get(['bd.borrowing_transaction_id', 'bt.transaction_no', 'm.first_name', 'm.last_name', 'mt.name as type', 'books.title', 'c.accession_number',
                'categories.name as category', 'bd.borrowed_at', 'bd.due_date'])
            ->map(fn ($r) => ['txn' => $r->transaction_no, 'member' => "{$r->first_name} {$r->last_name}", 'member_type' => $r->type, 'title' => $r->title,
                'accession' => $r->accession_number, 'category' => $r->category, 'borrowed' => substr($r->borrowed_at, 0, 10), 'due' => $r->due_date,
                'state' => $r->due_date < today()->toDateString() ? 'Overdue' : ($r->due_date === today()->toDateString() ? 'Due today' : 'On time'),
                'books' => 1, '_url' => route('borrowings.show', $r->borrowing_transaction_id)]);
    }

    protected function accruedFines(Collection $detailIds): Collection
    {
        $fines = app(\App\Services\FineService::class);

        return BorrowingDetail::with(['member.membershipType', 'copy.book'])->whereIn('id', $detailIds)->get()
            ->mapWithKeys(fn ($d) => [$d->id => $fines->overdue($d, now())['amount']]);
    }

    protected function rOverdue($from, $to, $f)
    {
        $rows = $this->loanBase($f)->where('bd.status', 'borrowed')->where('bd.due_date', '<', today())->orderBy('bd.due_date')
            ->get(['bd.id', 'bd.member_id', 'm.member_code', 'm.first_name', 'm.last_name', 'm.phone', 'mt.name as type', 'books.title', 'c.accession_number',
                'categories.name as category', 'bd.due_date']);
        $fines = $this->accruedFines($rows->pluck('id'));

        return $rows->map(fn ($r) => ['member' => "{$r->first_name} {$r->last_name}", 'member_code' => $r->member_code, 'member_type' => $r->type,
            'phone' => $r->phone, 'title' => $r->title, 'accession' => $r->accession_number, 'category' => $r->category, 'due' => $r->due_date,
            'days' => Carbon::parse($r->due_date)->diffInDays(today()), 'fine' => $fines[$r->id] ?? 0, 'books' => 1,
            '_url' => route('members.show', $r->member_id)]);
    }

    protected function rBorrowingHistory($from, $to, $f)
    {
        return $this->loanBase($f)->whereBetween('bd.borrowed_at', [$from, $to])->orderByDesc('bd.borrowed_at')
            ->get(['bd.borrowing_transaction_id', 'bt.transaction_no', 'bd.borrowed_at', 'm.first_name', 'm.last_name', 'books.title', 'c.accession_number',
                'categories.name as category', 'bd.due_date', 'bd.returned_at', 'bd.status'])
            ->map(fn ($r) => ['txn' => $r->transaction_no, 'date' => substr($r->borrowed_at, 0, 10), 'member' => "{$r->first_name} {$r->last_name}",
                'title' => $r->title, 'accession' => $r->accession_number, 'category' => $r->category, 'due' => $r->due_date,
                'returned' => $r->returned_at ? substr($r->returned_at, 0, 10) : '', 'status' => ucfirst($r->status), 'books' => 1,
                '_url' => route('borrowings.show', $r->borrowing_transaction_id)]);
    }

    protected function loansPerBook(Carbon $from, Carbon $to)
    {
        return DB::table('borrowing_details as bd')->join('book_copies as c', 'c.id', '=', 'bd.book_copy_id')->where('bd.status', '!=', 'cancelled')
            ->whereBetween('bd.borrowed_at', [$from, $to])->selectRaw('c.book_id, COUNT(*) loans, COUNT(DISTINCT bd.member_id) members')->groupBy('c.book_id');
    }

    protected function rMostBorrowed($from, $to, $f)
    {
        $authors = $this->authorsByBook();
        $rank = 0;

        return DB::table('books')->joinSub($this->loansPerBook($from, $to), 'l', 'l.book_id', '=', 'books.id')
            ->leftJoin('categories', 'categories.id', '=', 'books.category_id')->leftJoinSub($this->copyCountsByBook(), 'cc', 'cc.book_id', '=', 'books.id')
            ->tap($this->category($f))->orderByDesc('l.loans')->orderBy('books.title')
            ->get(['books.id', 'books.title', 'categories.name as category', 'cc.total', 'l.loans', 'l.members'])
            ->map(function ($r) use ($authors, &$rank) {
                return ['rank' => ++$rank, 'title' => $r->title, 'authors' => $authors[$r->id] ?? '', 'category' => $r->category, 'copies' => (int) $r->total,
                    'loans' => (int) $r->loans, 'members' => (int) $r->members, '_url' => route('books.show', $r->id)];
            });
    }

    protected function rLeastBorrowed($from, $to, $f)
    {
        $authors = $this->authorsByBook();
        $last = DB::table('borrowing_details as bd')->join('book_copies as c', 'c.id', '=', 'bd.book_copy_id')
            ->selectRaw('c.book_id, MAX(bd.borrowed_at) last')->groupBy('c.book_id')->pluck('last', 'book_id');

        return DB::table('books')->where('books.is_active', true)->leftJoinSub($this->loansPerBook($from, $to), 'l', 'l.book_id', '=', 'books.id')
            ->leftJoin('categories', 'categories.id', '=', 'books.category_id')->leftJoinSub($this->copyCountsByBook(), 'cc', 'cc.book_id', '=', 'books.id')
            ->tap($this->category($f))->orderByRaw('COALESCE(l.loans,0)')->orderBy('books.title')
            ->get(['books.id', 'books.title', 'categories.name as category', 'cc.total', 'l.loans'])
            ->map(fn ($r) => ['title' => $r->title, 'authors' => $authors[$r->id] ?? '', 'category' => $r->category, 'copies' => (int) $r->total,
                'loans' => (int) $r->loans, 'last' => isset($last[$r->id]) ? substr($last[$r->id], 0, 10) : 'never', '_url' => route('books.show', $r->id)]);
    }

    // ---- members

    protected function memberBase()
    {
        return DB::table('members as m')->join('membership_types as mt', 'mt.id', '=', 'm.membership_type_id');
    }

    protected function loansPerMember(Carbon $from, Carbon $to)
    {
        return DB::table('borrowing_details')->where('status', '!=', 'cancelled')->whereBetween('borrowed_at', [$from, $to])
            ->selectRaw('member_id, COUNT(*) loans')->groupBy('member_id')->pluck('loans', 'member_id');
    }

    protected function rActiveMembers($from, $to, $f)
    {
        $loans = $this->loansPerMember($from, $to);
        $onLoan = DB::table('borrowing_details')->where('status', 'borrowed')->selectRaw('member_id, COUNT(*) c')->groupBy('member_id')->pluck('c', 'member_id');

        return $this->memberBase()->where('m.status', Member::ACTIVE)->where('m.expires_at', '>=', today())->orderBy('m.last_name')
            ->get(['m.id', 'm.member_code', 'm.first_name', 'm.last_name', 'mt.name as type', 'm.department', 'm.joined_at', 'm.expires_at'])
            ->map(fn ($r) => ['code' => $r->member_code, 'name' => "{$r->last_name}, {$r->first_name}", 'type' => $r->type, 'department' => $r->department ?? '—',
                'joined' => $r->joined_at, 'expires' => $r->expires_at, 'loans' => (int) ($loans[$r->id] ?? 0), 'on_loan' => (int) ($onLoan[$r->id] ?? 0),
                '_url' => route('members.show', $r->id)]);
    }

    protected function rInactiveMembers($from, $to, $f)
    {
        $loans = $this->loansPerMember($from, $to);
        $last = DB::table('borrowing_details')->selectRaw('member_id, MAX(borrowed_at) l')->groupBy('member_id')->pluck('l', 'member_id');

        return $this->memberBase()->orderBy('m.last_name')
            ->get(['m.id', 'm.member_code', 'm.first_name', 'm.last_name', 'mt.name as type', 'm.status', 'm.expires_at'])
            ->map(function ($r) use ($loans, $last) {
                $reason = match (true) {
                    $r->status === Member::INACTIVE => 'Deactivated',
                    $r->status === Member::SUSPENDED => 'Suspended',
                    $r->expires_at < today()->toDateString() => 'Membership expired',
                    ! isset($loans[$r->id]) => 'No borrowing in period',
                    default => null,
                };

                return $reason ? ['code' => $r->member_code, 'name' => "{$r->last_name}, {$r->first_name}", 'type' => $r->type, 'reason' => $reason,
                    'expires' => $r->expires_at, 'last' => isset($last[$r->id]) ? substr($last[$r->id], 0, 10) : 'never', 'members' => 1,
                    '_url' => route('members.show', $r->id)] : null;
            })->filter()->values();
    }

    protected function rMostActive($from, $to, $f)
    {
        $rank = 0;

        return DB::table('borrowing_details as bd')->join('members as m', 'm.id', '=', 'bd.member_id')->join('membership_types as mt', 'mt.id', '=', 'm.membership_type_id')
            ->join('book_copies as c', 'c.id', '=', 'bd.book_copy_id')->leftJoin('return_details as rd', 'rd.borrowing_detail_id', '=', 'bd.id')
            ->where('bd.status', '!=', 'cancelled')->whereBetween('bd.borrowed_at', [$from, $to])
            ->groupBy('m.id', 'm.member_code', 'm.first_name', 'm.last_name', 'mt.name')->orderByDesc('loans')
            ->selectRaw('m.id, m.member_code, m.first_name, m.last_name, mt.name type, COUNT(*) loans, COUNT(DISTINCT c.book_id) titles, SUM(COALESCE(rd.overdue_days,0) > 0) late')
            ->get()->map(function ($r) use (&$rank) {
                return ['rank' => ++$rank, 'code' => $r->member_code, 'name' => "{$r->first_name} {$r->last_name}", 'type' => $r->type, 'loans' => (int) $r->loans,
                    'titles' => (int) $r->titles, 'late' => (int) $r->late, '_url' => route('members.show', $r->id)];
            });
    }

    protected function rMemberHistory($from, $to, $f)
    {
        $q = $this->loanBase($f)->leftJoin('return_details as rd', 'rd.borrowing_detail_id', '=', 'bd.id')->whereBetween('bd.borrowed_at', [$from, $to]);
        if (! empty($f['member'])) {
            $q->where(fn ($w) => $w->where('m.member_code', $f['member'])->orWhere('m.id', $f['member']));
        }

        return $q->orderBy('m.last_name')->orderBy('m.first_name')->orderByDesc('bd.borrowed_at')
            ->get(['bd.borrowing_transaction_id', 'm.member_code', 'm.first_name', 'm.last_name', 'bt.transaction_no', 'bd.borrowed_at', 'books.title', 'bd.due_date',
                'bd.returned_at', 'bd.status', 'rd.overdue_days', 'rd.overdue_fine', 'rd.condition_charge'])
            ->map(fn ($r) => ['member' => "{$r->last_name}, {$r->first_name} ({$r->member_code})", 'txn' => $r->transaction_no, 'date' => substr($r->borrowed_at, 0, 10),
                'title' => $r->title, 'due' => $r->due_date, 'returned' => $r->returned_at ? substr($r->returned_at, 0, 10) : '',
                'late_days' => (int) $r->overdue_days, 'status' => ucfirst($r->status), 'charges' => (float) $r->overdue_fine + (float) $r->condition_charge,
                'books' => 1, '_url' => route('borrowings.show', $r->borrowing_transaction_id)]);
    }

    protected function rMembersOverdue($from, $to, $f)
    {
        $loans = BorrowingDetail::with(['member.membershipType', 'copy.book'])->where('status', 'borrowed')->where('due_date', '<', today())->get();
        $fines = app(\App\Services\FineService::class);

        return $loans->groupBy('member_id')->map(function ($g) use ($fines) {
            $m = $g->first()->member;

            return ['code' => $m->member_code, 'name' => $m->full_name, 'type' => $m->membershipType->name, 'phone' => $m->phone, 'email' => $m->email,
                'books' => $g->count(), 'oldest' => $g->min('due_date')->toDateString(), 'fine' => $g->sum(fn ($d) => $fines->overdue($d, now())['amount']),
                '_url' => route('members.show', $m->id)];
        })->sortBy('oldest')->values();
    }

    protected function rMembersFines($from, $to, $f)
    {
        return DB::table('fines')->join('members as m', 'm.id', '=', 'fines.member_id')->join('membership_types as mt', 'mt.id', '=', 'm.membership_type_id')
            ->whereIn('fines.status', [Fine::UNPAID, Fine::PARTIAL])->groupBy('m.id', 'm.member_code', 'm.first_name', 'm.last_name', 'mt.name', 'm.phone')
            ->orderByDesc('balance')->selectRaw('m.id, m.member_code, m.first_name, m.last_name, mt.name type, m.phone, COUNT(*) fines, SUM(amount) amount,
                SUM(amount_paid + amount_waived) paid, SUM(amount - amount_paid - amount_waived) balance, MIN(assessed_on) oldest')->get()
            ->map(fn ($r) => ['code' => $r->member_code, 'name' => "{$r->first_name} {$r->last_name}", 'type' => $r->type, 'phone' => $r->phone,
                'fines' => (int) $r->fines, 'amount' => (float) $r->amount, 'paid' => (float) $r->paid, 'balance' => (float) $r->balance, 'oldest' => $r->oldest,
                '_url' => route('fines.member', $r->id)]);
    }

    // ---- financial

    protected function collectionBy(Carbon $from, Carbon $to, string $unit)
    {
        $fmt = $this->sqlFmt($unit);
        $data = DB::table('fine_payments')->whereBetween('paid_at', [$from, $to])
            ->selectRaw("DATE_FORMAT(paid_at, '{$fmt}') p, SUM(status='valid') n, SUM(CASE WHEN status='valid' AND method='cash' THEN amount ELSE 0 END) cash,
                SUM(CASE WHEN status='valid' AND method<>'cash' THEN amount ELSE 0 END) non_cash, SUM(CASE WHEN status='valid' THEN amount ELSE 0 END) amount,
                SUM(CASE WHEN status='reversed' THEN amount ELSE 0 END) reversed")->groupBy('p')->get()->keyBy('p');

        return $this->periods($from, $to, $unit)->map(function ($p) use ($data, $unit) {
            $r = $data[$p] ?? null;
            [$a, $b] = $this->range($p, $unit);

            return [($unit === 'day' ? 'date' : 'month') => $unit === 'month' ? Carbon::parse($p.'-01')->format('M Y') : $p,
                'payments' => (int) ($r->n ?? 0), 'cash' => (float) ($r->cash ?? 0), 'non_cash' => (float) ($r->non_cash ?? 0),
                'amount' => (float) ($r->amount ?? 0), 'reversed' => (float) ($r->reversed ?? 0), '_url' => route('payments.index', ['from' => $a, 'to' => $b])];
        });
    }

    protected function rDailyCollection($from, $to, $f)
    {
        return $this->collectionBy($from, $to, 'day');
    }

    protected function rMonthlyCollection($from, $to, $f)
    {
        return $this->collectionBy($from, $to, 'month');
    }

    protected function rOutstanding($from, $to, $f)
    {
        return DB::table('fines')->join('members as m', 'm.id', '=', 'fines.member_id')->whereIn('fines.status', [Fine::UNPAID, Fine::PARTIAL])
            ->orderBy('assessed_on')->get(['fines.*', 'm.first_name', 'm.last_name'])
            ->map(fn ($r) => ['fine_no' => $r->fine_no, 'assessed' => $r->assessed_on, 'member' => "{$r->first_name} {$r->last_name}", 'type' => Fine::TYPES[$r->type],
                'description' => $r->description, 'age' => Carbon::parse($r->assessed_on)->diffInDays(today()), 'amount' => (float) $r->amount,
                'paid' => (float) $r->amount_paid + (float) $r->amount_waived, 'balance' => round($r->amount - $r->amount_paid - $r->amount_waived, 2),
                '_url' => route('fines.member', $r->member_id)]);
    }

    protected function rLostDamagedCharges($from, $to, $f)
    {
        return DB::table('fines')->join('members as m', 'm.id', '=', 'fines.member_id')
            ->leftJoin('borrowing_details as bd', 'bd.id', '=', 'fines.borrowing_detail_id')->leftJoin('book_copies as c', 'c.id', '=', 'bd.book_copy_id')
            ->leftJoin('books', 'books.id', '=', 'c.book_id')->whereIn('fines.type', ['lost', 'damaged'])->where('fines.status', '!=', 'cancelled')
            ->whereBetween('assessed_on', [$from->toDateString(), $to->toDateString()])->orderBy('assessed_on')
            ->get(['fines.*', 'm.first_name', 'm.last_name', 'books.title', 'c.accession_number'])
            ->map(fn ($r) => ['fine_no' => $r->fine_no, 'assessed' => $r->assessed_on, 'member' => "{$r->first_name} {$r->last_name}", 'type' => Fine::TYPES[$r->type],
                'book' => trim(($r->title ?? '').' '.($r->accession_number ? "({$r->accession_number})" : '')), 'status' => ucfirst($r->status),
                'amount' => (float) $r->amount, 'paid' => (float) $r->amount_paid, 'balance' => round($r->amount - $r->amount_paid - $r->amount_waived, 2),
                '_url' => route('fines.member', $r->member_id)]);
    }

    // ---- management

    protected function performance(Carbon $from, Carbon $to, string $unit)
    {
        $fmt = $this->sqlFmt($unit);
        $by = fn ($q, $col, $expr = 'COUNT(*)') => $q->whereBetween($col, [$from, $to])->selectRaw("DATE_FORMAT({$col}, '{$fmt}') p, {$expr} v")->groupBy('p')->pluck('v', 'p');
        $borrowed = $by(DB::table('borrowing_details')->where('status', '!=', 'cancelled'), 'borrowed_at');
        $served = $by(DB::table('borrowing_details')->where('status', '!=', 'cancelled'), 'borrowed_at', 'COUNT(DISTINCT member_id)');
        $returned = $by(DB::table('borrowing_details')->whereNotNull('returned_at'), 'returned_at');
        $late = $by(DB::table('return_details')->join('return_transactions as rt', 'rt.id', '=', 'return_details.return_transaction_id')->where('overdue_days', '>', 0), 'rt.returned_at');
        $lost = $by(DB::table('return_details')->join('return_transactions as rt', 'rt.id', '=', 'return_details.return_transaction_id')->whereIn('condition', ['lost', 'damaged']), 'rt.returned_at');
        $members = $by(DB::table('members'), 'joined_at');
        $res = $by(DB::table('reservations'), 'reserved_at');
        $acq = $by(DB::table('book_copies'), 'acquisition_date');
        $fines = $by(DB::table('fines')->where('status', '!=', 'cancelled'), 'assessed_on', 'SUM(amount)');
        $coll = $by(DB::table('fine_payments')->where('status', 'valid'), 'paid_at', 'SUM(amount)');

        return $this->periods($from, $to, $unit)->map(function ($p) use ($unit, $borrowed, $served, $returned, $late, $lost, $members, $res, $acq, $fines, $coll) {
            [$a, $b] = $this->range($p, $unit);

            return [$unit => $unit === 'month' ? Carbon::parse($p.'-01')->format('M Y') : $p, 'borrowed' => (int) ($borrowed[$p] ?? 0),
                'returned' => (int) ($returned[$p] ?? 0), 'late' => (int) ($late[$p] ?? 0), 'members_served' => (int) ($served[$p] ?? 0),
                'new_members' => (int) ($members[$p] ?? 0), 'reservations' => (int) ($res[$p] ?? 0), 'acquired' => (int) ($acq[$p] ?? 0),
                'lost' => (int) ($lost[$p] ?? 0), 'fines' => (float) ($fines[$p] ?? 0), 'collected' => (float) ($coll[$p] ?? 0),
                '_url' => route('reports.show', ['borrowing_history', 'from' => $a, 'to' => $b])];
        });
    }

    protected function rMonthlyPerformance($from, $to, $f)
    {
        return $this->performance($from, $to, 'month');
    }

    protected function rAnnualPerformance($from, $to, $f)
    {
        return $this->performance($from, $to, 'year');
    }

    protected function rInventoryMovement($from, $to, $f)
    {
        $rows = collect();
        DB::table('book_copies as c')->join('books', 'books.id', '=', 'c.book_id')->leftJoin('categories', 'categories.id', '=', 'books.category_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.created_by')->tap($this->category($f))
            ->whereBetween('c.acquisition_date', [$from->toDateString(), $to->toDateString()])
            ->get(['c.id', 'c.accession_number', 'c.acquisition_date', 'c.acquisition_source', 'c.acquisition_cost', 'books.title', 'categories.name as category', 'u.name as by'])
            ->each(fn ($r) => $rows->push(['date' => $r->acquisition_date, 'movement' => 'Acquired', 'accession' => $r->accession_number, 'title' => $r->title,
                'category' => $r->category, 'detail' => ucfirst($r->acquisition_source).($r->acquisition_cost ? ' · '.money($r->acquisition_cost) : ''),
                'by' => $r->by ?? 'system', 'copies' => 1, '_url' => route('copies.show', $r->id)]));

        DB::table('return_details as rd')->join('return_transactions as rt', 'rt.id', '=', 'rd.return_transaction_id')
            ->join('book_copies as c', 'c.id', '=', 'rd.book_copy_id')->join('books', 'books.id', '=', 'c.book_id')
            ->leftJoin('categories', 'categories.id', '=', 'books.category_id')->join('users as u', 'u.id', '=', 'rt.processed_by')
            ->where('rd.condition', '!=', 'good')->whereBetween('rt.returned_at', [$from, $to])->tap($this->category($f))
            ->get(['c.id', 'c.accession_number', 'rt.returned_at', 'rt.return_no', 'rd.condition', 'books.title', 'categories.name as category', 'u.name as by'])
            ->each(fn ($r) => $rows->push(['date' => substr($r->returned_at, 0, 10), 'movement' => \App\Models\ReturnDetail::CONDITIONS[$r->condition].' (at return)',
                'accession' => $r->accession_number, 'title' => $r->title, 'category' => $r->category, 'detail' => $r->return_no, 'by' => $r->by,
                'copies' => 1, '_url' => route('copies.show', $r->id)]));

        DB::table('audit_logs as a')->where('a.event', 'inventory_adjusted')->whereBetween('a.created_at', [$from, $to])
            ->join('book_copies as c', 'c.id', '=', 'a.auditable_id')->join('books', 'books.id', '=', 'c.book_id')
            ->leftJoin('categories', 'categories.id', '=', 'books.category_id')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->tap($this->category($f))
            ->get(['c.id', 'c.accession_number', 'a.created_at', 'a.description', 'a.new_values', 'books.title', 'categories.name as category', 'u.name as by'])
            ->each(function ($r) use ($rows) {
                $new = json_decode($r->new_values, true) ?: [];
                $rows->push(['date' => substr($r->created_at, 0, 10), 'movement' => 'Adjusted to '.(BookCopy::STATUSES[$new['status'] ?? ''] ?? '?'),
                    'accession' => $r->accession_number, 'title' => $r->title, 'category' => $r->category, 'detail' => $new['reason'] ?? $r->description,
                    'by' => $r->by ?? 'system', 'copies' => 1, '_url' => route('copies.show', $r->id)]);
            });

        return $rows->sortByDesc('date')->values();
    }

    protected function rUtilization($from, $to, $f)
    {
        $days = max(1, $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1);
        $fromS = $from->toDateTimeString();
        $toS = $to->toDateTimeString();
        // Overlap of each loan with the period, in days.
        $loanDays = DB::table('borrowing_details as bd')->join('book_copies as c', 'c.id', '=', 'bd.book_copy_id')->where('bd.status', '!=', 'cancelled')
            ->where('bd.borrowed_at', '<=', $to)->where(fn ($q) => $q->whereNull('bd.returned_at')->orWhere('bd.returned_at', '>=', $from))
            ->selectRaw('c.book_id, SUM(bd.borrowed_at >= ?) loans, SUM(GREATEST(0, DATEDIFF(LEAST(COALESCE(bd.returned_at, NOW()), ?), GREATEST(bd.borrowed_at, ?)))) d',
                [$fromS, $toS, $fromS])->groupBy('c.book_id')->get()->keyBy('book_id');

        return DB::table('books')->where('books.is_active', true)->leftJoin('categories', 'categories.id', '=', 'books.category_id')
            ->leftJoinSub($this->copyCountsByBook(), 'cc', 'cc.book_id', '=', 'books.id')->tap($this->category($f))->orderBy('books.title')
            ->get(['books.id', 'books.title', 'categories.name as category', 'cc.total', 'cc.lost'])
            ->map(function ($r) use ($loanDays, $days) {
                $l = $loanDays[$r->id] ?? null;
                $copies = max(0, (int) $r->total - (int) $r->lost);
                $ld = (int) ($l->d ?? 0);

                return ['title' => $r->title, 'category' => $r->category, 'copies' => $copies, 'loans' => (int) ($l->loans ?? 0), 'loan_days' => $ld,
                    'utilization' => $copies ? round(100 * $ld / ($copies * $days), 1) : 0, '_url' => route('books.show', $r->id)];
            })->sortByDesc('utilization')->values();
    }

    protected function rGrowth($from, $to, $f)
    {
        $firstCopy = DB::table('book_copies')->selectRaw('book_id, MIN(acquisition_date) d')->groupBy('book_id');
        $titles = DB::query()->fromSub($firstCopy, 'x')->whereBetween('d', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("DATE_FORMAT(d, '%Y-%m') p, COUNT(*) v")->groupBy('p')->pluck('v', 'p');
        $copies = DB::table('book_copies')->whereBetween('acquisition_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("DATE_FORMAT(acquisition_date, '%Y-%m') p, COUNT(*) v, SUM(COALESCE(acquisition_cost,0)) s")->groupBy('p')->get()->keyBy('p');
        $members = DB::table('members')->whereBetween('joined_at', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("DATE_FORMAT(joined_at, '%Y-%m') p, COUNT(*) v")->groupBy('p')->pluck('v', 'p');
        $runCopies = DB::table('book_copies')->where('acquisition_date', '<', $from->toDateString())->count();
        $runMembers = DB::table('members')->where('joined_at', '<', $from->toDateString())->count();

        return $this->periods($from, $to, 'month')->map(function ($p) use ($titles, $copies, $members, &$runCopies, &$runMembers) {
            $runCopies += (int) ($copies[$p]->v ?? 0);
            $runMembers += (int) ($members[$p] ?? 0);

            return ['month' => Carbon::parse($p.'-01')->format('M Y'), 'titles' => (int) ($titles[$p] ?? 0), 'copies' => (int) ($copies[$p]->v ?? 0),
                'spend' => (float) ($copies[$p]->s ?? 0), 'members' => (int) ($members[$p] ?? 0), 'total_copies' => $runCopies, 'total_members' => $runMembers,
                '_url' => route('reports.show', ['inventory_movement', 'from' => Carbon::parse($p.'-01')->toDateString(), 'to' => Carbon::parse($p.'-01')->endOfMonth()->toDateString()])];
        });
    }
}
