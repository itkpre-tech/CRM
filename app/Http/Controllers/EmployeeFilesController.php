<?php
namespace App\Http\Controllers;
use App\Services\EmployeeFiles;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class EmployeeFilesController extends Controller {
 private function access(Request $request):void {abort_unless($request->user()->canResource('employees','view') && $request->user()->canPermission('hr.employee_files_view'),403);}
 private function employee(int $id):void {abort_unless(DB::table('employees')->whereNull('deleted_at')->where('id',$id)->exists(),404);}
 public function upload(Request $request,int $employee){
  $this->access($request);abort_unless($request->user()->canPermission('hr.employee_files_upload'),403);$this->employee($employee);
  $fromDetails=$request->boolean('employee_details_upload');
  $isAdmin=in_array($request->user()->role,['owner','admin'],true);
  $types=['emirates_id','passport','visa','contract','other'];
  if(!$fromDetails)$types[]='photo';
  if($isAdmin)$types[]='private';
  $extensions=$isAdmin?'jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,txt':'jpg,jpeg,png,webp,pdf,doc,docx';
  $data=$request->validate([
   'document_title'=>[Rule::requiredIf($fromDetails || $request->input('document_type')==='private'),'nullable','string','max:255'],
   'document_type'=>['required',Rule::in($types)],
   'file'=>['required','file','max:10240','mimes:'.$extensions]
  ]);
  $file=$request->file('file');
  if($data['document_type']==='photo' && !in_array($file->getMimeType(),['image/jpeg','image/png','image/webp'],true))
   return back()->withErrors(['file'=>'Employee photo must be JPG, PNG or WebP.']);
  EmployeeFiles::store($request,$employee,$data['document_type'],$file,title:$data['document_title']??null);
  if($fromDetails)return redirect()->route('crm.resource.show',['employees',$employee])
   ->withFragment('kp18-employee-files')->with('success','Employee file uploaded privately.');
  $response=back()->with('success','Employee file uploaded privately.');
  if($data['document_type']==='photo')$response->with('employee_photo_saved',$employee);
  return $response;
 }
 public function download(Request $request,int $employee,int $file){
  $this->access($request);$this->employee($employee);
  $row=DB::table('employee_files')->where('id',$file)->where('employee_id',$employee)->first();abort_unless($row,404);
  abort_if($row->document_type==='private' && !in_array($request->user()->role,['owner','admin'],true),404);
  abort_unless(Storage::disk('local')->exists($row->stored_path),404);
  $inline=$row->document_type==='photo' && in_array($row->mime_type,['image/jpeg','image/png','image/webp'],true);
  if($inline){return response(Storage::disk('local')->get($row->stored_path),200,[
   'Content-Type'=>$row->mime_type,'Content-Disposition'=>'inline','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private,no-store'
  ]);}
  return Storage::disk('local')->download($row->stored_path,$row->original_name,['Cache-Control'=>'private,no-store','X-Content-Type-Options'=>'nosniff']);
 }
}
