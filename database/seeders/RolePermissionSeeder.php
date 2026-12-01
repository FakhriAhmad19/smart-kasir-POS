<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Permissions
        $permissions = [
            'process-transaction',
            'manage-products',
            'manage-categories',
            'manage-stock-in',
            'manage-expenses',
            'manage-shifts',
            'manage-adjustments',
            'manage-settings',
            'manage-users',
            'view-financial-reports',
            'view-dashboard',
            'view-barista-tickets',
            'view-kitchen-tickets',
            'manage-refunds',
            'take-orders',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // Roles
        $ownerRole = Role::findOrCreate('owner', 'web');
        $adminRole = Role::findOrCreate('admin', 'web');
        $kasirRole = Role::findOrCreate('kasir', 'web');
        $baristaRole = Role::findOrCreate('barista', 'web');
        $kitchenRole = Role::findOrCreate('kitchen', 'web');
        $waiterRole = Role::findOrCreate('waiter', 'web');

        // Assign permissions
        // The owner only monitors: dashboard, reports/reconciliation (with void &
        // refund approval), staff accounts and store settings. Day-to-day
        // operations (cashier, orders, tickets, shifts, menu, stock, expenses)
        // belong to admin and staff.
        $ownerRole->syncPermissions([
            'view-dashboard',
            'view-financial-reports',
            'manage-refunds',
            'manage-users',
            'manage-settings',
        ]);
        $adminRole->syncPermissions([
            'process-transaction',
            'manage-products',
            'manage-categories',
            'manage-stock-in',
            'manage-expenses',
            'manage-shifts',
            'manage-adjustments',
            'view-financial-reports',
            'view-dashboard',
        ]);
        $kasirRole->syncPermissions([
            'process-transaction',
            'manage-shifts',
            'view-dashboard',
        ]);
        $baristaRole->syncPermissions(['view-barista-tickets']);
        $kitchenRole->syncPermissions(['view-kitchen-tickets']);
        $adminRole->givePermissionTo(['view-barista-tickets', 'view-kitchen-tickets']);
        $adminRole->givePermissionTo('manage-refunds');
        // Waiters only take table orders; payment stays with the cashier.
        $waiterRole->syncPermissions(['take-orders']);
        $adminRole->givePermissionTo('take-orders');
    }
}
