<?php
namespace App\Support;

use App\Models\User;

final class Selling
{
    public const PAGES = ['clients'=>'My Clients','properties'=>'Property Listing','reports'=>'Report'];
    public const TYPES = ['owner','seller','buyer','investor','other'];
    public const PROPERTY_TYPES = ['residential','commercial','industrial','land','mixed_use'];
    public static function can(?User $user, string $page, string $action='view'): bool
    {
        if (!$user || !isset(self::PAGES[$page])) return false;
        if ($page==='reports') return $action==='view' && $user->canPermission('selling.reports_view') && $user->canPermission('call_center.inquiries_view') && $user->canPermission('call_center.reports');
        return $user->canPermission('selling.'.$page.'_view') && $user->canPermission('selling.'.$page.'_'.$action);
    }
    public static function manager(User $user): bool {return $user->canPermission('selling.manage_all');}
    public static function fields(string $page): array
    {
        return match($page) {
            'clients'=>[
                'name'=>['Full name / company','text',true], 'kind'=>['Client type','select',true,self::TYPES],
                'company'=>['Company','text',false], 'phone'=>['Mobile','text',false], 'marketing_telephone'=>['Telephone','text',false],
                'email'=>['Email','email',false], 'marketing_title'=>['Title','text',false], 'marketing_website'=>['Website','url',false],
                'marketing_birth_date'=>['Birthday','date',false], 'nationality'=>['Nationality','text',false],
                'marketing_country'=>['Country','text',false], 'marketing_city'=>['City','text',false], 'address'=>['Address','textarea',false], 'notes'=>['Remarks','textarea',false],
            ],
            'properties'=>[
                'reference'=>['Property reference','text',true], 'title'=>['Heading / property name','text',true], 'owner_contact_id'=>['Owner / client','relation',true,'clients'],
                'property_type'=>['Property category','select',true,self::PROPERTY_TYPES], 'marketing_property_class'=>['Property class','text',false], 'marketing_property_no'=>['Property number','text',false],
                'marketing_project_id'=>['Developer project','relation',false,'projects'], 'marketing_country'=>['Country','text',false], 'marketing_state'=>['State','text',false], 'marketing_city'=>['City','text',false],
                'location'=>['Location','text',false], 'marketing_community'=>['Community','text',false], 'marketing_area'=>['Area','money',false], 'marketing_area_unit'=>['Area unit','select',false,['sqft','sqm']],
                'selling_buyer_category'=>['Who can buy','text',false], 'asking_price'=>['Asking price (AED)','money',true], 'selling_availability_for'=>['Available for','select',true,['sale','both']],
                'selling_listing_status'=>['Listing availability','select',true,['available','unavailable']], 'selling_available_on'=>['Available from','date',false], 'selling_valid_until'=>['Valid until','date',false],
                'selling_shared'=>['Share with other Selling consultants','checkbox',false], 'selling_share_ads'=>['May be used in advertisements (internal flag)','checkbox',false],
                'selling_description'=>['Listing description (visible on shared listing)','textarea',false], 'notes'=>['Private remarks','textarea',false],
            ],
            default=>[],
        };
    }
}
