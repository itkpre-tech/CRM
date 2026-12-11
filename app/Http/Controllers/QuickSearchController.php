<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class QuickSearchController extends Controller
{
    /** Bounded and permission-scoped record lookup. No contact numbers/emails in the response. */
    public function index(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2 || mb_strlen($term) > 80) {
            return response()->json(['results'=>[]]);
        }
        $resources = ['properties','buildings','units','contacts','leads','leases','sales','installments','invoices','complaints','work_orders','tasks','medco_projects'];
        $results = [];
        $escaped = addcslashes($term, '%_\\');
        foreach ($resources as $resource) {
            $spec = config('crm.resources.'.$resource);
            if (!$spec || !$request->user()->canResource($resource,'view')) continue;
            $fields = array_values(array_filter($spec['search'] ?? [], fn ($col) => in_array($col, array_column($spec['fields'], 'name'), true)));
            if (!$fields) continue;
            $display = $spec['display'] ?? $fields[0];
            if (!in_array($display, array_column($spec['fields'], 'name'), true)) $display = $fields[0];
            $rows = DB::table($resource)->whereNull('deleted_at')->where(function ($builder) use ($fields,$escaped) {
                foreach ($fields as $field) $builder->orWhere($field,'like','%'.$escaped.'%');
            })->orderByDesc('id')->limit(3)->get(['id',$display]);
            foreach ($rows as $row) {
                $results[] = [
                    'title' => (string) ($row->{$display} ?? ('#'.$row->id)),
                    'group' => \App\Support\Crm::title($spec),
                    'url' => route('crm.resource.show',[$resource,$row->id]),
                ];
            }
            if (count($results)>=21) break;
        }
        return response()->json(['results'=>array_slice($results,0,21)])
            ->header('Cache-Control','private, no-store, max-age=0');
    }
}
