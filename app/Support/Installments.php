<?php
namespace App\Support;
use Illuminate\Validation\ValidationException;
final class Installments {
    public const PAGES=['update'=>'Update Installments','replace'=>'Replace Installments','settlements'=>'Installment Settlements','received'=>'Edit Received'];
    public const MODES=['cash','cheque','bank_transfer','card'];
    public const MONEY=['required','regex:/^\d{1,12}(?:\.\d{1,2})?$/'];
    public static function cents(string|int|float $value): int {
        $s=(string)$value;
        if(!preg_match('/^\d{1,14}(?:\.\d{1,2})?$/D',$s))self::fail('amount','Invalid monetary amount.');
        [$whole,$fraction]=array_pad(explode('.',$s,2),2,'');
        return (int)$whole*100+(int)str_pad($fraction,2,'0');
    }
    public static function decimal(int $cents): string {return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);}
    public static function split(int $total,int $count): array {
        if($count<1||$count>60||$total<$count)self::fail('count','Each replacement must have a positive amount; use 1–60 payments.');
        $parts=array_fill(0,$count,intdiv($total,$count));$parts[$count-1]+=$total%$count;return $parts;
    }
    public static function fail(string $field,string $message): never {throw ValidationException::withMessages([$field=>$message]);}
    public static function can($user,string $action): bool {
        if(!$user->canResource('installments','view'))return false;
        return match($action){
            'view'=>true,'update'=>$user->canResource('installments','edit'),
            'replace'=>$user->canResource('installments','edit')&&$user->canResource('installments','create'),
            'receive'=>$user->canResource('installments','edit')&&$user->canResource('payments','create'),
            'settlements'=>$user->canPermission('installments.settlement_manage'),
            'correction'=>$user->canPermission('installments.receipt_correct')&&$user->canResource('payments','create'),
            'received'=>$user->canResource('payments','view'),default=>false};
    }
}
