<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Read-only reporting: permissions are checked per dataset, not merely per page. */
class AccountingReportsController extends Controller
{
    public function index(Request $request)
    {
        $user=$request->user();
        $finance=$user->canPermission('accounting.financial_reports');
        $deals=$user->canPermission('accounting.deals_view');
        $payroll=$user->canResource('payroll','view');
        abort_unless($finance||$deals||$payroll,403);
        $month=(string)$request->query('month',now()->format('Y-m'));
        if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$month) || $month<'2000-01'||$month>'2100-12')$month=now()->format('Y-m');
        [$year,$m]=array_map('intval',explode('-',$month));
        $first=sprintf('%04d-%02d-01',$year,$m);
        $last=\Carbon\Carbon::create($year,$m,1)->endOfMonth()->toDateString();
        $overview=[];$leasing=collect();$sales=collect();$salary=collect();
        if($finance){
            $overview['invoices']=(float)DB::table('invoices')->whereNull('deleted_at')->where('status','!=','cancelled')->whereBetween('issued_on',[$first,$last])->sum('total_amount');
            $overview['receipts']=(float)DB::table('payments')->whereNull('deleted_at')->whereBetween('paid_on',[$first,$last])->sum('amount');
            $overview['expenses']=(float)DB::table('expenses')->whereNull('deleted_at')->where('status','!=','cancelled')->whereBetween('expense_date',[$first,$last])->sum('amount');
            $overview['unpaid']=(float)DB::table('invoices')->whereNull('deleted_at')->whereNotIn('status',['paid','cancelled'])->selectRaw('COALESCE(SUM(total_amount-COALESCE(paid_amount,0)),0) AS due')->value('due');
        }
        if($deals){
            $leasing=DB::table('leasing_deals as d')->leftJoin('employees as e','e.id','=','d.employee_id')
                ->whereBetween('d.created_at',[$first.' 00:00:00',$last.' 23:59:59'])
                ->orderByDesc('d.id')->limit(150)->get(['d.deal_no','d.status','d.commission_amount','d.employee_share_amount','d.paid_on','d.id','e.name as employee_name']);
        }
        if($finance && $user->canResource('sales','view')){
            $sales=DB::table('sales as s')->join('units as u','u.id','=','s.unit_id')
                ->join('properties as p','p.id','=','u.property_id')->whereNull('s.deleted_at')
                ->whereBetween('s.sale_date',[$first,$last])->orderByDesc('s.id')->limit(150)
                ->get(['s.id','s.contract_no','s.sale_date','s.agreed_price','s.commission','s.status','u.unit_number','p.title as property_name']);
        }
        if($payroll){
            $salary=DB::table('payroll as pr')->join('employees as e','e.id','=','pr.employee_id')
                ->whereNull('pr.deleted_at')->whereNull('e.deleted_at')
                ->where('pr.pay_period','like',$month.'%')->orderBy('e.department')->orderBy('e.name')
                ->limit(200)->get(['pr.id','pr.pay_period','pr.basic_salary','pr.allowances','pr.deductions','pr.net_pay','pr.status','e.name','e.employee_code','e.department']);
        }
        $salaryTotal=(float)$salary->sum('net_pay');
        return view('crm.finance.reports',compact('finance','deals','payroll','month','overview','leasing','sales','salary','salaryTotal'));
    }
}
