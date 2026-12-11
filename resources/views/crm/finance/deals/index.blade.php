@extends('crm.layout')
@section('title',\App\Support\Crm::t('Leasing Deals & Commissions','صفقات التأجير والعمولات'))
@section('content')
@php $t=fn($a,$b)=>\App\Support\Crm::t($a,$b);$me=auth()->user(); @endphp
<div class="page-header"><div><p class="eyebrow">LEASING / BROKERAGE</p><h1>{{ $t('Leasing Deals & Commissions','صفقات التأجير والعمولات') }}</h1><p class="subtext">{{ $t('Leasing submits the deal → accounting approves → invoice and staff payout follow collection.','موظف التأجير يقدم الصفقة ← المحاسبة تعتمد ← إصدار الفاتورة ثم صرف عمولة الموظف بعد التحصيل.') }}</p></div>
@if($me->canPermission('leasing.deals_create')&&$me->canResource('leases','view'))<a class="btn primary" href="{{ route('crm.deals.create') }}">＋ {{ $t('New leasing deal','صفقة تأجير جديدة') }}</a>@endif
</div>
<div class="card"><div class="table-wrap"><table class="data-table"><thead><tr><th>{{ $t('Deal','الصفقة') }}</th><th>{{ $t('Lease / property / unit','العقد / العقار / الوحدة') }}</th><th>{{ $t('Agent','الموظف') }}</th><th>{{ $t('Company commission','عمولة الشركة') }}</th><th>{{ $t('Agent share','حصة الموظف') }}</th><th>{{ $t('Status','الحالة') }}</th><th>{{ $t('Action','الإجراء') }}</th></tr></thead><tbody>
@forelse($records as $deal)
<tr><td><b>{{ $deal->deal_no }}</b><small class="fin-subline">{{ \App\Support\Crm::date($deal->created_at) }}</small></td><td>{{ $deal->contract_no }}<small class="fin-subline">{{ $deal->property_name }} / {{ $deal->unit_number }}</small></td><td>{{ $deal->employee_name?:'—' }}</td><td class="fin-money">{{ number_format($deal->commission_amount,2) }} AED</td><td class="fin-money">{{ number_format($deal->employee_share_amount,2) }} AED</td><td><span class="fin-status fin-status-{{ $deal->status }}">{{ $deal->status }}</span>@if($deal->invoice_status)<small class="fin-subline">{{ $t('Invoice','فاتورة') }}: {{ $deal->invoice_status }}</small>@endif</td><td><a class="btn tiny" href="{{ route('crm.deals.show',$deal->id) }}">{{ $t('View','فتح') }}</a></td></tr>
@empty<tr><td colspan="7" class="empty">{{ $t('No leasing deals yet. Submit a deal from an active lease.','لا توجد صفقات بعد؛ أضف صفقة من عقد إيجار نشط.') }}</td></tr>@endforelse
</tbody></table></div><div class="card-body">{{ $records->links() }}</div></div>
@endsection
