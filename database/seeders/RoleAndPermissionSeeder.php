<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'patients.view',
            'patients.create',
            'patients.update',
            'patients.delete',
            'patients.merge',
            'hospitals.view',
            'hospitals.create',
            'hospitals.update',
            'hospitals.delete',
            'encounters.view',
            'encounters.create',
            'encounters.update',
            'encounters.delete',
            'encounters.merge',
            'documents.view',
            'documents.upload',
            'documents.capture',
            'documents.update',
            'documents.delete',
            'documents.download',
            'documents.print',
            'documents.verify_ocr',
            'documents.reprocess',
            'documents.manage_relationships',
            'categories.manage',
            'users.manage',
            'settings.manage',
            'audit_logs.view',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $superAdmin = Role::findOrCreate('Super Admin', 'web');
        $superAdmin->syncPermissions($permissions);

        $administrator = Role::findOrCreate('Administrator', 'web');
        $administrator->syncPermissions([
            'patients.view', 'patients.create', 'patients.update', 'patients.delete', 'patients.merge',
            'hospitals.view', 'hospitals.create', 'hospitals.update',
            'encounters.view', 'encounters.create', 'encounters.update', 'encounters.delete', 'encounters.merge',
            'documents.view', 'documents.upload', 'documents.capture', 'documents.update', 'documents.delete',
            'documents.download', 'documents.print', 'documents.verify_ocr', 'documents.reprocess', 'documents.manage_relationships',
            'categories.manage', 'audit_logs.view',
        ]);

        $staff = Role::findOrCreate('Staff', 'web');
        $staff->syncPermissions([
            'patients.view', 'patients.create', 'patients.update',
            'hospitals.view',
            'encounters.view', 'encounters.create', 'encounters.update',
            'documents.view', 'documents.upload', 'documents.capture', 'documents.update',
            'documents.download', 'documents.print', 'documents.verify_ocr', 'documents.reprocess', 'documents.manage_relationships',
        ]);

        $viewer = Role::findOrCreate('Viewer', 'web');
        $viewer->syncPermissions([
            'patients.view',
            'hospitals.view',
            'encounters.view',
            'documents.view',
            'documents.download',
            'documents.print',
        ]);

        $adminUser = User::firstOrCreate(
            ['email' => 'admin@hospisstant.test'],
            [
                'name' => 'System Super Admin',
                'password' => Hash::make('password'),
                'phone' => '+9779800000000',
                'is_active' => true,
                'preferred_date_calendar' => 'bs',
                'email_verified_at' => now(),
            ]
        );
        $adminUser->assignRole('Super Admin');
    }
}
