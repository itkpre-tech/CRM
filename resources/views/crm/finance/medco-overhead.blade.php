@extends('crm.layout')
@section('title','Medco Overhead')
@section('content')
<style>
.medco-wrap{font-family:Tahoma,Verdana,Arial,sans-serif;color:#26384d}
.medco-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;padding:18px 20px;background:#f4f7fb;border:1px solid #dce4ed;border-radius:12px;margin-bottom:16px}
.medco-head h1{font-size:22px;margin:0 0 5px;color:#203a59}
.medco-head p{margin:0;color:#687b91;font-size:12px}
.medco-panel{background:#fff;border:1px solid #dce4ed;border-radius:10px;padding:16px;margin-bottom:15px}
.medco-panel h2{font-size:15px;color:#254563;margin:0 0 12px}
.medco-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
.medco-field label{display:block;font-size:11px;color:#63768b;font-weight:700;margin-bottom:5px}
.medco-field input,.medco-field select,.medco-field textarea{width:100%;border:1px solid #cbd5e1;border-radius:6px;padding:8px;font-size:12px;background:#fff}
.medco-btn{border:0;border-radius:6px;background:#244c75;color:#fff;padding:9px 14px;font-size:12px;font-weight:700;cursor:pointer}
.medco-btn.alt{background:#64748b}.medco-btn.danger{background:#9b3434;padding:5px 8px}
.medco-table{width:100%;border-collapse:collapse;font-size:11px}
.medco-table th{background:#315d85;color:#fff;text-align:left;padding:8px;border:1px solid #c7d2df}
.medco-table td{padding:7px;border:1px solid #dce4ed;vertical-align:middle}
.medco-table tr:nth-child(even){background:#f7f9fc}
.medco-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:15px}
.medco-kpi{background:#fff;border:1px solid #dce4ed;border-radius:9px;padding:12px}
.medco-kpi small{display:block;color:#718096;font-size:10px;margin-bottom:5px}
.medco-kpi strong{font-size:20px;color:#234665}
.medco-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.medco-muted{font-size:10px;color:#718096}
@media(max-width:850px){.medco-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.medco-table{min-width:720px}.medco-scroll{overflow:auto}}
@media(max-width:560px){.medco-head{display:block}.medco-grid{grid-template-columns:1fr}.medco-kpis{grid-template-columns:1fr}}
</style>
<div class="medco-wrap">
 <div class="medco-head">
  <div><h1>Medco Overhead</h1><p>Project labour attendance, labour cost, maintenance parts and project overhead summary</p></div>
  <div class="medco-actions">
   <a class="btn btn-sm btn-outline-secondary" href="{{ route('crm.accounts.legacy.workspace') }}">Accounts Department</a>
   @if($project && auth()->user()->canPermission('accounting.medco_overhead_export'))
    <a class="btn btn-sm btn-outline-primary" href="{{ route('crm.accounts.medco-overhead.export',['project_id'=>$projectId,'start_date'=>$startDate,'end_date'=>$endDate]) }}">Export CSV</a>
   @endif
  </div>
 </div>

 @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

 <section class="medco-panel">
  <h2>Project Selection — REMS MaintenanceProjectView</h2>
  <form method="GET" action="{{ route('crm.accounts.medco-overhead') }}" class="medco-grid">
   <div class="medco-field" style="grid-column:span 3"><label>Medco Project</label><select name="project_id" onchange="this.form.submit()"><option value="">Select project</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected((int)$projectId===(int)$p->id)>{{ $p->project_code }} — {{ $p->name }}</option>@endforeach</select></div>
   <div class="medco-field" style="align-self:end"><button class="medco-btn" type="submit">Open Project</button></div>
  </form>
  @if($project)
   <div class="medco-grid" style="margin-top:13px">
    <div><span class="medco-muted">Project ID</span><br><strong>{{ $project->id }}</strong></div>
    <div><span class="medco-muted">Quotation No.</span><br><strong>{{ $project->quotation_no ?: $project->project_code }}</strong></div>
    <div><span class="medco-muted">Project Name</span><br><strong>{{ $project->name }}</strong></div>
    <div><span class="medco-muted">Project Site</span><br><strong>{{ $project->project_site ?: '—' }}</strong></div>
    <div><span class="medco-muted">Client</span><br><strong>{{ $project->clients_name ?: '—' }}</strong></div>
    <div><span class="medco-muted">Estimated Start</span><br><strong>{{ \App\Support\Crm::date($project->est_starting_date ?: $project->start_date) }}</strong></div>
    <div style="grid-column:span 2"><span class="medco-muted">Project Details</span><br><strong>{{ $project->project_details ?: '—' }}</strong></div>
   </div>
  @else
   <p class="medco-muted" style="margin:12px 0 0">Select a project to view its labour and parts. Projects are managed in the CRM Medco Projects register.</p>
  @endif
 </section>

 @if($project)
 <div class="medco-kpis">
  <div class="medco-kpi"><small>Recorded labour hours</small><strong>{{ number_format($totals['hours'],2) }}</strong></div>
  <div class="medco-kpi"><small>Labour cost · AED</small><strong>{{ number_format($totals['labor_cost'],2) }}</strong></div>
  <div class="medco-kpi"><small>Maintenance parts · AED</small><strong>{{ number_format($totals['parts_cost'],2) }}</strong></div>
 </div>

 @if(auth()->user()->canPermission('accounting.medco_overhead_manage'))
 <section class="medco-panel">
  <h2>Medco Project — Add Staff Labour</h2>
  <p class="medco-muted">REMS formula: BasicPay ÷ 30 ÷ 9 × hours worked. The server recalculates the amount and blocks duplicate staff entries for the same project and date.</p>
  <form method="POST" action="{{ route('crm.accounts.medco-overhead.labour.store') }}">
   @csrf<input type="hidden" name="project_id" value="{{ $projectId }}">
   <div class="medco-grid" style="margin-bottom:12px">
    <div class="medco-field"><label>Attendance Date</label><input type="date" name="attendance_date" value="{{ old('attendance_date',now()->toDateString()) }}" required></div>
   </div>
   <div class="medco-scroll">
    <table class="medco-table">
     <thead><tr><th>Select</th><th>Staff ID</th><th>Employee</th><th>Department</th><th>Designation</th><th>Basic Pay / Month</th><th>No. of Hrs</th><th>Estimated Labour Cost</th></tr></thead>
     <tbody>
      @foreach($employees as $i=>$employee)
       <tr>
        <td><input type="checkbox" name="selected[]" value="{{ $employee->id }}" onchange="medcoToggle(this,{{ $employee->id }})"></td>
        <td>{{ $employee->employee_code }}</td><td>{{ $employee->name }}</td><td>{{ $employee->department }}</td><td>{{ $employee->job_title }}</td>
        <td>{{ number_format((float)$employee->basic_salary,2) }}</td>
        <td><input type="number" step="0.25" min="0.25" max="24" name="hours[{{ $employee->id }}]" id="hours-{{ $employee->id }}" disabled oninput="medcoCalc({{ $employee->id }},{{ (float)$employee->basic_salary }})" style="width:78px"></td>
        <td><span id="cost-{{ $employee->id }}">0.00</span></td>
       </tr>
      @endforeach
     </tbody>
    </table>
   </div>
   <div style="margin-top:12px"><button class="medco-btn" type="submit">Add Selected Staff</button></div>
  </form>
 </section>

 <section class="medco-panel">
  <h2>Project Maintenance Parts</h2>
  <form method="POST" action="{{ route('crm.accounts.medco-overhead.parts.store') }}">
   @csrf<input type="hidden" name="project_id" value="{{ $projectId }}">
   <div class="medco-grid">
    <div class="medco-field"><label>Date Inserted</label><input type="date" name="date_inserted" value="{{ now()->toDateString() }}" required></div>
    <div class="medco-field"><label>Item</label><input name="item" maxlength="180" required></div>
    <div class="medco-field"><label>Description</label><input name="description"></div>
    <div class="medco-field"><label>Quantity</label><input type="number" name="quantity" step="0.001" min="0.001" required></div>
    <div class="medco-field"><label>Unit Price · AED</label><input type="number" name="unitprice" step="0.01" min="0" required></div>
   </div>
   <div style="margin-top:12px"><button class="medco-btn" type="submit">Add Part</button></div>
  </form>
 </section>
 @endif

 <section class="medco-panel">
  <h2>Staff Attended — MedcoLaborDailyAttendance</h2>
  <div class="medco-scroll"><table class="medco-table">
   <thead><tr><th>Attendance Date</th><th>Staff ID</th><th>Employee</th><th>Designation</th><th>Hours</th><th>Labour Cost · AED</th>@if(auth()->user()->canPermission('accounting.medco_overhead_manage'))<th>Action</th>@endif</tr></thead>
   <tbody>@forelse($labor as $row)<tr>
    <td>{{ \App\Support\Crm::date($row->AttendanceDate) }}</td><td>{{ $row->StaffID }}</td><td>{{ $row->EmployeeName ?: '—' }}</td><td>{{ $row->Designation }}</td><td>{{ number_format((float)$row->HrsWork,2) }}</td><td>{{ number_format((float)$row->LaborCost,2) }}</td>
    @if(auth()->user()->canPermission('accounting.medco_overhead_manage'))<td><form method="POST" action="{{ route('crm.accounts.medco-overhead.labour.delete',$row->AttendanceID) }}" onsubmit="return confirm('Delete this labour entry?')">@csrf @method('DELETE')<button class="medco-btn danger">Delete</button></form></td>@endif
   </tr>@empty<tr><td colspan="7">No staff labour recorded for this project.</td></tr>@endforelse</tbody>
  </table></div>
 </section>

 <section class="medco-panel">
  <h2>Project Maintenance Parts — ProjectMaintenanceParts</h2>
  <div class="medco-scroll"><table class="medco-table">
   <thead><tr><th>Date</th><th>Item</th><th>Description</th><th>Qty</th><th>Unit Price</th><th>Total · AED</th>@if(auth()->user()->canPermission('accounting.medco_overhead_manage'))<th>Action</th>@endif</tr></thead>
   <tbody>@forelse($parts as $part)<tr><td>{{ \App\Support\Crm::date($part->DateInserted) }}</td><td>{{ $part->Item }}</td><td>{{ $part->description }}</td><td>{{ number_format((float)$part->quantity,3) }}</td><td>{{ number_format((float)$part->unitprice,2) }}</td><td>{{ number_format((float)$part->totalprice,2) }}</td>
    @if(auth()->user()->canPermission('accounting.medco_overhead_manage'))<td><form method="POST" action="{{ route('crm.accounts.medco-overhead.parts.delete',$part->PartsID) }}" onsubmit="return confirm('Delete this part line?')">@csrf @method('DELETE')<button class="medco-btn danger">Delete</button></form></td>@endif
   </tr>@empty<tr><td colspan="7">No maintenance parts recorded.</td></tr>@endforelse</tbody>
  </table></div>
 </section>

 <section class="medco-panel">
  <h2>Medco Overhead Summary — ViewSummaryDetails</h2>
  <form method="GET" action="{{ route('crm.accounts.medco-overhead') }}" class="medco-grid" style="margin-bottom:12px">
   <input type="hidden" name="project_id" value="{{ $projectId }}">
   <div class="medco-field"><label>Start Date</label><input type="date" name="start_date" value="{{ $startDate }}" required></div>
   <div class="medco-field"><label>End Date</label><input type="date" name="end_date" value="{{ $endDate }}" required></div>
   <div class="medco-field" style="align-self:end"><button class="medco-btn" type="submit">Generate Summary</button></div>
   <div class="medco-field" style="align-self:end"><button class="medco-btn alt" type="button" onclick="window.print()">Print Summary</button></div>
  </form>
  <div class="medco-scroll"><table class="medco-table">
   <thead><tr><th>Staff ID</th><th>Full Name</th><th>Attendance Date</th><th>Per Month · AED</th><th>Per Day · AED</th><th>Labour Cost · AED</th><th>Hours</th></tr></thead>
   <tbody>@forelse($summary as $row)<tr><td>{{ $row->StaffID }}</td><td>{{ $row->FullName }}</td><td>{{ \App\Support\Crm::date($row->AttendanceDate) }}</td><td>{{ number_format((float)$row->PerMonth,2) }}</td><td>{{ number_format((float)$row->Perday,2) }}</td><td>{{ number_format((float)$row->LaborCost,2) }}</td><td>{{ number_format((float)$row->Hours,2) }}</td></tr>@empty<tr><td colspan="7">No records for the selected date range.</td></tr>@endforelse</tbody>
  </table></div>
 </section>
 @endif
</div>
<script>
function medcoToggle(box,id){const h=document.getElementById('hours-'+id);h.disabled=!box.checked;if(!box.checked){h.value='';document.getElementById('cost-'+id).textContent='0.00';}}
function medcoCalc(id,basic){const hours=parseFloat(document.getElementById('hours-'+id).value)||0;document.getElementById('cost-'+id).textContent=((basic/30/9)*hours).toFixed(2);}
</script>
@endsection
