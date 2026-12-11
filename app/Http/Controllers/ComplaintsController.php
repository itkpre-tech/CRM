<?php
namespace App\Http\Controllers;

use App\Support\Complaints as C;
use App\Support\Installments as Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ComplaintsController
{
    private function allow(Request $r,string $page,string $action='view'): void {abort_unless(C::can($r->user(),$page,$action),403);}
    private function active(string $table) {return DB::table($table)->whereNull('deleted_at');}
    private function row(string $table,int $id,bool $lock=false) {$q=$this->active($table)->where('id',$id);if($lock)$q->lockForUpdate();return $q->first()??abort(404);}
    private function exists(string $table) {return Rule::exists($table,'id')->whereNull('deleted_at');}
    private function audit(Request $r,string $table,int $id,string $action):void {DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>$table,'record_id'=>$id,'action'=>$action,'ip'=>$r->ip(),'created_at'=>now()]);}
    private function event(Request $r,int $id,string $action,?string $notes=null):void {DB::table('complaint_events')->insert(['complaint_id'=>$id,'user_id'=>$r->user()->id,'action'=>$action,'notes'=>$notes,'created_at'=>now()]);$this->audit($r,'complaints',$id,$action);}
    private function go(string $page,array $args=[],string $message='Changes saved.') {return redirect()->route('crm.complaints.index',['page'=>$page]+$args)->with('success',$message);}
    private function lookup(string $table,string $label,array $extra=[]){return $this->active($table)->orderBy($label)->get(array_merge(['id',$label],$extra));}
    public function index(Request $r,string $page)
    {
        $this->allow($r,$page);
        $filters=$r->validate(['q'=>['nullable','string','max:100'],'status'=>['nullable','string','max:30'],'property_id'=>['nullable','integer'],'from'=>['nullable','date_format:Y-m-d'],'to'=>['nullable','date_format:Y-m-d'],'edit'=>['nullable','integer'],'ticket'=>['nullable','integer'],'invoice'=>['nullable','integer'],'project'=>['nullable','integer'],'export'=>['nullable',Rule::in(['csv'])]]);
        if (!empty($filters['from'])&&!empty($filters['to'])&&$filters['from']>$filters['to']) C::fail('to','End date must follow start date.');
        $edit=null;$ticket=null;$invoice=null;$lines=collect();$events=collect();$photos=collect();$assigned=[];$project=null;$labor=collect();$parts=collect();$types=collect();
        $properties=collect();$units=collect();$contacts=collect();$leases=collect();$employees=collect();$tickets=collect();
        if(in_array($page,C::PROJECT_PAGES,true)) {
            $q=$this->active('medco_projects');$search=['project_code','name','quotation_no','clients_name','project_site','project_location'];$date='est_starting_date';
            if(!empty($filters['edit']))$edit=$this->row('medco_projects',(int)$filters['edit']);
            if(!empty($filters['project']))$project=$this->row('medco_projects',(int)$filters['project']);
            if($project && $r->user()->canPermission('accounting.medco_overhead_view')){
                $labor=DB::table('MedcoLaborDailyAttendance')->where('ProjectID',$project->id)->orderByDesc('AttendanceDate')->get();
                $parts=DB::table('ProjectMaintenanceParts')->where('ProjectID',$project->id)->orderByDesc('DateInserted')->get();
            }
            if($r->user()->canResource('properties','view'))$properties=$this->lookup('properties','title');
            $columns=['project_code'=>'Project No','quotation_no'=>'Quotation No','name'=>'Project name','project_site'=>'Site','project_location'=>'Location','clients_name'=>'Client','est_starting_date'=>'Estimated start','due_date'=>'Estimated completion','status'=>'Status'];
        } elseif($page==='complaints') {
            $q=$this->active('complaints');$search=['ticket_no','subject','details','job_no'];$date='opened_at';
            // These minimal lookup fields are part of the complaints intake permission, not full HR/contact profiles.
            $properties=$this->lookup('properties','title');$units=$this->lookup('units','unit_number',['property_id']);$contacts=$this->lookup('contacts','name');
            $leases=$this->active('leases')->whereIn('status',['active','renewal_due'])->orderBy('contract_no')->get(['id','contract_no','unit_id','tenant_contact_id','start_date','end_date']);
            $employees=$this->active('employees')->where('status','active')->orderBy('name')->get(['id','name','department']);
            $types=DB::table('rems_admin_definitions')->where('category','PM Complaint Types')->where('active',true)->orderBy('name')->pluck('name');
            if(!empty($filters['edit'])){
                $edit=$this->row('complaints',(int)$filters['edit']);$assigned=DB::table('complaint_assignments')->where('complaint_id',$edit->id)->pluck('employee_id')->map(fn($x)=>(int)$x)->all();
                if(!$assigned && $edit->assigned_employee_id)$assigned=[(int)$edit->assigned_employee_id];
                $events=DB::table('complaint_events')->where('complaint_id',$edit->id)->latest('id')->get();$photos=DB::table('complaint_photos')->where('complaint_id',$edit->id)->latest('id')->get();
            }
            $columns=['ticket_no'=>'Ticket','subject'=>'Subject','property_id'=>'Property','unit_id'=>'Unit','complaint_type'=>'Type','priority'=>'Priority','opened_at'=>'Received','status'=>'Status','resolved_at'=>'Completed'];
        } elseif($page==='invoice') {
            $q=DB::table('complaint_invoices');$search=['invoice_no','issued_to','quotation_no'];$date='invoice_date';
            $tickets=$this->active('complaints')->where('status','closed')->orderByDesc('id')->get(['id','ticket_no','subject']);
            if(!empty($filters['ticket']))$ticket=$this->row('complaints',(int)$filters['ticket']);
            if(!empty($filters['invoice'])){$invoice=DB::table('complaint_invoices')->where('id',$filters['invoice'])->first()??abort(404);$lines=DB::table('complaint_invoice_lines')->where('complaint_invoice_id',$invoice->id)->orderBy('id')->get();}
            $columns=['invoice_no'=>'Invoice','complaint_id'=>'Complaint','invoice_date'=>'Date','issued_to'=>'Issued to','subtotal'=>'Subtotal','admin_amount'=>'Admin charge','discount_amount'=>'Discount','total_amount'=>'Total AED','received'=>'Received','status'=>'Status'];
        } else {
            $q=$this->active('expenses')->where(fn($x)=>$x->where('category','maintenance')->orWhereNotNull('complaint_expense_name'));$search=['reference','complaint_expense_name','description'];$date='expense_date';
            $properties=$this->lookup('properties','title');$units=$this->lookup('units','unit_number',['property_id']);$tickets=$this->active('complaints')->orderByDesc('id')->get(['id','ticket_no','subject']);
            if(!empty($filters['edit'])){$edit=$this->row('expenses',(int)$filters['edit']);abort_unless($edit->category==='maintenance'||$edit->complaint_expense_name!==null,404);}
            $columns=['reference'=>'Reference','expense_date'=>'Date','complaint_expense_name'=>'Expense','complaint_expense_type'=>'Type','property_id'=>'Property','complaint_unit_id'=>'Unit','complaint_id'=>'Complaint','amount'=>'AED','status'=>'Status'];
        }
        if(!empty($filters['q']))$q->where(function($x)use($search,$filters){foreach($search as $col)$x->orWhere($col,'like','%'.$filters['q'].'%');});
        if(!empty($filters['status']))$q->where('status',$filters['status']);
        if(!empty($filters['property_id'])&&$page!=='invoice'){
            if($page==='complaints')$q->where(fn($x)=>$x->where('property_id',$filters['property_id'])->orWhereIn('unit_id',DB::table('units')->where('property_id',$filters['property_id'])->select('id')));
            else $q->where('property_id',$filters['property_id']);
        }
        if(!empty($filters['from']))$q->whereDate($date,'>=',$filters['from']);if(!empty($filters['to']))$q->whereDate($date,'<=',$filters['to']);
        $q->orderByDesc('id');
        if(($filters['export']??null)==='csv'){
            if($page==='invoice')$this->allow($r,$page,'manage');else $this->allow($r,$page,'export');
            return response()->streamDownload(function()use($q,$columns){$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,array_values($columns),',','"','');foreach($q->cursor() as $record){$values=[];foreach($columns as $key=>$label){$v=(string)($record->$key??'');$values[]=preg_match('/^[\s]*[=+@\-\t\r]/',$v)?"'".$v:$v;}fputcsv($out,$values,',','"','');}fclose($out);},'complaints-'.$page.'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
        }
        $rows=$q->paginate(25)->withQueryString();
        return view('crm.complaints.index',compact('page','filters','rows','columns','edit','ticket','invoice','lines','events','photos','assigned','project','labor','parts','types','properties','units','contacts','leases','employees','tickets'));
    }
    public function saveProject(Request $r,?int $id=null)
    {
        $this->allow($r,'projects',$id?'edit':'create');
        $d=$r->validate(['project_code'=>['required','string','max:100',Rule::unique('medco_projects','project_code')->ignore($id)],'name'=>['required','string','max:255'],'quotation_no'=>['nullable','string','max:100'],'project_site'=>['nullable','string','max:255'],'project_location'=>['nullable','string','max:255'],'clients_name'=>['required','string','max:255'],'est_starting_date'=>['required','date_format:Y-m-d'],'due_date'=>['required','date_format:Y-m-d','after_or_equal:est_starting_date'],'project_details'=>['nullable','string','max:10000'],'property_id'=>['nullable','integer',$this->exists('properties')],'status'=>['required',Rule::in(['planning','active','on_hold','completed','cancelled'])]]);
        if(!empty($d['property_id']))abort_unless($r->user()->canResource('properties','view'),403);
        $id=DB::transaction(function()use($r,$id,$d){if($id){$this->row('medco_projects',$id,true);DB::table('medco_projects')->where('id',$id)->update($d+['updated_at'=>now()]);}else{$id=DB::table('medco_projects')->insertGetId($d+['start_date'=>$d['est_starting_date'],'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);}$this->audit($r,'medco_projects',$id,'project_saved');return $id;});
        return $this->go('projects',['project'=>$id]);
    }
    public function saveComplaint(Request $r,?int $id=null)
    {
        $this->allow($r,'complaints',$id?'edit':'create');
        $d=$r->validate(['property_id'=>['required','integer',$this->exists('properties')],'unit_id'=>['nullable','integer',$this->exists('units')],'contact_id'=>['nullable','integer',$this->exists('contacts')],'lease_id'=>['nullable','integer',$this->exists('leases')],'subject'=>['required','string','max:255'],'details'=>['required','string','max:10000'],'complaint_type'=>['required','string','max:150'],'priority'=>['required',Rule::in(['low','normal','high','urgent'])],'opened_at'=>['required','date_format:Y-m-d'],'amc'=>['nullable','boolean'],'employees'=>['nullable','array','max:100'],'employees.*'=>['integer','distinct',Rule::exists('employees','id')->whereNull('deleted_at')->where('status','active')]]);
        $ids=$d['employees']??[];unset($d['employees']);$d['amc']=$r->boolean('amc');
        $id=DB::transaction(function()use($r,$id,$d,$ids){
            $current=$id?$this->row('complaints',$id,true):null;
            if($current && in_array($current->status,['closed','resolved'],true))C::fail('status','Reopen the complaint before changing intake details.');
            $this->row('properties',(int)$d['property_id'],true);
            if(!empty($d['unit_id'])){$unit=$this->row('units',(int)$d['unit_id'],true);if((int)$unit->property_id!==(int)$d['property_id'])C::fail('unit_id','Unit does not belong to this property.');}
            if(!empty($d['lease_id'])){$lease=$this->row('leases',(int)$d['lease_id'],true);if((int)$lease->unit_id!==(int)($d['unit_id']??0)||!in_array($lease->status,['active','renewal_due'],true)||$d['opened_at']<$lease->start_date||$d['opened_at']>$lease->end_date)C::fail('lease_id','Select the active lease for this unit and complaint date.');if(!empty($d['contact_id'])&&(int)$d['contact_id']!==(int)$lease->tenant_contact_id)C::fail('contact_id','Contact must match the selected lease tenant.');$d['contact_id']=$lease->tenant_contact_id;}
            $d['assigned_employee_id']=$ids[0]??null;$d['status']=$current?($current->status==='in_progress'?'in_progress':($ids?'assigned':'open')):($ids?'assigned':'open');
            if($id)DB::table('complaints')->where('id',$id)->update($d+['updated_at'=>now()]);else $id=DB::table('complaints')->insertGetId($d+['ticket_no'=>'CMP-'.Str::upper((string)Str::ulid()),'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('complaint_assignments')->where('complaint_id',$id)->delete();foreach($ids as $employee)DB::table('complaint_assignments')->insert(['complaint_id'=>$id,'employee_id'=>$employee,'created_at'=>now(),'updated_at'=>now()]);
            $this->event($r,$id,$current?'intake_updated':'opened','Assigned employee IDs: '.implode(', ',$ids));return $id;
        });return $this->go('complaints',['edit'=>$id]);
    }
    public function transition(Request $r,int $id)
    {
        $this->allow($r,'complaints','edit');
        $d=$r->validate(['action'=>['required',Rule::in(['start','close','reopen','note','crm_review'])],'notes'=>['required','string','max:10000'],'completion_date'=>['nullable','date_format:Y-m-d','required_if:action,close'],'job_no'=>['nullable','string','max:100'],'lpo_no'=>['nullable','string','max:100'],'bill_no'=>['nullable','string','max:100'],'maintenance_amount'=>['nullable','regex:/^\d{1,9}(?:\.\d{1,2})?$/D'],'paid_by'=>['nullable','string','max:100']]);
        DB::transaction(function()use($r,$id,$d){$c=$this->row('complaints',$id,true);$action=$d['action'];$updates=[];
            if($action==='start'){if(!in_array($c->status,['open','assigned'],true))C::fail('action','Only open or assigned complaints can be started.');$updates=['status'=>'in_progress'];}
            if($action==='close'){if($c->status==='closed')C::fail('action','Complaint already closed.');if($d['completion_date']<substr((string)$c->opened_at,0,10)||$d['completion_date']>now()->toDateString())C::fail('completion_date','Completion must be between intake and today.');if(DB::table('work_orders')->where('complaint_id',$id)->whereNull('deleted_at')->whereNotIn('status',['completed','cancelled'])->exists())C::fail('action','Complete or cancel outstanding work orders first.');$updates=['status'=>'closed','resolved_at'=>$d['completion_date'],'closure_details'=>$d['notes'],'checked_by'=>$r->user()->id];foreach(['job_no','lpo_no','bill_no','maintenance_amount','paid_by'] as $key)$updates[$key]=$d[$key]??null;}
            if($action==='reopen'){if(!in_array($c->status,['resolved','closed'],true))C::fail('action','Only completed complaints can be reopened.');if(DB::table('complaint_invoices')->where('complaint_id',$id)->where('status','issued')->exists())C::fail('action','Void the active complaint invoice before reopening.');$updates=['status'=>$c->assigned_employee_id?'assigned':'open','resolved_at'=>null,'closure_details'=>null,'checked_by'=>null];}
            if($updates)DB::table('complaints')->where('id',$id)->update($updates+['updated_at'=>now()]);$this->event($r,$id,$action,$d['notes']);
        });return $this->go('complaints',['edit'=>$id]);
    }
    public function archive(Request $r,int $id){$this->allow($r,'complaints','delete');DB::transaction(function()use($r,$id){$this->row('complaints',$id,true);if(DB::table('complaint_invoices')->where('complaint_id',$id)->exists()||$this->active('work_orders')->where('complaint_id',$id)->exists()||$this->active('expenses')->where('complaint_id',$id)->exists())C::fail('record','Complaint has linked work orders, invoices or expenses; retain it.');DB::table('complaints')->where('id',$id)->update(['deleted_at'=>now(),'updated_at'=>now()]);$this->event($r,$id,'archived');});return $this->go('complaints');}
    public function upload(Request $r,int $id){$this->allow($r,'complaints','edit');$this->row('complaints',$id);$d=$r->validate(['stage'=>['required',Rule::in(['before','after'])],'photo'=>['required','file','mimes:jpg,jpeg,png,webp','max:5120']]);$file=$r->file('photo');$path=$file->store('complaints/'.$id,'local');if(!$path)C::fail('photo','File could not be saved.');try{DB::transaction(function()use($r,$id,$d,$file,$path){$this->row('complaints',$id,true);DB::table('complaint_photos')->insert(['complaint_id'=>$id,'stage'=>$d['stage'],'path'=>$path,'original_name'=>mb_substr($file->getClientOriginalName(),0,255),'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);$this->event($r,$id,'photo_added',$d['stage']);});}catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}return $this->go('complaints',['edit'=>$id]);}
    public function photo(Request $r,int $id){$this->allow($r,'complaints');$p=DB::table('complaint_photos')->where('id',$id)->first()??abort(404);$this->row('complaints',(int)$p->complaint_id);abort_unless(Storage::disk('local')->exists($p->path),404);return Storage::disk('local')->download($p->path,'complaint-photo-'.$id.'.'.pathinfo($p->path,PATHINFO_EXTENSION),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
    public function invoice(Request $r){$this->allow($r,'invoice','manage');$d=$r->validate(['complaint_id'=>['required','integer'],'invoice_no'=>['required','string','max:100','unique:complaint_invoices,invoice_no'],'invoice_date'=>['required','date_format:Y-m-d'],'issued_to'=>['required','string','max:255'],'invoice_type'=>['required',Rule::in(['cash','credit','debit','cheque','other'])],'quotation_no'=>['nullable','string','max:100'],'remarks'=>['nullable','string','max:10000'],'admin_mode'=>['required',Rule::in(['none','fixed','percent'])],'admin_value'=>C::MONEY,'discount_mode'=>['required',Rule::in(['none','fixed','percent'])],'discount_value'=>C::MONEY,'lines'=>['required','array','min:1','max:100'],'lines.*.description'=>['required','string','max:255'],'lines.*.unit'=>['required','string','max:80'],'lines.*.quantity'=>['required','regex:/^\d{1,5}(?:\.\d{1,3})?$/D'],'lines.*.rate'=>C::MONEY]);
        $lines=$d['lines'];unset($d['lines']);$lines=array_values($lines);$totals=C::totals($lines,$d['admin_mode'],(string)$d['admin_value'],$d['discount_mode'],(string)$d['discount_value']);
        $id=DB::transaction(function()use($r,$d,$lines,$totals){$c=$this->row('complaints',(int)$d['complaint_id'],true);if($c->status!=='closed')C::fail('complaint_id','Close the complaint before invoicing.');if($d['invoice_date']<substr((string)$c->resolved_at,0,10))C::fail('invoice_date','Invoice date cannot precede completion.');if(DB::table('complaint_invoices')->where('complaint_id',$c->id)->where('status','issued')->exists())C::fail('complaint_id','An active invoice already exists for this complaint.');$id=DB::table('complaint_invoices')->insertGetId($d+['subtotal'=>Money::decimal($totals['subtotal']),'admin_amount'=>Money::decimal($totals['admin']),'discount_amount'=>Money::decimal($totals['discount']),'total_amount'=>Money::decimal($totals['total']),'status'=>'issued','created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);foreach($lines as $i=>$line)DB::table('complaint_invoice_lines')->insert(['description'=>$line['description'],'unit'=>$line['unit'],'quantity'=>$line['quantity'],'rate'=>$line['rate'],'complaint_invoice_id'=>$id,'amount'=>Money::decimal($totals['lines'][$i])]);$this->event($r,$c->id,'invoice_issued',$d['invoice_no']);return $id;});return $this->go('invoice',['invoice'=>$id]);
    }
    public function voidInvoice(Request $r,int $id){$this->allow($r,'invoice','manage');$d=$r->validate(['reason'=>['required','string','max:2000']]);DB::transaction(function()use($r,$id,$d){$invoice=DB::table('complaint_invoices')->where('id',$id)->first()??abort(404);$this->row('complaints',(int)$invoice->complaint_id,true);$invoice=DB::table('complaint_invoices')->where('id',$id)->lockForUpdate()->first();if($invoice->status!=='issued')C::fail('invoice','Invoice already voided.');if($invoice->received)C::fail('invoice','Correct the recorded receipt status before voiding this invoice.');DB::table('complaint_invoices')->where('id',$id)->update(['status'=>'void','void_reason'=>$d['reason'],'updated_at'=>now()]);$this->event($r,$invoice->complaint_id,'invoice_voided',$d['reason']);});return $this->go('invoice',['invoice'=>$id]);}
    public function receiptStatus(Request $r,int $id)
    {
        $this->allow($r,'invoice','receive');
        $d=$r->validate(['received'=>['required','boolean'],'received_on'=>['nullable','required_if:received,1','date_format:Y-m-d'],'reason'=>['required','string','max:2000']]);
        DB::transaction(function()use($r,$id,$d){
            $invoice=DB::table('complaint_invoices')->where('id',$id)->first()??abort(404);
            $this->row('complaints',(int)$invoice->complaint_id,true);
            $invoice=DB::table('complaint_invoices')->where('id',$id)->lockForUpdate()->first();
            if($invoice->status!=='issued')C::fail('invoice','Only active invoices can have receipt status changed.');
            $received=(bool)$d['received'];
            if($received&&($d['received_on']<$invoice->invoice_date||$d['received_on']>now()->toDateString()))C::fail('received_on','Receipt date must be between invoice date and today.');
            DB::table('complaint_invoices')->where('id',$id)->update(['received'=>$received,'received_on'=>$received?$d['received_on']:null,'updated_at'=>now()]);
            $this->event($r,$invoice->complaint_id,$received?'invoice_received':'invoice_receipt_reset',$invoice->invoice_no.': '.$d['reason']);
        });
        return $this->go('invoice',['invoice'=>$id]);
    }
    public function expense(Request $r,?int $id=null){$this->allow($r,'expenses',$id?'edit':'create');$d=$r->validate(['reference'=>['required','string','max:100',Rule::unique('expenses','reference')->ignore($id)],'property_id'=>['required','integer',$this->exists('properties')],'complaint_unit_id'=>['nullable','integer',$this->exists('units')],'complaint_id'=>['nullable','integer',$this->exists('complaints')],'expense_date'=>['required','date_format:Y-m-d'],'complaint_expense_name'=>['required','string','max:255'],'complaint_expense_type'=>['required','string','max:100'],'amount'=>C::MONEY,'description'=>['nullable','string','max:10000']]);if(Money::cents($d['amount'])<=0)C::fail('amount','Expense must be positive.');
        $id=DB::transaction(function()use($r,$id,$d){if(!empty($d['complaint_id'])){$c=$this->row('complaints',(int)$d['complaint_id'],true);$property=$c->property_id?:($c->unit_id?DB::table('units')->where('id',$c->unit_id)->value('property_id'):null);if((int)$property!==(int)$d['property_id']||($c->unit_id&&(int)$c->unit_id!==(int)($d['complaint_unit_id']??0)))C::fail('complaint_id','Expense property and unit must match the complaint.');}if(!empty($d['complaint_unit_id'])&&(int)$this->row('units',(int)$d['complaint_unit_id'])->property_id!==(int)$d['property_id'])C::fail('complaint_unit_id','Unit must belong to the selected property.');if($id){$e=$this->row('expenses',$id,true);if($e->category!=='maintenance'||!in_array($e->status,['pending',null],true))C::fail('expense','Only pending maintenance expenses can be edited.');DB::table('expenses')->where('id',$id)->update($d+['updated_at'=>now()]);}else $id=DB::table('expenses')->insertGetId($d+['category'=>'maintenance','status'=>'pending','created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);$this->audit($r,'expenses',$id,'complaint_expense_saved');return $id;});return $this->go('expenses',['edit'=>$id]);}
    public function cancelExpense(Request $r,int $id){$this->allow($r,'expenses','delete');DB::transaction(function()use($r,$id){$e=$this->row('expenses',$id,true);if($e->category!=='maintenance'||!in_array($e->status,['pending',null],true))C::fail('expense','Only pending maintenance expenses can be cancelled.');DB::table('expenses')->where('id',$id)->update(['status'=>'cancelled','updated_at'=>now()]);$this->audit($r,'expenses',$id,'complaint_expense_cancelled');});return $this->go('expenses');}
}
