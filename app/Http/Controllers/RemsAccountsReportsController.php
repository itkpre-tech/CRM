<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** REMS Accounts report catalogue rebuilt over current CRM tables. */
class RemsAccountsReportsController extends Controller
{
    private array $reports = [
        'deal-details' => ['Deal Details', 'leasing_deals', 'created_at'],
        'rems-deal-register' => ['REMS Deal Register', 'account_rems_deals', 'transaction_date'],
        'rems-deal-property-details' => ['REMS Deal / Property Details', 'account_rems_deals', 'transaction_date'],
        'department-deal-summary' => ['Department Deal Summary', 'account_rems_deals', 'transaction_date'],
        'department-deal-summary-others' => ['Department Deal Summary – Other Recipients', 'account_rems_deals', 'transaction_date'],
        'rems-deal-receipts' => ['REMS Deal Commission Receipts', 'account_rems_deal_receipts', 'payment_date'],
        'deal-employees' => ['Deal Employees', 'leasing_deals', 'created_at'],
        'deal-property-summary' => ['Deal / Property Summary', 'leasing_deals', 'created_at'],
        'deal-receivables' => ['Deal Receivables', 'invoices', 'issued_on'],
        'department-properties' => ['Department Properties', 'properties', 'created_at'],
        'commission-staff' => ['Commission Payments – Staff', 'account_commission_allocations', 'created_at'],
        'commission-others' => ['Commission Payments – Other Recipients', 'account_commission_allocations', 'created_at'],
        'commission-slips' => ['Commission Slips', 'account_commission_allocations', 'created_at'],
        'commission-payment-history' => ['Commission Payment History', 'account_commission_payments', 'paid_on'],
        'commission-plans' => ['Commission Structure / Target List', 'account_commission_plans', 'starts_on'],
        'company-earnings' => ['Company Earnings', 'leasing_deals', 'created_at'],
        'pdc-register' => ['PDC Register', 'pdc_cheques', 'cheque_date'],
        'issued-cheques' => ['Issued Cheques', 'account_issued_cheques', 'cheque_date'],
        'payroll-summary' => ['Payroll Summary', 'payroll', 'pay_period'],
        'payslips' => ['Payslips', 'payroll', 'pay_period'],
        'employee-loans' => ['Employee Loans', 'account_employee_loans', 'issued_on'],
        'loan-repayments' => ['Employee Loan Repayments', 'account_employee_loan_repayments', 'paid_on'],
        'cheque-books' => ['Cheque Book Register', 'account_cheque_books', 'created_at'],
        'other-services' => ['Other Services', 'account_other_services', 'transaction_date'],
        'sales-summary' => ['Sales Summary', 'sales', 'sale_date'],
        'sales-details' => ['Sales Details', 'sales', 'sale_date'],
        'property-sales' => ['Property Sales', 'sales', 'sale_date'],
        'client-details' => ['Client Details', 'contacts', 'created_at'],
        'client-employees' => ['Client / Employee Reference', 'employees', 'created_at'],
        'property-employees' => ['Property / Employee Assignments', 'leasing_deals', 'created_at'],
        'business-periods' => ['Business Periods', 'account_business_periods', 'starts_on'],
        'maintenance-invoices' => ['Maintenance Complaint Invoices', 'invoices', 'issued_on'],
    ];

    public function index(Request $r, ?string $report = null)
    {
        abort_unless($r->user()->canPermission('accounting.rems_reports') || $r->user()->canPermission('accounting.financial_reports'), 403);
        $report = $report ?: (string) $r->query('report', 'deal-details');
        abort_unless(isset($this->reports[$report]), 404);
        [$title, $table, $dateColumn] = $this->reports[$report];
        $rows = collect(); $columns = []; $available = Schema::hasTable($table);
        $from = (string) $r->query('from', now()->startOfMonth()->toDateString());
        $to = (string) $r->query('to', now()->toDateString());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from)) $from = now()->startOfMonth()->toDateString();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) $to = now()->toDateString();
        if ($from > $to) [$from,$to]=[$to,$from];
        if ($available) {
            $columns = Schema::getColumnListing($table);
            $query = DB::table($table);
            if (in_array('deleted_at', $columns, true)) $query->whereNull('deleted_at');
            if (in_array($dateColumn, $columns, true) && $report !== 'payroll-summary' && $report !== 'payslips') $query->whereDate($dateColumn, '>=', $from)->whereDate($dateColumn, '<=', $to);
            if (in_array($dateColumn, $columns, true) && in_array($report, ['payroll-summary','payslips'], true)) $query->where($dateColumn, '>=', substr($from,0,7))->where($dateColumn, '<=', substr($to,0,7));
            if ($report === 'commission-staff') $query->where('recipient_type', 'employee');
            if ($report === 'commission-others') $query->whereIn('recipient_type', ['other','agency']);
            if ($q = trim((string) $r->query('q', ''))) {
                $stringCols = array_slice(array_values(array_filter($columns, fn($c) => !preg_match('/(^id$|_id$|amount|rate|balance|total|price|salary|tax|count|^is_|^active$)/i', $c))), 0, 8);
                if ($stringCols) $query->where(function($sub) use ($stringCols, $q) { foreach ($stringCols as $col) $sub->orWhere($col, 'like', '%'.$q.'%'); });
            }
            $rows = $query->orderByDesc('id')->limit(500)->get();
        }
        $catalog = $this->reports;
        return view('crm.finance.rems-reports', compact('report','title','table','available','columns','rows','catalog','from','to'));
    }

    public function export(Request $r, string $report)
    {
        abort_unless($r->user()->canPermission('accounting.rems_reports') || $r->user()->canPermission('accounting.financial_reports'), 403);
        abort_unless(isset($this->reports[$report]), 404);
        [$title,$table,$dateColumn] = $this->reports[$report];
        abort_unless(Schema::hasTable($table), 404);
        $columns = Schema::getColumnListing($table); $query = DB::table($table);
        if (in_array('deleted_at',$columns,true)) $query->whereNull('deleted_at');
        $from=(string)$r->query('from',now()->startOfMonth()->toDateString()); $to=(string)$r->query('to',now()->toDateString());
        if (in_array($dateColumn,$columns,true) && !in_array($report,['payroll-summary','payslips'],true)) $query->whereDate($dateColumn,'>=',$from)->whereDate($dateColumn,'<=',$to);
        if (in_array($dateColumn,$columns,true) && in_array($report,['payroll-summary','payslips'],true)) $query->whereBetween($dateColumn,[substr($from,0,7),substr($to,0,7)]);
        if ($report==='commission-staff') $query->where('recipient_type','employee');
        if ($report==='commission-others') $query->whereIn('recipient_type',['other','agency']);
        $rows=$query->orderBy('id')->cursor();
        return response()->streamDownload(function() use($rows,$columns){$out=fopen('php://output','w');fputcsv($out,$columns);foreach($rows as $row){$line=[];foreach($columns as $c)$line[]=$row->$c??'';fputcsv($out,$line);}fclose($out);},'kings-palace-rems-'.$report.'-'.now()->format('Ymd-His').'.csv',['Content-Type'=>'text/csv']);
    }
}
