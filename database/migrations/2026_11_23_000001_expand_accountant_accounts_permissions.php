<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kings Palace Accounts V23.
 * Adds the accounting workflow permissions to the built-in Accountant preset.
 * Existing user assignments and all other custom roles remain unchanged.
 */
return new class extends Migration {
    public function up(): void
    {
        $role = DB::table('crm_access_roles')->where('name', 'Accountant')->first();
        if (!$role) return;

        $permissions = json_decode($role->permissions ?? '[]', true);
        if (!is_array($permissions)) $permissions = [];
        $accounts = [
            'accounting.pdc_view',
            'accounting.pdc_create',
            'accounting.pdc_update',
            'accounting.pdc_export',
            'accounting.petty_view',
            'accounting.petty_create',
            'accounting.petty_approve',
            'accounting.petty_manage',
            'leasing.deals_view',
            'accounting.deals_view',
            'accounting.deals_approve',
            'accounting.deals_payout',
        ];
        $permissions = array_values(array_unique(array_merge($permissions, $accounts)));
        DB::table('crm_access_roles')->where('id', $role->id)->update([
            'permissions' => json_encode($permissions),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep permission policies intact on rollback; admins can remove permissions explicitly.
    }
};
