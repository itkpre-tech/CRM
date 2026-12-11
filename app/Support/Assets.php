<?php
namespace App\Support;
final class Assets {
    public const PAGES=['management'=>'Management','issuance'=>'Issuance','disposal'=>'Disposal','registration'=>'Registration and Insurance','reports'=>'Reports'];
    public const TABS=['management'=>['assets'=>'All Assets','groups'=>'Asset Master','brands'=>'Asset Brands','details'=>'Asset Details','invoices'=>'Asset Invoices','lines'=>'Invoice Cost Details'],'issuance'=>['issuances'=>'Asset Issuance'],'disposal'=>['disposals'=>'Asset Disposal'],'registration'=>['registrations'=>'Asset Registration','insurance'=>'Asset Insurance','insurers'=>'Manage Insurance Company'],'reports'=>['register'=>'Asset Register','asset-details'=>'Asset Details','issuances'=>'Issuance History','disposals'=>'Disposal Register','registrations'=>'Registration Report','insurance'=>'Insurance Report','invoices'=>'Invoice Register','lines'=>'Invoice Cost Details','maintenance'=>'Maintenance Report']];
    public const TABLES=['assets'=>'assets','groups'=>'asset_groups','brands'=>'asset_brands','details'=>'asset_details','issuances'=>'asset_issuances','disposals'=>'asset_disposals','registrations'=>'asset_coverages','insurance'=>'asset_coverages','insurers'=>'asset_insurers','invoices'=>'asset_invoices','lines'=>'asset_invoice_lines','maintenance'=>'asset_maintenance'];
    public const STATUS=['active','repair','retired','lost'];
    public const CATEGORIES=['vehicle','it','furniture','equipment','property','other'];
    public const DISPOSAL=['sale','scrap','donation','write_off','other'];
    // label, input type, required, optional fixed choices or reference source.
    public static function fields(string $tab): array {
        $text=fn($label,$required=false)=>[$label,'text',$required];
        $ref=fn($label,$source,$required=true)=>[$label,'relation',$required,$source];
        $select=fn($label,$choices)=>[$label,'select',true,$choices];
        $date=fn($label,$required=true)=>[$label,'date',$required];
        $money=fn($label,$required=true)=>[$label,'money',$required];
        $integer=fn($label,$required=false)=>[$label,'integer',$required];
        $notes=['Remarks','textarea',false];$active=['Active','checkbox',false];
        return match($tab){
            'assets'=>['asset_code'=>$text('Asset code',true),'detail_id'=>$ref('Asset basic details','details',false),'category'=>$select('Category',self::CATEGORIES),'branch'=>$text('Company branch',true),'name'=>$text('Name',true),'description'=>['Description','textarea',false],'serial_no'=>$text('Serial / plate number',true),'purchase_date'=>$date('Date of purchase'),'depreciation_days'=>$integer('Depreciation period (days)'),'life_days'=>$integer('Average lifetime (days)'),'purchase_cost'=>$money('Price (AED)'),'depreciated'=>['Depreciated','checkbox',false],'consumable'=>['Consumable','checkbox',false],'status'=>$select('Status',self::STATUS),'property_id'=>$ref('Related property','properties',false)],
            'groups'=>['name'=>$text('Asset group',true),'code'=>$text('Group code',true),'active'=>$active],
            'brands'=>['group_id'=>$ref('Asset group','groups'),'name'=>$text('Brand',true),'active'=>$active],
            'details'=>['brand_id'=>$ref('Asset brand','brands'),'name'=>$text('Basic details',true),'code'=>$text('Detail code',true),'active'=>$active],
            'issuances'=>['asset_id'=>$ref('Asset to issue','assets'),'employee_id'=>$ref('Issued to employee','employees'),'department'=>$text('Issued to department',true),'branch'=>$text('Company branch',true),'issued_on'=>$date('Date issued'),'remarks'=>$notes],
            'disposals'=>['asset_id'=>$ref('Asset to dispose','assets'),'disposed_on'=>$date('Date disposed'),'disposal_type'=>$select('Disposal type',self::DISPOSAL),'value'=>$money('Disposal value (AED)'),'remarks'=>$notes],
            'registrations'=>['asset_id'=>$ref('Asset to register','assets'),'start_date'=>$date('Registration date'),'expiry_date'=>$date('Registration expiry'),'remarks'=>$notes],
            'insurance'=>['asset_id'=>$ref('Asset to insure','assets'),'insurer_id'=>$ref('Insurance company','insurers'),'start_date'=>$date('Insurance date'),'expiry_date'=>$date('Insurance expiry'),'insured_amount'=>$money('Insured amount (AED)'),'policy_number'=>$text('Policy number'),'remarks'=>$notes],
            'insurers'=>['name'=>$text('Insurance company',true),'contact_person'=>$text('Contact person'),'contact_number'=>$text('Contact number'),'remarks'=>$notes,'active'=>$active],
            'invoices'=>['asset_id'=>$ref('Asset','assets'),'invoice_no'=>$text('Invoice number',true),'issuer'=>$text('Issued by / supplier',true),'under_employee_id'=>$ref('Under employee','employees',false),'issued_on'=>$date('Invoice date'),'amount'=>$money('Invoice amount (AED)'),'remarks'=>$notes,'active'=>$active],
            'lines'=>['invoice_id'=>$ref('Invoice','invoices'),'cost_type'=>$text('Cost type',true),'quantity'=>$integer('Quantity',true),'unit_price'=>$money('Unit price (AED)'),'remarks'=>$notes,'active'=>$active],
            'maintenance'=>['asset_id'=>$ref('Asset','assets'),'vendor_id'=>$ref('Vendor','vendors',false),'service_date'=>$date('Service date'),'next_service'=>$date('Next service',false),'cost'=>$money('Cost',false),'status'=>$select('Status',['scheduled','in_progress','done','cancelled']),'notes'=>$notes],
            default=>throw new \InvalidArgumentException('Unknown asset tab'),
        };
    }
    public static function can($user,string $action='view'):bool {return $user->canResource('assets',$action);}
    public static function shared($user):bool {return self::can($user)&&$user->canPermission('call_center.inquiries_view')&&$user->canPermission('call_center.reports');}
    public static function cents(string $amount):int {[$whole,$fraction]=array_pad(explode('.',$amount,2),2,'');return (int)$whole*100+(int)str_pad($fraction,2,'0');}
    public static function decimal(int $cents):string {return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);}
}
