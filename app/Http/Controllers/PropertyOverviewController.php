<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Read-only dossier for existing property data; no new tables or changed accounting. */
class PropertyOverviewController extends Controller
{
    public function show(Request $request, int $id)
    {
        abort_unless($request->user()->canResource('properties','view'), 403);
        abort_unless($request->user()->canResource('units','view'),403);
        $property = DB::table('properties')->whereNull('deleted_at')->where('id',$id)->first();
        abort_unless($property, 404);
        $unitsBase = DB::table('units')->whereNull('deleted_at')->where('property_id',$id);
        // Use subqueries rather than loading every unit ID into PHP (large buildings).
        $unitIds = DB::table('units')->select('id')->whereNull('deleted_at')->where('property_id',$id);
        $units = (clone $unitsBase)->orderBy('unit_number')->limit(120)->get();
        $unitTotal = (clone $unitsBase)->count();
        $available = (clone $unitsBase)->where('availability','available')->count();
        $leased = (clone $unitsBase)->where('availability','leased')->count();
        $sold = (clone $unitsBase)->where('availability','sold')->count();
        $stats = compact('unitTotal','available','leased','sold');
        $cards = [];
        $allowed = fn (string $resource): bool => $request->user()->canResource($resource,'view');
        $groups = [
            ['leases','leasing','unit_id','contract_no','status','Lease contracts','عقود الإيجار'],
            ['sales','selling','unit_id','contract_no','status','Sales','عقود البيع'],
            ['complaints','complaints','unit_id','ticket_no','status','Complaints','الشكاوى'],
            ['work_orders','pm','unit_id','work_no','status','Maintenance','أعمال الصيانة'],
        ];
        foreach ($groups as [$table,$module,$column,$display,$sub,$en,$ar]) {
            if (!$allowed($table)) continue;
            $q = DB::table($table)->whereNull('deleted_at')->whereIn($column,clone $unitIds);
            $cards[] = [
                'resource'=>$table,'en'=>$en,'ar'=>$ar,'count'=>(clone $q)->count(),
                'rows'=>(clone $q)->orderByDesc('id')->limit(6)->get(['id',$display,$sub]),
                'display'=>$display,'sub'=>$sub,
            ];
        }
        // Lookup active leases only when explicitly authorized. Never reveal a tenant
        // or lease reference to someone without the corresponding resource rights.
        $unitLeases=[];
        if ($allowed('leases') && $units->isNotEmpty()) {
            $active=DB::table('leases')->whereNull('deleted_at')
                ->whereIn('unit_id',$units->pluck('id'))
                ->whereIn('status',['active','renewal_due'])
                ->orderByDesc('id')->get(['id','unit_id','tenant_contact_id','contract_no']);
            $tenantNames=[];
            if ($allowed('contacts')) {
                $ids=$active->pluck('tenant_contact_id')->filter()->unique();
                if ($ids->isNotEmpty()) $tenantNames=DB::table('contacts')
                    ->whereNull('deleted_at')->whereIn('id',$ids)->pluck('name','id')->all();
            }
            foreach($active as $lease){
                if(isset($unitLeases[$lease->unit_id]))continue;
                $unitLeases[$lease->unit_id]=[
                    'id'=>$lease->id,'contract'=>$lease->contract_no,
                    'tenant'=>$allowed('contacts') ? ($tenantNames[$lease->tenant_contact_id]??null) : null,
                ];
            }
        }
        // Individual contracts can contain instalments. Report only number of due items;
        // do not add amounts to accounting balances, where double counting is possible.
        $dueCount = null;
        if ($allowed('installments')) {
            $leaseIds = DB::table('leases')->select('id')->whereNull('deleted_at')->whereIn('unit_id',clone $unitIds);
            $saleIds = DB::table('sales')->select('id')->whereNull('deleted_at')->whereIn('unit_id',clone $unitIds);
            $dueCount = DB::table('installments')->whereNull('deleted_at')
                ->whereNotIn('status',['paid','cancelled'])
                ->where('due_date','<',now()->toDateString())
                ->whereColumn('amount','>','paid_amount')
                ->where(function ($q) use ($leaseIds,$saleIds) {
                    $q->whereIn('lease_id',$leaseIds)->orWhereIn('sale_id',$saleIds);
                })->count();
        }
        $owner = null;
        if ($allowed('contacts') && $property->owner_contact_id) {
            $owner = DB::table('contacts')->whereNull('deleted_at')->where('id',$property->owner_contact_id)->first(['id','name']);
        }
        return view('crm.property-overview',compact('property','units','stats','cards','dueCount','owner','unitLeases'));
    }
}
