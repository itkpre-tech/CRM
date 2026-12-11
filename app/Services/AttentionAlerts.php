<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lightweight, read-only, module-scoped header reminders. Nothing is sent externally. */
final class AttentionAlerts
{
    public static function forUser(User $user): array
    {
        $today = now()->toDateString();
        $soon = now()->addDays(30)->toDateString();
        $alerts = [];

        $add = static function (string $module, string $resource, string $focus, string $english, string $arabic, $query) use ($user, &$alerts): void {
            if (!$user->canResource($resource,'view')) {
                return;
            }
            $count = $query()->count();
            if ($count > 0) {
                $alerts[] = compact('resource', 'focus', 'english', 'arabic', 'count');
            }
        };

        $add('leasing', 'leases', 'renewals', 'Contracts ending within 30 days', 'عقود تنتهي خلال 30 يومًا',
            fn () => DB::table('leases')->whereNull('deleted_at')->whereIn('status', ['active', 'renewal_due'])->whereBetween('end_date', [$today, $soon]));

        $add('instalments', 'installments', 'overdue', 'Overdue instalments', 'أقساط متأخرة',
            fn () => DB::table('installments')->whereNull('deleted_at')->whereNotIn('status', ['paid', 'cancelled'])->where('due_date', '<', $today)->whereColumn('amount', '>', 'paid_amount'));

        $add('complaints', 'complaints', 'urgent', 'Urgent complaints', 'شكاوى عاجلة',
            fn () => DB::table('complaints')->whereNull('deleted_at')->whereNotIn('status', ['resolved', 'closed'])->whereIn('priority', ['high', 'urgent']));

        $add('pm', 'work_orders', 'pending', 'Open maintenance orders', 'أوامر صيانة مفتوحة',
            fn () => DB::table('work_orders')->whereNull('deleted_at')->whereIn('status', ['new', 'approved', 'in_progress']));

        $add('call_center', 'leads', 'followups', 'Client follow-ups due', 'متابعات عملاء مستحقة',
            fn () => DB::table('leads')->whereNull('deleted_at')->whereNotIn('stage', ['won', 'lost'])->whereNotNull('next_follow_up')->whereDate('next_follow_up', '<=', $today));

        $add('admin', 'tasks', 'due', 'Overdue or due tasks', 'مهام تستحق المتابعة',
            fn () => DB::table('tasks')->whereNull('deleted_at')->whereNotIn('status', ['done', 'cancelled'])->whereNotNull('due_date')->where('due_date', '<=', $today));

        if (Schema::hasTable('crm_inquiries')) {
            if ($user->canPermission('call_center.inquiries_view')) {
                $count=DB::table('crm_inquiries')->whereNull('assigned_employee_id')->where('status','new')->count();
                if($count)$alerts[]=['resource'=>'leads','focus'=>'followups','english'=>'New inquiries awaiting distribution','arabic'=>'استفسارات تنتظر التوزيع',
                    'count'=>$count,'url'=>route('crm.inquiries.index',['status'=>'new'])];
            }
            if ($user->employee_id && ($user->canPermission('leasing.inquiries_view') || $user->canPermission('selling.inquiries_view'))) {
                $departments=[];
                if($user->canPermission('leasing.inquiries_view'))$departments[]='leasing';
                if($user->canPermission('selling.inquiries_view'))$departments[]='selling';
                $count=DB::table('crm_inquiries')->where('assigned_employee_id',$user->employee_id)->whereIn('department',$departments)
                    ->whereNotIn('status',['won','lost','closed'])->whereNotNull('next_follow_up')->where('next_follow_up','<=',now())->count();
                if($count)$alerts[]=['resource'=>'leads','focus'=>'followups','english'=>'Your customer inquiries need follow-up','arabic'=>'استفسارات عملائك تحتاج متابعة',
                    'count'=>$count,'url'=>route('crm.inquiries.index',['followup'=>'due'])];
            }
        }
        if ($user->canPermission('tools.personal_view') && Schema::hasTable('tools_reminder_recipients')) {
            $count=DB::table('tools_reminder_recipients as r')->join('tools_reminders as t','t.id','=','r.reminder_id')->where('r.user_id',$user->id)->whereNull('r.completed_at')->where('t.status','active')->where('t.due_at','<=',now())->count();
            if($count)$alerts[]=['resource'=>'tools','focus'=>'due','english'=>'Your reminders are due','arabic'=>'تذكيراتك المستحقة','count'=>$count,'url'=>route('crm.tools.index','reminders')];
            foreach(\App\Support\Tools::CORRESPONDENCE as $page){
                $count=DB::table('tools_correspondence_recipients as r')->join('tools_correspondence as t','t.id','=','r.correspondence_id')->where('r.user_id',$user->id)->whereNull('r.read_at')->where('t.kind',$page)->where('t.status','approved')->count();
                if($count)$alerts[]=['resource'=>'tools','focus'=>'unread','english'=>'Unread '.\App\Support\Tools::PAGES[$page],'arabic'=>'مراسلات غير مقروءة','count'=>$count,'url'=>route('crm.tools.index',$page)];
            }
        }
        return $alerts;
    }
}
