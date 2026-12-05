<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\MembershipType;
use App\Models\Role;
use App\Models\Shelf;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Base configuration needed by every installation: roles, the first administrator,
 * system settings, membership types, categories and shelves.
 * Run DemoSeeder afterwards for sample books, members and a year of transactions.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Permissions::defaultRoles() as $code => $role) {
            Role::updateOrCreate(['code' => $code], $role + ['is_system' => true, 'is_active' => true]);
        }

        $i = 0;
        foreach (Settings::definitions() as $key => $def) {
            SystemSetting::firstOrCreate(['key' => $key], [
                'value' => is_bool($def['default']) ? ($def['default'] ? '1' : '0') : (string) $def['default'],
                'type' => $def['type'], 'group' => $def['group'], 'label' => $def['label'], 'help' => $def['help'] ?? null,
                'sort_order' => $i++,
            ]);
        }
        Settings::flush();

        User::firstOrCreate(['username' => 'admin'], [
            'name' => 'System Administrator',
            'email' => env('LMS_ADMIN_EMAIL', 'admin@library.local'),
            'password' => env('LMS_ADMIN_PASSWORD', 'password'),
            'role_id' => Role::where('code', 'admin')->value('id'),
        ]);

        $types = [
            ['code' => 'STU', 'name' => 'Student', 'max_books' => 3, 'loan_days' => 14, 'max_renewals' => 1, 'max_reservations' => 3, 'validity_months' => 12],
            ['code' => 'FAC', 'name' => 'Faculty', 'max_books' => 10, 'loan_days' => 60, 'max_renewals' => 3, 'max_reservations' => 5, 'validity_months' => 24],
            ['code' => 'EMP', 'name' => 'Employee', 'max_books' => 5, 'loan_days' => 30, 'max_renewals' => 2, 'max_reservations' => 3, 'validity_months' => 12],
            ['code' => 'EXT', 'name' => 'External Member', 'max_books' => 2, 'loan_days' => 7, 'max_renewals' => 0, 'max_reservations' => 1, 'validity_months' => 6, 'fine_per_day' => 10, 'membership_fee' => 200],
        ];
        foreach ($types as $t) {
            MembershipType::firstOrCreate(['code' => $t['code']], $t);
        }

        foreach (['General Reference', 'Fiction', 'Science', 'Mathematics', 'Computer Science', 'History', 'Philosophy',
            'Business', 'Arts', 'Children', 'Social Sciences', 'Language and Literature'] as $c) {
            Category::firstOrCreate(['name' => $c]);
        }

        foreach ([['Main Hall', 'A'], ['Main Hall', 'B'], ['Main Hall', 'C'], ['Reference Room', 'R'], ['Children Corner', 'K']] as [$loc, $shelf]) {
            foreach ([1, 2, 3] as $rack) {
                Shelf::firstOrCreate(['location' => $loc, 'shelf_number' => $shelf, 'rack_number' => (string) $rack]);
            }
        }
    }
}
