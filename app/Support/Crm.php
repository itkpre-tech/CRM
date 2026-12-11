<?php
namespace App\Support;

use DateTimeInterface;

class Crm {
 public static function ar():bool{return session('crm_locale',config('app.locale','en'))==='ar';}
 public static function t(string $english,string $arabic):string{return self::ar()?$arabic:$english;}
 public static function title(array $entry):string{return self::ar()?($entry['ar']??$entry['title']??$entry['name']):($entry['title']??$entry['label']??$entry['name']);}
 public static function field(array $f):string{return self::ar()?($f['ar']??$f['label']):$f['label'];}

 public static function date(mixed $value): string
 {
  if ($value instanceof DateTimeInterface) return $value->format('d-m-Y');
  if ($value === null || $value === '') return '—';
  $value = (string) $value;
  if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $value, $parts)) {
   return $parts[2].'-'.$parts[1];
  }
  if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?))?$/D', $value, $parts)) {
   return $value;
  }
  [, $year, $month, $day] = $parts;
  if (!checkdate((int) $month, (int) $day, (int) $year)) return '—';

  return "$day-$month-$year".(isset($parts[4]) ? ' '.$parts[4] : '');
 }

 public static function reportValue(string $field, mixed $value): mixed
 {
  if ($value !== null && preg_match('/(?:^(?:date|month)$|_(?:date|at|on|expiry|until|start|end|month)$|^(?:period|available)_(?:from|to)$)/D', $field)) {
   return self::date($value);
  }

  return $value;
 }

 public static function displayValue(array $f,mixed $value,array $labels=[]):string{
  if($value===null||$value==='')return '—';
  if($f['type']==='relation')return (string)($labels[$f['name']][$value]??'#'.$value);
  if($f['type']==='money')return number_format((float)$value,2).' AED';
  if(in_array($f['type'],['date','datetime'],true))return self::date($value);
  return (string)$value;
 }
}
