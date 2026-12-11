<?php
namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CallCenter
{
    public const PAGES = ['consultants'=>'Consultant Calls','departments'=>'Department Calls','followups'=>'CRM Call Follow-ups','transfers'=>'Transfer Calls','extensions'=>'Ext. Details','reports'=>'Reports'];
    public const STAGES = ['consultant'=>'Consultant report','crm_first'=>'CRM — 2nd day','manager'=>'Manager report','crm_second'=>'CRM — 15th day'];
    public const DEPARTMENTS = ['leasing'=>'Leasing','selling'=>'Sales'];
    public const TERMINAL = ['won','lost','closed'];
    public const META = ['inquiry_type'=>'Inquiry type','property_class'=>'Property class','country'=>'Country','city'=>'City','location'=>'Location','company_phone'=>'Company line','alternate_phone'=>'Alternate contact number'];
    public const REPORTS = ['summary'=>'Call Summary','details'=>'Call Details','source'=>'Calls by Source','followups'=>'Follow-up Details','full'=>'Full Details','custom'=>'Custom Call Details','sms'=>'SMS / Email Details','extensions'=>'Extension Summary','pbx'=>'Extension Call Details','transfers'=>'Transfer History'];

    public static function managerDepartment(User $user): ?string
    {
        if (!$user->employee_id || !$user->canPermission('call_center.department_review')) return null;
        $dept = DB::table('employees')->where('id',$user->employee_id)->whereNull('deleted_at')->where('status','active')->value('department');
        return array_search($dept,self::DEPARTMENTS,true) ?: null;
    }
    public static function stagesFor(User $user, object $inquiry): array
    {
        $out=[];
        if ($user->canPermission('call_center.inquiries_view') && $user->canPermission('call_center.inquiries_followup')) $out=['crm_first','crm_second'];
        if ($inquiry->assigned_employee_id && (int)$user->employee_id===(int)$inquiry->assigned_employee_id && $user->canPermission($inquiry->department.'.inquiries_update')) $out[]='consultant';
        if ($user->canPermission('call_center.department_review') && (in_array($user->role,['owner','admin'],true) || self::managerDepartment($user)===$inquiry->department)) $out[]='manager';
        // Administrator may record a consultant report on behalf of an assigned employee.
        if ($inquiry->assigned_employee_id && $user->active && in_array($user->role,['owner','admin'],true)) $out[]='consultant';
        return array_values(array_unique($out));
    }
    public static function dueAt(object $inquiry,string $stage): Carbon
    {
        $days=match($stage){'crm_first'=>max(0,(int)config('call_center.first_days',2)),'crm_second'=>max(0,(int)config('call_center.second_days',15)),default=>0};
        return Carbon::parse($inquiry->created_at)->startOfDay()->addDays($days);
    }
    public static function csvCell(mixed $value): string
    {
        $s=(string)($value??'');
        return preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/',$s) ? "'".$s : $s;
    }
}
