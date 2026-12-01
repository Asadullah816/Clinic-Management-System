<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RolePermission extends Model
{
    protected $fillable = [
        'role',
        'permission',
    ];

    /**
     * In-memory per-request cache of loaded role permissions.
     *
     * @var array<string, array<int, string>>
     */
    private static array $cache = [];

    /**
     * Complete catalog of assignable module permissions.
     *
     * @return array<string, array{label: string, description: string, group: string}>
     */
    public static function allPermissions(): array
    {
        return [
            'dashboard.view' => [
                'label' => 'Dashboard',
                'description' => 'Access main clinic dashboard overview',
                'group' => 'General',
            ],
            'dashboard.financial' => [
                'label' => 'Dashboard Financial Overview',
                'description' => 'View revenue, expenses, outstanding & net profit cards',
                'group' => 'General',
            ],
            'patients.view' => [
                'label' => 'Patients (View)',
                'description' => 'View patient directory & patient profiles',
                'group' => 'Patients & Care',
            ],
            'patients.manage' => [
                'label' => 'Patients (Manage)',
                'description' => 'Create, edit, and delete patient records',
                'group' => 'Patients & Care',
            ],
            'medical_histories.manage' => [
                'label' => 'Medical History',
                'description' => 'Add, edit, and delete clinical history notes',
                'group' => 'Patients & Care',
            ],
            'appointments.manage' => [
                'label' => 'Appointments',
                'description' => 'View, book, edit, and cancel appointments',
                'group' => 'Patients & Care',
            ],
            'treatments.manage' => [
                'label' => 'Treatments Catalog',
                'description' => 'Create, edit, and delete catalog dental procedures',
                'group' => 'Dental Treatments',
            ],
            'patient_treatments.manage' => [
                'label' => 'Patient Treatments',
                'description' => 'Record & manage treatments performed for patients',
                'group' => 'Dental Treatments',
            ],
            'implants.manage' => [
                'label' => 'Dental Implants (Sales & Stock)',
                'description' => 'Manage implants inventory, doctor buyers, sales & failed implants',
                'group' => 'Dental Implants',
            ],
            'billing.manage' => [
                'label' => 'Invoices & Payments',
                'description' => 'Create/edit invoices and receive patient payments',
                'group' => 'Billing & Finance',
            ],
            'billing.view_outstanding' => [
                'label' => 'Outstanding Dues',
                'description' => 'View patient outstanding dues & send WhatsApp reminders',
                'group' => 'Billing & Finance',
            ],
            'expenses.manage' => [
                'label' => 'Expenses',
                'description' => 'Record & manage clinic expenses and categories',
                'group' => 'Billing & Finance',
            ],
            'reports.view' => [
                'label' => 'Reports & Analytics',
                'description' => 'View patient, payment, expense & financial reports',
                'group' => 'Reports & Administration',
            ],
            'inventory.manage' => [
                'label' => 'Pharmacy & Stock',
                'description' => 'Manage medicines, stock registry & in-clinic usage',
                'group' => 'Reports & Administration',
            ],
            'users.manage' => [
                'label' => 'Users, Roles & Settings',
                'description' => 'Manage user accounts, role permissions & clinic settings',
                'group' => 'Reports & Administration',
            ],
        ];
    }

    /**
     * Default permissions assigned to each role before customization.
     *
     * @return array<int, string>
     */
    public static function defaultPermissionsForRole(string $role): array
    {
        return match ($role) {
            User::ROLE_ADMIN => array_keys(self::allPermissions()),
            User::ROLE_DOCTOR => [
                'dashboard.view',
                'patients.view',
                'patients.manage',
                'medical_histories.manage',
                'appointments.manage',
                'treatments.manage',
                'patient_treatments.manage',
                'billing.view_outstanding',
            ],
            User::ROLE_ACCOUNTANT => [
                'dashboard.view',
                'dashboard.financial',
                'patients.view',
                'implants.manage',
                'billing.manage',
                'billing.view_outstanding',
                'expenses.manage',
                'reports.view',
            ],
            User::ROLE_RECEPTIONIST => [
                'dashboard.view',
                'patients.view',
                'patients.manage',
                'appointments.manage',
                'patient_treatments.manage',
                'billing.manage',
                'billing.view_outstanding',
            ],
            User::ROLE_STAFF => [
                'dashboard.view',
                'patients.view',
                'patients.manage',
                'medical_histories.manage',
                'appointments.manage',
                'treatments.manage',
                'patient_treatments.manage',
                'implants.manage',
                'billing.view_outstanding',
                'inventory.manage',
            ],
            default => [],
        };
    }

    /**
     * Return all effective permission keys for a given role.
     *
     * @return array<int, string>
     */
    public static function getForRole(string $role): array
    {
        if ($role === User::ROLE_ADMIN) {
            return array_keys(self::allPermissions());
        }

        if (! app()->runningUnitTests() && isset(self::$cache[$role])) {
            return self::$cache[$role];
        }

        if (! Schema::hasTable('role_permissions')) {
            return self::$cache[$role] = self::defaultPermissionsForRole($role);
        }

        $customized = Schema::hasTable('settings')
            && Setting::get("role_permissions_customized_{$role}") === '1';

        if (! $customized) {
            return self::$cache[$role] = self::defaultPermissionsForRole($role);
        }

        $perms = self::where('role', $role)->pluck('permission')->all();

        return self::$cache[$role] = $perms;
    }

    /**
     * Save custom checkbox permissions for a given role.
     *
     * @param  array<int, string>  $permissions
     */
    public static function syncForRole(string $role, array $permissions): void
    {
        if ($role === User::ROLE_ADMIN) {
            return;
        }

        $validKeys = array_keys(self::allPermissions());
        $filtered = array_values(array_unique(array_intersect($permissions, $validKeys)));

        DB::transaction(function () use ($role, $filtered) {
            self::where('role', $role)->delete();

            $now = now();
            $rows = array_map(fn (string $perm) => [
                'role' => $role,
                'permission' => $perm,
                'created_at' => $now,
                'updated_at' => $now,
            ], $filtered);

            if (! empty($rows)) {
                self::insert($rows);
            }

            Setting::set("role_permissions_customized_{$role}", '1');
        });

        self::flushCache();
    }

    /**
     * Reset all roles back to built-in default permissions.
     */
    public static function resetAllToDefaults(): void
    {
        DB::transaction(function () {
            self::query()->delete();
            foreach (array_keys(User::roles()) as $role) {
                Setting::forget("role_permissions_customized_{$role}");
            }
        });

        self::flushCache();
    }

    public static function flushCache(): void
    {
        self::$cache = [];
        Setting::flushCache();
    }
}
