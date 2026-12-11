<?php
namespace App\Support;

use DateTimeImmutable;
use UnexpectedValueException;

/** Strict, normalized export format. No fabricated calls or inferred extension mapping. */
final class PbxCsv
{
    public const HEADERS=['external_id','extension','employee_name','department','called_at','direction','phone','duration_seconds','charge'];
    public static function parse($handle): array
    {
        $header=fgetcsv($handle,0,',','"','');
        if(!$header)throw new UnexpectedValueException('CSV is empty.');
        $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
        $header=array_map('trim',$header);
        if($header!==self::HEADERS)throw new UnexpectedValueException('Use the supplied PBX CSV headers, in the same order.');
        $rows=[];$line=1;
        while(($cells=fgetcsv($handle,0,',','"',''))!==false){
            $line++;
            if($cells===[null])continue;
            if($line>5001)throw new UnexpectedValueException('Import at most 5,000 lines per file.');
            if(count($cells)!==count(self::HEADERS))throw new UnexpectedValueException("Line $line: incorrect number of columns.");
            $row=array_combine(self::HEADERS,array_map(fn($v)=>trim((string)$v),$cells));
            foreach(['external_id'=>190,'extension'=>40,'employee_name'=>190,'department'=>190,'phone'=>100] as $k=>$max){
                if(!preg_match('//u',$row[$k]) || strlen($row[$k])>$max || preg_match('/[\x00-\x1F\x7F]/',$row[$k]))throw new UnexpectedValueException("Line $line: invalid $k.");
            }
            if($row['external_id']==='' || $row['extension']==='')throw new UnexpectedValueException("Line $line: call ID and extension are required.");
            $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$row['called_at']);
            if(!$date || $date->format('Y-m-d H:i:s')!==$row['called_at'] || (int)$date->format('Y')<1000)throw new UnexpectedValueException("Line $line: use YYYY-MM-DD HH:MM:SS.");
            $row['direction']=strtolower($row['direction']);
            if(!in_array($row['direction'],['inbound','outbound','missed'],true))throw new UnexpectedValueException("Line $line: invalid direction.");
            if(!preg_match('/^\d{1,7}$/',$row['duration_seconds']) || (int)$row['duration_seconds']>604800)throw new UnexpectedValueException("Line $line: invalid duration in seconds.");
            $row['duration_seconds']=(int)$row['duration_seconds'];
            if($row['direction']==='missed' && $row['duration_seconds']!==0)throw new UnexpectedValueException("Line $line: missed calls must have zero duration.");
            if(!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/',$row['charge']))throw new UnexpectedValueException("Line $line: invalid non-negative charge.");
            $pieces=explode('.',$row['charge']);$row['charge']=(ltrim($pieces[0],'0')?:'0').'.'.str_pad($pieces[1]??'',2,'0');
            foreach(['employee_name','department','phone'] as $k)if($row[$k]==='')$row[$k]=null;
            $row['fingerprint']=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
            // MySQL's normal text collation is case-insensitive: reject duplicate IDs in a file.
            $key=strtolower($row['external_id']);
            if(isset($rows[$key]))throw new UnexpectedValueException("Line $line: duplicate call ID in this file.");
            $rows[$key]=$row;
        }
        if(!$rows)throw new UnexpectedValueException('No call records found.');
        return array_values($rows);
    }
}
