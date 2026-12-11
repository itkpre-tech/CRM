<?php
namespace App\Support;

/** A single allowlist for role management and for server-side authorization. */
final class AccessCatalog
{
    public const ACTIONS = [
        'view'=>['View','عرض'], 'create'=>['Add','إضافة'],
        'edit'=>['Edit','تعديل'], 'delete'=>['Archive','أرشفة'],
        'export'=>['Export CSV','تصدير'],
    ];

    public const EXTRA = [
        'tools.personal_view'=>['Tools: View personal documents, correspondence, daily reports, reminders and planner','Tools: View personal documents, correspondence, daily reports, reminders and planner'],
        'tools.personal_manage'=>['Tools: Create and manage own records','Tools: Create and manage own records'],
        'tools.business_view'=>['Tools: View business document registers','Tools: View business document registers'],
        'tools.business_manage'=>['Tools: Manage business document registers','Tools: Manage business document registers'],
        'tools.daily_review'=>['Tools: Review all daily reports','Tools: Review all daily reports'],
        'tools.correspondence_review'=>['Tools: Approve and reject correspondence','Tools: Approve and reject correspondence'],
        'tools.broadcast'=>['Tools: Select all staff as recipients','Tools: Select all staff as recipients'],
        'tools.clients_search'=>['Tools: Company-wide client search','Tools: Company-wide client search'],
        'tools.properties_search'=>['Tools: Company-wide property search','Tools: Company-wide property search'],
        'tools.clients_transfer'=>['Tools: Transfer client assignments','Tools: Transfer client assignments'],
        'tools.properties_transfer'=>['Tools: Transfer property assignments','Tools: Transfer property assignments'],
        'tools.sms_staff'=>['Tools: send staff SMS','Tools: send staff SMS'],
        'tools.sms_external'=>['Tools: send manually addressed SMS with consent','Tools: send manually addressed SMS with consent'],
        'tools.sms'=>['Tools: Send consented SMS and view own history','Tools: Send consented SMS and view own history'],
        'tools.reports'=>['Tools: Shared Call Centre reports entry','Tools: Shared Call Centre reports entry'],

        'complaints.invoice_view'=>['Complaints: view invoices','الشكاوى: عرض الفواتير'],
        'complaints.invoice_receive'=>['Complaints: record invoice receipt status','الشكاوى: تسجيل حالة الاستلام'],
        'complaints.invoice_manage'=>['Complaints: issue and void invoices','الشكاوى: إصدار وإلغاء الفواتير'],
        'installments.settlement_manage'=>['Installments: manage landlord bank accounts and settlements','الأقساط: إدارة تسويات الملاك'],
        'installments.receipt_correct'=>['Installments: correct posted receipts with reversal','الأقساط: تصحيح المقبوضات'],
        'marketing.send'=>['Marketing: send consented direct email / SMS','إرسال تسويق مباشر بموافقة العميل'],
        'marketing.contacts_view'=>['Marketing: view contacts','التسويق: view contacts'],
        'marketing.contacts_create'=>['Marketing: create contacts','التسويق: create contacts'],
        'marketing.contacts_edit'=>['Marketing: edit contacts','التسويق: edit contacts'],
        'marketing.contacts_delete'=>['Marketing: delete contacts','التسويق: delete contacts'],
        'marketing.contacts_export'=>['Marketing: export contacts','التسويق: export contacts'],
        'marketing.properties_view'=>['Marketing: view properties','التسويق: view properties'],
        'marketing.properties_create'=>['Marketing: create properties','التسويق: create properties'],
        'marketing.properties_edit'=>['Marketing: edit properties','التسويق: edit properties'],
        'marketing.properties_delete'=>['Marketing: delete properties','التسويق: delete properties'],
        'marketing.properties_export'=>['Marketing: export properties','التسويق: export properties'],
        'marketing.contracts_view'=>['Marketing: view contracts','التسويق: view contracts'],
        'marketing.contracts_create'=>['Marketing: create contracts','التسويق: create contracts'],
        'marketing.contracts_edit'=>['Marketing: edit contracts','التسويق: edit contracts'],
        'marketing.contracts_delete'=>['Marketing: delete contracts','التسويق: delete contracts'],
        'marketing.contracts_export'=>['Marketing: export contracts','التسويق: export contracts'],
        'marketing.reports_view'=>['Marketing: view reports','التسويق: view reports'],

        'call_center.inquiries_view'=>['Call Center: view inquiries and assignment queue','الكول سنتر: عرض الاستفسارات'],
        'call_center.inquiries_create'=>['Call Center: receive new inquiries','الكول سنتر: تسجيل استفسار جديد'],
        'call_center.inquiries_assign'=>['Call Center: distribute to Leasing / Local Sales','الكول سنتر: توزيع الاستفسارات'],
        'call_center.inquiries_followup'=>['Call Center: add follow-ups and statuses','الكول سنتر: متابعة الاستفسارات'],
        'call_center.department_review'=>['Call Center: review own department inquiries','مراجعة استفسارات القسم'],
        'call_center.reports'=>['Call Center: reporting and export','تقارير مركز الاتصال'],
        'call_center.pbx_view'=>['Call Center: view telephone billing','عرض سجلات الهاتف'],
        'call_center.pbx_import'=>['Call Center: import telephone billing','استيراد سجلات الهاتف'],
        'call_center.communicate'=>['Call Center: send client SMS and email','إرسال الرسائل للعملاء'],
        'leasing.inquiries_view'=>['Leasing: view my assigned inquiries','التأجير: عرض استفساراتي'],
        'leasing.inquiries_update'=>['Leasing: manage my inquiry follow-ups','التأجير: متابعة عملائي'],
        'selling.clients_view'=>['Selling: view clients','البيع: view clients'],
        'selling.clients_create'=>['Selling: create clients','البيع: create clients'],
        'selling.clients_edit'=>['Selling: edit clients','البيع: edit clients'],
        'selling.clients_delete'=>['Selling: delete clients','البيع: delete clients'],
        'selling.clients_export'=>['Selling: export clients','البيع: export clients'],
        'selling.properties_view'=>['Selling: view properties','البيع: view properties'],
        'selling.properties_create'=>['Selling: create properties','البيع: create properties'],
        'selling.properties_edit'=>['Selling: edit properties','البيع: edit properties'],
        'selling.properties_delete'=>['Selling: delete properties','البيع: delete properties'],
        'selling.properties_export'=>['Selling: export properties','البيع: export properties'],
        'selling.manage_all'=>['Selling: manage all consultants records','البيع: إدارة جميع السجلات'],
        'selling.reports_view'=>['Selling: shared reports entry','البيع: التقارير المشتركة'],
        'selling.inquiries_view'=>['Local Sales: view my assigned inquiries','المبيعات المحلية: عرض استفساراتي'],
        'selling.inquiries_update'=>['Local Sales: manage my inquiry follow-ups','المبيعات المحلية: متابعة عملائي'],

        'hr.financial_applications'=>['HR: view and submit financial applications','طلبات مالية للموارد البشرية'],
        'hr.cm_approval'=>['HR: CM approval and review','اعتماد الإدارة للموارد البشرية'],
        'hr.attendance_import'=>['Import fingerprint CSV','استيراد البصمة'],
        'hr.employee_files_view'=>['View employee documents','عرض مستندات الموظفين'],
        'hr.employee_files_upload'=>['Upload employee documents','رفع مستندات الموظفين'],
        'accounting.financial_reports'=>['View financial reports','التقارير المالية'],
        'accounting.pdc_view'=>['PDC: view cheques','الشيكات: عرض'],
        'accounting.pdc_create'=>['PDC: register cheques','الشيكات: تسجيل'],
        'accounting.pdc_update'=>['PDC: update cheque status','الشيكات: تحديث الحالة'],
        'accounting.pdc_export'=>['PDC: export register','الشيكات: تصدير'],
        'accounting.petty_view'=>['Petty cash: view balances and transactions','العهدة النقدية: عرض'],
        'accounting.petty_create'=>['Petty cash: submit funding and expenses','العهدة النقدية: إنشاء طلب'],
        'accounting.petty_approve'=>['Petty cash: approve or reject and post','العهدة النقدية: اعتماد وترحيل'],
        'accounting.petty_manage'=>['Petty cash: create funds','العهدة النقدية: إنشاء الصناديق'],
        'leasing.deals_view'=>['Leasing: view own commission deals','التأجير: عرض الصفقات الخاصة'],
        'leasing.deals_create'=>['Leasing: submit commission deals','التأجير: إنشاء صفقات العمولة'],
        'accounting.deals_view'=>['Accounting: view all commission deals','المحاسبة: عرض جميع الصفقات'],
        'accounting.deals_approve'=>['Accounting: approve or reject commission deals','المحاسبة: اعتماد أو رفض الصفقات'],
        'accounting.deals_payout'=>['Accounting: pay staff commission after collection','المحاسبة: صرف عمولة الموظف بعد التحصيل'],
        'accounting.periods_view'=>['Accounts: view business periods','المحاسبة: عرض الفترات المالية'],
        'accounting.periods_manage'=>['Accounts: create business periods','المحاسبة: إدارة الفترات المالية'],
        'accounting.periods_close'=>['Accounts: close financial periods','المحاسبة: إغلاق الفترات المالية'],
        'accounting.commission_view'=>['Accounts: view commission structures and allocations','المحاسبة: عرض هياكل وتوزيعات العمولات'],
        'accounting.commission_manage'=>['Accounts: manage commission structures and allocations','المحاسبة: إدارة هياكل وتوزيعات العمولات'],
        'accounting.cheques_view'=>['Accounts: view issued cheque register','المحاسبة: عرض سجل الشيكات الصادرة'],
        'accounting.cheques_manage'=>['Accounts: issue and manage cheques','المحاسبة: إصدار وإدارة الشيكات'],
        'accounting.payroll_view'=>['Accounts: view salary and payroll controls','المحاسبة: عرض الرواتب والاستقطاعات'],
        'accounting.payroll_manage'=>['Accounts: manage salary components, deductions and loans','المحاسبة: إدارة الرواتب والاستقطاعات والسلف'],
        'accounting.services_view'=>['Accounts: view other services','المحاسبة: عرض الخدمات الأخرى'],
        'accounting.services_manage'=>['Accounts: create other services','المحاسبة: إنشاء الخدمات الأخرى'],
        'accounting.workflow_review'=>['Accounts: approve or reject submitted accounting workflows','المحاسبة: اعتماد أو رفض المعاملات'],
        'accounting.deals_hod_review'=>['Deals: HOD approval stage','الصفقات: اعتماد رئيس القسم'],
        'accounting.deals_accounts_review'=>['Deals: Accounts approval stage','الصفقات: اعتماد الحسابات'],
        'accounting.commission_pay'=>['Accounts: record staff and other commission payments','المحاسبة: تسجيل صرف عمولات الموظفين والجهات الأخرى'],
        'accounting.loan_repay'=>['Accounts: record employee loan repayments','المحاسبة: تسجيل سداد قروض الموظفين'],
        'accounting.cheque_books_manage'=>['Accounts: manage cheque books and cheque ranges','المحاسبة: إدارة دفاتر الشيكات ونطاقاتها'],
        'accounting.rems_reports'=>['Accounts: view REMS migrated reports','المحاسبة: عرض تقارير REMS المهاجرة'],
        'accounting.rems_deals_view'=>['Accounts: view REMS deal register','المحاسبة: عرض سجل صفقات REMS'],
        'accounting.rems_deals_create'=>['Accounts: submit REMS deal records and receipts','المحاسبة: إنشاء صفقات REMS وتسجيل المقبوضات'],
        'accounting.medco_overhead_view'=>['Accounts: view Medco overhead labour and parts','الحسابات: عرض مصاريف ميدكو والعمالة'],
        'accounting.medco_overhead_manage'=>['Accounts: add and manage Medco overhead labour and parts','الحسابات: إدارة مصاريف ميدكو والعمالة'],
        'accounting.medco_overhead_export'=>['Accounts: export Medco overhead reports','الحسابات: تصدير تقارير ميدكو'],
    ];

    public static function sections(): array
    {
        $out=[];
        foreach (config('crm.sections',[]) as $section) {
            $list=[];
            foreach ($section['resources'] as $resource) {
                $spec=config('crm.resources.'.$resource);
                if (!$spec || !empty($spec['special'])) continue;
                $list[]=['key'=>$resource,'en'=>$spec['title'],'ar'=>$spec['ar'],
                    'locked'=>!empty($spec['locked'])];
            }
            if (!$list) continue;
            $out[]=['key'=>$section['key'],'en'=>$section['name'],'ar'=>$section['ar'],'resources'=>$list];
        }
        return $out;
    }

    public static function all(): array
    {
        $keys=[];
        foreach (self::sections() as $section) {
            foreach ($section['resources'] as $r) {
                foreach (array_keys(self::ACTIONS) as $action) {
                    if ($r['locked'] && in_array($action,['edit','delete'],true)) continue;
                    $keys[]=$r['key'].'.'.$action;
                }
            }
        }
        return array_merge($keys,array_keys(self::EXTRA));
    }

    public static function isAllowedKey(string $key): bool
    {
        return in_array($key,self::all(),true);
    }
}
