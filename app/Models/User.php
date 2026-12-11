<?php
namespace App\Models;

use App\Support\AccessCatalog;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;
    protected $fillable=['name','email','username','employee_id','password','role','modules','active','access_role_id','permission_overrides'];
    protected $hidden=['password','remember_token'];
    protected function casts(): array
    {
        return ['password'=>'hashed','modules'=>'array','active'=>'boolean',
            'permission_overrides'=>'array','email_verified_at'=>'datetime'];
    }

    public function accessRole(): BelongsTo
    {
        return $this->belongsTo(CrmAccessRole::class,'access_role_id');
    }

    public function canPermission(string $key): bool
    {
        if (!$this->active || !AccessCatalog::isAllowedKey($key)) return false;
        if (in_array($this->role,['owner','admin'],true)) return true;
        if ($this->access_role_id !== null) {
            $role=$this->accessRole;
            // Disabling a role must disable ALL of its permissions, including user overrides.
            if (!$role || !$role->active) return false;
            $overrides=$this->permission_overrides??[];
            if (array_key_exists($key,$overrides) && is_bool($overrides[$key])) return $overrides[$key];
            return in_array($key,$role->permissions??[],true);
        }
        // Existing unassigned employees keep their V7 module access until an administrator assigns a role.
        [$resource,$action]=explode('.',$key,2);
        if (array_key_exists($key,AccessCatalog::EXTRA)) {
            if (str_starts_with($key,'tools.')) return match($key) {
                'tools.personal_view' => $this->canModule('tools'),
                'tools.personal_manage' => $this->canModule('tools',true),
                default => false, // Company-wide records, sending and approval require explicit role permission.
            };
            if ($key==='selling.manage_all') return false; // Explicit cross-consultant access only.
            if (str_starts_with($key,'selling.') && !str_starts_with($key,'selling.inquiries_')) return $this->canModule('selling',!str_ends_with($key,'_view') && !str_ends_with($key,'_export'));
            if ($key==='marketing.send') return false; // Explicit permission only for external communications.
            if (str_starts_with($key,'marketing.')) return $this->canModule('marketing',!str_ends_with($key,'_view') && !str_ends_with($key,'_export'));
            return match ($key) {
                'hr.attendance_import','hr.employee_files_upload' => $this->canModule('hr',true),
                'hr.employee_files_view' => $this->canModule('hr'),
                'accounting.financial_reports' => $this->canModule('accounting'),
                'call_center.inquiries_view' => $this->canModule('call_center'),
                'call_center.inquiries_create','call_center.inquiries_followup' => $this->canModule('call_center',true),
                'leasing.inquiries_view','leasing.inquiries_update' => $this->canModule('leasing'),
                'selling.inquiries_view','selling.inquiries_update' => $this->canModule('selling'),
                'call_center.inquiries_assign' => false,
                // New financial controls require explicit role assignment, even for legacy staff.
                'accounting.petty_view','accounting.petty_create','accounting.petty_approve','accounting.petty_manage',
                'leasing.deals_view','leasing.deals_create','accounting.deals_view',
                'accounting.deals_approve','accounting.deals_payout' => false,
                default=>false,
            };
        }
        $module=config('crm.resources.'.$resource.'.module');
        if (!$module || $module==='admin') return false;
        return $this->canModule($module,in_array($action,['create','edit','delete'],true));
    }

    public function canResource(string $resource,string $action='view'): bool
    {
        return $this->canPermission($resource.'.'.$action);
    }

    public function canModule(string $module,bool $write=false): bool
    {
        if (!$this->active) return false;
        if (in_array($this->role,['owner','admin'],true)) return true;
        if ($this->access_role_id === null) {
            if ($module==='admin') return false;
            return !($write && $this->role==='viewer') && in_array($module,$this->modules??[],true);
        }
        if ($module==='tools') {
            foreach (\App\Support\Tools::PAGES as $page=>$label) {
                if ($write?\App\Support\Tools::write($this,$page):\App\Support\Tools::can($this,$page)) return true;
            }
            return false;
        }
        if (!$write && $module==='complaints' && ($this->canResource('medco_projects','view') || $this->canResource('complaints','view'))) return true;
        if (!$write && $module==='marketing' && ($this->canPermission('marketing.contacts_view') || $this->canPermission('marketing.properties_view') || $this->canPermission('marketing.contracts_view') || $this->canPermission('marketing.reports_view'))) return true;
        // Some workspaces consist of dedicated permission-controlled screens rather than generic resources.
        if (!$write && $module==='call_center' && (
            $this->canPermission('call_center.inquiries_view') || $this->canPermission('call_center.inquiries_create')
            || $this->canPermission('call_center.department_review') || $this->canPermission('call_center.pbx_view'))) return true;
        if (!$write && $module==='leasing' && (
            $this->canPermission('leasing.inquiries_view') || $this->canPermission('leasing.inquiries_update'))) return true;
        if (!$write && $module==='selling' && (
            $this->canPermission('selling.inquiries_view') || $this->canPermission('selling.inquiries_update') || $this->canPermission('selling.clients_view') || $this->canPermission('selling.properties_view') || $this->canPermission('selling.reports_view'))) return true;
        if (!$write && $module==='accounting' && (
            $this->canPermission('accounting.petty_view') || $this->canPermission('accounting.deals_view')
            || $this->canPermission('accounting.financial_reports') || $this->canPermission('accounting.periods_view')
            || $this->canPermission('accounting.commission_view') || $this->canPermission('accounting.cheques_view')
            || $this->canPermission('accounting.payroll_view') || $this->canPermission('accounting.services_view')
            || $this->canPermission('accounting.rems_reports') || $this->canPermission('accounting.rems_deals_view') || $this->canPermission('accounting.rems_deals_create')
            || $this->canPermission('accounting.deals_hod_review') || $this->canPermission('accounting.deals_accounts_review'))) return true;
        if (!$write && $module==='leasing' && (
            $this->canPermission('leasing.deals_view') || $this->canPermission('leasing.deals_create'))) return true;
        foreach (config('crm.sections',[]) as $section) {
            if ($section['key']!==$module) continue;
            foreach ($section['resources'] as $resource) {
                $spec=config('crm.resources.'.$resource);
                if (!$spec || !empty($spec['special'])) continue;
                foreach ($write?['create','edit','delete']:['view'] as $action) {
                    if ($this->canPermission($resource.'.'.$action)) return true;
                }
            }
            return false;
        }
        return false;
    }
}
