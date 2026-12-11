<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\QuickSearchController;
use App\Http\Controllers\PropertyOverviewController;
use App\Http\Controllers\EmployeeFilesController;
use App\Http\Controllers\AttendanceImportController;
use App\Http\Controllers\HrOverviewController;
use App\Http\Controllers\AttendanceMonthlyController;
use App\Http\Controllers\AttendanceManagementController;
use App\Http\Controllers\AttendanceBulkController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\PropertyDeskController;
use App\Http\Controllers\AccountingWorkspaceController;
use App\Http\Controllers\PettyCashController;
use App\Http\Controllers\LeasingDealController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\HrReportsController;
use App\Http\Controllers\PdcController;
use App\Http\Controllers\AccountingReportsController;
use App\Http\Controllers\LegacyAccountsController;
use App\Http\Controllers\AccountsWorkflowController;
use App\Http\Controllers\RemsAccountsReportsController;
use App\Http\Controllers\RemsDealController;
use App\Http\Controllers\MedcoOverheadController;
Route::redirect('/','/dashboard');
// Legacy or bookmarked entry points for the standalone CRM.
Route::redirect('/home','/dashboard');
Route::redirect('/admin','/dashboard');
Route::redirect('/admin/dashboard','/dashboard');
Route::redirect('/crm','/dashboard');
Route::get('/login',[AuthController::class,'loginForm'])->name('login')->middleware('guest');
Route::post('/login',[AuthController::class,'login'])->name('login.submit')->middleware('guest');
Route::post('/logout',[AuthController::class,'logout'])->name('logout')->middleware('auth');
Route::get('/locale/{locale}',[AuthController::class,'locale'])->name('locale')->middleware('auth');
Route::get('/rss/properties.xml',[\App\Http\Controllers\RemsAdminController::class,'feed'])->middleware('throttle:60,1')->name('crm.rems-admin.feed');
Route::middleware(['auth','crm.access',\App\Http\Middleware\NormalizeHrDepartment::class])->group(function(){
 Route::prefix('admin-tools/rems')->name('crm.rems-admin.')->controller(\App\Http\Controllers\RemsAdminController::class)->group(function(){
  Route::get('report-export','export')->name('export');
  Route::get('files/{id}','file')->whereNumber('id')->name('file');
  Route::delete('files/{id}','deleteFile')->whereNumber('id')->name('file.delete');
  Route::post('errors/{id}/resolve','resolve')->whereNumber('id')->name('resolve');
  Route::post('rss-settings/save','rssSave')->name('rss.save');
  Route::post('rss-properties/publish','publish')->name('publish');
  Route::post('{page}/upload','upload')->name('upload');
  Route::get('{page}','index')->name('index');
  Route::post('{page}','save')->name('store');
  Route::put('{page}/{id}','save')->whereNumber('id')->name('update');
  Route::delete('{page}/{id}','remove')->whereNumber('id')->name('delete');
 });
 // REMS office Tools, with fixed page allowlists and authenticated private downloads.
 Route::prefix('tools')->name('crm.tools.')->controller(\App\Http\Controllers\ToolsController::class)->group(function(){
  $docs='medco-lpo|kpre-lpo|medco-quotation|kpre-quotation|my-documents';
  $correspondence='memos|minutes|messages';
  $personal='reminders|planner';
  Route::get('reports','reports')->name('reports');
  Route::get('my-documents/existing/{id}','existingDownload')->whereNumber('id')->name('existing.download');
  Route::post('daily-report','saveDaily')->name('daily.store');
  Route::put('daily-report/{id}','saveDaily')->whereNumber('id')->name('daily.update');
  Route::post('daily-report/{id}/archive','archiveDaily')->whereNumber('id')->name('daily.archive');
  Route::post('sms','sms')->middleware('throttle:5,1')->name('sms.send');
  Route::post('{page}/transfer','transfer')->where('page','client-transfer|property-transfer')->name('transfer');
  Route::post('{page}/documents','saveDocument')->where('page',$docs)->name('document.store');
  Route::put('{page}/documents/{id}','saveDocument')->where('page',$docs)->whereNumber('id')->name('document.update');
  Route::post('{page}/documents/{id}/upload','upload')->where('page',$docs)->whereNumber('id')->name('document.upload');
  Route::get('{page}/documents/{id}/files/{file}','download')->where('page',$docs)->whereNumber(['id','file'])->name('document.download');
  Route::post('{page}/documents/{id}/archive','archiveDocument')->where('page',$docs)->whereNumber('id')->name('document.archive');
  Route::post('{page}/correspondence','saveCorrespondence')->where('page',$correspondence)->name('correspondence.store');
  Route::put('{page}/correspondence/{id}','saveCorrespondence')->where('page',$correspondence)->whereNumber('id')->name('correspondence.update');
  Route::post('{page}/correspondence/{id}/review','review')->where('page',$correspondence)->whereNumber('id')->name('correspondence.review');
  Route::post('{page}/correspondence/{id}/read','read')->where('page',$correspondence)->whereNumber('id')->name('correspondence.read');
  Route::post('{page}/personal','savePersonal')->where('page',$personal)->name('personal.store');
  Route::put('{page}/personal/{id}','savePersonal')->where('page',$personal)->whereNumber('id')->name('personal.update');
  Route::post('{page}/personal/{id}/action','personalAction')->where('page',$personal)->whereNumber('id')->name('personal.action');
  Route::get('{page}','index')->where('page',implode('|',array_diff(array_keys(\App\Support\Tools::PAGES),['reports'])))->name('index');
 });
 Route::get('/dashboard',[DashboardController::class,'index'])->name('crm.dashboard');
 Route::get('/reports',[DashboardController::class,'reports'])->name('crm.reports');
 Route::get('/operations',[OperationsController::class,'index'])->name('crm.operations');
 Route::get('/property-overview/{id}',[PropertyOverviewController::class,'show'])->whereNumber('id')->name('crm.property.overview');

 // Guided property workflow. Every action checks its resource-level V8 permissions.
 Route::get('/pm/workspace',[PropertyDeskController::class,'index'])->name('crm.pm.index');
 Route::get('/pm/contacts/{kind}/create',[PropertyDeskController::class,'contactCreate'])->where('kind','owner|tenant')->name('crm.pm.contact.create');
 Route::post('/pm/contacts/{kind}',[PropertyDeskController::class,'contactStore'])->where('kind','owner|tenant')->name('crm.pm.contact.store');
 Route::get('/pm/properties/create',[PropertyDeskController::class,'propertyCreate'])->name('crm.pm.property.create');
 Route::post('/pm/properties',[PropertyDeskController::class,'propertyStore'])->name('crm.pm.property.store');
 Route::get('/pm/properties/{property}/units/create',[PropertyDeskController::class,'unitCreate'])->whereNumber('property')->name('crm.pm.unit.create');
 Route::post('/pm/properties/{property}/units',[PropertyDeskController::class,'unitStore'])->whereNumber('property')->name('crm.pm.unit.store');
 Route::get('/pm/units/{unit}/leases/create',[PropertyDeskController::class,'leaseCreate'])->whereNumber('unit')->name('crm.pm.lease.create');
 Route::post('/pm/units/{unit}/leases',[PropertyDeskController::class,'leaseStore'])->whereNumber('unit')->name('crm.pm.lease.store');

 // Call Center V11: inquiry intake, controlled dispatch and private team work queues.
 Route::get('/inquiries',[InquiryController::class,'index'])->name('crm.inquiries.index');
 Route::get('/inquiries/create',[InquiryController::class,'create'])->name('crm.inquiries.create');
 Route::post('/inquiries',[InquiryController::class,'store'])->middleware('throttle:30,1')->name('crm.inquiries.store');
 Route::get('/inquiries/{id}',[InquiryController::class,'show'])->whereNumber('id')->name('crm.inquiries.show');
 Route::get('/inquiries/{id}/edit',[InquiryController::class,'edit'])->whereNumber('id')->name('crm.inquiries.edit');
 Route::put('/inquiries/{id}',[InquiryController::class,'update'])->whereNumber('id')->name('crm.inquiries.update');
 Route::post('/inquiries/{id}/assign',[InquiryController::class,'assign'])->whereNumber('id')->name('crm.inquiries.assign');
 Route::post('/inquiries/{id}/follow-up',[InquiryController::class,'followUp'])->whereNumber('id')->name('crm.inquiries.followup');

 // REMS Call Centre: role-controlled queues, reviews, communications and telephone billing.
 Route::get('/call-center/{page}',[\App\Http\Controllers\CallCenterController::class,'index'])->where('page','consultants|departments|followups|transfers|extensions|reports')->name('crm.call-center.index');
 Route::post('/call-center/transfers',[InquiryController::class,'transferBatch'])->name('crm.call-center.transfer');
 Route::post('/call-center/inquiries/{id}/review/{stage}',[\App\Http\Controllers\CallCenterController::class,'review'])->whereNumber('id')->where('stage','consultant|crm_first|manager|crm_second')->name('crm.call-center.review');
 Route::post('/call-center/inquiries/{id}/message',[\App\Http\Controllers\CallCenterController::class,'message'])->whereNumber('id')->middleware('throttle:10,1')->name('crm.call-center.message');
 Route::post('/call-center/extensions/import',[\App\Http\Controllers\CallCenterController::class,'importPbx'])->middleware('throttle:5,1')->name('crm.call-center.pbx.import');

 // REMS Complaints and shared maintenance projects.
 Route::prefix('complaints')->name('crm.complaints.')->controller(\App\Http\Controllers\ComplaintsController::class)->group(function(){
  Route::get('photos/{id}','photo')->whereNumber('id')->name('photo');
  Route::get('{page}','index')->where('page','add-project|new-project|create-project|projects|complaints|invoice|expenses')->name('index');
  Route::post('projects','saveProject')->name('project.store');
  Route::put('projects/{id}','saveProject')->whereNumber('id')->name('project.update');
  Route::post('tickets','saveComplaint')->name('ticket.store');
  Route::put('tickets/{id}','saveComplaint')->whereNumber('id')->name('ticket.update');
  Route::delete('tickets/{id}','archive')->whereNumber('id')->name('ticket.archive');
  Route::post('tickets/{id}/transition','transition')->whereNumber('id')->name('ticket.transition');
  Route::post('tickets/{id}/photos','upload')->whereNumber('id')->name('ticket.photo');
  Route::post('invoice','invoice')->name('invoice.store');
  Route::post('invoice/{id}/receipt-status','receiptStatus')->whereNumber('id')->name('invoice.receipt');
  Route::post('invoice/{id}/void','voidInvoice')->whereNumber('id')->name('invoice.void');
  Route::post('expenses','expense')->name('expense.store');
  Route::put('expenses/{id}','expense')->whereNumber('id')->name('expense.update');
  Route::post('expenses/{id}/cancel','cancelExpense')->whereNumber('id')->name('expense.cancel');
 });

 // REMS Installments: one financial schedule with guarded receipt and settlement workflows.
 Route::prefix('installments')->name('crm.installments.')->controller(\App\Http\Controllers\InstallmentsController::class)->group(function(){
  Route::get('{page}','index')->where('page','update|replace|settlements|received')->name('index');
  Route::post('update/bulk','bulkReceive')->name('bulk');
  Route::post('update/{id}','update')->whereNumber('id')->name('update');
  Route::post('replace','replace')->name('replace');
  Route::post('settlements/bank','bank')->name('bank');
  Route::post('settlements','settle')->name('settle');
  Route::post('received/{id}','received')->whereNumber('id')->name('received');
 });

 // REMS Assets: one lifecycle for existing assets and new custody/coverage records.
 Route::prefix('assets')->name('crm.assets.')->controller(\App\Http\Controllers\AssetsController::class)->group(function(){
  Route::get('call-reports','callReports')->name('call-reports');
  Route::match(['get','post'],'photo/{id}','photo')->whereNumber('id')->name('photo');
  Route::get('{page}','index')->where('page','management|issuance|disposal|registration|reports')->name('index');
  Route::post('{page}/{tab}','save')->name('store');
  Route::put('{page}/{tab}/{id}','save')->whereNumber('id')->name('update');
  Route::post('{page}/{tab}/{id}/transition','transition')->whereNumber('id')->name('transition');
 });

 // REMS Selling: personal client/property records and permission-scoped shared reports.
 Route::prefix('selling')->name('crm.selling.')->controller(\App\Http\Controllers\SellingController::class)->group(function(){
  Route::get('reports','reports')->name('reports');
  Route::get('{page}','index')->where('page','clients|properties')->name('index');
  Route::get('{page}/create','form')->where('page','clients|properties')->name('create');
  Route::post('{page}','save')->where('page','clients|properties')->name('store');
  Route::post('{page}/attach','attach')->where('page','clients|properties')->name('attach');
  Route::post('{page}/batch','batch')->where('page','clients|properties')->name('batch');
  Route::get('{page}/{id}','show')->where('page','clients|properties')->whereNumber('id')->name('show');
  Route::get('{page}/{id}/edit','form')->where('page','clients|properties')->whereNumber('id')->name('edit');
  Route::put('{page}/{id}','save')->where('page','clients|properties')->whereNumber('id')->name('update');
  Route::post('{page}/{id}/details','detail')->where('page','clients|properties')->whereNumber('id')->name('detail.store');
  Route::match(['put','delete'],'{page}/{id}/details/{detail}','detail')->where('page','clients|properties')->whereNumber(['id','detail'])->name('detail.change');
  Route::post('properties/{id}/prices','price')->whereNumber('id')->name('price.store');
  Route::post('properties/{id}/images','upload')->whereNumber('id')->name('image.upload');
  Route::get('properties/{id}/images/{image}','image')->whereNumber(['id','image'])->name('image');
  Route::delete('properties/{id}/images/{image}','image')->whereNumber(['id','image'])->name('image.delete');
 });

 // Marketing REMS: fixed page allowlist, separate reporting route reuses Call Centre reports.
 Route::prefix('marketing')->name('crm.marketing.')->controller(\App\Http\Controllers\MarketingController::class)->group(function(){
  Route::post('direct/{id}/send','send')->whereNumber('id')->middleware('throttle:5,1')->name('send');
  Route::post('{page}/{id}/attributes',[\App\Http\Controllers\MarketingController::class,'attribute'])->where('page','contacts|properties')->whereNumber('id')->name('attribute.store');
  Route::match(['put','delete'],'{page}/{id}/attributes/{attribute}',[\App\Http\Controllers\MarketingController::class,'attribute'])->where('page','contacts|properties')->whereNumber(['id','attribute'])->name('attribute.change');
  Route::get('call-reports','callReports')->name('call-reports');
  Route::post('properties/{id}/images','uploadImage')->whereNumber('id')->name('image.upload');
  Route::get('properties/{id}/images/{image}','image')->whereNumber(['id','image'])->name('image');
  Route::delete('properties/{id}/images/{image}','image')->whereNumber(['id','image'])->name('image.delete');
  Route::post('{page}/attach','attach')->where('page','contacts|properties')->name('attach');
  Route::post('{page}/{id}/details/{type}','child')->where('page','developer-contracts|partnership-contracts')->whereNumber('id')->where('type','plan|installment|witness')->name('child.store');
  Route::match(['put','delete'],'{page}/{id}/details/{type}/{child}','child')->where('page','developer-contracts|partnership-contracts')->whereNumber(['id','child'])->where('type','plan|installment|witness')->name('child.change');
  $pages='contacts|properties|developer-contracts|partnership-contracts|advertisement|campaigns|direct';
  Route::get('{page}','index')->where('page',$pages.'|reports')->name('index');
  Route::get('{page}/create','form')->where('page',$pages)->name('create');
  Route::post('{page}','save')->where('page',$pages)->name('store');
  Route::get('{page}/{id}','show')->where('page',$pages)->whereNumber('id')->name('show');
  Route::get('{page}/{id}/edit','form')->where('page',$pages)->whereNumber('id')->name('edit');
  Route::put('{page}/{id}','save')->where('page',$pages)->whereNumber('id')->name('update');
  Route::delete('{page}/{id}','archive')->where('page',$pages)->whereNumber('id')->name('archive');
 });

 // Accounting V10 — explicit operations and role-protected posting endpoints.
 Route::get('/accounting/workspace',[AccountingWorkspaceController::class,'index'])->name('crm.accounting.workspace');
 Route::get('/accounting/rems',[LegacyAccountsController::class,'workspace'])->name('crm.accounts.legacy.workspace');
 // REMS Medco Overhead source workflow (project labour attendance, parts and date-range summary).
 Route::get('/accounting/medco-overhead',[MedcoOverheadController::class,'index'])->name('crm.accounts.medco-overhead');
 Route::post('/accounting/medco-overhead/labour',[MedcoOverheadController::class,'storeLabor'])->name('crm.accounts.medco-overhead.labour.store');
 Route::post('/accounting/medco-overhead/parts',[MedcoOverheadController::class,'storePart'])->name('crm.accounts.medco-overhead.parts.store');
 Route::delete('/accounting/medco-overhead/labour/{id}',[MedcoOverheadController::class,'deleteLabor'])->whereNumber('id')->name('crm.accounts.medco-overhead.labour.delete');
 Route::delete('/accounting/medco-overhead/parts/{id}',[MedcoOverheadController::class,'deletePart'])->whereNumber('id')->name('crm.accounts.medco-overhead.parts.delete');
 Route::get('/accounting/medco-overhead/export',[MedcoOverheadController::class,'export'])->name('crm.accounts.medco-overhead.export');
 Route::get('/accounting/rems-deals',[RemsDealController::class,'index'])->name('crm.accounts.rems-deals.index');
 Route::get('/accounting/rems-deals/create',[RemsDealController::class,'create'])->name('crm.accounts.rems-deals.create');
 Route::post('/accounting/rems-deals',[RemsDealController::class,'store'])->name('crm.accounts.rems-deals.store');
 Route::get('/accounting/rems-deals/{id}/edit',[RemsDealController::class,'edit'])->whereNumber('id')->name('crm.accounts.rems-deals.edit');
 Route::put('/accounting/rems-deals/{id}',[RemsDealController::class,'update'])->whereNumber('id')->name('crm.accounts.rems-deals.update');
 Route::get('/accounting/rems-deals/approvals',[RemsDealController::class,'approvals'])->name('crm.accounts.rems-deals.approvals');
 Route::post('/accounting/rems-deals/{id}/review/{stage}',[RemsDealController::class,'review'])->whereNumber('id')->name('crm.accounts.rems-deals.review');
 Route::post('/accounting/rems-deals/{id}/receipts',[RemsDealController::class,'receipt'])->whereNumber('id')->name('crm.accounts.rems-deals.receipt');
 Route::get('/accounting/rems-deals/{id}',[RemsDealController::class,'show'])->whereNumber('id')->name('crm.accounts.rems-deals.show');
 Route::get('/accounting/rems-reports',[RemsAccountsReportsController::class,'index'])->name('crm.accounts.rems-reports');
 Route::get('/accounting/rems-reports/{report}',[RemsAccountsReportsController::class,'index'])->name('crm.accounts.rems-reports.show');
 Route::get('/accounting/rems-reports/{report}/export',[RemsAccountsReportsController::class,'export'])->name('crm.accounts.rems-reports.export');
 Route::post('/accounting/rems/allocations/{id}/pay',[AccountsWorkflowController::class,'payCommission'])->whereNumber('id')->name('crm.accounts.legacy.commission.pay');
 Route::post('/accounting/rems/employee-loans/{id}/repay',[AccountsWorkflowController::class,'repayLoan'])->whereNumber('id')->name('crm.accounts.legacy.loan.repay');
 Route::get('/accounting/rems/cheque-books',[AccountsWorkflowController::class,'chequeBooks'])->name('crm.accounts.legacy.cheque-books');
 Route::post('/accounting/rems/cheque-books',[AccountsWorkflowController::class,'createChequeBook'])->name('crm.accounts.legacy.cheque-books.store');
 Route::post('/accounting/rems/deal-approvals/{id}/{stage}',[LegacyAccountsController::class,'dealReview'])->whereNumber('id')->name('crm.accounts.legacy.deal-review');
 Route::get('/accounting/rems/deal-approvals',[LegacyAccountsController::class,'dealApprovals'])->name('crm.accounts.legacy.deal-approvals');
 Route::get('/accounting/rems/{module}',[LegacyAccountsController::class,'index'])->name('crm.accounts.legacy.index');
 Route::get('/accounting/rems/{module}/create',[LegacyAccountsController::class,'create'])->name('crm.accounts.legacy.create');
 Route::post('/accounting/rems/{module}',[LegacyAccountsController::class,'store'])->name('crm.accounts.legacy.store');
 Route::get('/accounting/rems/{module}/export',[LegacyAccountsController::class,'export'])->name('crm.accounts.legacy.export');
 Route::post('/accounting/rems/{module}/{id}/review',[LegacyAccountsController::class,'review'])->whereNumber('id')->name('crm.accounts.legacy.review');
 Route::post('/accounting/rems/periods/{id}/close',[LegacyAccountsController::class,'closePeriod'])->whereNumber('id')->name('crm.accounts.legacy.period.close');
 Route::get('/accounting/rems/other-services/{id}/edit',[LegacyAccountsController::class,'serviceEdit'])->whereNumber('id')->name('crm.accounts.legacy.service.edit');
 Route::put('/accounting/rems/other-services/{id}',[LegacyAccountsController::class,'serviceUpdate'])->whereNumber('id')->name('crm.accounts.legacy.service.update');
 Route::get('/accounting/rems/other-services/{id}/print',[LegacyAccountsController::class,'servicePrint'])->whereNumber('id')->name('crm.accounts.legacy.service.print');
 Route::post('/accounting/rems/issued-cheques/{id}/status',[LegacyAccountsController::class,'chequeStatus'])->whereNumber('id')->name('crm.accounts.legacy.cheque.status');
 Route::get('/accounting/rems/issued-cheques/{id}/print',[LegacyAccountsController::class,'chequePrint'])->whereNumber('id')->name('crm.accounts.legacy.cheque.print');
 // V19: PDC management and permission-scoped accounting reports.
 Route::get('/accounting/pdc',[PdcController::class,'index'])->name('crm.pdc.index');
 Route::get('/accounting/pdc/create',[PdcController::class,'create'])->name('crm.pdc.create');
 Route::post('/accounting/pdc',[PdcController::class,'store'])->middleware('throttle:30,1')->name('crm.pdc.store');
 Route::get('/accounting/pdc/export',[PdcController::class,'export'])->name('crm.pdc.export');
 Route::get('/accounting/pdc/{id}',[PdcController::class,'show'])->whereNumber('id')->name('crm.pdc.show');
 Route::post('/accounting/pdc/{id}/status',[PdcController::class,'status'])->whereNumber('id')->name('crm.pdc.status');
 Route::get('/accounting/finance-reports',[AccountingReportsController::class,'index'])->name('crm.accounting.reports');
 Route::get('/accounting/petty-cash',[PettyCashController::class,'index'])->name('crm.petty.index');
 Route::post('/accounting/petty-cash/funds',[PettyCashController::class,'createFund'])->name('crm.petty.funds.store');
 Route::post('/accounting/petty-cash/transactions',[PettyCashController::class,'store'])->name('crm.petty.transactions.store');
 Route::get('/accounting/petty-cash/transactions/{id}/receipt',[PettyCashController::class,'receipt'])->whereNumber('id')->name('crm.petty.receipt');
 Route::post('/accounting/petty-cash/transactions/{id}/approve',[PettyCashController::class,'approve'])->whereNumber('id')->name('crm.petty.approve');
 Route::post('/accounting/petty-cash/transactions/{id}/reject',[PettyCashController::class,'reject'])->whereNumber('id')->name('crm.petty.reject');
 Route::get('/leasing/deals',[LeasingDealController::class,'index'])->name('crm.deals.index');
 Route::get('/leasing/deals/create',[LeasingDealController::class,'create'])->name('crm.deals.create');
 Route::post('/leasing/deals',[LeasingDealController::class,'store'])->name('crm.deals.store');
 Route::get('/leasing/deals/{id}',[LeasingDealController::class,'show'])->whereNumber('id')->name('crm.deals.show');
 Route::post('/leasing/deals/{id}/approve',[LeasingDealController::class,'approve'])->whereNumber('id')->name('crm.deals.approve');
 Route::post('/leasing/deals/{id}/reject',[LeasingDealController::class,'reject'])->whereNumber('id')->name('crm.deals.reject');
 Route::post('/leasing/deals/{id}/receipt',[LeasingDealController::class,'receipt'])->whereNumber('id')->name('crm.deals.receipt');
 Route::post('/leasing/deals/{id}/payout',[LeasingDealController::class,'payout'])->whereNumber('id')->name('crm.deals.payout');
 Route::get('/quick-search',[QuickSearchController::class,'index'])->middleware('throttle:30,1')->name('crm.quick-search');
 Route::get('/accounting/trial-balance',[FinanceController::class,'trialBalance'])->name('crm.finance.trial');
 Route::get('/accounting/receivables',[FinanceController::class,'ageing'])->name('crm.finance.ageing');
 Route::get('/profile',[AuthController::class,'profile'])->name('crm.profile');
 Route::post('/profile/password',[AuthController::class,'changePassword'])->name('crm.password');
 // REMS HR workflows (existing attendance and employee routes remain intact).
 Route::get('/hr/workflow/{page}',[\App\Http\Controllers\RemsHrController::class,'index'])->whereIn('page',['short-visits','overtime','approvals'])->name('crm.hr.workflow');
 Route::post('/hr/short-visits/{id?}',[\App\Http\Controllers\RemsHrController::class,'saveVisit'])->whereNumber('id')->name('crm.hr.visits.save');
 Route::post('/hr/overtime/{id?}',[\App\Http\Controllers\RemsHrController::class,'saveOvertime'])->whereNumber('id')->name('crm.hr.overtime.save');
 Route::delete('/hr/overtime/{id}',[\App\Http\Controllers\RemsHrController::class,'deleteOvertime'])->whereNumber('id')->name('crm.hr.overtime.delete');
 Route::post('/hr/financial-applications/{kind}',[\App\Http\Controllers\RemsHrController::class,'saveFinancialApplication'])->whereIn('kind',['loan','payment-plan'])->name('crm.hr.financial.save');
 Route::post('/hr/approvals/{kind}/{id}',[\App\Http\Controllers\RemsHrController::class,'review'])->whereIn('kind',['short','leave','loan','payment-plan'])->whereNumber('id')->name('crm.hr.approvals.review');
 Route::prefix('hr/leave-request-approval')->name('crm.hr.leave-approval.')->controller(\App\Http\Controllers\LeaveRequestApprovalController::class)->group(function(){
  Route::get('/','index')->name('index');
  Route::get('/{id}','show')->whereNumber('id')->name('show');
  Route::post('/{id}','update')->whereNumber('id')->name('update');
 });
 Route::get('/hr/overview',[HrOverviewController::class,'index'])->name('crm.hr.overview');
 // HR V16: separate role-protected, read-only reporting workspace.
 Route::get('/hr/reports',[HrReportsController::class,'index'])->name('crm.hr.reports.index');
 Route::prefix('hr/reports/{register}')->whereIn('register', ['overtime', 'short-visits'])
  ->withoutMiddleware(\App\Http\Middleware\NormalizeHrDepartment::class)
  ->controller(\App\Http\Controllers\RemsHrController::class)->group(function () {
   Route::get('/summary', 'registerSummary')->name('crm.hr.reports.register-summary');
   Route::post('/register', 'storeRegister')->name('crm.hr.reports.register-store');
  });
 Route::match(['get', 'post'],'/hr/reports/employees',[HrReportsController::class,'employeeListing'])->name('crm.hr.reports.employees');
 Route::match(['get', 'post'],'/hr/reports/employee-details',[HrReportsController::class,'employeeDetails'])->name('crm.hr.reports.employee-details');
 Route::get('/hr/reports/attendance-details',[HrReportsController::class,'attendanceDetails'])->name('crm.hr.reports.attendance-details');
 Route::get('/hr/reports/daily-attendance',[HrReportsController::class,'attendanceDetails'])->name('crm.hr.reports.daily');
 Route::get('/hr/reports/attendance-summary',[AttendanceMonthlyController::class,'index'])->name('crm.hr.reports.attendance-summary');
 Route::get('/hr/reports/attendance-summary/export',[AttendanceMonthlyController::class,'export'])->name('crm.hr.reports.attendance-summary.export');
 Route::withoutMiddleware(\App\Http\Middleware\NormalizeHrDepartment::class)->group(function () {
  Route::get('/hr/reports/leave-summary',[HrReportsController::class,'leaveSummary'])->name('crm.hr.reports.leave-summary');
  Route::get('/hr/reports/leave-summary/employees/{employee}',[HrReportsController::class,'employeeLeaveDetails'])
   ->whereNumber('employee')->name('crm.hr.reports.employee-leave-details');
 });
 Route::get('/hr/reports/document-expiry',[HrReportsController::class,'documentExpiry'])->name('crm.hr.reports.document-expiry');
 Route::get('/hr/reports/alerts',[HrReportsController::class,'documentExpiry'])
  ->withoutMiddleware(\App\Http\Middleware\NormalizeHrDepartment::class)->name('crm.hr.reports.alerts');
 Route::get('/hr/reports/job-performance',[HrReportsController::class,'performance'])->name('crm.hr.reports.performance');
 Route::get('/hr/attendance',[AttendanceManagementController::class,'index'])->name('crm.hr.attendance.index');
 Route::post('/hr/attendance/edit',[AttendanceManagementController::class,'update'])->middleware('throttle:12,1')->name('crm.hr.attendance.update');
 Route::get('/hr/attendance/employees/{employee}/current-month',[AttendanceManagementController::class,'employeeMonth'])->whereNumber('employee')->name('crm.hr.attendance.employee-month');
 Route::post('/hr/attendance/view-print',[AttendanceManagementController::class,'preparePrint'])->name('crm.hr.attendance.print.prepare');
 Route::get('/hr/attendance/view-print/{token}',[AttendanceManagementController::class,'preview'])->whereUuid('token')->name('crm.hr.attendance.print.preview');
 Route::get('/hr/attendance/bulk',[AttendanceBulkController::class,'index'])->name('crm.hr.attendance.bulk');
 Route::post('/hr/attendance/bulk',[AttendanceBulkController::class,'store'])->middleware('throttle:12,1')->name('crm.hr.attendance.bulk.store');
 Route::get('/hr/attendance/monthly',[AttendanceMonthlyController::class,'redirectToReport'])->name('crm.hr.attendance.monthly');
 Route::get('/hr/attendance/monthly/export',[AttendanceMonthlyController::class,'export'])->name('crm.hr.attendance.monthly.export');
 Route::get('/hr/attendance/import',[AttendanceImportController::class,'form'])->name('crm.hr.attendance.import');
 Route::post('/hr/attendance/import',[AttendanceImportController::class,'import'])->middleware('throttle:10,1')->name('crm.hr.attendance.import.submit');
 Route::post('/hr/attendance/system/sync',[\App\Http\Controllers\AttendanceSystemSyncController::class,'sync'])->middleware('throttle:3,1')->name('crm.hr.attendance.system.sync');
 Route::post('/hr/attendance/device/sync',[\App\Http\Controllers\BiometricSyncController::class,'sync'])->middleware('throttle:3,1')->name('crm.hr.attendance.device.sync');
 Route::get('/hr/attendance/template',[AttendanceImportController::class,'template'])->name('crm.hr.attendance.template');
 Route::post('/hr/employees/{employee}/files',[EmployeeFilesController::class,'upload'])->whereNumber('employee')->name('crm.hr.employee.files.upload');
 Route::get('/hr/employees/{employee}/files/{file}',[EmployeeFilesController::class,'download'])->whereNumber('employee')->whereNumber('file')->name('crm.hr.employee.files.download');
 Route::post('/hr/employees/{employee}/profile-records/{type}',[\App\Http\Controllers\EmployeeProfileRecordsController::class,'save'])->whereNumber('employee')->name('crm.hr.employee.profile-records.store');
 Route::put('/hr/employees/{employee}/profile-records/{type}/{id}',[\App\Http\Controllers\EmployeeProfileRecordsController::class,'save'])->whereNumber(['employee','id'])->name('crm.hr.employee.profile-records.update');
 Route::patch('/hr/employees/{employee}/profile-records/{type}/{id}/status',[\App\Http\Controllers\EmployeeProfileRecordsController::class,'status'])->whereNumber(['employee','id'])->name('crm.hr.employee.profile-records.status');
 Route::get('/access-roles',[RoleController::class,'index'])->name('crm.roles');
 Route::get('/access-roles/create',[RoleController::class,'create'])->name('crm.roles.create');
 Route::post('/access-roles',[RoleController::class,'save'])->name('crm.roles.store');
 Route::get('/access-roles/{id}/edit',[RoleController::class,'edit'])->whereNumber('id')->name('crm.roles.edit');
 Route::put('/access-roles/{id}',[RoleController::class,'save'])->whereNumber('id')->name('crm.roles.update');
 Route::get('/users',[AdminController::class,'users'])->name('crm.users');
 Route::get('/users/create',[AdminController::class,'userCreate'])->name('crm.users.create');
 Route::post('/users',[AdminController::class,'userSave'])->name('crm.users.store');
 Route::get('/users/{id}/edit',[AdminController::class,'userEdit'])->name('crm.users.edit');
 Route::put('/users/{id}',[AdminController::class,'userSave'])->name('crm.users.update');
 Route::get('/audit',[AdminController::class,'audit'])->name('crm.audit');
 Route::get('/documents',[AdminController::class,'documents'])->name('crm.documents');
 Route::post('/documents',[AdminController::class,'documentStore'])->name('crm.documents.store');
 Route::get('/documents/{id}/download',[AdminController::class,'documentDownload'])->name('crm.documents.download');
 Route::get('/r/employees/inactive',[ResourceController::class,'index'])->defaults('resource','employees')->name('crm.resource.employees.inactive');
 Route::get('/r/employees/inactive/export',[ResourceController::class,'export'])->defaults('resource','employees')->name('crm.resource.employees.inactive.export');
 Route::patch('/r/employees/{id}/status',[ResourceController::class,'updateEmployeeStatus'])->whereNumber('id')->defaults('resource','employees')->name('crm.resource.employees.status');
 Route::patch('/r/leave_requests/{id}/cancel',[ResourceController::class,'cancelLeaveRequest'])->whereNumber('id')->defaults('resource','leave_requests')->name('crm.resource.leave_requests.cancel');
 Route::get('/r/{resource}/export',[ResourceController::class,'export'])->name('crm.resource.export');
 Route::get('/r/{resource}',[ResourceController::class,'index'])->name('crm.resource.index');
 Route::get('/r/{resource}/create',[ResourceController::class,'create'])->name('crm.resource.create');
 Route::post('/r/{resource}',[ResourceController::class,'store'])->name('crm.resource.store');
 Route::get('/r/{resource}/{id}',[ResourceController::class,'show'])->whereNumber('id')->name('crm.resource.show');
 Route::get('/r/{resource}/{id}/edit',[ResourceController::class,'edit'])->whereNumber('id')->name('crm.resource.edit');
 Route::put('/r/{resource}/{id}',[ResourceController::class,'update'])->whereNumber('id')->name('crm.resource.update');
 Route::delete('/r/{resource}/{id}',[ResourceController::class,'destroy'])->whereNumber('id')->name('crm.resource.delete');
});
