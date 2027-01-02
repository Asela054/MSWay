<?php

namespace App\Http\Controllers;

use App\Leave;
use App\LeaveType;
use App\Employee;
use App\Helpers\EmployeeHelper;
use App\LeaveDetail;
use App\LeaveRequest;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Validator;
use DB;
use Yajra\Datatables\Datatables;
use App\Holiday;
use App\Services\LeavepolicyService;
use App\Services\Opma_Sms_policyService;

class LeaveController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

     protected $leavePolicyService;

    public function __construct(LeavepolicyService $leavePolicyService)
    {
        $this->leavePolicyService = $leavePolicyService;
        $this->middleware('auth');
    }


    public function index()
    {
        $permission = Auth::user()->can('leave-list');
        if (!$permission) {
            abort(403);
        }

       $leavetype = LeaveType::whereNotIn('id', [7])->orderBy('id', 'asc')->get();
       $employees = Employee::where('leave_approve_person', 1)->get();
       $leaveemployees = DB::table('leave_request')
                        ->select(
                            'employees.emp_id',
                            'employees.emp_name_with_initial',
                            'employees.calling_name'
                        )
                        ->leftJoin('leaves', function($join) {
                            $join->on('leave_request.id', '=', 'leaves.request_id');
                        })
                        ->leftJoin('employees', 'leave_request.emp_id', '=', 'employees.emp_id')
                        ->where('leave_request.status', 1)
                        ->where('leave_request.request_approve_status', 1)
                        ->whereNull('leaves.id')
                        ->distinct()
                        ->get();

        $appName = config('app.name');
        if($appName == 'OpmaHRM'){
             return view('Leave.leaveapply_opma', compact('leavetype', 'employees','leaveemployees')); 
        }else{
             return view('Leave.leaveapply', compact('leavetype', 'employees','leaveemployees')); 
        }
          
    }

    public function leave_list_dt(Request $request)
    {
        $permission = Auth::user()->can('leave-list');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }

        $department = $request->get('department');
        $employee = $request->get('employee');
        $location = $request->get('location');
        $from_date = $request->get('from_date');
        $to_date = $request->get('to_date');

        $query =  DB::table('leaves')
            ->join('leave_types', 'leaves.leave_type', '=', 'leave_types.id')
            ->join('employees as ec', 'leaves.emp_covering', '=', 'ec.emp_id')
            ->join('employees as e', 'leaves.emp_id', '=', 'e.emp_id')
            ->leftjoin('branches', 'e.emp_location', '=', 'branches.id')
            ->leftjoin('departments', 'e.emp_department', '=', 'departments.id')
            ->select('leaves.*', 'ec.emp_name_with_initial as covering_emp', 'leave_types.leave_type', 'e.emp_name_with_initial as emp_name', 'departments.name as dep_name');

        if($department != ''){
            $query->where(['departments.id' => $department]);
        }

        if($employee != ''){
            $query->where(['e.emp_id' => $employee]);
        }

        if($location != ''){
            $query->where(['e.emp_location' => $location]);
        }

        if($from_date != '' && $to_date != ''){
            $query->whereBetween('leaves.leave_from', [$from_date, $to_date]);
        }

        $data = $query->get();

        return Datatables::of($data)
            ->addIndexColumn()
            ->addColumn('half_or_short', function($row){

                if($row->half_short == 0.25){
                    return 'Short Leave';
                }

                if($row->half_short == 0.5){
                    return 'Half Day';
                }

                if($row->half_short == 1){
                    return 'Full Day';
                }
                return '';
            })
            ->addColumn('action', function($row){
                $btn = '';

                $permission = Auth::user()->can('leave-edit');
                if ($permission) {
                    $btn = ' <button name="edit" id="'.$row->id.'"
                            class="edit btn btn-outline-primary btn-sm" style="margin:1px;" type="submit">
                            <i class="fas fa-pencil-alt"></i>
                        </button> ';
                }

                $permission = Auth::user()->can('leave-delete');
                if ($permission) {
                    $btn .= '<button type="submit" name="delete" id="'.$row->id.'"
                            class="delete btn btn-outline-danger btn-sm" style="margin:1px;" ><i
                            class="far fa-trash-alt"></i></button>';
                }

                return $btn;
            })
            ->rawColumns(['action', 'half_or_short'])
            ->make(true);
    }

    public function approvelindex()
    {
        $permission = Auth::user()->can('leave-approve');
        if (!$permission) {
            abort(403);
        }

        $appName = config('app.name');
        if($appName == 'pmmgroup'){
              return view('Leave.leaveapprovel_pmm');
        }elseif($appName == 'OpmaHRM'){
              return view('Leave.leaveapprovel_opma');
        }else{
            return view('Leave.leaveapprovel');
        }
      
      

    }

    public function leave_approve_list_dt(Request $request)
    {
        $permission = Auth::user()->can('leave-approve');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }

        $department = $request->get('department');
        $employee = $request->get('employee');
        $location = $request->get('location');
        $from_date = $request->get('from_date');
        $to_date = $request->get('to_date');

        $query =  DB::table('leaves')
            ->leftjoin('leave_types', 'leaves.leave_type', '=', 'leave_types.id')
            ->leftjoin('employees as ec', 'leaves.emp_covering', '=', 'ec.emp_id')
            ->leftjoin('employees as e', 'leaves.emp_id', '=', 'e.emp_id')
            ->leftjoin('branches', 'e.emp_location', '=', 'branches.id')
            ->leftjoin('departments', 'e.emp_department', '=', 'departments.id')
            ->select('leaves.*',
                'ec.emp_name_with_initial as covering_emp',
                'leave_types.leave_type',
                'e.emp_name_with_initial as emp_name_with_initial',
                'e.calling_name',
                'departments.name as dep_name'
            )
            // ->whereBetween('leave_types.id', [1, 6])
            ->whereNotIn('leave_types.id', [7]);

        if($department != ''){
            $query->where(['departments.id' => $department]);
        }

        if($employee != ''){
            $query->where(['e.emp_id' => $employee]);
        }

        if($location != ''){
            $query->where(['e.emp_location' => $location]);
        }

        if($from_date != '' && $to_date != ''){
            $query->whereBetween('leaves.leave_from', [$from_date, $to_date]);
        }

        $data = $query->get();

        return Datatables::of($data)
            ->addIndexColumn()
            ->addColumn('employee_display', function ($row) {
                   return EmployeeHelper::getDisplayName($row);
                   
                })
                ->filterColumn('employee_display', function($query, $keyword) {
                    $query->where(function($q) use ($keyword) {
                        $q->where('e.emp_name_with_initial', 'like', "%{$keyword}%")
                        ->orWhere('e.calling_name', 'like', "%{$keyword}%")
                        ->orWhere('e.emp_id', 'like', "%{$keyword}%");
                    });
                })
            ->editColumn('status',function($row){
                if($row->status == 'Pending'){
                    $btn = ' <badge class="badge badge-primary" ><i class="fas fa-spinner"></i> Pending</badge> ';
                }else if($row->status == 'Approved'){
                    $btn = ' <badge class="badge badge-success" ><i class="fas fa-check"></i> Approved</badge> ';
                }else if($row->status == 'Rejected'){
                    $btn = ' <badge class="badge badge-danger" ><i class="fas fa-times"></i> Rejected</badge> ';
                }else{
                    $btn = '';
                }
                return $btn;
            })
            ->addColumn('action', function($row){

                if($row->status == 'Pending'){
                    $btn = ' <button id="view" name="view" data-id="'.$row->id.'"
                                                data-empid="'.$row->emp_id.'"
                                                class="view btn btn-primary btn-sm"
                                                type="submit" data-toggle="tooltip" title="Approve"> <i class="fas fa-pencil-alt"></i></button>';
                }else if($row->status == 'Approved'){
                    $btn = ' <button id="view" name="view" data-id="'.$row->id.'"
                                                data-empid="'.$row->emp_id.'"
                                                class="view btn btn-primary btn-sm" type="submit" data-toggle="tooltip" title="Approve"><i class="fas fa-pencil-alt"></i></button>';

                }else if($row->status == 'Rejected'){
                    $btn = ' <button id="view" name="view" data-id="'.$row->id.'"
                                                data-empid="'.$row->emp_id.'"
                                                class="view btn btn-primary btn-sm"
                                                type="submit" data-toggle="tooltip" title="Approve"><i class="fas fa-pencil-alt"></i></button>';
                }else{
                    $btn = '';
                }
                return $btn;
            })
            ->editColumn('leavestatus', function($row){
                if ($row->status == 'Approved') {
                    return '<i class="fas fa-check-circle text-success"></i>';
                }else if($row->status == 'Rejected'){
                    return '<i class="fas fa-times-circle text-danger"></i>';
                } else {
                    return '<input type="checkbox" class="row-checkbox selectCheck removeIt">';
                }
            })
            ->rawColumns(['action', 'status','leavestatus'])
            ->make(true);
    }

    public function leaveleavecreate()
    {
        return view('Leave.leaveleavecreate');


    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    public function getEmployeeCategory(Request $request)
    {
          $empid = $request->input('emp_id');

        $employeedetails = DB::table('employees')
            ->leftJoin('job_categories', 'job_categories.id',  '=', 'employees.job_category_id' )
            ->leftJoin('companies', 'companies.id',  '=', 'employees.emp_company' )
            ->leftJoin('departments', 'departments.id',  '=', 'employees.emp_department' )
            ->leftJoin('employees as dept_heads', 'dept_heads.emp_id',  '=', 'departments.dep_head_emp_id' )
            ->select('employees.job_category_id', 'category', 'employees.emp_email AS employee_email', 'companies.email AS company_email', 'companies.name AS company_name','dept_heads.emp_email AS department_head_email')
            ->where('employees.emp_id', $empid)
            ->first();

         return response()->json(['result' => $employeedetails]);
    }

    public function getemployeeleavestatus(Request $request)
    {
        if ($request->ajax()) {

            $employee = Employee::where('emp_id', $request->emp_id)->first();

            $emp_join_date = $employee->emp_join_date;
            $join_year = Carbon::parse($emp_join_date)->year;
            $join_month = Carbon::parse($emp_join_date)->month;
            $join_date = Carbon::parse($emp_join_date)->day;
            $full_date = '2022-'.$join_month.'-'.$join_date;
            $empid = $employee->emp_id;
            $job_categoryid = $employee->job_category_id;


            $fromdate = $request->fromdate;
            $todate = $request->todate;

            $as_of = empty($fromdate) ? null : Carbon::parse($fromdate);

            $year_start = ($as_of ?? Carbon::now())->copy()->startOfYear()->format('Y-m-d');
            $year_end   = $as_of ? $as_of->format('Y-m-d') : date('Y').'-12-31';

            $leave = new \App\Leave;
            $current_year_taken_a_l = $leave->taken_annual_leaves($empid, $year_start, $year_end);
            $current_year_taken_c_l = $leave->taken_casual_leaves($empid, $year_start, $year_end);
            $current_year_taken_med = $leave->taken_medical_leaves($empid, $year_start, $year_end);

            // other leaves (monthly): මාසේ මුල ඉඳන් from date එක වෙනකන්
            $month_from_date = ($as_of ?? Carbon::now())->copy()->startOfMonth()->format('Y-m-d');
            $month_to_date   = $as_of ? $as_of->format('Y-m-d') : date('Y-m-t');


            // $formated_from_date = date('Y').'-01-01';
            // $formated_fromto_date = date('Y').'-12-31';

            // $current_year_taken_a_l = (new \App\Leave)->taken_annual_leaves($empid, $formated_from_date, $formated_fromto_date);
            // $current_year_taken_c_l = (new \App\Leave)->taken_casual_leaves($empid, $formated_from_date, $formated_fromto_date);
            // $current_year_taken_med = (new \App\Leave)->taken_medical_leaves($empid, $formated_from_date, $formated_fromto_date);

            
            if (empty($fromdate) || empty($todate)) {
                // Use current month if dates not provided
                $month_from_date = date('Y-m-01');
                $month_to_date = date('Y-m-t');
            } else {
                $month_from_date = Carbon::parse($fromdate)->startOfMonth()->format('Y-m-d');
                $month_to_date = $todate;
            }

            $leave_msg = '';

            $annualData = $this->leavePolicyService->calculateAnnualLeaves($employee->emp_join_date, $employee->emp_id, $job_categoryid,$fromdate);
            $annual_leaves = $annualData['annual_leaves'];
            $leave_msg = $annualData['leave_msg'];

            // casual leave calculation
            $casual_leaves = $this->leavePolicyService->calculateCasualLeaves($employee->emp_join_date, $job_categoryid,$fromdate);

             // medical leave calculation
            $medical_leaves = $this->leavePolicyService->getMedicalLeaves($employee->job_category_id);
          

            // Weekly / Short / Official wage project walata anuwa wenas wena leaves
            $other_leaves = array();
            $other_types = $this->leavePolicyService->getOtherLeaveTypes($job_categoryid);

            foreach ($other_types as $lt) {
                $other_total = $this->leavePolicyService->getOtherLeaves($job_categoryid, $lt->id);
                $other_taken = (new \App\Leave)->taken_other_leaves($empid, $lt->id, $month_from_date, $month_to_date);

                $other_leaves[] = array(
                    'id'        => $lt->id,
                    'name'      => $lt->leave_type,
                    'total'     => $other_total,
                    'taken'     => $other_taken,
                    'available' => $other_total - $other_taken,
                );
            }

           
            $total_no_of_annual_leaves = $annual_leaves;
            $total_no_of_casual_leaves = $casual_leaves;
            $total_no_of_med_leaves = $medical_leaves;
        
            $available_no_of_casual_leaves = $total_no_of_casual_leaves - $current_year_taken_c_l;
            $available_no_of_med_leaves = $total_no_of_med_leaves - $current_year_taken_med;
           

            $settings = DB::table('hrm_general_settings as settings')
                    ->join('hrm_general_settings_key_list as key_list', 'settings.key_id', '=', 'key_list.id')
                    ->where('key_list.config_key', 'LEAVE')
                    ->where('settings.status', 1)
                    ->select('settings.config_value' )
                    ->first(); 

                    
            $monthly_leaves = 3;
            $renew_next_month = 1;
            
            // Remove poya days from weekly leaves
            if($settings &&  $settings->config_value == 4 && $monthly_leaves >0 &&  $renew_next_month){
                   $employeedetails = DB::table('employees')
                        ->leftJoin('job_categories', 'job_categories.id',  '=', 'employees.job_category_id' )
                        ->select('job_categories.poya_covering_leave')
                        ->where('employees.emp_id', $empid)
                        ->first();
                 $poya_covering_leave = $employeedetails->poya_covering_leave ?? 0;

                 $available_no_of_annual_leaves = (new \App\Leave)->calculateMonthlyLeaveBalance($empid, $monthly_leaves,$poya_covering_leave);
            }else{
                  $available_no_of_annual_leaves = $total_no_of_annual_leaves - $current_year_taken_a_l;
            }

            if($employee->emp_status != 1){
                $emp_status = DB::table('employment_statuses')->where('id', $employee->emp_status)->first();
                $leave_msg = 'Casual Leaves - '.$emp_status->emp_status.' Employee can have only a half day per month (Not a permanent employee)';
            }

             $results = array(
                "total_no_of_annual_leaves" => $total_no_of_annual_leaves,
                "total_no_of_casual_leaves" => $total_no_of_casual_leaves,
                "total_no_of_med_leaves" => $total_no_of_med_leaves,

                "total_taken_annual_leaves" => $current_year_taken_a_l,
                "total_taken_casual_leaves" => $current_year_taken_c_l,
                "total_taken_med_leaves" => $current_year_taken_med,

                "available_no_of_annual_leaves" => $available_no_of_annual_leaves,
                "available_no_of_casual_leaves" => $available_no_of_casual_leaves,
                "available_no_of_med_leaves" => $available_no_of_med_leaves,

                "other_leaves" => $other_leaves,
                "leave_msg" => $leave_msg
            );
            return response()->json($results);
        }
    }


    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $permission = Auth::user()->can('leave-create');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }

        $rules = array(
            'employee' => '',
            'leavetype' => '',
            'fromdate' => '',
            'todate' => '',
            'reson' => '',
            'approveby' => '',

        );

        $error = Validator::make($request->all(), $rules);

        if ($error->fails()) {
            return response()->json(['errors' => $error->errors()->all()]);
        }

        $alreadyApproved = Leave::where('emp_id', (string) $request->input('employee'))
            ->where('status', 'Approved')
            ->whereDate('leave_from', '<=', $request->input('todate'))
            ->whereDate('leave_to', '>=', $request->input('fromdate'))
            ->exists();

        if ($alreadyApproved) {
           return response()->json(['errors' => ['An approved leave already exists for the selected date(s).']]);
        }

        $to = \Carbon\Carbon::createFromFormat('Y-m-d', $request->fromdate);
        $from = \Carbon\Carbon::createFromFormat('Y-m-d', $request->todate);
        $diff_days = $to->diffInDays($from);
        $half_short = $request->input('half_short');

        // Process leave balance data from frontend
            $leaveBalanceData = [];
            $balanceErrors = [];

        if ($request->has('leave_balance_data')) {
                $leaveBalanceData = json_decode($request->leave_balance_data, true);
                
                // Validate if the applied leave doesn't exceed available balance
             

                    foreach ($leaveBalanceData as $balance) {
                        if ($balance['leave_type'] === 'Annual' && $request->leavetype == 1) {
                            $availableAnnual = (float) $balance['available'];
                            if ($diff_days > $availableAnnual) {
                                $balanceErrors[] = "Applied annual leave days ($diff_days) exceed available balance ($availableAnnual days)";
                            }
                        }
                        
                        if ($balance['leave_type'] === 'Casual' && $request->leavetype == 2) {
                            $availableCasual = (float) $balance['available'];
                            if ($diff_days > $availableCasual) {
                                $balanceErrors[] = "Applied casual leave days ($diff_days) exceed available balance ($availableCasual days)";
                            }
                        }
                
                    } 
        }

            if (!empty($balanceErrors)) {
                    return response()->json(['errors' => $balanceErrors]);
                }

            $cover    = $request->input('coveringemployee');
            $fromdate = $request->input('fromdate');
            $todate   = $request->input('todate');
            $noOfDays = $request->input('no_of_days');

            // if ($cover) {
            //     $coverOnLeave = DB::table('leaves')
            //             ->where('emp_id', $cover)
            //             ->whereDate('leave_from', '<=', $todate)
            //             ->whereDate('leave_to', '>=', $fromdate)
            //             ->whereIn('status', ['Pending', 'Approved'])
            //             ->exists()
            //         || DB::table('leave_request')
            //             ->where('emp_id', $cover)
            //             ->where('from_date', '<=', $todate)
            //             ->where('to_date', '>=', $fromdate)
            //             ->where('status', '!=', 3)
            //             ->where(function ($q) {
            //                 $q->whereNull('approve_status')->orWhere('approve_status', '!=', 2);
            //             })
            //             ->exists();

            //     if ($coverOnLeave) {
            //         return response()->json(['errors' => 'The covering employee has leave on this date.']);
            //     }
            // }


        $leave = new Leave;
        $leave->emp_id = $request->input('employee');
        $leave->leave_type = $request->input('leavetype');
        $leave->leave_from = $request->input('fromdate');
        $leave->leave_to = $request->input('todate');
        $leave->no_of_days = $request->input('no_of_days');
        $leave->half_short = $half_short;
        $leave->reson = $request->input('reson');
        $leave->comment = $request->input('comment');
        $leave->emp_covering = $request->input('coveringemployee');
        $leave->leave_approv_person = $request->input('approveby');
        $leave->leave_approv_person_2 = $request->input('approveby2');
        $leave->leave_category = $request->input('leavecat');
        $leave->status = 'Pending';
        $leave->request_id = $request->input('request_id');
        $leave->save();


        $users = DB::table('leave_details')
            ->where('emp_id', $request->employee)
            ->count();

        if ($users == 0) {
            $leavedetails = new LeaveDetail;
            $leavedetails->emp_id = $request->input('employee');
            $leavedetails->leave_type = $request->input('leavetype');
            $assign_leave = $request->input('assign_leave');
            $total_leave = $assign_leave - $diff_days;
            $leavedetails->total_leave = $total_leave;
            $leavedetails->save();

        } else {
            DB::table('leave_details')
                ->where('emp_id', $request->employee)
                ->where('leave_type', $request->leavetype)
                ->decrement('total_leave', $diff_days);
        }

      

        if(!empty($request->request_id)){
            $form_data = array(
                'approve_status' =>  '1',
            );
            LeaveRequest::where('id', $request->request_id)
            ->update($form_data);
        }

        $employeeDept = DB::table('employees')
                            ->select('emp_department')
                            ->where('emp_id', $request->input('employee'))
                            ->value('emp_department');

        $appName = config('app.name');
        if($appName == 'OpmaHRM'){
             $sequenceApprovers = array();

           // save leave approval sequence
            try {
                 $sequenceApprovers = $this->saveLeaveApprovalSequence($leave->id, $request->input('approvers_data'),false);
            } catch (\Exception $e) {
                \Log::error('Leave approval sequence save failed', array(
                    'leave_id' => $leave->id,
                    'message'  => $e->getMessage()
                ));
            }

             $dates = array_values(array_unique(array(
                $request->input('fromdate'),
                $request->input('todate')
            )));

            try {
                 
                    $smsRecipients = array_merge(
                        array($request->input('approveby')),
                        $sequenceApprovers
                    );
                    $smsRecipients = array_values(array_unique(array_filter(array_map('strval', $smsRecipients))));

                    // Eka eka kenekta wenama try/catch, ekak fail unath anith ayata yanna
                    foreach ($smsRecipients as $approverId) {
                        try {
                            $this->sendApproverSms($approverId, $request->input('employee'), $dates, $noOfDays);
                        } catch (\Exception $e) {
                            \Log::error('Leave apply SMS failed', array(
                                'emp_id'      => $request->input('employee'),
                                'approver_id' => $approverId,
                                'message'     => $e->getMessage()
                            ));
                        }
                    }

                    if ($employeeDept == 4) {
                            $this->sendAdminlevel_sms($request->input('employee'), $dates, $noOfDays);
                    }
            } catch (\Exception $e) {
                \Log::error('Leave apply SMS failed', array(
                    'emp_id'  => $request->input('employee'),
                    'message' => $e->getMessage()
                ));
            }
        }
        return response()->json(['success' => 'Leave Details Successfully Insert']);

    }


      private function saveLeaveApprovalSequence($leaveId, $approversJson,$replaceExisting = false)
    {
        if (empty($approversJson)) {
            return array();
        }

        $approvers = json_decode($approversJson, true);
        if (!is_array($approvers) || empty($approvers)) {
            return array();
        }

        // Check 1: emp_id nathi ewa ain karanawa
        $empIds = array();
        foreach ($approvers as $a) {
            if (is_array($a) && !empty($a['emp_id'])) {
                $empIds[] = (string) $a['emp_id'];
            }
        }
        if (empty($empIds)) {
            return array();
        }

        // Check 2: employees table eke thiyena emp_ids withrai (yawapu data tamper wenawanam ain wenawa)
        $validEmpIds = array_map('strval', DB::table('employees')
            ->whereIn('emp_id', $empIds)
            ->pluck('emp_id')
            ->toArray());

        $now    = \Carbon\Carbon::now();
        $userId = Auth::id();
        $rows   = array();
        $savedEmpIds = array();
        $position = 0;

        foreach ($approvers as $a) {
            $position++;

            if (!is_array($a) || empty($a['emp_id'])) {
                continue;
            }
            if (!in_array((string) $a['emp_id'], $validEmpIds, true)) {
                continue;
            }

            $rows[] = array(
                'leave_id'        => $leaveId,
                'approver_emp_id' => $a['emp_id'],
                // approval_level nathnam array eke position eka
                'approval_level'  => (isset($a['approval_level']) && $a['approval_level'] !== null)
                                        ? (int) $a['approval_level']
                                        : $position,
                'approval_status' => 'Pending',
                'user_id'         => $userId,
                'created_at'      => $now,
                'updated_at'      => $now,
            );
            $savedEmpIds[] = (string) $a['emp_id'];
        }
         if (!empty($rows)) {

            $distinctLevels = array_values(array_unique(array_column($rows, 'approval_level')));
            sort($distinctLevels);
            $stepByLevel = array_flip($distinctLevels);

            foreach ($rows as $i => $r) {
                $rows[$i]['approval_level'] = $stepByLevel[$r['approval_level']] + 1;
            }

             DB::transaction(function () use ($rows, $leaveId, $distinctLevels, $replaceExisting) {

                if ($replaceExisting) {
                    DB::table('leave_approval_sequence')
                        ->where('leave_id', $leaveId)
                        ->delete();
                }

                DB::table('leave_approval_sequence')->insert($rows);

                DB::table('leaves')
                    ->where('id', $leaveId)
                    ->update(array(
                        'approve_level' => 1,
                        'approve_total' => count($distinctLevels),
                    ));
            });
        }

        return $savedEmpIds;
    }

    /**
     * Display the specified resource.
     *
     * @param \App\Leave $leave
     * @return \Illuminate\Http\Response
     */
    public function show(Leave $leave)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param \App\Leave $leave
     * @return \Illuminate\Http\Response
     */

    public function edit($id)
    {
        $permission = Auth::user()->can('leave-edit');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }
        if (request()->ajax()) {
            $isOpma = config('app.name') === 'OpmaHRM';

            $data = Leave::with('employee')
                ->with('covering_employee')
                ->with('approve_by')
                ->with('approve2_by')
                ->findOrFail($id);

            $response = ['result' => $data];

            if ($isOpma) {
                $response['approvers'] = DB::table('leave_approval_sequence as las')
                    ->leftJoin('employees as e', 'e.emp_id', '=', 'las.approver_emp_id')
                    ->where('las.leave_id', $data->id)
                    ->orderBy('las.approval_level')
                    ->select(
                        'las.approval_level',
                        'las.approver_emp_id as emp_id',
                        'las.approval_status',
                        'e.emp_name_with_initial'
                    )
                    ->get();
            }

            return response()->json($response);
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Leave $leave
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Leave $leave)
    {
        $permission = Auth::user()->can('leave-edit');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }
        $rules = array(
            'hidden_id' => 'required',
            'leavetype' => 'required',
            'fromdate'  => 'required',
            'todate'    => 'required',
            'reson'     => 'required',
        );

        $error = Validator::make($request->all(), $rules);

        if ($error->fails()) {
            return response()->json(['errors' => $error->errors()->all()]);
        }

        $to = \Carbon\Carbon::createFromFormat('Y-m-d', $request->fromdate);
        $from = \Carbon\Carbon::createFromFormat('Y-m-d', $request->todate);
        $diff_days = $to->diffInDays($from);
        $half_short = $request->input('half_short');

        $no_of_days = $request->no_of_days;

        $appName = config('app.name');
        $isOpma  = ($appName == 'OpmaHRM');

        $form_data = array(
            'leave_type'     => $request->leavetype,
            'leave_from'     => $request->fromdate,
            'leave_to'       => $request->todate,
            'no_of_days'     => $no_of_days,
            'half_short'     => $half_short,
            'reson'          => $request->reson,
            'emp_covering'   => $request->coveringemployee,
            'leave_category' => $request->leavecat,
            'status'         => 'Pending'
        );

        if ($isOpma) {
            $form_data['leave_approv_person']   = $request->approveby;
            $form_data['leave_approv_person_2'] = $request->approveby2;
        }

        Leave::whereId($request->hidden_id)->update($form_data);

        if ($isOpma) {
            try {
                $this->saveLeaveApprovalSequence($request->hidden_id, $request->input('approvers_data'), true);
            } catch (\Exception $e) {
                \Log::error('Leave approval sequence update failed', array(
                    'leave_id' => $request->hidden_id,
                    'message'  => $e->getMessage()
                ));
            }
        }

        return response()->json(['success' => 'Leave Details Successfully Updated']);
    }

    public function approvelupdate(Request $request)
    {
        $permission = Auth::user()->can('leave-approve');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }

        $leave = Leave::find($request->id);

        if (!$leave) {
            return response()->json(['error' => 'Leave record not found'], 404);
        }

        if (config('app.name') == 'OpmaHRM') {
            return $this->approveBySequence($request, $leave);
        }

        $user = Auth::user();
        $users_id = $user->emp_id;
        

        $isAdmin = Auth::user()->hasRole('Admin');
        $isApprover = ($leave->leave_approv_person == $users_id || $leave->leave_approv_person_2 == $users_id);
        
        if (!($isApprover || $isAdmin)) {
            return response()->json(['error' => 'UnAuthorized. Only the assigned approver or admin can approve this leave.'], 401);
        }

        $rules = array(
            'status' => 'required',
            'emp_id' => 'required'
        );

        $error = Validator::make($request->all(), $rules);

        if ($error->fails()) {
            return response()->json(['errors' => $error->errors()->all()]);
        }

        $status = $request->status;
        $applevel = $request->app_level;
        
        // Already rejected leave not reject again
        if ($status == 'Rejected' && $leave->status == 'Rejected') {
            return response()->json(['errors' => 'Leave is already rejected']);
        }


        $current_date_time = Carbon::now()->toDateTimeString();

        if($applevel == 1){
            $form_data = array(
               'approve_01' => 1 ,
               'approve_01_time' => $current_date_time,
               'approve_01_by' =>  Auth::id(),
             );

            if ($status == 'Rejected') {
                $form_data['status']  = $status;
                $form_data['comment'] = $request->comment;
            }

        }else if($applevel == 2){

            $form_data = array(
                'approve_02' => 1 ,
                'approve_02_time' => $current_date_time,
                'approve_02_by' =>  Auth::id(),
                'status' => $status,
                'comment' => $request->comment
            );



        }else{
            $form_data = array(
                'status' => $status,
                'comment' => $request->comment
            );
        }
       
        $isFinal = $applevel != 1 || $status == 'Rejected';

        if ($applevel == 1 && $status != 'Rejected' && empty($leave->leave_approv_person_2)) {
            $form_data['status'] = $status;
            $form_data['comment'] = $request->comment;
            $form_data['approve_02'] = 1;
            $form_data['approve_02_time'] = $current_date_time;
            $form_data['approve_02_by'] = Auth::id();
            $isFinal = true;
        }


        DB::transaction(function () use ($request, $form_data, $status, $leave) {
            Leave::whereId($request->id)->update($form_data);

            if ($status == 'Rejected') {
                DB::table('leave_details')
                    ->where('emp_id', $leave->emp_id)
                    ->where('leave_type', $leave->leave_type)
                    ->increment('total_leave', $leave->no_of_days);
            }
        });
        

        $response = ['success' => $status == 'Rejected' ? 'Leave Rejected' : 'Leave Approved'];

        // sms function for opma hrm
        if (config('app.name') == 'OpmaHRM' && $applevel != 1) {
            $smsResult = $this->sendLeaveStatusSms($leave->fresh(), $status == 'Rejected' ? 'Rejected' : 'Approved');
            if (is_array($smsResult) && empty($smsResult['success'])) {
                $response['sms_warning'] = 'SMS not sent: ' . (isset($smsResult['message']) ? $smsResult['message'] : '');
            }
        }

        if ($isFinal) {
            $response['mail'] = $this->buildLeaveMailData(
                $leave->fresh(),
                $status == 'Rejected' ? 'Rejected' : 'Approved',
                $request->comment
            );
        }
        return response()->json($response);
    }


     private function approveBySequence(Request $request, $leave)
    {
        $user    = Auth::user();
        $empId   = $user->emp_id;
        $isAdmin = $user->hasRole('Admin');

        $rules = array(
            'status' => 'required',
            'emp_id' => 'required'
        );

        $error = Validator::make($request->all(), $rules);
        if ($error->fails()) {
            return response()->json(['errors' => $error->errors()->all()]);
        }

        $status = $request->status;
        $total  = (int) $leave->approve_total;
        $step   = (int) $leave->approve_level;

        if ($leave->status == 'Rejected') {
            return response()->json(['errors' => 'Leave is already rejected']);
        }

        // Dan inna step eke approvers
        $stepRows = DB::table('leave_approval_sequence')
            ->where('leave_id', $leave->id)
            ->where('approval_level', $step)
            ->get();

        $myRow = null;
        foreach ($stepRows as $r) {
            if ((string) $r->approver_emp_id === (string) $empId) {
                $myRow = $r;
                break;
            }
        }

        // Dan inna step eke approver kenek, nathnam Admin kenek withrai
        if (!$myRow && !$isAdmin) {
            return response()->json(['errors' => 'UnAuthorized. Only the approver of the current level or admin can approve this leave.'], 401);
        }

        $now     = Carbon::now()->toDateTimeString();
        $isFinal = ($status == 'Approved' && $step >= $total);

        // leaves table eke update wena data
        $form_data = array();

        if ($status == 'Rejected') {
            $form_data['status']  = 'Rejected';
            $form_data['comment'] = $request->comment;
            $form_data['approve_level'] = $step;
        } else {
            $form_data['approve_level'] = $step + 1;

            if ($step == 1) {
                $form_data['approve_01']      = 1;
                $form_data['approve_01_time'] = $now;
                $form_data['approve_01_by']   = Auth::id();
            }
            if ($step == 2) {
                $form_data['approve_02']      = 1;
                $form_data['approve_02_time'] = $now;
                $form_data['approve_02_by']   = Auth::id();
            }

            if ($isFinal) {
                $form_data['status']          = 'Approved';
                $form_data['comment']         = $request->comment;
            }
        }

        DB::transaction(function () use ($leave, $form_data, $status, $step, $myRow, $now) {
            DB::table('leaves')->whereId($leave->id)->update($form_data);

            // Sequence eke e step eke row eka update karanawa
            $seqQuery = DB::table('leave_approval_sequence')
                ->where('leave_id', $leave->id)
                ->where('approval_level', $step);

            // Approver kenek nam eyage row eka withrai, Admin (sequence eke naththa kenek) nam e step eke okkoma rows
            if ($myRow) {
                $seqQuery->where('id', $myRow->id);
            }

            $seqQuery->update(array(
                'approval_status' => $status,
                'user_id'     => Auth::id(),
                'updated_at'      => $now,
            ));

            if ($status == 'Rejected') {
                DB::table('leave_details')
                    ->where('emp_id', $leave->emp_id)
                    ->where('leave_type', $leave->leave_type)
                    ->increment('total_leave', $leave->no_of_days);
            }
        });

        if ($status == 'Rejected') {
            $response = array('success' => 'Leave Rejected');
        } elseif ($isFinal) {
            $response = array('success' => 'Leave Approved');
        } else {
            $response = array('success' => 'Level ' . $step . ' of ' . $total . ' Approved');
        }

        // Final approve ekedi hari, reject ekedi hari withrai employee ta SMS / mail
        if ($status == 'Rejected' || $isFinal) {
            $finalStatus = ($status == 'Rejected') ? 'Rejected' : 'Approved';

            $smsResult = $this->sendLeaveStatusSms($leave->fresh(), $finalStatus);
            if (is_array($smsResult) && empty($smsResult['success'])) {
                $response['sms_warning'] = 'SMS not sent: ' . (isset($smsResult['message']) ? $smsResult['message'] : '');
            }

            $response['mail'] = $this->buildLeaveMailData(
                $leave->fresh(),
                $finalStatus,
                $request->comment
            );
        }

        return response()->json($response);
    }


    /**
     * Remove the specified resource from storage.
     *
     * @param \App\Leave $leave
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $permission = Auth::user()->can('leave-delete');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }
        $data = Leave::findOrFail($id);
        $data->delete();
    }

    public function leave_approve_batch(Request $request){

        $permission = Auth::user()->can('leave-approve-batch');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }

        $dataarry = $request->input('dataarry');
        $comment = $request->input('comment');
        $status = $request->input('status');
        $current_date_time = Carbon::now()->toDateTimeString();

          $mails = [];

        if (config('app.name') == 'OpmaHRM') {
                $successCount = 0;
                $skipped = [];
                $smsWarnings = [];

                // eka leave ekak depara awoth level 2k approve wenna puluwan nisa unique karanawa
                foreach (collect($dataarry)->unique('laeaveid') as $row) {
                    $leave = Leave::find($row['laeaveid']);

                    if (!$leave) {
                        $skipped[] = $row['emp_name'] . ': Leave record not found';
                        continue;
                    }

                    if ($leave->status == 'Approved') {
                        $skipped[] = $row['emp_name'] . ': Leave is already approved';
                        continue;
                    }

                    $singleRequest = new Request([
                        'id'      => $leave->id,
                        'emp_id'  => $row['empid'],
                        'status'  => $status,
                        'comment' => $comment,
                    ]);

                    try {
                        // level, approver check, leave balance, SMS okkoma methana wenawa
                        $result = $this->approveBySequence($singleRequest, $leave)->getData(true);
                    } catch (\Exception $e) {
                        \Log::error('Batch leave approve failed', ['leave_id' => $leave->id, 'message' => $e->getMessage()]);
                        $skipped[] = $row['emp_name'] . ': Something went wrong';
                        continue;
                    }

                    if (empty($result['success'])) {
                        $error = isset($result['errors']) ? implode(', ', (array) $result['errors']) : 'Not updated';
                        $skipped[] = $row['emp_name'] . ': ' . $error;
                        continue;
                    }

                    $successCount++;

                    // final approve / reject unu ewata witharai mail eka enne
                    if (!empty($result['mail'])) {
                        $mails[] = $result['mail'];
                    }
                    if (!empty($result['sms_warning'])) {
                        $smsWarnings[] = $row['emp_name'] . ': ' . $result['sms_warning'];
                    }
                }

                if ($successCount == 0) {
                    return response()->json(['errors' => $skipped]);
                }

                return response()->json([
                    'success'      => $successCount . ' Leave(s) ' . ($status == 'Rejected' ? 'Rejected' : 'Approved'),
                    'mails'        => $mails,
                    'skipped'      => $skipped,
                    'sms_warnings' => $smsWarnings,
                ]);
        }

        foreach ($dataarry as $row) {
         
            $empid = $row['empid'];
            $emp_name = $row['emp_name'];
            $laeaveid = $row['laeaveid'];
            $app_level = $row['app_level'];

            if($app_level == 1){
                $form_data = array(
                'approve_01' => 1 ,
                'approve_01_time' => $current_date_time,
                'approve_01_by' =>  Auth::id(),
                );

            }else if($app_level == 2){

                $form_data = array(
                    'approve_02' => 1 ,
                    'approve_02_time' => $current_date_time,
                    'approve_02_by' =>  Auth::id(),
                    'status' => $status,
                    'comment' => $request->comment
                );

            }else{
                $form_data = array(
                    'status' => $status,
                    'comment' => $request->comment
                );
            }
    
            Leave::whereId($laeaveid)->update($form_data);

            if ( $status == 'Rejected') {

                $leaves = DB::table('leaves')
                    ->where('id', $laeaveid)
                    ->get();
    
                $to = \Carbon\Carbon::createFromFormat('Y-m-d', $leaves[0]->leave_from);
                $from = \Carbon\Carbon::createFromFormat('Y-m-d', $leaves[0]->leave_to);
                $diff_days = $to->diffInDays($from);
    
                DB::table('leave_details')
                    ->where('emp_id', $empid)
                    ->where('leave_type', $leaves[0]->leave_type)
                    ->increment('total_leave', $diff_days);
    
                      $smsResult = null;

                if (config('app.name') == 'OpmaHRM' && $app_level != 1) {
                      if ($app_level != 1) {
                            $this->sendLeaveStatusSms($leaves[0], 'Rejected');
                        }
                }
                
            }else{
                  $smsResult = null;
                  // Only send "Approved" SMS on final approval level
                    if (config('app.name') == 'OpmaHRM' && $app_level != 1) {
                         if ($app_level != 1) {
                            $this->sendLeaveStatusSms($leaves[0], 'Approved');
                        }
                    }
            }


        }
      

        $freshLeave = Leave::find($laeaveid);
        if ($app_level != 1 && $freshLeave) {
            $mails[] = $this->buildLeaveMailData(
                $freshLeave,
                $status == 'Rejected' ? 'Rejected' : 'Approved',
                $comment
            );
        }



       return response()->json([
            'success' => $status == 'Rejected' ? 'Leave Rejected' : 'Leave Approved',
            'mails'   => $mails
        ]);
    }

    public function calculateWorkingDays(Request $request)
    {
        $fromDate = Carbon::parse($request->input('from_date'));
        $toDate = Carbon::parse($request->input('to_date'));
        $halfShort = (float)$request->input('half_short', 0);
        $empid = $request->input('empid');

        $employee = DB::table('employees')
        ->join('job_categories', 'employees.job_category_id', '=', 'job_categories.id')
        ->where('employees.emp_id', $empid)
        ->select(
            'job_categories.is_sat_ot_type_as_act',
            'job_categories.is_sun_ot_type_as_act'
        )
        ->first();
        $saturdaytype =$employee->is_sat_ot_type_as_act;
        $sundaytype =$employee->is_sun_ot_type_as_act;

        $dateDiff = $fromDate->diffInDays($toDate);
        $workingDays = 0;
        // If date difference is 1 day or less (same day or consecutive days)
        if ($dateDiff == 0 && $halfShort>0) {
            $workingDays = $halfShort;
        }else{
            $holidays = Holiday::whereBetween('date', [$fromDate->format('Y-m-d'), $toDate->format('Y-m-d')])->pluck('date')->toArray();
            $currentDate = $fromDate->copy();
            while ($currentDate <= $toDate) {                
                $dayOfWeek = $currentDate->dayOfWeek;
                $dateStr = $currentDate->format('Y-m-d');

                // Check for holidays first
                if (in_array($dateStr, $holidays)) {
                    $currentDate->addDay();
                    continue;
                }

                    // Handle Saturdays
                if ($dayOfWeek === Carbon::SATURDAY) {
                    // 1 = half day, 2 = full day, other = skip
                    if ($saturdaytype == 1) {
                        $workingDays += 0.5;
                    } elseif ($saturdaytype == 2) {
                        $workingDays += 1;
                    }
                    $currentDate->addDay();
                    continue;
                }
                if ($dayOfWeek === Carbon::SUNDAY) {
                    // 1 = skip (holiday), 2 = full day, other = skip
                    if ($sundaytype == 2) {
                        $workingDays += 1;
                    }
                    $currentDate->addDay();
                    continue;
                }

                // Normal working day
                $workingDays += 1;
                $currentDate->addDay();      
            }
        }
        return response()->json([
            'working_days' => number_format($workingDays, 2),
        ]);
    }

    /**
     * Send leave status SMS to the employee
    */
    private function getEmployeeJobTitle($emp_id)
    {
        try {
            $title = DB::table('employees')
                ->leftJoin('job_titles', 'job_titles.id', '=', 'employees.emp_job_code')
                ->where('employees.emp_id', $emp_id)
                ->value('job_titles.title');

            return !empty($title) ? $title : '';
        } catch (\Exception $e) {
            \Log::warning('Job title lookup failed', array(
                'emp_id' => $emp_id,
                'error'  => $e->getMessage(),
            ));
            return '';
        }
    }


    private function sendLeaveStatusSms($leave, $status)
    {
      
        $employee = DB::table('employees')
            ->where('emp_id', $leave->emp_id)
            ->first();

        if (!$employee) {
            \Log::warning('SMS not sent: employee not found', ['emp_id' => $leave->emp_id]);
            return;
        }

        $mobile = $employee->emp_mobile;

        if (!$mobile) {
            \Log::warning('SMS not sent: no mobile number', ['emp_id' => $leave->emp_id]);
            return;
        }

        $mobile = preg_replace('/[^0-9]/', '', $mobile);
        if (strlen($mobile) == 10 && $mobile[0] == '0') {
            $mobile = substr($mobile, 1);
        } elseif (strlen($mobile) == 11 && substr($mobile, 0, 2) == '94') {
            $mobile = substr($mobile, 2);
        }
        $jobTitle = $this->getEmployeeJobTitle($leave->emp_id);
        $employeeLabel = $employee->calling_name . ($jobTitle !== '' ? ' (' . $jobTitle . ')' : '');


        $message = "Dear " . $employeeLabel . ", your leave request ("
            . $leave->leave_from . " to " . $leave->leave_to . ") has been " . $status . ".";

        $smsService = new \App\Services\Opma_Sms_policyService();
        $result = $smsService->sendSms($mobile, $message);
        \Log::info('eSMS send result', [
            'emp_id'  => $leave->emp_id,
            'mobile'  => $mobile,
            'result'  => $result,
        ]);
        return $result;
    }


    private function sendAdminlevel_sms($emp_id, $dates, $noOfDays = null)
    {
        // Normalize to array — accepts either a single date string or an array of dates
        $dates = is_array($dates) ? $dates : [$dates];

        $employee = DB::table('employees')
            ->select('emp_id', 'emp_name_with_initial', 'emp_department')
            ->where('emp_id', $emp_id)
            ->first();

        if (!$employee) {
            \Log::warning('Attendance edit SMS not sent: employee not found', ['emp_id' => $emp_id]);
            return ['success' => false, 'message' => 'Employee not found'];
        }

        $mobile = '777474169';

        $mobile = preg_replace('/[^0-9]/', '', $mobile);
        if (strlen($mobile) == 10 && $mobile[0] == '0') {
            $mobile = substr($mobile, 1);
        } elseif (strlen($mobile) == 11 && substr($mobile, 0, 2) == '94') {
            $mobile = substr($mobile, 2);
        }

        $jobTitle = $this->getEmployeeJobTitle($emp_id);
        $employeeLabel = $employee->emp_name_with_initial . ($jobTitle !== '' ? ' (' . $jobTitle . ')' : '');

        $dateList = implode(', ', $dates);

        $dateWord = count($dates) > 1 ? 'on: ' : 'on ';

        $days = (float) $noOfDays;
        $dayText = ($days == floor($days) ? sprintf('%02d', $days) : $days) . ($days > 1 ? ' Days' : ' Day');

        $message = "Leave Request for " . $employeeLabel
          . " " . $dateWord . $dateList . " / " . $dayText . " is waiting for approval.";

        $smsService = new Opma_Sms_policyService();
        $result = $smsService->sendSms($mobile, $message);

        \Log::info('eSMS leave apply result', [
            'emp_id'     => $emp_id,
            'mobile'     => $mobile,
            'dates'      => $dates,
            'result'     => $result,
        ]);

        return $result;
    }

    private function sendApproverSms($approver_id, $emp_id, $dates, $noOfDays = null)
    {
        $dates = is_array($dates) ? $dates : array($dates);

        if (empty($approver_id)) {
            \Log::warning('Approver SMS not sent: no approve person selected', array('emp_id' => $emp_id));
            return array('success' => false, 'message' => 'No approve person selected');
        }

        $approver = DB::table('employees')
            ->select('emp_id', 'calling_name', 'emp_mobile')
            ->where('emp_id', $approver_id)
            ->first();

        if (!$approver || empty($approver->emp_mobile)) {
            \Log::warning('Approver SMS not sent: approver or mobile not found', array('approver_id' => $approver_id));
            return array('success' => false, 'message' => 'Approver mobile not found');
        }

        $employeeName = DB::table('employees')
            ->where('emp_id', $emp_id)
            ->value('emp_name_with_initial');

         $jobTitle = $this->getEmployeeJobTitle($emp_id);
         $employeeLabel = $employeeName . ($jobTitle !== '' ? ' (' . $jobTitle . ')' : '');
 

        $mobile = preg_replace('/[^0-9]/', '', $approver->emp_mobile);
        if (strlen($mobile) == 10 && $mobile[0] == '0') {
            $mobile = substr($mobile, 1);
        } elseif (strlen($mobile) == 11 && substr($mobile, 0, 2) == '94') {
            $mobile = substr($mobile, 2);
        }

        $dateText = count($dates) > 1 ? 'from ' . $dates[0] . ' to ' . $dates[1] : 'on ' . $dates[0];

        $days = (float) $noOfDays;
        $dayText = ($days == floor($days) ? sprintf('%02d', $days) : $days) . ($days > 1 ? ' Days' : ' Day');

        $message = "Dear " . $approver->calling_name . ", a leave request for "
           . $employeeLabel . " " . $dateText . " / " . $dayText . " is waiting for approval.";

        $smsService = new Opma_Sms_policyService();
        $result = $smsService->sendSms($mobile, $message);

        \Log::info('eSMS approver leave apply result', array(
            'emp_id'      => $emp_id,
            'approver_id' => $approver_id,
            'mobile'      => $mobile,
            'result'      => $result,
        ));

        return $result;
    }

    private function getCategoryResult($empId)
    {
        if (empty($empId)) {
            return null;
        }

        $res  = $this->getEmployeeCategory(new Request(array('emp_id' => $empId)));
        $data = method_exists($res, 'getData') ? $res->getData() : null;

        return ($data && isset($data->result)) ? $data->result : null;
    }

    private function buildLeaveMailData($leave, $status, $comment)
    {
        $leaveTypeName = DB::table('leave_types')->where('id', $leave->leave_type)->value('leave_type');

        $empName = function ($empId) {
            if (empty($empId)) {
                return '';
            }
            return (string) DB::table('employees')->where('emp_id', $empId)->value('emp_name_with_initial');
        };

        $emp = $this->getCategoryResult($leave->emp_id);
        $cov = $this->getCategoryResult($leave->emp_covering);
        $app = $this->getCategoryResult($leave->leave_approv_person);

        $emails = array(
            $emp ? $emp->employee_email : null,          // employee
            $emp ? $emp->company_email : null,           // company
            $cov ? $cov->employee_email : null,          // covering person
            $app ? $app->employee_email : null,          // approve person
            $emp ? $emp->department_head_email : null    // department head
        );
        $emails = array_values(array_unique(array_filter($emails)));

        $companyName = $emp ? $emp->company_name : '';

        return array(
            'employee'     => $empName($leave->emp_id),
            'employee_id'  => $leave->emp_id,
            'leave_type'   => $leaveTypeName,
            'half_short'   => $leave->half_short,
            'from_date'    => $leave->leave_from,
            'to_date'      => $leave->leave_to,
            'no_of_days'   => $leave->no_of_days,
            'reason'       => $leave->reson,
            'covering'     => $empName($leave->emp_covering),
            'approver'     => $empName($leave->leave_approv_person),
            'status'       => $status,
            'comment'      => $comment,
            'company_name' => $companyName,
            'emails'       => $emails,
        );
    }

   public function getLastLeaveApprovers(Request $request)
    {
        $empId = $request->input('emp_id');

        if (empty($empId)) {
            return response()->json(['found' => false]);
        }

        $appName = config('app.name');

        if ($appName != 'OpmaHRM') {
             $data = $this->getFallbackLeaveApprovers($empId)->getData(true);

                foreach (['leave_approv_person', 'leave_approv_person_2'] as $key) {
                    $data[$key.'_name'] = empty($data[$key]) ? null : DB::table('employees')
                        ->where('emp_id', $data[$key])
                        ->value('emp_name_with_initial');
                }

                return response()->json($data);
        }


        // Step 1: employee ge basic values
        $employee = DB::table('employees')
            ->select('id', 'emp_id', 'emp_department', 'emp_job_code')
            ->where('emp_id', $empId)
            ->first();

        if (!$employee) {
            return response()->json(['found' => false]);
        }

        // Step 2a: employee ge approval level eka (department + title match)
        $myLevelRow = DB::table('leave_approval_hierarchy')
            ->select('approval_level')
            ->where('department_id', $employee->emp_department)
            ->where('title_id', $employee->emp_job_code)
            ->first();

        // Employee hierarchy eke naha nam $myLevel = null (department eke okkoma levels ganna)
        $myLevel = $myLevelRow ? (int) $myLevelRow->approval_level : null;

        // Step 2b: title ids (ascending level order)
        $approverQuery = DB::table('leave_approval_hierarchy')
            ->select('title_id', 'approval_level')
            ->where('department_id', $employee->emp_department);

        // Employee hierarchy eke inna nam withrai wadi levels walata filter karanne
        if ($myLevel !== null) {
            $approverQuery->where('approval_level', '>', $myLevel);
        }

        $approverRows = $approverQuery
            ->orderBy('approval_level', 'asc')
            ->get();
        

        $levelByTitle = array();
        $titleIds = array();
        foreach ($approverRows as $row) {
            $levelByTitle[$row->title_id] = (int) $row->approval_level;
            $titleIds[] = $row->title_id;
        }

        $titleIdStrings = array_map('strval', $titleIds);

        // Step 3: eka department eke, ekata adala title thiyena employees
        $candidates = DB::table('employees')
            ->select(
                'id',
                'emp_id',
                'emp_name_with_initial',
                'calling_name',
                'emp_mobile',
                'emp_department',
                'emp_job_code'
            )
            ->where('emp_id', '!=', $employee->emp_id)
            //->where('emp_department', '=', $employee->emp_department)
            ->whereIn('emp_job_code', $titleIdStrings)
            ->groupBy('emp_job_code')
            ->get();

        $byTitle = array();
            foreach ($candidates as $c) {
                $byTitle[$c->emp_job_code][] = $c;
            }

            $approverEmployees = array();
            foreach ($byTitle as $titleKey => $list) {
                $sameDept = array();
                foreach ($list as $c) {
                    if ((string) $c->emp_department === (string) $employee->emp_department) {
                        $sameDept[] = $c;
                    }
                }
                $chosen = !empty($sameDept) ? $sameDept : $list;
                foreach ($chosen as $c) {
                    $approverEmployees[] = $c;
                }
            }

        // Approval level eka ekathu karala sort karanawa
        $approvers = array();
        foreach ($approverEmployees as $emp) {
            $emp->approval_level = isset($levelByTitle[$emp->emp_job_code])
                ? $levelByTitle[$emp->emp_job_code]
                : null;
            $approvers[] = $emp;
        }


        usort($approvers, function ($a, $b) {
            if ($a->approval_level == $b->approval_level) {
                return $a->id - $b->id;
            }
            return $a->approval_level - $b->approval_level;
        });

        $approver1 = isset($approvers[0]) ? $approvers[0]->emp_id : '';
        $approver2 = isset($approvers[1]) ? $approvers[1]->emp_id : '';
        $approver3 = isset($approvers[2]) ? $approvers[2]->emp_id : '';
        $approver4 = isset($approvers[3]) ? $approvers[3]->emp_id : '';

        return response()->json([
            'found'                 => true,
            'leave_approv_person'   => $approver1,
            'leave_approv_person_2' => $approver2,
            'leave_approv_person_3' => $approver3,
            'leave_approv_person_4' => $approver4,
            'my_level'              => $myLevel,
            'approvers'             => $approvers,
        ]);
    }

    /**
     * Kalin hadapu widiyata approvers hoyana logic eka:
     * 1) employee ge last leave eke approvers
     * 2) leave nathnam report persons
     */
    private function getFallbackLeaveApprovers($empId)
    {
        $leave = DB::table('leaves')
            ->select('leave_approv_person', 'leave_approv_person_2')
            ->whereIN('leave_type',[1,2])
            ->where('emp_id', $empId)
            ->where(function ($q) {
             $q->where('reson', '!=', 'Leave balance import')
                    ->orWhereNull('reson');
            })
            ->orderBy('id', 'desc')
            ->first();

        if (!$leave) {
            $data = $this->getReportPersonApprovers($empId);

            if ($data['leave_approv_person'] === '' && $data['leave_approv_person_2'] === '') {
                return response()->json(['found' => false]);
            }

            return response()->json([
                'found'                 => true,
                'leave_approv_person'   => $data['leave_approv_person'],
                'leave_approv_person_2' => $data['leave_approv_person_2'],
            ]);
        }

        return response()->json([
            'found'                 => true,
            'leave_approv_person'   => $leave->leave_approv_person,
            'leave_approv_person_2' => $leave->leave_approv_person_2,
        ]);
    }

    public function getReportPersonApprovers($empId)
    {
        $approver1 = '';
        $approver2 = '';

        $first = DB::table('employees')
            ->where('emp_id', $empId)
            ->value('report_person_id');

        if (!empty($first)) {
            $approver1 = (string) $first;

            $second = DB::table('employees')
                ->where('emp_id', $approver1)
                ->value('report_person_id');

            if (!empty($second)) {
                $approver2 = (string) $second;
            }
        }

        // Loop wenna epa
        if ($approver2 === (string) $empId || $approver2 === $approver1) {
            $approver2 = '';
        }

        return array(
            'leave_approv_person'   => $approver1,
            'leave_approv_person_2' => $approver2,
        );
    }
}
