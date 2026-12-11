<?php
namespace App\Http\Controllers;

use App\Models\CrmAccessRole;
use App\Support\AccessCatalog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    private function access(Request $request): void {
        abort_unless(in_array($request->user()->role,['owner','admin'],true) && $request->user()->active,403);
    }

    public function index(Request $request) {
        $this->access($request);
        $roles=CrmAccessRole::withCount('users')->orderBy('name')->get();
        return view('crm.roles.index',compact('roles'));
    }

    public function create(Request $request) {
        $this->access($request);
        return view('crm.roles.form',['record'=>null,'catalog'=>AccessCatalog::sections(),'actions'=>AccessCatalog::ACTIONS,'extras'=>AccessCatalog::EXTRA]);
    }

    public function edit(Request $request,int $id) {
        $this->access($request);
        return view('crm.roles.form',['record'=>CrmAccessRole::findOrFail($id),'catalog'=>AccessCatalog::sections(),'actions'=>AccessCatalog::ACTIONS,'extras'=>AccessCatalog::EXTRA]);
    }

    public function save(Request $request,?int $id=null) {
        $this->access($request);
        $record=$id?CrmAccessRole::findOrFail($id):null;
        $data=$request->validate([
            'name'=>['required','string','max:100',Rule::unique('crm_access_roles','name')->ignore($id)],
            'name_ar'=>['nullable','string','max:100'],
            'description'=>['nullable','string','max:500'],
            'permissions'=>['nullable','array'],
            'permissions.*'=>['string',Rule::in(AccessCatalog::all())],
            'active'=>['required','boolean'],
        ]);
        $permissions=array_values(array_unique($data['permissions']??[]));
        // A writable or exportable resource also needs a readable list/detail page.
        foreach ($permissions as $key) {
            if (!str_contains($key,'.')) continue;
            [$resource,$action]=explode('.',$key,2);
            if (!in_array($action,['create','edit','delete','export'],true)) continue;
            $readKey=$resource.'.view';
            if (AccessCatalog::isAllowedKey($readKey) && !in_array($readKey,$permissions,true))$permissions[]=$readKey;
        }
        $payload=['name'=>$data['name'],'name_ar'=>$data['name_ar']??null,
            'description'=>$data['description']??null,'permissions'=>$permissions,'active'=>(bool)$data['active']];
        DB::transaction(function()use($request,$record,$payload){
            if($record){$record->update($payload);$id=$record->id;$action='updated';}
            else{$id=CrmAccessRole::create($payload)->id;$action='created';}
            DB::table('audit_logs')->insert(['user_id'=>$request->user()->id,'resource'=>'crm_access_roles',
                'record_id'=>$id,'action'=>$action,'details'=>json_encode(['role'=>$payload['name'],'permissions'=>$payload['permissions'],'active'=>$payload['active']]),
                'ip'=>$request->ip(),'created_at'=>now()]);
        });
        return redirect()->route('crm.roles')->with('success','Access role saved. Changes take effect immediately.');
    }
}
