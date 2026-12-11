<?php
namespace App\Support;

use Illuminate\Validation\ValidationException;

final class Complaints
{
    public const PAGES = ['add-project'=>'Add Project','new-project'=>'New Project','create-project'=>'Create Project','projects'=>'Projects','complaints'=>'Complaints','invoice'=>'Complaint Invoice','expenses'=>'Expenses'];
    public const PROJECT_PAGES = ['add-project','new-project','create-project','projects'];
    public const STATUSES = ['open','assigned','in_progress','resolved','closed'];
    public const MONEY = ['required','regex:/^\d{1,9}(?:\.\d{1,2})?$/D'];
    public static function can($user, string $page, string $action = 'view'): bool
    {
        if (in_array($page, self::PROJECT_PAGES, true)) return $user->canResource('medco_projects','view') && ($action==='view' || $user->canResource('medco_projects',$action));
        if (!$user->canResource('complaints','view')) return false;
        if ($page==='invoice') return $user->canPermission('complaints.invoice_view') && ($action==='view' || $user->canPermission($action==='receive'?'complaints.invoice_receive':'complaints.invoice_manage'));
        if ($page==='expenses') return $user->canResource('expenses','view') && ($action==='view' || $user->canResource('expenses',$action));
        return $page==='complaints' && ($action==='view' || $user->canResource('complaints',$action));
    }
    public static function fail(string $field,string $message): never {throw ValidationException::withMessages([$field=>$message]);}
    // Quantities are thousandths, money is fils, percentage is basis points.
    public static function line(string $quantity,string $rate): int
    {
        if (!preg_match('/^\d{1,5}(?:\.\d{1,3})?$/D',$quantity) || !preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D',$rate)) self::fail('lines','Invalid quantity or rate.');
        [$a,$b]=array_pad(explode('.',$quantity,2),2,'');
        $q=(int)$a*1000+(int)str_pad($b,3,'0');
        if ($q<=0) self::fail('lines','Quantity must be positive.');
        $c=Installments::cents($rate);
        // Limit the product before multiplication to fit PHP int and DECIMAL(16,2).
        if ($c>intdiv(PHP_INT_MAX-500,$q)) self::fail('lines','Line amount exceeds supported range.');
        return intdiv($q*$c+500,1000);
    }
    public static function totals(array $lines,string $chargeMode,string $charge,string $discountMode,string $discount): array
    {
        $subtotal=0;$amounts=[];
        foreach ($lines as $line) {
            $amounts[]=self::line((string)$line['quantity'],(string)$line['rate']);
            $subtotal+=end($amounts);
            if ($subtotal>99999999999) self::fail('lines','Invoice subtotal exceeds AED 999,999,999.99.');
        }
        $adjust=static function(int $base,string $mode,string $value):int {
            if (!in_array($mode,['none','fixed','percent'],true) || !preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D',$value)) self::fail('amount','Invalid adjustment.');
            $n=Installments::cents($value);
            if ($mode==='none') return 0;
            if ($mode==='fixed') return $n;
            if ($n>10000) self::fail('amount','Percentage cannot exceed 100%.');
            return intdiv($base*$n+5000,10000);
        };
        $admin=$adjust($subtotal,$chargeMode,$charge);$gross=$subtotal+$admin;$deduction=$adjust($gross,$discountMode,$discount);
        if ($deduction>$gross || $gross-$deduction<=0 || $gross>99999999999) self::fail('amount','Invoice total must be positive and within the supported range.');
        return ['lines'=>$amounts,'subtotal'=>$subtotal,'admin'=>$admin,'discount'=>$deduction,'total'=>$gross-$deduction];
    }
}
