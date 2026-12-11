<?php
namespace App\Support;

use DateTimeImmutable;

/** Keep arrival and departure punches separate across attendance sources. */
final class AttendancePunchNormalizer
{
    public static function collect(array &$groups,string $code,string $timestamp,string $from,string $to,string $direction = ''): void
    {
        if($code==='' || strlen($code)>80)throw new \UnexpectedValueException('Invalid staff code.');
        $stamp=null;
        // ODBC normally returns ISO timestamps, optionally with fractional seconds.
        if(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,9})?$/D',$timestamp))$stamp=substr($timestamp,0,19);
        $dt=$stamp===null?false:DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$stamp);
        if(!$dt || $dt->format('Y-m-d H:i:s')!==$stamp)throw new \UnexpectedValueException('Invalid source timestamp.');
        $date=$dt->format('Y-m-d');if($date<$from || $date>$to)return;
        $time=$dt->format('H:i:s');$key=json_encode([$code,$date],JSON_THROW_ON_ERROR);
        $groups[$key] ??= ['code'=>$code, 'date'=>$date, 'punches'=>[]];
        $groups[$key]['punches'][strtoupper(trim($direction))][$time] = true;
    }
    public static function days(array $groups): array
    {
        $hasCheckoutState = false;
        foreach ($groups as $group) {
            if (isset($group['punches']['O'])) {
                $hasCheckoutState = true;
                break;
            }
        }

        $rows = [];
        foreach ($groups as $group) {
            $in = $out = null;
            foreach ($group['punches'] as $direction => $times) {
                foreach (array_keys($times) as $time) {
                    $isArrival = $direction !== 'O' && (($direction === 'I' && $hasCheckoutState) || $time < '12:00:00');
                    if ($isArrival) {
                        $in = $in === null ? $time : min($in, $time);
                    } else {
                        $out = $out === null ? $time : max($out, $time);
                    }
                }
            }
            $rows[] = ['code'=>$group['code'], 'date'=>$group['date'], 'check_in'=>$in, 'check_out'=>$out];
        }

        return $rows;
    }

    public static function changes(array $punches, object $existing, string $source): array
    {
        $sameSource = $existing->source === $source;
        if (!$sameSource && !in_array($existing->status, ['present', 'late', 'ignore_late', 'time_in_not_required', 'overtime'], true)) {
            return [];
        }

        $changes = [];
        $in = $punches['check_in'] ?? null;
        $out = $punches['check_out'] ?? null;
        if ($in !== null && (!$existing->check_in || ($sameSource && $in < $existing->check_in))) {
            $changes['check_in'] = $in;
        }
        if ($out !== null && (!$existing->check_out || ($sameSource && $out > $existing->check_out))) {
            $changes['check_out'] = $out;
        }

        return $changes;
    }
}
