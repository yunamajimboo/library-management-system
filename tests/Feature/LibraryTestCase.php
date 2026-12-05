<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Role;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\Numbering;
use App\Support\Settings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class LibraryTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Settings::flush();
        $this->admin = User::where('username', 'admin')->first();
        $this->actingAs($this->admin);
    }

    protected function userWithRole(string $code): User
    {
        return User::create(['name' => ucfirst($code), 'username' => $code.rand(100, 999), 'email' => $code.rand(1000, 9999).'@t.local',
            'password' => 'password', 'is_active' => true, 'role_id' => Role::where('code', $code)->value('id')]);
    }

    protected function member(string $type = 'STU', array $attrs = []): Member
    {
        return Member::create($attrs + [
            'member_code' => Numbering::memberCode(),
            'membership_type_id' => MembershipType::where('code', $type)->value('id'),
            'first_name' => 'Test', 'last_name' => 'Member'.rand(1, 99999),
            'joined_at' => today()->subYear(), 'expires_at' => today()->addYear(), 'status' => Member::ACTIVE,
        ]);
    }

    /** Creates a title with $copies copies; returns [book, copies[]] */
    protected function book(int $copies = 1, float $cost = 500): array
    {
        $inv = app(InventoryService::class);
        $book = $inv->createBook(['title' => 'Book '.rand(1, 999999), 'category_id' => \App\Models\Category::value('id'), 'replacement_cost' => $cost], 'Some Author', 0, [], $this->admin->id);
        $list = $copies ? $inv->addCopies($book, $copies, ['acquisition_cost' => $cost], $this->admin->id) : [];

        return [$book->fresh(), $list];
    }
}
