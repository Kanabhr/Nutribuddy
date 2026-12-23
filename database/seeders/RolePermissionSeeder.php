<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Create basic permissions based on the sidebar sections
        $permissions = [
            'view dashboard',
            'manage dashboard',
            'view analytics',
            'manage diet chart',
            'view products',
            'manage products',
            'manage orders',
            'manage customers',
            'manage promotions',
            'manage loyalty',
            'manage moderation',
            'manage administration',
            'manage content',
            'manage assessment',
            'manage roles', // Added for the new Role & Access section
            'manage users', // Added for the new Users section
            'view audit log',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin']);
        }

        // Create roles and assign created permissions
        $superAdminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'admin']);
        $superAdminRole->syncPermissions(Permission::where('guard_name', 'admin')->get());

        $editorRole = Role::firstOrCreate(['name' => 'Editor', 'guard_name' => 'admin']);
        $editorRole->syncPermissions(['manage products', 'manage content', 'manage orders']);

        $nutritionistRole = Role::firstOrCreate(['name' => 'Nutritionist', 'guard_name' => 'admin']);
        // Sales figures stay hidden until an admin grants dashboard/analytics in Access Control.
        $nutritionistRole->syncPermissions(array_diff($permissions, ['view dashboard', 'manage dashboard', 'view analytics']));

        // Assign the seeded Super Admin role by its stable account identity, not by row order.
        $admin = User::where('email', 'admin@nutribuddy.com')
            ->where('role', 'admin')
            ->first();

        if ($admin) {
            $admin->syncRoles([$superAdminRole]);
        }
    }
}
