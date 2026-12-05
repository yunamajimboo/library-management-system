<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Typed access to system_settings, cached per request + in the app cache.
 */
class Settings
{
    protected static ?array $cache = null;

    public static function all(): array
    {
        if (static::$cache !== null) {
            return static::$cache;
        }

        try {
            if (! Schema::hasTable('system_settings')) {
                return static::$cache = static::defaults();
            }
        } catch (\Throwable) {
            return static::defaults();
        }

        return static::$cache = Cache::rememberForever('lms.settings', function () {
            $values = static::defaults();
            foreach (SystemSetting::all() as $row) {
                $values[$row->key] = $row->typedValue();
            }

            return $values;
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::all()[$key] ?? $default;
    }

    public static function flush(): void
    {
        static::$cache = null;
        Cache::forget('lms.settings');
    }

    public static function defaults(): array
    {
        return collect(static::definitions())->mapWithKeys(fn ($d, $k) => [$k => $d['default']])->all();
    }

    /**
     * Every configurable setting with its type, group, label and default.
     */
    public static function definitions(): array
    {
        return [
            // Library information
            'library_name' => ['group' => 'Library information', 'type' => 'string', 'label' => 'Library name', 'default' => 'Community Library'],
            'library_address' => ['group' => 'Library information', 'type' => 'string', 'label' => 'Address', 'default' => '123 Main Street'],
            'library_phone' => ['group' => 'Library information', 'type' => 'string', 'label' => 'Phone', 'default' => ''],
            'library_email' => ['group' => 'Library information', 'type' => 'string', 'label' => 'E-mail', 'default' => ''],
            'opening_hours' => ['group' => 'Library information', 'type' => 'string', 'label' => 'Opening hours', 'default' => 'Mon–Fri 8:00–17:00'],
            'currency_symbol' => ['group' => 'Library information', 'type' => 'string', 'label' => 'Currency symbol', 'default' => '$'],

            // Borrowing policy
            'default_loan_days' => ['group' => 'Borrowing policy', 'type' => 'int', 'label' => 'Default borrowing duration (days)', 'help' => 'Used when a membership type has no loan period.', 'default' => 14],
            'default_max_books' => ['group' => 'Borrowing policy', 'type' => 'int', 'label' => 'Default maximum books per member', 'default' => 3],
            'block_on_overdue' => ['group' => 'Borrowing policy', 'type' => 'bool', 'label' => 'Block borrowing while member has overdue books', 'default' => true],
            'max_outstanding_fine' => ['group' => 'Borrowing policy', 'type' => 'decimal', 'label' => 'Block borrowing when unpaid fines exceed', 'help' => '0 blocks any unpaid balance.', 'default' => 0],
            'due_soon_days' => ['group' => 'Borrowing policy', 'type' => 'int', 'label' => 'Due-date reminder (days before due)', 'default' => 2],
            'skip_weekends_due' => ['group' => 'Borrowing policy', 'type' => 'bool', 'label' => 'Move due dates that fall on a weekend to Monday', 'default' => false],

            // Fines
            'fine_per_day' => ['group' => 'Fines and penalties', 'type' => 'decimal', 'label' => 'Overdue fine per day', 'help' => 'Membership types can override this.', 'default' => 5],
            'grace_days' => ['group' => 'Fines and penalties', 'type' => 'int', 'label' => 'Grace period (days)', 'help' => 'Days after the due date that are not charged.', 'default' => 1],
            'cap_fine_at_replacement' => ['group' => 'Fines and penalties', 'type' => 'bool', 'label' => 'Cap overdue fine at the book replacement cost', 'default' => true],
            'damage_charge_percent' => ['group' => 'Fines and penalties', 'type' => 'decimal', 'label' => 'Damaged book charge (% of replacement cost)', 'default' => 50],
            'lost_processing_fee' => ['group' => 'Fines and penalties', 'type' => 'decimal', 'label' => 'Lost book processing fee', 'help' => 'Added to the replacement cost.', 'default' => 50],

            // Reservations
            'reservation_hold_days' => ['group' => 'Reservations', 'type' => 'int', 'label' => 'Days a returned copy is held for the member', 'default' => 3],
            'reservation_expiry_days' => ['group' => 'Reservations', 'type' => 'int', 'label' => 'Days a reservation waits in the queue before expiring', 'default' => 30],

            // Members & alerts
            'membership_expiry_alert_days' => ['group' => 'Members and alerts', 'type' => 'int', 'label' => 'Alert before membership expiry (days)', 'default' => 30],
            'low_inventory_threshold' => ['group' => 'Members and alerts', 'type' => 'int', 'label' => 'Low-inventory alert when available copies are at or below', 'default' => 0],
            'high_demand_reservations' => ['group' => 'Members and alerts', 'type' => 'int', 'label' => 'Frequently requested alert at this many waiting reservations', 'default' => 3],
            'email_members' => ['group' => 'Members and alerts', 'type' => 'bool', 'label' => 'E-mail alerts to members (needs mail server in .env)', 'default' => false],

            // Numbering and formats
            'book_prefix' => ['group' => 'Numbering and formats', 'type' => 'string', 'label' => 'Book ID prefix', 'default' => 'BK-'],
            'accession_prefix' => ['group' => 'Numbering and formats', 'type' => 'string', 'label' => 'Accession number prefix', 'default' => 'ACC-'],
            'member_prefix' => ['group' => 'Numbering and formats', 'type' => 'string', 'label' => 'Member ID prefix', 'default' => 'MEM-'],
            'receipt_width' => ['group' => 'Numbering and formats', 'type' => 'string', 'label' => 'Receipt layout (a4 or thermal)', 'default' => 'thermal'],
            'receipt_footer' => ['group' => 'Numbering and formats', 'type' => 'text', 'label' => 'Receipt footer', 'default' => 'Please return books on or before the due date. Thank you!'],
            'report_header' => ['group' => 'Numbering and formats', 'type' => 'text', 'label' => 'Report header note', 'default' => ''],
            'report_footer' => ['group' => 'Numbering and formats', 'type' => 'text', 'label' => 'Report footer note', 'default' => 'System-generated report.'],
        ];
    }
}
