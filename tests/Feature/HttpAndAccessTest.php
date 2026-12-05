<?php

namespace Tests\Feature;

use App\Models\BorrowingDetail;
use App\Models\Member;
use App\Reports\ReportCatalog;

class HttpAndAccessTest extends LibraryTestCase
{
    public function test_guest_is_redirected_to_login(): void
    {
        auth()->logout();
        $this->get('/')->assertRedirect('/login');
    }

    public function test_checkout_and_return_through_http(): void
    {
        $m = $this->member();
        [, $c] = $this->book(2);
        $this->post('/checkout', ['member_id' => $m->id, 'barcodes' => [$c[0]->barcode, $c[1]->barcode]])->assertRedirect();
        $this->assertSame(2, BorrowingDetail::where('status', 'borrowed')->count());
        $id = BorrowingDetail::first()->id;
        $this->post('/return', ['items' => [$id => ['condition' => 'good']]])->assertRedirect();
        $this->assertSame('returned', BorrowingDetail::find($id)->status);
        $this->get('/borrowings/'.\App\Models\BorrowingTransaction::value('id').'/receipt')->assertOk()->assertSee('BORROWING RECEIPT');
        $this->get('/returns/'.\App\Models\ReturnTransaction::value('id').'/receipt')->assertOk()->assertSee('RETURN RECEIPT');
    }

    public function test_rule_violation_returns_friendly_error(): void
    {
        $m = $this->member('STU', ['status' => 'suspended']);
        [, $c] = $this->book(1);
        $this->from('/checkout')->post('/checkout', ['member_id' => $m->id, 'barcodes' => [$c[0]->barcode]])
            ->assertRedirect('/checkout')->assertSessionHas('rule_errors');
    }

    public function test_member_ids_and_accession_numbers_are_unique_and_generated(): void
    {
        $this->post('/members', ['first_name' => 'A', 'last_name' => 'B', 'membership_type_id' => \App\Models\MembershipType::value('id'), 'email' => 'x@y.z'])->assertRedirect();
        $this->post('/members', ['first_name' => 'C', 'last_name' => 'D', 'membership_type_id' => \App\Models\MembershipType::value('id'), 'email' => 'x@y.z'])->assertSessionHasErrors('email');
        $this->assertSame(1, Member::count());
        $this->assertStringStartsWith('MEM-', Member::first()->member_code);
        [, $c] = $this->book(3);
        $this->assertCount(3, collect($c)->pluck('accession_number')->unique());
    }

    public function test_roles_restrict_access(): void
    {
        $this->actingAs($this->userWithRole('assistant'));
        $this->get('/checkout')->assertOk();
        $this->get('/config/settings')->assertForbidden();
        $this->get('/books/create')->assertForbidden();
        $this->get('/reports')->assertForbidden();

        $this->actingAs($this->userWithRole('management'));
        $this->get('/reports')->assertOk();
        $this->get('/checkout')->assertForbidden();
        $this->post('/checkout', [])->assertForbidden();

        $this->actingAs($this->userWithRole('librarian'));
        $this->get('/books/create')->assertOk();
        $this->get('/config/users')->assertForbidden();
    }

    public function test_every_page_and_report_renders(): void
    {
        $m = $this->member();
        [$book, $c] = $this->book(2);
        $this->post('/checkout', ['member_id' => $m->id, 'barcodes' => [$c[0]->barcode]]);
        foreach (['/', '/books', "/books/{$book->id}", '/copies', "/copies/{$c[0]->id}", '/members', "/members/{$m->id}", '/checkout', '/return',
            '/loans', '/borrowings', '/returns', '/reservations', '/fines', "/fines/member/{$m->id}", '/payments', '/reports', '/alerts', '/audit',
            '/config/settings', '/config/membership-types', '/config/categories', '/config/shelves', '/config/users', '/config/roles'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (array_keys(ReportCatalog::all()) as $key) {
            $this->get("/reports/{$key}")->assertOk();
            $this->get("/reports/{$key}?format=csv")->assertOk();
        }
        $this->get('/reports/inventory?format=xlsx')->assertOk();
        $this->get('/reports/inventory?format=pdf')->assertOk();
    }
}
