<?php
namespace App\Support;

use App\Models\User;

final class Tools
{
    public const PAGES = [
        'medco-lpo'=>'Medco LPO','kpre-lpo'=>'KPRE LPO','medco-quotation'=>'Medco Quotation','kpre-quotation'=>'KPRE Quotation',
        'my-documents'=>'My Documents','daily-report'=>'Daily Report','memos'=>'Memos','minutes'=>'Minutes','messages'=>'Messages',
        'reminders'=>'Reminders','planner'=>'Planner','client-search'=>'Client Search','client-transfer'=>'Client Transfer',
        'property-search'=>'Property Search','property-transfer'=>'Property Transfer','sms'=>'SMS','web-mail'=>'Web Mail','reports'=>'Reports',
    ];
    public const DOCS = ['medco-lpo','kpre-lpo','medco-quotation','kpre-quotation','my-documents'];
    public const CORRESPONDENCE = ['memos','minutes','messages'];
    public const SEARCH = ['client-search','client-transfer','property-search','property-transfer'];
    public static function can(?User $u,string $page): bool {
        if(!$u || !isset(self::PAGES[$page])) return false;
        if($page==='reports') return $u->canPermission('tools.reports') && $u->canPermission('call_center.inquiries_view') && $u->canPermission('call_center.reports');
        if(in_array($page,self::SEARCH,true)) return $u->canPermission('tools.'.(str_starts_with($page,'client')?'clients':'properties').(str_ends_with($page,'transfer')?'_transfer':'_search'));
        if($page==='sms') return $u->canPermission('tools.sms');
        if($page==='web-mail') return $u->canPermission('tools.personal_view');
        if(in_array($page,self::DOCS,true) && $page!=='my-documents') return $u->canPermission('tools.business_view');
        return $u->canPermission('tools.personal_view');
    }
    public static function write(User $u,string $page): bool {
        return self::can($u,$page) && $u->canPermission(in_array($page,self::DOCS,true)&&$page!=='my-documents'?'tools.business_manage':'tools.personal_manage');
    }
    public static function reference(object $doc): string {
        $date=\Illuminate\Support\Carbon::parse($doc->document_date);
        $prefix=match($doc->kind){'medco-lpo'=>'MED','kpre-lpo'=>'KPRE','medco-quotation'=>'MED-Q','kpre-quotation'=>'KPRE-Q',default=>'DOC'};
        $digits=str_ends_with($doc->kind,'quotation')?4:3;
        return $prefix.'/'.$date->format('Y/m').'/'.str_pad((string)$doc->id,$digits,'0',STR_PAD_LEFT).($doc->status==='draft'?'D':'');
    }
    public static function phone(string $value): ?string {
        $value=preg_replace('/[\s()+-]/','',$value);
        if(str_starts_with($value,'00'))$value=substr($value,2);
        if(preg_match('/^05\d{8}$/D',$value))$value='971'.substr($value,1);
        return preg_match('/^[1-9]\d{7,14}$/D',$value)?$value:null;
    }
    public static function webmail(): ?string {
        $url=(string)config('tools.webmail_url');
        return filter_var($url,FILTER_VALIDATE_URL)&&parse_url($url,PHP_URL_SCHEME)==='https'&&!parse_url($url,PHP_URL_USER)&&!parse_url($url,PHP_URL_PASS)?$url:null;
    }
}
