<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Read-only, role-filtered daily operations snapshot. Never changes operational records. */
class OperationsSnapshot
{
    public static function get(Request $request): array
    {
        $user = $request->user();
        $can = fn (string $resource): bool => $user->canResource($resource,'view');
        $today = now()->toDateString();
        $in30 = now()->addDays(30)->toDateString();
        $in60 = now()->addDays(60)->toDateString();
        $cards = [];
        $queues = [];
        $addCard = function (string $key, string $en, string $ar, $value, string $resource, string $noteEn, string $noteAr) use (&$cards) {
            $cards[] = compact('key','en','ar','value','resource','noteEn','noteAr');
        };
        $addQueue = function (string $key, string $en, string $ar, string $module, string $resource, $rows, string $label, string $sub) use (&$queues) {
            $queues[] = compact('key','en','ar','module','resource','rows','label','sub');
        };

        if ($can('units')) {
            $base = DB::table('units')->whereNull('deleted_at');
            $available = (clone $base)->where('availability','available')->count();
            $leased = (clone $base)->where('availability','leased')->count();
            $total = (clone $base)->count();
            $addCard('occupancy','Leased availability','الوحدات المؤجرة',$leased.' / '.$total,'units','Active inventory state','حالة مخزون الوحدات');
            $addCard('vacancy','Available units','وحدات متاحة',$available,'units','Ready for new enquiries','متاحة للاستفسارات الجديدة');
        }
        if ($can('leases')) {
            $base = DB::table('leases')->whereNull('deleted_at')->whereIn('status',['active','renewal_due']);
            $renewing = (clone $base)->whereBetween('end_date',[$today,$in30])->count();
            $addCard('renewals','Lease renewals (30d)','تجديدات خلال 30 يومًا',$renewing,'leases','Active / renewal due contracts','عقود نشطة أو قيد التجديد');
            $rows = (clone $base)->whereBetween('end_date',[$today,$in60])->orderBy('end_date')->limit(8)->get(['id','contract_no','end_date','status']);
            $addQueue('leases','Lease expiries (60 days)','انتهاء عقود الإيجار (60 يومًا)','leasing','leases',$rows,'contract_no','end_date');
        }
        if ($can('installments')) {
            $base = DB::table('installments')->whereNull('deleted_at')->whereNotIn('status',['paid','cancelled'])->where('due_date','<',$today)->whereColumn('amount','>','paid_amount');
            $count = (clone $base)->count();
            $due = (float) (clone $base)->selectRaw('COALESCE(SUM(CASE WHEN amount > paid_amount THEN amount - paid_amount ELSE 0 END),0) AS due')->first()->due;
            $addCard('overdue','Overdue instalments','أقساط متأخرة',$count,'installments','AED '.number_format($due,2).' outstanding','المتبقي '.number_format($due,2).' درهم');
            $rows = (clone $base)->orderBy('due_date')->limit(8)->get(['id','reference','due_date','amount','paid_amount']);
            $addQueue('installments','Overdue collections','تحصيلات متأخرة','instalments','installments',$rows,'reference','due_date');
        }
        if ($can('invoices')) {
            $balance = (float) DB::table('invoices')->whereNull('deleted_at')->where('status','!=','cancelled')
                ->selectRaw('COALESCE(SUM(CASE WHEN total_amount > paid_amount THEN total_amount - paid_amount ELSE 0 END),0) AS due')->first()->due;
            $addCard('receivables','Open invoice balance','رصيد الفواتير المفتوح','AED '.number_format($balance,2),'invoices','Based on issued invoices','وفق الفواتير المسجلة');
        }
        if ($can('complaints')) {
            $base = DB::table('complaints')->whereNull('deleted_at')->whereNotIn('status',['resolved','closed']);
            $urgent = (clone $base)->whereIn('priority',['high','urgent'])->count();
            $addCard('complaints','High-priority complaints','شكاوى عالية الأولوية',$urgent,'complaints','Open and in progress','المفتوحة وقيد التنفيذ');
            $rows = (clone $base)->orderByRaw("CASE WHEN priority = 'urgent' THEN 0 WHEN priority = 'high' THEN 1 ELSE 2 END")->orderBy('id')->limit(8)->get(['id','ticket_no','subject','priority','status']);
            $addQueue('complaints','Service escalations','الشكاوى قيد المعالجة','complaints','complaints',$rows,'subject','priority');
        }
        if ($can('work_orders')) {
            $base = DB::table('work_orders')->whereNull('deleted_at')->whereIn('status',['new','approved','in_progress']);
            $addCard('maintenance','Pending work orders','أوامر صيانة مفتوحة',(clone $base)->count(),'work_orders','Not yet completed','لم تُنجز بعد');
            $rows = (clone $base)->orderBy('id')->limit(8)->get(['id','work_no','description','status']);
            $addQueue('work_orders','Maintenance pipeline','أعمال الصيانة الجارية','pm','work_orders',$rows,'work_no','status');
        }
        if ($can('leads')) {
            $base = DB::table('leads')->whereNull('deleted_at')->whereNotIn('stage',['won','lost'])->whereNotNull('next_follow_up')->whereDate('next_follow_up','<=',$today);
            $addCard('followups','Follow-ups due','متابعات العملاء المستحقة',(clone $base)->count(),'leads','Due today or earlier','اليوم أو قبل ذلك');
            $rows = (clone $base)->orderBy('next_follow_up')->limit(8)->get(['id','name','next_follow_up','stage']);
            $addQueue('leads','Client follow-ups','متابعات العملاء','call_center','leads',$rows,'name','next_follow_up');
        }
        if ($can('tasks')) {
            $base = DB::table('tasks')->whereNull('deleted_at')->whereNotIn('status',['done','cancelled'])->whereNotNull('due_date')->where('due_date','<=',$today);
            $addCard('tasks','Tasks due','مهام مستحقة',(clone $base)->count(),'tasks','Outstanding action items','مهام لم تنجز');
            $rows = (clone $base)->orderBy('due_date')->limit(8)->get(['id','title','due_date','priority']);
            $addQueue('tasks','Open assignments','المهام غير المنجزة','admin','tasks',$rows,'title','due_date');
        }
        return compact('cards','queues');
    }
}
