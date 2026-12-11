<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** PDC register only. A cheque marked cleared DOES NOT post an invoice receipt. */
class PdcController extends Controller
{
    private const STATUSES = ['received','deposited','cleared','bounced','returned','cancelled'];

    private function permission(Request $request,string $key): void
    {
        abort_unless($request->user()->canPermission('accounting.pdc_'.$key),403);
    }

    private function filtered(Request $request)
    {
        $q=DB::table('pdc_cheques as p')
            ->leftJoin('contacts as c','c.id','=','p.contact_id')
            ->leftJoin('leases as l','l.id','=','p.lease_id')
            ->leftJoin('units as u','u.id','=','l.unit_id')
            ->leftJoin('properties as prop','prop.id','=','u.property_id')
            ->select('p.*','c.name as contact_name','l.contract_no','u.unit_number','prop.title as property_name');
        $status=$request->query('status');
        if(in_array($status,self::STATUSES,true)) $q->where('p.status',$status);
        $search=trim((string)$request->query('q',''));
        if($search!==''){
            $search=substr($search,0,80);
            $q->where(function($sub)use($search){
                $sub->where('p.cheque_no','like','%'.$search.'%')
                    ->orWhere('p.bank_name','like','%'.$search.'%')
                    ->orWhere('c.name','like','%'.$search.'%')
                    ->orWhere('l.contract_no','like','%'.$search.'%');
            });
        }
        return $q;
    }

    public function index(Request $request)
    {
        $this->permission($request,'view');
        $records=$this->filtered($request)->orderBy('p.cheque_date')->orderByDesc('p.id')->paginate(35)->withQueryString();
        $stats=[
            'received'=>DB::table('pdc_cheques')->where('status','received')->count(),
            'deposited'=>DB::table('pdc_cheques')->where('status','deposited')->count(),
            'due_soon'=>DB::table('pdc_cheques')->whereIn('status',['received','deposited'])->whereBetween('cheque_date',[now()->toDateString(),now()->addDays(7)->toDateString()])->count(),
            'bounced'=>DB::table('pdc_cheques')->where('status','bounced')->count(),
            'outstanding'=>DB::table('pdc_cheques')->whereIn('status',['received','deposited','bounced'])->sum('amount'),
        ];
        return view('crm.finance.pdc.index',compact('records','stats'));
    }

    public function create(Request $request)
    {
        $this->permission($request,'create');
        $contacts=DB::table('contacts')->whereNull('deleted_at')->orderBy('name')->get(['id','name']);
        $leases=DB::table('leases as l')->join('units as u','l.unit_id','=','u.id')
            ->join('properties as p','u.property_id','=','p.id')->whereNull('l.deleted_at')->whereNull('u.deleted_at')
            ->orderByDesc('l.id')->limit(800)->get(['l.id','l.contract_no','l.tenant_contact_id','u.unit_number','p.title as property_name']);
        return view('crm.finance.pdc.create',compact('contacts','leases'));
    }

    public function store(Request $request)
    {
        $this->permission($request,'create');
        $d=$request->validate([
            'cheque_no'=>['required','string','max:80'],
            'bank_name'=>['required','string','max:150'],
            'cheque_type'=>['required',Rule::in(['rent','security_deposit','maintenance','brokerage','other'])],
            'contact_id'=>['required','integer',Rule::exists('contacts','id')->whereNull('deleted_at')],
            'lease_id'=>['nullable','integer',Rule::exists('leases','id')->whereNull('deleted_at')],
            'cheque_date'=>['required','date_format:Y-m-d'],
            'received_on'=>['required','date_format:Y-m-d'],
            'amount'=>['required','numeric','gt:0','max:1000000000'],
            'notes'=>['nullable','string','max:1500'],
        ]);
        $id=DB::transaction(function()use($request,$d){
            if(!empty($d['lease_id'])){
                $lease=DB::table('leases')->where('id',$d['lease_id'])->first();
                if(!$lease || (int)$lease->tenant_contact_id!==(int)$d['contact_id'])
                    throw ValidationException::withMessages(['contact_id'=>'Cheque payer must be the tenant on the selected lease.']);
            }
            // Avoid accidental duplicate registration of the same physical cheque.
            $exists=DB::table('pdc_cheques')->where('cheque_no',$d['cheque_no'])->where('bank_name',$d['bank_name'])
                ->where('contact_id',$d['contact_id'])->exists();
            if($exists)throw ValidationException::withMessages(['cheque_no'=>'This payer and bank cheque number is already registered.']);
            $data=$d+['status'=>'received','created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()];
            $id=DB::table('pdc_cheques')->insertGetId($data);
            $this->audit($request,$id,'created',['status'=>'received']);
            return $id;
        },3);
        return redirect()->route('crm.pdc.show',$id)->with('success','Cheque registered for tracking. No accounting receipt posted.');
    }

    public function show(Request $request,int $id)
    {
        $this->permission($request,'view');
        $item=$this->filtered($request)->where('p.id',$id)->first();abort_unless($item,404);
        $history=DB::table('pdc_cheque_events as e')->leftJoin('users as u','u.id','=','e.user_id')
            ->where('e.cheque_id',$id)->orderByDesc('e.id')->get(['e.*','u.name as user_name']);
        return view('crm.finance.pdc.show',compact('item','history'));
    }

    public function status(Request $request,int $id)
    {
        $this->permission($request,'update');
        $d=$request->validate([
            'status'=>['required',Rule::in(self::STATUSES)],
            'note'=>['nullable','string','max:1000'],
            'reference'=>['nullable','string','max:100'],
        ]);
        $transitions=[
            'received'=>['deposited','returned','cancelled'],
            'deposited'=>['cleared','bounced','returned'],
            'bounced'=>['deposited','returned'],
            'cleared'=>[], 'returned'=>[], 'cancelled'=>[],
        ];
        DB::transaction(function()use($request,$id,$d,$transitions){
            $cheque=DB::table('pdc_cheques')->where('id',$id)->lockForUpdate()->first();abort_unless($cheque,404);
            if(!in_array($d['status'],$transitions[$cheque->status]??[],true))
                throw ValidationException::withMessages(['status'=>'Invalid cheque status transition.']);
            if(in_array($d['status'],['bounced','returned'],true) && empty(trim((string)($d['note']??''))))
                throw ValidationException::withMessages(['note'=>'A reason is required for returned or bounced cheques.']);
            DB::table('pdc_cheques')->where('id',$id)->update(['status'=>$d['status'],'last_reference'=>$d['reference']??null,'updated_at'=>now()]);
            $this->audit($request,$id,'status_changed',['from'=>$cheque->status,'to'=>$d['status'],'note'=>$d['note']??null,'reference'=>$d['reference']??null]);
        },3);
        return redirect()->route('crm.pdc.show',$id)->with('success','Cheque status updated. Record the actual payment separately in Accounting.');
    }

    public function export(Request $request)
    {
        $this->permission($request,'export');
        $rows=$this->filtered($request)->orderBy('p.id')->limit(10000)->get();
        return response()->streamDownload(function()use($rows){
            echo "\xEF\xBB\xBF";
            $out=fopen('php://output','w');
            fputcsv($out,['Cheque No','Bank','Category','Payer','Lease','Property','Amount AED','Cheque Date','Received On','Status','Reference']);
            foreach($rows as $row){
                $values=[$row->cheque_no,$row->bank_name,$row->cheque_type,$row->contact_name,$row->contract_no,$row->property_name,$row->amount,$row->cheque_date,$row->received_on,$row->status,$row->last_reference];
                fputcsv($out,array_map(static function($value){$s=(string)($value??'');return preg_match('/^[\s]*[=+@\-]/u',$s)?"'".$s:$s;},$values));
            }
            fclose($out);
        },'kings-palace-pdc-'.now()->format('Ymd').'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    private function audit(Request $r,int $id,string $action,array $details):void
    {
        DB::table('pdc_cheque_events')->insert([
            'cheque_id'=>$id,'user_id'=>$r->user()->id,'action'=>$action,
            'details'=>json_encode($details,JSON_UNESCAPED_UNICODE),'created_at'=>now(),
        ]);
        DB::table('audit_logs')->insert([
            'user_id'=>$r->user()->id,'resource'=>'pdc_cheques','record_id'=>$id,
            'action'=>strlen($action)>32?'updated':$action,'details'=>json_encode($details,JSON_UNESCAPED_UNICODE),
            'ip'=>$r->ip(),'created_at'=>now(),
        ]);
    }
}
