<?php
namespace App\Services;

use Illuminate\Database\Query\Builder;

/** Shortcuts used by the daily operations screen; applied to lists and CSV alike. */
class OperationsFocus
{
    private const FILTERS = [
        'units' => ['available' => 'Available units', 'leased' => 'Leased units'],
        'leases' => ['renewals' => 'Renewals in 30 days', 'expiries' => 'Expiries in 60 days'],
        'installments' => ['overdue' => 'Overdue instalments'],
        'invoices' => ['receivables' => 'Outstanding invoices'],
        'complaints' => ['urgent' => 'Urgent open complaints', 'open' => 'Open complaints'],
        'work_orders' => ['pending' => 'Pending work orders'],
        'leads' => ['followups' => 'Follow-ups due'],
        'tasks' => ['due' => 'Tasks due'],
    ];

    public static function labels(string $resource): array
    {
        return self::FILTERS[$resource] ?? [];
    }

    public static function label(string $resource, string $focus): string
    {
        $en = self::labels($resource)[$focus] ?? '';
        if (!\App\Support\Crm::ar()) return $en;
        $ar = [
            'units'=>['available'=>'الوحدات المتاحة','leased'=>'الوحدات المؤجرة'],
            'leases'=>['renewals'=>'تجديدات خلال 30 يومًا','expiries'=>'عقود تنتهي خلال 60 يومًا'],
            'installments'=>['overdue'=>'الأقساط المتأخرة'],
            'invoices'=>['receivables'=>'الفواتير غير المحصلة'],
            'complaints'=>['urgent'=>'الشكاوى العاجلة','open'=>'الشكاوى المفتوحة'],
            'work_orders'=>['pending'=>'أوامر الصيانة المعلقة'],
            'leads'=>['followups'=>'متابعات العملاء المستحقة'],
            'tasks'=>['due'=>'المهام المستحقة'],
        ];
        return $ar[$resource][$focus] ?? $en;
    }

    public static function apply(Builder $query, string $resource, mixed $focus): string
    {
        if (!is_string($focus) || !array_key_exists($focus, self::labels($resource))) return '';
        $today = now()->toDateString();
        switch ($resource.':'.$focus) {
            case 'units:available': $query->where('availability','available'); break;
            case 'units:leased': $query->where('availability','leased'); break;
            case 'leases:renewals':
            case 'leases:expiries':
                $query->whereIn('status',['active','renewal_due'])
                    ->whereBetween('end_date', [$today,now()->addDays($focus==='renewals'?30:60)->toDateString()]); break;
            case 'installments:overdue': $query->whereNotIn('status',['paid','cancelled'])->where('due_date','<',$today)->whereColumn('amount','>','paid_amount'); break;
            case 'invoices:receivables': $query->where('status','!=','cancelled')->whereColumn('total_amount','>','paid_amount'); break;
            case 'complaints:urgent': $query->whereNotIn('status',['resolved','closed'])->whereIn('priority',['high','urgent']); break;
            case 'complaints:open': $query->whereNotIn('status',['resolved','closed']); break;
            case 'work_orders:pending': $query->whereIn('status',['new','approved','in_progress']); break;
            case 'leads:followups': $query->whereNotIn('stage',['won','lost'])->whereNotNull('next_follow_up')->whereDate('next_follow_up','<=',$today); break;
            case 'tasks:due': $query->whereNotIn('status',['done','cancelled'])->whereNotNull('due_date')->whereDate('due_date','<=',$today); break;
        }
        return $focus;
    }
}
