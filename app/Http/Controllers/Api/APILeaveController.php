<?php

namespace App\Http\Controllers\Api;

use App\Employee;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use App\Services\LeavepolicyService;
use App\LeaveRequest;

class APILeaveController extends Controller
{
    protected $leavePolicyService;

     public function __construct(LeavepolicyService $leavePolicyService)
    {

         $this->leavePolicyService = $leavePolicyService;

        if (isset($_SERVER['HTTP_ORIGIN'])) {
            header("Access-Control-Allow-Origin: {$_SERVER['HTTP_ORIGIN']}");
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept, X-Auth-Token');
            header('Access-Control-Max-Age: 86400');    // cache for 1 day   // cache for 1 day
            header('content-type: application/json; charset=utf-8');
        }

        if (isset($_SERVER["CONTENT_TYPE"]) && strpos($_SERVER["CONTENT_TYPE"], "application/json") !== false) {
            $_POST = array_merge($_POST, (array) json_decode(trim(file_get_contents('php://input')), true));
        }



        // Access-Control headers are received during OPTIONS requests
        if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS'){
            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD']))
                header("Access-Control-Allow-Methods: GET, POST, OPTIONS");

            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']))
                header("Access-Control-Allow-Headers:        
               {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");

            exit(0);
        }
    }

       public function GetLeaveTypes(Request $request)
    {
        $q = "
            SELECT * 
            FROM  leave_types 
        ";

        $data = DB::select($q);

        $data = array(
            'leave_types' => $data
        );

        return (new BaseController)->sendResponse($data, 'leave_types');
    }

     public function GetLeaveBalance(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'employee_id' => 'required',
        ]);

        if($validator->fails()){
            return (new BaseController())->sendError('Validation Error.', $validator->errors(), '400');
        }

        $employee = Employee::where('emp_id', $request->employee_id)->first();
        if($employee == NULL){
            return (new BaseController)->sendError('No Records Found', ['error' => 'Invalid Record ID']);
        }

        $emp_join_date = isset($employee->emp_join_date) ? $employee->emp_join_date : false;
        $join_year = Carbon::parse($emp_join_date)->year;
        $join_month = Carbon::parse($emp_join_date)->month;
        $join_date = Carbon::parse($emp_join_date)->day;
        $full_date = '2022-'.$join_month.'-'.$join_date;
        $empid = $employee->emp_id;
        $job_categoryid = $employee->job_category_id;

        $fromdate = Carbon::now();

        $formated_from_date = date('Y').'-01-01';
        $formated_fromto_date = date('Y').'-12-31';

        $current_year_taken_a_l = (new \App\Leave)->taken_annual_leaves($empid, $formated_from_date, $formated_fromto_date);

        $current_year_taken_c_l = (new \App\Leave)->taken_casual_leaves($empid, $formated_from_date, $formated_fromto_date);

        $current_year_taken_med = (new \App\Leave)->taken_medical_leaves($empid, $formated_from_date, $formated_fromto_date);

         $leave_msg = '';

        $annualData = $this->leavePolicyService->calculateAnnualLeaves($employee->emp_join_date, $employee->emp_id, $job_categoryid, $fromdate);
        $annual_leaves = $annualData['annual_leaves'];
        $leave_msg = $annualData['leave_msg'];

        $casual_leaves = $this->leavePolicyService->calculateCasualLeaves($employee->emp_join_date, $job_categoryid, $fromdate);

         // medical leave calculation
        $medical_leaves = $this->leavePolicyService->getMedicalLeaves($employee->job_category_id);


        $total_no_of_annual_leaves = $annual_leaves;
        $total_no_of_casual_leaves = $casual_leaves;
        $total_no_of_med_leaves = $medical_leaves;

        $available_no_of_annual_leaves = $total_no_of_annual_leaves - $current_year_taken_a_l;
        $available_no_of_casual_leaves = $total_no_of_casual_leaves - $current_year_taken_c_l;
        $available_no_of_med_leaves = $total_no_of_med_leaves - $current_year_taken_med;

        $casual_arr = array(
            'leave_type_id' => 1,
            'leave_type_name' => 'Casual',
            'total' => $total_no_of_casual_leaves,
            'taken' => $current_year_taken_c_l,
            'available' => $available_no_of_casual_leaves
        );

        $annual_arr = array(
            'leave_type_id' => 2,
            'leave_type_name' => 'Annual',
            'total' => $total_no_of_annual_leaves,
            'taken' => $current_year_taken_a_l,
            'available' => $available_no_of_annual_leaves
        );

        $medical_arr = array(
            'leave_type_id' => 3,
            'leave_type_name' => 'Medical',
            'total' => $total_no_of_med_leaves,
            'taken' => $current_year_taken_med,
            'available' => $available_no_of_med_leaves
        );


        $main_arr = array();
        array_push($main_arr, $casual_arr);
        array_push($main_arr, $annual_arr);
        array_push($main_arr, $medical_arr);

        return (new BaseController)->sendResponse($main_arr, 'Leave Details');
    }

    public function leaverequestinsert(Request $request)
    {
        try {
            $employee = $request->input('employee');
            $fromdate = $request->input('fromdate');
            $todate = $request->input('todate');
            $half_short = $request->input('half_short');
            $reason = $request->input('reason');
            $leavetype = $request->input('leavetype');
            $from_time = $request->input('from_time');
            $to_time = $request->input('to_time');
            $coveringemployee   = $request->input('coveringemployee');

           

            // Check if a leave request with status 1 already exists for this employee on overlapping dates
            $existingLeave = DB::table('leave_request')
                ->where('emp_id', $employee)
                ->where('status', '1')
                ->where('from_date', '<=', $todate)
                ->where('to_date', '>=', $fromdate)
                ->where(function ($q) {
                        $q->whereNull('approve_status')->orWhere('approve_status', '!=', 2);
                    })
                ->first();
  
            if ($existingLeave) {
                return (new BaseController)->sendResponse(['status' => 'error'], 'A Leave Request Already Exists For This Date');
            }

            $settings = DB::table('hrm_general_settings as settings')
            ->join('hrm_general_settings_key_list as key_list', 'settings.key_id', '=', 'key_list.id')
            ->where('key_list.config_key', 'OPMA_LEAVE')
            ->where('settings.status', 1)
            ->select('settings.config_value')
            ->first();

            if ($settings && $settings->config_value == 1) {

                // 2. Leave type
                if (!$leavetype || !DB::table('leave_types')->where('id', $leavetype)->exists()) {
                    return (new BaseController)->sendResponse(['status' => 'error'], 'Please select a valid leave type.');
                }

                if (!$employee || !$fromdate || !$todate || $todate < $fromdate) {
                    return (new BaseController)->sendResponse(['status' => 'error'], 'Please select the employee and a valid date range.');
                }

                // 5. Leave duration
                if (!in_array((float) $half_short, [0.25, 0.5, 1.0], true)) {
                    return (new BaseController)->sendResponse(['status' => 'error'], 'Please select the leave duration (Short / Half / Full Day).');
                }
                if ((float) $half_short < 1 && $fromdate != $todate) {
                    return (new BaseController)->sendResponse(['status' => 'error'], 'Half day and short leave must be for a single date.');
                }
                if ((float) $half_short == 0.25 && (!$from_time || !$to_time)) {
                    return (new BaseController)->sendResponse(['status' => 'error'], 'Please enter From Time and To Time for short leave.');
                }

                // 4. Covering employee
                if (!$coveringemployee) {
                    return (new BaseController)->sendResponse(['status' => 'error'], 'Please select a covering employee.');
                }
                if ($coveringemployee == $employee) {
                    return (new BaseController)->sendResponse(['status' => 'error'], 'Covering employee cannot be the same employee.');
                }

                // pending + approved requests in this date range
                $requests = DB::table('leave_request')
                    ->where('from_date', '<=', $todate)
                    ->where('to_date', '>=', $fromdate)
                    ->where('status', '!=', 3)
                    ->where(function ($q) {
                        $q->whereNull('approve_status')->orWhere('approve_status', '!=', 2);
                    });

                // approved leaves in this date range
                $leaves = DB::table('leaves')
                    ->whereDate('leave_from', '<=', $todate)
                    ->whereDate('leave_to', '>=', $fromdate)
                    ->where('status', 'Approved');

                // covering employee must not be on leave
                if ((clone $requests)->where('emp_id', $coveringemployee)->exists()
                    || (clone $leaves)->where('emp_id', $coveringemployee)->exists()) {
                    return (new BaseController)->sendResponse(['status' => 'error'], 'The covering employee has leave on this date.');
                }


                // 2. Department conflict - another emp in same department already on leave same range
                $dept = DB::table('employees')->where('emp_id', $employee)->value('emp_department');

                if ($dept) {
                    $deptEmpIds = DB::table('employees')
                        ->where('emp_department', $dept)
                        ->where('emp_id', '!=', $employee)
                        ->pluck('emp_id');

                    if ((clone $requests)->whereIn('emp_id', $deptEmpIds)->where('leave_category', '>=', 1)->exists()
                        || (clone $leaves)->whereIn('emp_id', $deptEmpIds)->where('no_of_days', '>=', 1)->exists()) {
                        return (new BaseController)->sendResponse(['status' => 'error'], 'Another employee in the same department has a full day leave on this date.');
                    }
                }

                // 3. Covering employee conflict - emp is set as covering on an overlapping leave
                if ((clone $requests)->where('covering_emp', $employee)->exists()
                    || (clone $leaves)->where('emp_covering', $employee)->exists()) {
                    if ((float) $half_short != 0.5 || !$from_time ) {
                        return (new BaseController)->sendResponse(['status' => 'error'], 'You are a covering employee on this date. Only a half day is allowed.');
                    }
                    if (!trim((string) $reason)) {
                        return (new BaseController)->sendResponse(['status' => 'error'], 'Please enter the reason for this urgent half day.');
                    }
                }

                // 1. Machine conflict - any other emp on same machine already on leave same range
                $empautoid = DB::table('employees')->where('emp_id', $employee)->value('id');

                $machines = DB::table('employee_assigned_devices')
                    ->where('emp_id', $empautoid)
                    ->where('status', 1)
                     ->get(['device_type']);

                foreach ($machines as $m) {
                    $coEmpIds = DB::table('employee_assigned_devices')
                        ->where('device_type', $m->device_type)
                        ->where('emp_id', '!=', $empautoid)
                        ->where('status', 1)
                        ->pluck('emp_id');
                        
                    if ($coEmpIds->isNotEmpty()) {
                       $conflict = DB::table('leave_request as lr')
                                    ->leftjoin('employees as e', 'e.emp_id', '=', 'lr.emp_id')
                                    ->whereIn('e.id', $coEmpIds)
                                    ->where('lr.from_date', '<=', $todate)
                                    ->where('lr.to_date', '>=', $fromdate)
                                    ->where('lr.approve_status', '=', 1)
                                    ->where('lr.status', '!=', 3)
                                    ->exists();

                        if ($conflict) {
                            return (new BaseController)->sendResponse(['status' => 'error'], 'Another employee assigned to the same machine has already taken leave on this date.');
                        }
                    }
                }


                    $leaveRequest = new LeaveRequest();
                    $leaveRequest->emp_id = $employee;
                    $leaveRequest->from_date = $fromdate;
                    $leaveRequest->to_date = $todate;
                    $leaveRequest->leave_category = $half_short;
                    $leaveRequest->reason = $reason;
                    $leaveRequest->leave_type = $leavetype;
                    $leaveRequest->from_time = $from_time;
                    $leaveRequest->to_time = $to_time;
                    $leaveRequest->status = '1';
                    $leaveRequest->created_by = $employee;
                    $leaveRequest->updated_by = '0';
                    $leaveRequest->approve_status = '0';
                    $leaveRequest->request_approve_status = '0';
                    $leaveRequest->covering_emp = $coveringemployee;
                    $leaveRequest->save();

            }else{
                    $leaveRequest = new LeaveRequest();
                    $leaveRequest->emp_id = $employee;
                    $leaveRequest->from_date = $fromdate;
                    $leaveRequest->to_date = $todate;
                    $leaveRequest->leave_category = $half_short;
                    $leaveRequest->reason = $reason;
                    $leaveRequest->leave_type = $leavetype;
                    $leaveRequest->from_time = $from_time;
                    $leaveRequest->to_time = $to_time;
                    $leaveRequest->status = '1';
                    $leaveRequest->created_by = $employee;
                    $leaveRequest->updated_by = '0';
                    $leaveRequest->approve_status = '0';
                    $leaveRequest->request_approve_status = '0';
                    $leaveRequest->covering_emp = $coveringemployee;
                    $leaveRequest->save();
            }

            return (new BaseController)->sendResponse($leaveRequest, 'Leave Request Details Successfully Insert');

        } catch (\Exception $e) {
            \Log::error('leaverequestinsert error: ' . $e->getMessage());
            return (new BaseController)->sendResponse(['status' => 'error'], 'Something went wrong. Please try again.');
        }
    }

      public function getemployeeleaverequest(Request $request)
    {
         $requestid = $request->get('requestid');

        $leaveRequests = DB::table('leave_request')
            ->select('leave_request.*')
            ->where('leave_request.id', $requestid)
            ->where('leave_request.status', 1)
            ->where('leave_request.approve_status', 0)
            ->get()
            ->map(function ($row) {
                $leaveType = '';
                if ($row->leave_category == 0.25) {
                    $leaveType = 'Short Leave';
                } elseif ($row->leave_category == 0.5) {
                    $leaveType = 'Half Day';
                } elseif ($row->leave_category == 1.0) {
                    $leaveType = 'Full Day';
                }

                return [
                    'id' => $row->id,
                    'emp_id' => $row->emp_id,
                    'from_date' => $row->from_date,
                    'to_date' => $row->to_date,
                    'leave_category' => $row->leave_category,
                    'leave_type' => $leaveType,
                    'covering_emp' => $row->covering_emp,
                    'from_time' => $row->from_time,
                    'to_time' => $row->to_time,
                    'reason' => $row->reason
                ];
            });

        $data = [
            'leave_request' => $leaveRequests
        ];

        return (new BaseController)->sendResponse($data, 'Employee leave request retrieved successfully');
    }

     public function leaverequest_list(Request $request)
    {

        $employee = $request->get('employee');

        $query =  DB::table('leave_request')
        ->leftjoin('employees as emp', 'leave_request.emp_id', '=', 'emp.emp_id')
        ->leftjoin('departments', 'emp.emp_department', '=', 'departments.id')
        ->leftjoin('leaves', 'leave_request.id', '=', 'leaves.request_id')
        ->leftjoin('leave_types', 'leaves.leave_type', '=', 'leave_types.id')
        ->select(
            'leave_request.*', 
            'emp.emp_name_with_initial as emp_name', 
            'departments.name as dep_name', 
            'leaves.leave_type as leave_type_id', 
            'leave_types.leave_type as leave_type_name', 
             DB::raw('CASE WHEN leaves.status IS NULL THEN "Pending" ELSE leaves.status END as leave_status'),
            'leaves.half_short as half_short'
        )
        ->where('leave_request.status', 1)
        ->where('leave_request.emp_id', $employee)
        ->get();

        $data = array(
            'leaverequests' => $query,
        );

        return (new BaseController)->sendResponse($data, 'leaverequests');

    }

    public function leaverequestupdate(Request $request)
    {
        try {
            $id                = $request->input('request_id');
            $employee          = $request->input('employee');
            $fromdate          = $request->input('fromdate');
            $todate            = $request->input('todate');
            $half_short        = $request->input('half_short');
            $reason            = $request->input('reason');
            $leavetype         = $request->input('leavetype');
            $from_time         = $request->input('from_time');
            $to_time           = $request->input('to_time');
            $coveringemployee  = $request->input('coveringemployee');

            $leaveRequest = LeaveRequest::find($id);

            if (!$leaveRequest) {
                return (new BaseController)->sendResponse(['status' => 'error'], 'Leave Request Not Found');
            }

            $leaveRequest->from_date       = $fromdate;
            $leaveRequest->to_date         = $todate;
            $leaveRequest->leave_category  = $half_short;
            $leaveRequest->reason          = $reason;
            $leaveRequest->leave_type      = $leavetype;
            $leaveRequest->from_time       = $from_time;
            $leaveRequest->to_time         = $to_time;
            $leaveRequest->request_approve_status = '0';
            $leaveRequest->covering_emp    = $coveringemployee;
            $leaveRequest->updated_by      = $employee;
            $leaveRequest->save();

            return (new BaseController)->sendResponse($leaveRequest, 'Leave Request Details Successfully Updated');

        } catch (\Exception $e) {
            \Log::error('leaverequestupdate error: ' . $e->getMessage());
            return (new BaseController)->sendResponse(['status' => 'error'], 'Something went wrong. Please try again.');
        }
    }

    public function leaverequestdelete(Request $request)
    {

       $validator = \Validator::make($request->all(), [
            'id' => 'required'
        ]);

        if($validator->fails()){
            return (new BaseController())->sendError('Validation Error.', $validator->errors(), '400');
        }

        $id = $request->id;
        $emp_id = $request->emp_id;
        $form_data = array(
            'status' =>  '2',
            'request_approve_status' =>  '2',
            'updated_by' => $emp_id
        );
        LeaveRequest::where('id',$id)
        ->update($form_data);

        return (new BaseController)->sendResponse($request->id, 'Leave Request Rejected');
    }



}
