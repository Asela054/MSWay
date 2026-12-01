<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use App\Leave;
use Carbon\Carbon;

class APILeaveapproveController extends Controller
{
      public function __construct()
    {

        if (isset($_SERVER['HTTP_ORIGIN'])) {
            header("Access-Control-Allow-Origin: {$_SERVER['HTTP_ORIGIN']}");
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept, X-Auth-Token');
            header('Access-Control-Max-Age: 86400');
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

   public function GetApplyLeavelist(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'employee' => 'required'
        ]);

        if($validator->fails()){
            return (new BaseController())->sendError('Validation Error.', $validator->errors(), '400');
        }

        $appName = config('app.name');
        if($appName == 'pmmgroup'){
            $employee = $request->employee;

            $query = DB::table('leaves')
                ->leftjoin('leave_types', 'leaves.leave_type', '=', 'leave_types.id')
                ->leftjoin('employees as ec', 'leaves.emp_covering', '=', 'ec.emp_id')
                ->leftjoin('employees as e', 'leaves.emp_id', '=', 'e.emp_id')
                ->leftjoin('branches', 'e.emp_location', '=', 'branches.id')
                ->leftjoin('departments', 'e.emp_department', '=', 'departments.id')
                ->select('leaves.*', 'ec.emp_name_with_initial as covering_emp', 'leave_types.leave_type', 'e.emp_name_with_initial as emp_name', 'departments.name as dep_name')
                ->where(function ($q) use ($employee) {

                    // Approve Person 1: approve_01 not has approved
                    $q->where(function ($q1) use ($employee) {
                        $q1->where('leaves.leave_approv_person', $employee)
                        ->where(function ($q2) {
                            $q2->whereNull('leaves.approve_01')
                                ->orWhere('leaves.approve_01', '!=', 1);
                        });
                    });

                    // Approve Person 2: approve_01 has approved, approve_02 not has approved
                    $q->orWhere(function ($q1) use ($employee) {
                        $q1->where('leaves.leave_approv_person_2', $employee)
                        ->where('leaves.approve_01', 1)
                        ->where(function ($q2) {
                            $q2->whereNull('leaves.approve_02')
                                ->orWhere('leaves.approve_02', '!=', 1);
                        });
                    });
                })
                ->get()
                ->map(function ($row) {
                    if ($row->half_short == 0.25) {
                        $row->duration_type = 'Short Leave';
                    } elseif ($row->half_short == 0.5) {
                        $row->duration_type = 'Half Day';
                    } elseif ($row->half_short == 1) {
                        $row->duration_type = 'Full Day';
                    }
                    return $row;
                });

        }
        elseif($appName == 'OpmaHRM'){
              $employee = $request->employee;

            $query = DB::table('leaves')
                ->leftjoin('leave_approval_sequence as las', function ($join) use ($employee) {
                    $join->on('las.leave_id', '=', 'leaves.id')
                         ->where('las.approver_emp_id', '=', $employee);
                })

                ->leftjoin('leave_types', 'leaves.leave_type', '=', 'leave_types.id')
                ->leftjoin('employees as ec', 'leaves.emp_covering', '=', 'ec.emp_id')
                ->leftjoin('employees as e', 'leaves.emp_id', '=', 'e.emp_id')
                ->leftjoin('branches', 'e.emp_location', '=', 'branches.id')
                ->leftjoin('departments', 'e.emp_department', '=', 'departments.id')
                ->select(
                    'leaves.*',
                    'ec.emp_name_with_initial as covering_emp',
                    'leave_types.leave_type',
                    'e.emp_name_with_initial as emp_name',
                    'departments.name as dep_name',
                    'las.approval_level as my_level' 
                )
                ->where(function ($q) use ($employee) {

                    // 1) Sequence eka thiyena leaves
                    $q->where(function ($q1) {
                        $q1->where('leaves.approve_total', '>', 0)
                           ->where('las.approval_status', 'Pending')    
                           ->whereNotExists(function ($sub) {
                               $sub->select(DB::raw(1))
                                   ->from('leave_approval_sequence as prev')
                                   ->whereRaw('prev.leave_id = leaves.id')
                                   ->whereRaw('prev.approval_level < las.approval_level')
                                   ->where('prev.approval_status', 'Pending');
                           });
                    });

                    // 2) Sequence nathi (kalin apply karapu) leaves: approve_01 / approve_02 logic
                    $q->orWhere(function ($q1) use ($employee) {
                        $q1->where(function ($q2) {
                                $q2->whereNull('leaves.approve_total')
                                   ->orWhere('leaves.approve_total', 0);
                           })
                           ->where('leaves.status', 'Pending')
                           ->where(function ($q2) use ($employee) {

                                // Approve Person 1: approve_01 approve wela naha
                                $q2->where(function ($q3) use ($employee) {
                                    $q3->where('leaves.leave_approv_person', $employee)
                                       ->where(function ($q4) {
                                           $q4->whereNull('leaves.approve_01')
                                              ->orWhere('leaves.approve_01', '!=', 1);
                                       });
                                });

                                // Approve Person 2: approve_01 approve wela, approve_02 approve wela naha
                                $q2->orWhere(function ($q3) use ($employee) {
                                    $q3->where('leaves.leave_approv_person_2', $employee)
                                       ->where('leaves.approve_01', 1)
                                       ->where(function ($q4) {
                                           $q4->whereNull('leaves.approve_02')
                                              ->orWhere('leaves.approve_02', '!=', 1);
                                       });
                                });
                           });
                    });
                })
                ->get()
                ->map(function ($row) {
                    if ($row->half_short == 0.25) {
                        $row->duration_type = 'Short Leave';
                    } elseif ($row->half_short == 0.5) {
                        $row->duration_type = 'Half Day';
                    } elseif ($row->half_short == 1) {
                        $row->duration_type = 'Full Day';
                    }
                    return $row;
                });
        }
        else{

            $query = DB::table('leaves')
            ->join('leave_types', 'leaves.leave_type', '=', 'leave_types.id')
            ->join('employees as ec', 'leaves.emp_covering', '=', 'ec.emp_id')
            ->join('employees as e', 'leaves.emp_id', '=', 'e.emp_id')
            ->leftjoin('branches', 'e.emp_location', '=', 'branches.id')
            ->leftjoin('departments', 'e.emp_department', '=', 'departments.id')
            ->select('leaves.*', 'ec.emp_name_with_initial as covering_emp', 'leave_types.leave_type', 'e.emp_name_with_initial as emp_name', 'departments.name as dep_name')
            ->where(['leaves.leave_approv_person' => $request->employee])
            ->get()
            ->map(function ($row) {
                if ($row->half_short == 0.25) {
                    $row->duration_type = 'Short Leave';
                } elseif ($row->half_short == 0.5) {
                    $row->duration_type = 'Half Day';
                } elseif ($row->half_short == 1) {
                    $row->duration_type = 'Full Day';
                }
                return $row;
            });
        }
       

        $data = array(
            'applyleavelist' => $query
        );

        return (new BaseController)->sendResponse($data, 'applyleavelist');
    }


    public function leave_apply_approve(Request $request)
    {
        //validate request
        $validator = \Validator::make($request->all(), [
            'status' => 'required', // Pending or Approved
            'id' => 'required'
        ]);

        if($validator->fails()){
            return (new BaseController())->sendError('Validation Error.', $validator->errors(), '400');
        }
        $applevel = $request->app_level;
        $emp_id = $request->emp_id;
        $status = $request->status;

        if (config('app.name') == 'OpmaHRM') {
            $leave = Leave::find($request->id);
            if ($leave && (int) $leave->approve_total > 0) {
                return $this->approveBySequenceApi($request, $leave);
            }
        }

        $current_date_time = Carbon::now()->toDateTimeString();


        if($applevel == 1){
            $form_data = array(
               'approve_01' => 1 ,
               'approve_01_time' => $current_date_time,
               'approve_01_by' =>   $emp_id,
             );


        }else if($applevel == 2){

            $form_data = array(
                'approve_02' => 1 ,
                'approve_02_time' => $current_date_time,
                'approve_02_by' =>   $emp_id,
                'status' => $status,
                'comment' => $request->comment
            );

        }else{
            $form_data = array(
                'status' => $status,
                'comment' => $request->comment
            );
        }

        Leave::whereId($request->id)->update($form_data);

        return (new BaseController)->sendResponse($request->id, 'Leave Approved Updated');
    }


    private function approveBySequenceApi(Request $request, $leave)
    {
        $empId   = $request->emp_id;
        $status  = $request->status;
        $comment = $request->comment;
        $total   = (int) $leave->approve_total;
        $step    = (int) $leave->approve_level;

        if (empty($empId)) {
            return (new BaseController())->sendError('Validation Error.', array('emp_id' => array('The emp_id field is required.')), '400');
        }
        if (!in_array($status, array('Approved', 'Rejected'), true)) {
            return (new BaseController())->sendError('Invalid status', array(), '400');
        }
        if ($step < 1 || $step > $total) {
            return (new BaseController())->sendError('Leave is already fully approved', array(), '400');
        }

        // Dan inna step eke me employee ge sequence row eka
        $myRow = DB::table('leave_approval_sequence')
            ->where('leave_id', $leave->id)
            ->where('approval_level', $step)
            ->where('approver_emp_id', $empId)
            ->first();

        if (!$myRow) {
            return (new BaseController())->sendError('UnAuthorized. Only the approver of the current level can approve this leave.', array(), '401');
        }

        $now     = Carbon::now()->toDateTimeString();
        $isFinal = ($status == 'Approved' && $step >= $total);

        // leaves table eke update wena data (web eke approveBySequence() ekatama)
        $form_data = array();

        if ($status == 'Rejected') {
            $form_data['status']        = 'Rejected';
            $form_data['comment']       = $comment;
            $form_data['approve_level'] = $step;
        } else {
            $form_data['approve_level'] = $step + 1;

            if ($step == 1) {
                $form_data['approve_01']      = 1;
                $form_data['approve_01_time'] = $now;
                $form_data['approve_01_by']   = $empId;
            }
            if ($step == 2) {
                $form_data['approve_02']      = 1;
                $form_data['approve_02_time'] = $now;
                $form_data['approve_02_by']   = $empId;
            }

            if ($isFinal) {
                $form_data['status']  = 'Approved';
                $form_data['comment'] = $comment;
            }
        }

        // Sequence table eke user_id eka (web eke Auth::id() wage). Mobile eke users table eken emp_id walin hoyanawa.
        $userId = null;
        try {
            $userId = DB::table('users')->where('emp_id', $empId)->value('id');
        } catch (\Exception $e) {
            $userId = null;
        }

        DB::transaction(function () use ($leave, $form_data, $status, $step, $myRow, $now, $userId) {
            DB::table('leaves')->whereId($leave->id)->update($form_data);

            DB::table('leave_approval_sequence')
                ->where('id', $myRow->id)
                ->update(array(
                    'approval_status' => $status,
                    'user_id'         => $userId,
                    'updated_at'      => $now,
                ));

            if ($status == 'Rejected') {
                DB::table('leave_details')
                    ->where('emp_id', $leave->emp_id)
                    ->where('leave_type', $leave->leave_type)
                    ->increment('total_leave', $leave->no_of_days);
            }
        });

        // Final approve ekedi hari, reject ekedi hari withrai employee ta SMS yanawa (web eke wage).
        // SMS fail unath approve eka fail wenne naha, log ekata withrai yanawa.
        if ($status == 'Rejected' || $isFinal) {
            try {
                $this->sendLeaveStatusSms($leave->fresh(), $status == 'Rejected' ? 'Rejected' : 'Approved');
            } catch (\Exception $e) {
                \Log::error('Leave status SMS failed', array(
                    'leave_id' => $leave->id,
                    'message'  => $e->getMessage()
                ));
            }
        }

        if ($status == 'Rejected') {
            $message = 'Leave Rejected';
        } elseif ($isFinal) {
            $message = 'Leave Approved Updated';
        } else {
            $message = 'Level ' . $step . ' of ' . $total . ' Approved';
        }

        return (new BaseController)->sendResponse($request->id, $message);
    }
    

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

}
