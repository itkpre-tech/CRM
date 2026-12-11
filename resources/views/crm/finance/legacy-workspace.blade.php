@extends('crm.layout')
@section('title','Accounts Department')
@section('content')
<style>
.kp-accounts{font-family:Tahoma,Verdana,Arial,sans-serif;--acc-ink:#182b45;--acc-muted:#718096;--acc-line:#e4eaf1;--acc-soft:#f5f8fc;color:var(--acc-ink)}
.kp-accounts .acc-hero{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;padding:25px 28px;border:1px solid var(--acc-line);border-radius:18px;background:linear-gradient(120deg,#fff 0%,#f4f8fd 65%,#edf3fa 100%);margin-bottom:18px}
.kp-accounts .acc-eyebrow{font-size:11px;font-weight:800;letter-spacing:.13em;color:#73849b;margin:0 0 8px}
.kp-accounts h1{font-size:28px;line-height:1.15;margin:0;color:#172b45;letter-spacing:-.025em}
.kp-accounts .acc-sub{color:var(--acc-muted);margin:8px 0 0;max-width:760px;font-size:13px}
.kp-accounts .acc-stamp{border:1px solid #dce5ef;border-radius:12px;background:#fff;padding:10px 14px;font-size:12px;color:#60738b;white-space:nowrap}
.kp-accounts .acc-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:22px}
.kp-accounts .acc-kpi{border:1px solid var(--acc-line);border-radius:14px;background:#fff;padding:15px 17px;min-height:84px}
.kp-accounts .acc-kpi small{display:block;color:#718096;font-size:11px;font-weight:700;margin-bottom:8px}
.kp-accounts .acc-kpi strong{font-size:23px;letter-spacing:-.02em;color:#1d3554}
.kp-accounts .acc-section-head{display:flex;justify-content:space-between;align-items:center;margin:22px 0 11px}
.kp-accounts .acc-section-head h2{font-size:16px;margin:0;color:#233b59}
.kp-accounts .acc-section-head p{font-size:11px;color:#8290a2;margin:0}
.kp-accounts .acc-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.kp-accounts .acc-card{position:relative;display:flex;flex-direction:column;gap:8px;min-height:118px;padding:16px 17px;border:1px solid var(--acc-line);border-radius:14px;background:#fff;text-decoration:none;color:inherit;transition:border-color .15s,transform .15s,box-shadow .15s}
.kp-accounts .acc-card:hover{border-color:#9eb4ce;transform:translateY(-1px);box-shadow:0 8px 24px #1b35520c}
.kp-accounts .acc-card .acc-icon{width:30px;height:30px;display:grid;place-items:center;border-radius:9px;background:#edf3fa;color:#31577f;font-size:15px;font-weight:800}
.kp-accounts .acc-card strong{font-size:13px;color:#243b58}
.kp-accounts .acc-card small{font-size:11px;line-height:1.5;color:#78879a;max-width:95%}
.kp-accounts .acc-card .acc-arrow{position:absolute;right:16px;top:18px;color:#9aabbe}
.kp-accounts .acc-note{margin-top:20px;padding:12px 15px;border:1px solid #e5eaf0;border-radius:11px;background:#f8fafc;color:#738196;font-size:11px}
@media(max-width:900px){.kp-accounts .acc-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.kp-accounts .acc-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.kp-accounts .acc-hero{align-items:flex-start;flex-direction:column;padding:20px}.kp-accounts .acc-grid{grid-template-columns:1fr}.kp-accounts .acc-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
<div class="kp-accounts">
 <section class="acc-hero"><div><p class="acc-eyebrow">KINGS PALACE CRM / FINANCE & CONTROL</p><h1>Accounts Department</h1><p class="acc-sub">The new REMS Accounts workspace — deal approvals, commissions, cheque control, payroll deductions, service approvals and management reporting.</p></div><div class="acc-stamp">Financial workspace · AED</div></section>
 @if(!empty($metrics))<div class="acc-kpis">
  <div class="acc-kpi"><small>Business periods</small><strong>{{ number_format($metrics['periods']??0) }}</strong></div>
  <div class="acc-kpi"><small>Commission allocations</small><strong>{{ number_format($metrics['allocations']??0) }}</strong></div>
  <div class="acc-kpi"><small>Pending / unpaid commission</small><strong>{{ number_format($metrics['pending_commissions']??0) }}</strong></div>
  <div class="acc-kpi"><small>Active employee loan balance · AED</small><strong>{{ number_format($metrics['loan_balance']??0,2) }}</strong></div>
 </div>@endif
 <div class="acc-section-head"><h2>Accounts work areas</h2><p>Access is controlled by your assigned role</p></div>
 <div class="acc-grid">
 @if(auth()->user()->canPermission('accounting.medco_overhead_view'))<a class="acc-card" href="{{ route('crm.accounts.medco-overhead') }}"><span class="acc-icon">▦</span><strong>Medco Overhead</strong><small>Project staff attendance, labour-cost calculation, maintenance parts and project/date-range summaries</small><span class="acc-arrow">↗</span></a>@endif
 @if($canDeals)<a class="acc-card" href="{{ route('crm.accounts.rems-deals.index') }}"><span class="acc-icon">◇</span><strong>REMS Deal Register</strong><small>Sales, rental, renewal and other deal submissions, commission receipts and employee sharing</small><span class="acc-arrow">↗</span></a>@endif
 @if($canCreateDeal)<a class="acc-card" href="{{ route('crm.accounts.rems-deals.create') }}"><span class="acc-icon">＋</span><strong>New REMS Deal Submission</strong><small>Create a sales, rental, renewal or other deal and submit it for review</small><span class="acc-arrow">↗</span></a>@endif
 @if($canDealApprovals)<a class="acc-card" href="{{ route('crm.accounts.rems-deals.approvals') }}"><span class="acc-icon">✓</span><strong>REMS Deal Approval Queue</strong><small>HOD first-stage and Accounts second-stage approval</small><span class="acc-arrow">↗</span></a>@endif
 @if(auth()->user()->canPermission('accounting.deals_hod_review')||auth()->user()->canPermission('accounting.deals_accounts_review'))<a class="acc-card" href="{{ route('crm.accounts.legacy.deal-approvals') }}"><span class="acc-icon">✓</span><strong>Deal HOD & Accounts approvals</strong><small>Two-stage approval queue, review notes and approval history</small><span class="acc-arrow">↗</span></a>@endif
 @php($labels=['periods'=>['Business periods & closing','Create accounting periods, control posting dates and close periods','▦'],'commission-plans'=>['Commission structures & targets','Maintain rates, fixed amounts, effective dates and target tiers','％'],'allocations'=>['Commission assignments & payments','Allocate employee and other-recipient shares, approve and record payouts','⇄'],'issued-cheques'=>['Issued cheques register','Issue, track, print and update company cheque records','▤'],'salary-components'=>['Salary settings & basic pay','Recurring salary, allowances and deduction components','♙'],'payroll-adjustments'=>['Payroll deductions & additions','Submit, review and approve payroll adjustments','±'],'employee-loans'=>['Employee loans & repayments','Loan register, scheduled deductions, repayments and balances','↘'],'other-services'=>['Other services & sharing','Service intake, sharing allocations and Accounts approvals','◇']])
 @foreach($visible as $key)<a class="acc-card" href="{{ route('crm.accounts.legacy.index',$key) }}"><span class="acc-icon">{{ $labels[$key][2]??'▣' }}</span><strong>{{ $labels[$key][0]??$key }}</strong><small>{{ $labels[$key][1]??'Open module, create records and export data' }}</small><span class="acc-arrow">↗</span></a>@endforeach
 @if($canBooks)<a class="acc-card" href="{{ route('crm.accounts.legacy.cheque-books') }}"><span class="acc-icon">▥</span><strong>Cheque books & bank ranges</strong><small>Register cheque books, bank accounts and cheque number ranges</small><span class="acc-arrow">↗</span></a>@endif
 @if($reports)<a class="acc-card" href="{{ route('crm.accounts.rems-reports') }}"><span class="acc-icon">▤</span><strong>REMS Accounts reports</strong><small>Deal, commission, receivable, payroll, loan, cheque, service and sales reports</small><span class="acc-arrow">↗</span></a>@endif
 @if(auth()->user()->canPermission('accounting.financial_reports')||auth()->user()->canPermission('accounting.petty_view')||auth()->user()->canPermission('accounting.deals_view')||auth()->user()->canPermission('accounting.pdc_view')||auth()->user()->canResource('payroll','view'))<a class="acc-card" href="{{ route('crm.accounting.workspace') }}"><span class="acc-icon">⌂</span><strong>Accounting Control Center</strong><small>Chart of accounts, invoices, receipts, expenses, journals and trial balance</small><span class="acc-arrow">↗</span></a>@endif
 @if(auth()->user()->canPermission('accounting.pdc_view'))<a class="acc-card" href="{{ route('crm.pdc.index') }}"><span class="acc-icon">▧</span><strong>Incoming PDC register</strong><small>Received post-dated cheques, deposits, bounced cheques and status history</small><span class="acc-arrow">↗</span></a>@endif
 @if(auth()->user()->canPermission('accounting.petty_view'))<a class="acc-card" href="{{ route('crm.petty.index') }}"><span class="acc-icon">◈</span><strong>Petty cash & expenses</strong><small>Funds, expense claims, approvals, receipts and balance control</small><span class="acc-arrow">↗</span></a>@endif
 </div>
 <div class="acc-note">Migration note: the legacy REMS application is treated as retired. These work areas run inside Kings Palace CRM. The archive contains the legacy application source but not its production SQL Server database or a complete stored-procedure/schema export; do not treat CRM records as historical REMS balances until reconciled and imported.</div>
</div>
@endsection
