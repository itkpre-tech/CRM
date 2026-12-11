<?php
namespace App\Http\Controllers;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Models\User;
use App\Models\CrmAccessRole;
use App\Support\AccessCatalog;
class AdminController extends Controller {
 private function guard(Request $request){abort_unless(in_array($request->user()->role,['owner','admin'],true),403);}
 public function users(Request $request){$this->guard($request);$users=User::with('accessRole')->orderByDesc('id')->paginate(20);return view('crm.users.index',compact('users'));}
 public function userCreate(Request $request){$this->guard($request);$record=null;$employees=$this->employeeOptions();$chosenEmployee=(int)$request->query('employee_id',0);$roles=CrmAccessRole::orderBy('name')->get();$catalog=AccessCatalog::sections();$actions=AccessCatalog::ACTIONS;$extras=AccessCatalog::EXTRA;return view('crm.users.form',compact('record','employees','chosenEmployee','roles','catalog','actions','extras'));}
 public function userEdit(Request $request,int $id){$this->guard($request);$record=User::findOrFail($id);$employees=$this->employeeOptions();$chosenEmployee=0;$roles=CrmAccessRole::orderBy('name')->get();$catalog=AccessCatalog::sections();$actions=AccessCatalog::ACTIONS;$extras=AccessCatalog::EXTRA;return view('crm.users.form',compact('record','employees','chosenEmployee','roles','catalog','actions','extras'));}
 private function employeeOptions(){return DB::table('employees')->whereNull('deleted_at')->orderBy('name')->get(['id','employee_code','name']);}
 public function userSave(Request $request,?int $id=null){$this->guard($request);
  $record=$id?User::findOrFail($id):null;
  $request->merge(['username'=>mb_strtolower(trim((string)$request->input('username',''))),'email'=>mb_strtolower(trim((string)$request->input('email','')))]);
  $data=$request->validate([
   'name'=>['required','string','max:190'],
   'username'=>['nullable','string','max:60','regex:/^[A-Za-z0-9._-]+$/',Rule::unique('users','username')->ignore($id)],
   'email'=>['nullable','email','max:190',Rule::unique('users','email')->ignore($id)],
   'password'=>[$id?'nullable':'required','string'],
   'employee_id'=>['nullable','integer',Rule::exists('employees','id')->whereNull('deleted_at'),Rule::unique('users','employee_id')->ignore($id)],
   'role'=>['required',Rule::in(['owner','admin','manager','staff','viewer'])],
   'modules'=>'nullable|array',
   'modules.*'=>['string',Rule::in(array_column(config('crm.sections'),'key'))],
   'active'=>'nullable|boolean',
   'access_role_id'=>['nullable','integer',Rule::exists('crm_access_roles','id')->where('active',true)],
   'permission_overrides'=>['nullable','array'],
   'permission_overrides.*'=>['string',Rule::in(['inherit','allow','deny'])]
  ]);
  $username=mb_strtolower(trim((string)($data['username']??'')));
  $email=mb_strtolower(trim((string)($data['email']??'')));
  if($username==='' && $email==='')return back()->withInput()->withErrors(['username'=>'Enter a username or email.']);
  if(!$record && in_array($data['role'],['staff','manager','viewer'],true) && $username==='')
    return back()->withInput()->withErrors(['username'=>'Choose a username for the employee.']);
  if(!$record && in_array($data['role'],['staff','manager','viewer'],true) && empty($data['employee_id']))
    return back()->withInput()->withErrors(['employee_id'=>'Create and select the employee HR record before creating a staff login.']);
  if($email===''){
   if($record && !str_ends_with((string)$record->email,'.invalid'))$email=(string)$record->email;
   else $email=$username.'@staff.kingspalace.invalid';
  }
  if(User::where('email',$email)->when($record,fn($q)=>$q->where('id','!=',$record->id))->exists())
    return back()->withInput()->withErrors(['email'=>'This email is already used.']);
  if($record && $record->id===$request->user()->id && (!$request->boolean('active')||($record->role==='owner'&&$data['role']!=='owner')))return back()->withErrors(['role'=>'You cannot disable or demote your own owner account.']);
  if($request->user()->role!=='owner' && $data['role']==='owner')abort(403);
  if($record && $record->role==='owner' && $request->user()->role!=='owner')abort(403);
  $overrides=[];
  if (!empty($data['access_role_id'])) {
   foreach($data['permission_overrides']??[] as $key=>$mode){
    if(!AccessCatalog::isAllowedKey(str_replace('__','.',(string)$key)))return back()->withInput()->withErrors(['permission_overrides'=>'Unknown permission was supplied.']);
    if($mode!=='inherit')$overrides[str_replace('__','.',(string)$key)]=$mode==='allow';
   }
  }
  $payload=['access_role_id'=>$data['access_role_id']??null,'permission_overrides'=>$overrides,'name'=>$data['name'],'email'=>$email,'username'=>$username?:null,'employee_id'=>$data['employee_id']??null,'role'=>$data['role'],'modules'=>array_values(array_diff($data['modules']??[],['admin'])),'active'=>$request->boolean('active')];
  if(!empty($data['password']))$payload['password']=$data['password'];
  DB::transaction(function()use($request,$record,$payload){if($record){$record->update($payload);$recordId=$record->id;$action='updated';}else{$u=User::create($payload);$recordId=$u->id;$action='created';}
   DB::table('audit_logs')->insert(['user_id'=>$request->user()->id,'resource'=>'users','record_id'=>$recordId,'action'=>$action,'details'=>json_encode(['name'=>$payload['name'],'role'=>$payload['role'],'access_role_id'=>$payload['access_role_id'],'overrides'=>$payload['permission_overrides'],'active'=>$payload['active']]),'ip'=>$request->ip(),'created_at'=>now()]);});
  return redirect()->route('crm.users')->with('success','User saved.');
 }
 public function audit(Request $request){$this->guard($request);$logs=DB::table('audit_logs')->leftJoin('users','users.id','=','audit_logs.user_id')->select('audit_logs.*','users.name as actor')->orderByDesc('audit_logs.id')->paginate(30);return view('crm.audit',compact('logs'));}
 public function documents(Request $request){$this->guard($request);$documents=DB::table('documents')->orderByDesc('id')->paginate(20);return view('crm.documents',compact('documents'));}
 public function documentStore(Request $request){$this->guard($request);$data=$request->validate(['title'=>'required|string|max:255','file'=>'required|file|max:10240|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,txt','related_resource'=>'nullable|string','related_id'=>'nullable|integer|min:1']);
  $related=$data['related_resource']??null;$id=$data['related_id']??null;
  if($related){abort_unless(config('crm.resources.'.$related)&&empty(config('crm.resources.'.$related.'.special')),422);if($id)abort_unless(DB::table($related)->whereNull('deleted_at')->where('id',$id)->exists(),422);}
  $file=$request->file('file');$path=$file->store('crm-documents','local');
  DB::table('documents')->insert(['title'=>$data['title'],'related_resource'=>$related,'related_id'=>$id,'original_name'=>$file->getClientOriginalName(),'stored_path'=>$path,'mime_type'=>$file->getMimeType(),'file_size'=>$file->getSize(),'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
  return ($related && $id)
   ? redirect()->route('crm.resource.show', [$related, $id])->with('success', 'Private document attached.')
   : redirect()->route('crm.documents')->with('success', 'Private file uploaded.');
 }
 public function documentDownload(Request $request,int $id){$this->guard($request);$file=DB::table('documents')->where('id',$id)->first()??abort(404);abort_unless(Storage::disk('local')->exists($file->stored_path),404);return Storage::disk('local')->download($file->stored_path,$file->original_name);}
}
