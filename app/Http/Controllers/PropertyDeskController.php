<?php
namespace App\Http\Controllers;

use App\Services\CrmSync;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A guided entry-point to EXISTING CRM entities. No parallel tenant or owner tables.
 * Contacts.kind=owner/tenant -> property.owner_contact_id -> units.property_id
 * -> leases.unit_id/tenant_contact_id -> optionally instalments. All writes are audited.
 */
class PropertyDeskController extends Controller
{
    private function permit(Request $request, string ...$requirements): void
    {
        foreach ($requirements as $key) {
            [$resource,$action] = explode('.', $key, 2);
            abort_unless($request->user()?->canResource($resource, $action), 403);
        }
    }

    private function getRecord(string $table, int $id): object
    {
        return DB::table($table)->whereNull('deleted_at')->where('id', $id)->first() ?? abort(404);
    }

    private function audit(Request $request, string $resource, int $id, array $details=[]): void
    {
        DB::table('audit_logs')->insert([
            'user_id'=>$request->user()->id, 'resource'=>$resource, 'record_id'=>$id,
            'action'=>'created', 'details'=>json_encode($details, JSON_UNESCAPED_UNICODE),
            'ip'=>$request->ip(), 'created_at'=>now(),
        ]);
    }

    private function addRow(Request $request, string $table, array $values, array $details=[]): int
    {
        $id=(int)DB::table($table)->insertGetId(array_merge($values, [
            'created_by'=>$request->user()->id, 'created_at'=>now(), 'updated_at'=>now(),
        ]));
        $this->audit($request, $table, $id, $details);
        return $id;
    }

    public function index(Request $request)
    {
        $this->permit($request, 'properties.view');
        $q=DB::table('properties as p')->whereNull('p.deleted_at');
        $search=trim((string)$request->query('q',''));
        if (mb_strlen($search)>80) $search=mb_substr($search,0,80);
        if ($search!=='') {
            $q->where(fn($w)=>$w->where('p.title','like','%'.$search.'%')
                ->orWhere('p.reference','like','%'.$search.'%')
                ->orWhere('p.location','like','%'.$search.'%'));
        }
        $properties=$q->select('p.*')
            ->selectSub(DB::table('units as u')->whereColumn('u.property_id','p.id')->whereNull('u.deleted_at')->selectRaw('count(*)'),'units_count')
            ->selectSub(DB::table('units as u')->whereColumn('u.property_id','p.id')->whereNull('u.deleted_at')->where('u.availability','leased')->selectRaw('count(*)'),'leased_count')
            ->orderByDesc('p.id')->paginate(12)->withQueryString();
        $owners=[];
        if($request->user()->canResource('contacts','view')){
            $ids=$properties->getCollection()->pluck('owner_contact_id')->filter()->unique()->all();
            if($ids) $owners=DB::table('contacts')->whereNull('deleted_at')->whereIn('id',$ids)->pluck('name','id')->all();
        }
        $summary=['properties'=>DB::table('properties')->whereNull('deleted_at')->count()];
        $directory=['owners'=>collect(),'tenants'=>collect()];
        if($request->user()->canResource('contacts','view')){
            $directory['owners']=DB::table('contacts')->whereNull('deleted_at')->where('kind','owner')->orderByDesc('id')->limit(6)->get(['id','name','phone']);
            $directory['tenants']=DB::table('contacts')->whereNull('deleted_at')->where('kind','tenant')->orderByDesc('id')->limit(6)->get(['id','name','phone']);
        }
        if ($request->user()->canResource('units','view')) {
            $summary['units']=DB::table('units')->whereNull('deleted_at')->count();
            $summary['available']=DB::table('units')->whereNull('deleted_at')->where('availability','available')->count();
        }
        if($request->user()->canResource('leases','view'))
            $summary['leases']=DB::table('leases')->whereNull('deleted_at')->whereIn('status',['active','renewal_due'])->count();
        return view('crm.pm.index', compact('properties','owners','summary','search','directory'));
    }

    public function contactCreate(Request $request, string $kind)
    {
        abort_unless(in_array($kind,['owner','tenant'],true),404);
        $this->permit($request,'contacts.create');
        $unit=null;
        if($kind==='tenant' && $request->filled('unit_id')){
            $this->permit($request,'units.view');
            $unit=$this->getRecord('units',(int)$request->integer('unit_id'));
        }
        return view('crm.pm.contact',compact('kind','unit'));
    }

    public function contactStore(Request $request, string $kind)
    {
        abort_unless(in_array($kind,['owner','tenant'],true),404);
        $this->permit($request,'contacts.create');
        $data=Validator::make($request->all(), [
            'name'=>['required','string','max:500'],
            'phone'=>['nullable','string','max:100'],
            'email'=>['nullable','email:rfc','max:500'],
            'nationality'=>['nullable','string','max:500'],
            'emirates_id'=>['nullable','string','max:500'],
            'company'=>['nullable','string','max:500'],
            'address'=>['nullable','string','max:10000'],
            'notes'=>['nullable','string','max:10000'],
            'unit_id'=>['nullable','integer','min:1'],
        ])->validate();
        $unitId=(int)($data['unit_id']??0); unset($data['unit_id']);
        if($unitId){
            abort_unless($kind==='tenant',422);
            $this->permit($request,'units.view');
            $this->getRecord('units',$unitId);
        }
        $data=array_map(fn($v)=>$v===''?null:$v,$data);
        $data['kind']=$kind;
        $id=DB::transaction(fn()=> $this->addRow($request,'contacts',$data,['kind'=>$kind,'origin'=>'property_desk']));
        if($kind==='owner'){
            if($request->user()->canResource('properties','create') && $request->user()->canResource('contacts','view'))
                return redirect()->route('crm.pm.property.create',['owner_id'=>$id])->with('success','Owner saved. Add the property.');
            return redirect()->to($request->user()->canResource('contacts','view') ? route('crm.resource.show',['contacts',$id]) : route('crm.dashboard'))->with('success','Owner saved.');
        }
        if($unitId && $request->user()->canResource('leases','create') && $request->user()->canResource('contacts','view'))
            return redirect()->route('crm.pm.lease.create',['unit'=>$unitId,'tenant_id'=>$id])->with('success','Tenant saved. Complete the lease.');
        if($request->user()->canResource('contacts','view'))
            return redirect()->route('crm.resource.show',['contacts',$id])->with('success','Tenant saved.');
        return redirect()->route('crm.dashboard')->with('success','Tenant saved.');
    }

    public function propertyCreate(Request $request)
    {
        $this->permit($request,'properties.create','contacts.view');
        $owners=DB::table('contacts')->whereNull('deleted_at')->where('kind','owner')->orderBy('name')->limit(1000)->get(['id','name','phone']);
        return view('crm.pm.property',compact('owners'));
    }

    public function propertyStore(Request $request)
    {
        $this->permit($request,'properties.create','contacts.view');
        $data=Validator::make($request->all(), [
            'reference'=>['required','string','max:500'],
            'title'=>['required','string','max:500'],
            'owner_contact_id'=>['required','integer',Rule::exists('contacts','id')->where('kind','owner')->whereNull('deleted_at')],
            'property_type'=>['required',Rule::in(['residential','commercial','industrial','land','mixed_use'])],
            'location'=>['nullable','string','max:500'],
            'status'=>['required',Rule::in(['available','occupied','off_market','under_maintenance'])],
            'asking_price'=>['nullable','numeric','min:0'],
            'notes'=>['nullable','string','max:10000'],
        ])->validate();
        $existing=DB::table('properties')->where('reference',$data['reference'])->exists();
        if($existing)throw ValidationException::withMessages(['reference'=>'Property reference must be unique (including archived properties).']);
        $id=DB::transaction(fn()=> $this->addRow($request,'properties',array_map(fn($v)=>$v===''?null:$v,$data),['origin'=>'property_desk']));
        if($request->user()->canResource('units','create') && $request->user()->canResource('properties','view'))
            return redirect()->route('crm.pm.unit.create',['property'=>$id])->with('success','Property saved. Add its first unit.');
        return redirect()->to($request->user()->canResource('properties','view') ? route('crm.pm.index') : route('crm.dashboard'))->with('success','Property saved.');
    }

    public function unitCreate(Request $request, int $property)
    {
        $this->permit($request,'properties.view','units.create');
        $propertyRow=$this->getRecord('properties',$property);
        return view('crm.pm.unit',['property'=>$propertyRow]);
    }

    public function unitStore(Request $request, int $property)
    {
        $this->permit($request,'properties.view','units.create');
        $this->getRecord('properties',$property);
        $data=Validator::make($request->all(), [
            'unit_number'=>['required','string','max:500'],
            'floor'=>['nullable','string','max:500'],
            'unit_type'=>['required',Rule::in(['studio','apartment','villa','office','retail','warehouse','land'])],
            'bedrooms'=>['nullable','integer','min:0','max:100'],
            'area_sqft'=>['nullable','numeric','min:0'],
            'annual_rent'=>['nullable','numeric','min:0'],
            'sale_price'=>['nullable','numeric','min:0'],
            'availability'=>['required',Rule::in(['available','maintenance'])],
        ])->validate();
$data['property_id']=$property;
        $id=DB::transaction(function()use($request,$property,$data){
            DB::table('properties')->where('id',$property)->whereNull('deleted_at')->lockForUpdate()->first() ?? abort(404);
            if(DB::table('units')->where('property_id',$property)->where('unit_number',$data['unit_number'])->whereNull('deleted_at')->exists())
                throw ValidationException::withMessages(['unit_number'=>'A unit with this number exists in this property.']);
            return $this->addRow($request,'units',array_map(fn($v)=>$v===''?null:$v,$data),['property_id'=>$property,'origin'=>'property_desk']);
        },3);
        if($request->user()->canResource('leases','create') && $request->user()->canResource('contacts','view') && $request->user()->canResource('units','view'))
            return redirect()->route('crm.pm.lease.create',['unit'=>$id])->with('success','Unit saved. Now choose a tenant and create the lease.');
        return redirect()->to($request->user()->canResource('units','view') ? route('crm.property.overview',$property) : route('crm.pm.index'))->with('success','Unit saved.');
    }

    public function leaseCreate(Request $request, int $unit)
    {
        $this->permit($request,'properties.view','units.view','leases.create','contacts.view');
        $unitRow=$this->getRecord('units',$unit);
        $property=$this->getRecord('properties',(int)$unitRow->property_id);
        // Show only actual tenants. Using any contact is prohibited in the dedicated workflow.
        $tenants=DB::table('contacts')->whereNull('deleted_at')->where('kind','tenant')->orderBy('name')->limit(2000)->get(['id','name','phone']);
        $existing=DB::table('leases')->whereNull('deleted_at')->where('unit_id',$unit)
            ->whereIn('status',['active','renewal_due'])->orderByDesc('id')->limit(5)->get(['id','contract_no','start_date','end_date']);
        $sold=$unitRow->availability==='sold' || DB::table('sales')->whereNull('deleted_at')->where('unit_id',$unit)->where('status','completed')->exists();
        return view('crm.pm.lease',['unit'=>$unitRow,'property'=>$property,'tenants'=>$tenants,'existing'=>$existing,'sold'=>$sold]);
    }

    public function leaseStore(Request $request, int $unit)
    {
        $this->permit($request,'properties.view','units.view','leases.create','contacts.view');
        $data=Validator::make($request->all(), [
            'contract_no'=>['required','string','max:500'],
            'tenant_contact_id'=>['required','integer',Rule::exists('contacts','id')->where('kind','tenant')->whereNull('deleted_at')],
            'start_date'=>['required','date_format:Y-m-d'],
            'end_date'=>['required','date_format:Y-m-d','after_or_equal:start_date'],
            'annual_rent'=>['required','numeric','gt:0'],
            'security_deposit'=>['nullable','numeric','min:0'],
            'cheques'=>['required','integer',Rule::in([1,2,3,4,6,12])],
            'status'=>['required',Rule::in(['draft','active'])],
            'notes'=>['nullable','string','max:10000'],
            'schedule'=>['nullable','boolean'],
        ])->validate();
        $schedule=(bool)($data['schedule']??false);unset($data['schedule']);
        if ($schedule) {
            $this->permit($request,'installments.create');
            if($data['status']!=='active')throw ValidationException::withMessages(['schedule'=>'Activate the lease before generating instalments.']);
            $start=CarbonImmutable::parse($data['start_date']);
            if($data['end_date']!==$start->addYear()->subDay()->toDateString())
                throw ValidationException::withMessages(['schedule'=>'Automatic instalments are available for exactly one-year contracts. Other durations can be scheduled manually.']);
        }
        $result=DB::transaction(function() use($request,$unit,$data,$schedule) {
            $unitRow=DB::table('units')->whereNull('deleted_at')->where('id',$unit)->lockForUpdate()->first();
            abort_unless($unitRow,404);
            if (DB::table('sales')->whereNull('deleted_at')->where('unit_id',$unit)->where('status','completed')->exists() || $unitRow->availability==='sold')
                throw ValidationException::withMessages(['unit'=>'This unit is sold and cannot be leased.']);
            if(DB::table('leases')->where('contract_no',$data['contract_no'])->exists())
                throw ValidationException::withMessages(['contract_no'=>'Contract number already exists.']);
            if($data['status']==='active') {
                if($unitRow->availability==='maintenance')
                    throw ValidationException::withMessages(['unit'=>'Unit is under maintenance. Change availability to Available before activating its lease.']);
                if(DB::table('sales')->whereNull('deleted_at')->where('unit_id',$unit)->whereIn('status',['reserved','contracted'])->exists())
                    throw ValidationException::withMessages(['unit'=>'A sale reservation or contract already exists for this unit.']);
                if(DB::table('offers')->whereNull('deleted_at')->where('unit_id',$unit)->where('status','accepted')->exists())
                    throw ValidationException::withMessages(['unit'=>'This unit has an accepted offer. Resolve the reservation before activating a lease.']);
                $overlap=DB::table('leases')->whereNull('deleted_at')->where('unit_id',$unit)
                    ->whereIn('status',['active','renewal_due'])
                    ->where('start_date','<=',$data['end_date'])->where('end_date','>=',$data['start_date'])->exists();
                if($overlap) throw ValidationException::withMessages(['start_date'=>'This unit already has an active lease overlapping the selected dates.']);
            }
            $leaseId=$this->addRow($request,'leases',array_merge($data,['unit_id'=>$unit]),['unit_id'=>$unit,'origin'=>'property_desk']);
            if($schedule){
                $start=CarbonImmutable::parse($data['start_date']);
                $count=(int)$data['cheques'];
                // Integer fils ensure instalments sum exactly to annual rent, with no floating-point drift.
                $totalFils=(int)round(((float)$data['annual_rent'])*100);
                $base=intdiv($totalFils,$count);
                for($i=0;$i<$count;$i++){
                    $fils=$i===$count-1 ? $totalFils-$base*($count-1) : $base;
                    $this->addRow($request,'installments',[
                        'reference'=>sprintf('KP-L%06d-I%02d',$leaseId,$i+1),
                        'lease_id'=>$leaseId,'sale_id'=>null,
                        'due_date'=>$start->addMonthsNoOverflow((int)(12/$count)*$i)->toDateString(),
                        'amount'=>round($fils/100,2),'paid_amount'=>0,
                        'status'=>'unpaid',
                        'notes'=>'Created from lease '.$data['contract_no'].' (annual schedule)',
                    ],['lease_id'=>$leaseId,'origin'=>'property_desk']);
                }
            }
            if($data['status']==='active') CrmSync::unitAvailability($unit);
            return $leaseId;
        },3);
        if ($data['status']==='active' && $request->user()->canPermission('leasing.deals_create')) {
            return redirect()->route('crm.deals.create',['lease_id'=>$result])->with('success','Lease saved. You can now submit the brokerage commission deal.');
        }
        return redirect()->to($request->user()->canResource('leases','view') ? route('crm.resource.show',['leases',$result]) : route('crm.pm.index'))->with('success',$schedule?'Lease and instalment schedule created.':'Lease created and linked to the unit.');
    }
}
