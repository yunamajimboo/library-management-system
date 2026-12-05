<?php

namespace App\Support;

class Permissions
{
    /** Every permission in the system, grouped for the role editor. */
    public static function catalog(): array
    {
        return [
            'Dashboard' => [
                'dashboard.view' => 'View dashboard',
            ],
            'Inventory' => [
                'books.view' => 'View books and copies',
                'books.manage' => 'Add / edit / deactivate books',
                'copies.adjust' => 'Add copies and change copy status (damaged, lost, repair, withdrawn)',
                'books.import' => 'Import and export inventory',
            ],
            'Members' => [
                'members.view' => 'View members',
                'members.create' => 'Register members and edit contact details',
                'members.manage' => 'Change membership type, renew, suspend, deactivate',
            ],
            'Circulation' => [
                'circulation.checkout' => 'Process borrowing (check-out)',
                'circulation.return' => 'Process returns (check-in)',
                'circulation.renew' => 'Renew loans',
                'circulation.cancel' => 'Cancel / reverse borrowing transactions',
                'circulation.view' => 'View transaction history',
            ],
            'Reservations' => [
                'reservations.view' => 'View reservations',
                'reservations.manage' => 'Create and cancel reservations',
            ],
            'Fines' => [
                'fines.view' => 'View fines and payments',
                'fines.collect' => 'Record payments',
                'fines.adjust' => 'Add manual charges, waive fines, reverse payments',
            ],
            'Reports' => [
                'reports.view' => 'View inventory, circulation, member and management reports',
                'reports.financial' => 'View financial reports',
            ],
            'Administration' => [
                'alerts.view' => 'View notifications and alerts',
                'audit.view' => 'View audit trail',
                'config.manage' => 'Library configuration (settings, categories, shelves, membership types)',
                'users.manage' => 'Manage users and roles',
            ],
        ];
    }

    public static function all(): array
    {
        return collect(static::catalog())->flatMap(fn ($g) => array_keys($g))->values()->all();
    }

    /** Default roles from the specification. */
    public static function defaultRoles(): array
    {
        $all = static::all();

        return [
            'admin' => [
                'name' => 'Administrator',
                'description' => 'Full system access, users, roles and configuration.',
                'permissions' => ['*'],
            ],
            'librarian' => [
                'name' => 'Librarian',
                'description' => 'Inventory, circulation, members, reservations and fines.',
                'permissions' => array_values(array_diff($all, ['config.manage', 'users.manage'])),
            ],
            'assistant' => [
                'name' => 'Library Assistant',
                'description' => 'View inventory, process borrowing and returns, limited member management.',
                'permissions' => ['dashboard.view', 'books.view', 'members.view', 'members.create', 'circulation.checkout',
                    'circulation.return', 'circulation.renew', 'circulation.view', 'reservations.view', 'reservations.manage',
                    'fines.view', 'alerts.view'],
            ],
            'management' => [
                'name' => 'Management',
                'description' => 'Dashboards and reports; read-only.',
                'permissions' => ['dashboard.view', 'books.view', 'members.view', 'circulation.view', 'reservations.view',
                    'fines.view', 'reports.view', 'reports.financial', 'alerts.view', 'audit.view'],
            ],
        ];
    }
}
