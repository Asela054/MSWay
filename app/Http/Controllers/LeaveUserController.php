<?php

namespace App\Http\Controllers;

use App\Leave;
use App\Services\Opma_Sms_policyService;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Validator;

class LeaveUserController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Single leave approval/rejection for User Account Summary -> Leave Approval tab.
     */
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

        if (config('app.name') == 'OpmaHRM' && (int) $leave->approve_total > 0) {
            return $this->approveBySequence($request, $leave);
        }

        $user = Auth::user();
        $users_id = $user->emp_id;

        $isAdmin = $user->hasRole('Admin');
        $isApprover = ($leave->leave_approv_person == $users_id || $leave->leave_approv_person_2 == $users_id);

        if (!($isApprover || $isAdmin)) {
            return response()->json(['error' => 'UnAuthorized. Only the assigned approver or admin can approve this leave.'], 401);
        }

        $rules = [
            'status' => 'required',
            'emp_id' => 'required'
        ];

        $error = Validator::make($request->all(), $rules);

        if ($error->fails()) {
            return response()->json(['errors' => $error->errors()->all()]);
        }

        $status = $request->status;
        $applevel = $request->app_level;

        if ($status == 'Rejected' && $leave->status == 'Rejected') {
            return response()->json(['errors' => 'Leave is already rejected']);
        }

        $current_date_time = Carbon::now()->toDateTimeString();

        if ($applevel == 1) {
            $form_data = [
                'approve_01'      => 1,
                'approve_01_time' => $current_date_time,
                'approve_01_by'   => Auth::id(),
            ];

            if ($status == 'Rejected') {
                $form_data['status']  = $status;
                $form_data['comment'] = $request->comment;
            }
        } elseif ($applevel == 2) {
            $form_data = [
                'approve_02'      => 1,
                'approve_02_time' => $current_date_time,
                'approve_02_by'   => Auth::id(),
                'status'          => $status,
                'comment'         => $request->comment
            ];
        } else {
            $form_data = [
                'status'  => $status,
                'comment' => $request->comment
            ];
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

        if (config('app.name') == 'OpmaHRM' && ($status == 'Rejected' || $applevel != 1)) {
            try {
                $smsResult = $this->sendLeaveStatusSms($leave->fresh(), $status == 'Rejected' ? 'Rejected' : 'Approved');
                if (is_array($smsResult) && empty($smsResult['success'])) {
                    $response['sms_warning'] = 'SMS not sent: ' . (isset($smsResult['message']) ? $smsResult['message'] : '');
                }
            } catch (\Exception $e) {
                \Log::error('Leave status SMS failed', [
                    'leave_id' => $leave->id,
                    'message'  => $e->getMessage()
                ]);
                $response['sms_warning'] = 'SMS not sent: ' . $e->getMessage();
            }
        }

        if ($status == 'Rejected' || $applevel != 1) {
            $response['mail'] = $this->buildLeaveMailData(
                $leave->fresh(),
                $status == 'Rejected' ? 'Rejected' : 'Approved',
                $request->comment
            );
        }

        return response()->json($response);
    }

    /**
     * Sequence-based approval matching APILeaveapproveController::approveBySequenceApi.
     */
    private function approveBySequence(Request $request, $leave)
    {
        $user    = Auth::user();
        $empId   = $user->emp_id;
        $isAdmin = $user->hasRole('Admin');

        $rules = [
            'status' => 'required',
            'emp_id' => 'required'
        ];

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
        if ($step < 1 || $step > $total) {
            return response()->json(['errors' => 'Leave is already fully approved']);
        }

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

        if (!$myRow && !$isAdmin) {
            return response()->json(['errors' => 'UnAuthorized. Only the approver of the current level or admin can approve this leave.'], 401);
        }

        $now     = Carbon::now()->toDateTimeString();
        $isFinal = ($status == 'Approved' && $step >= $total);

        $form_data = [];

        if ($status == 'Rejected') {
            $form_data['status']        = 'Rejected';
            $form_data['comment']       = $request->comment;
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
                $form_data['status']  = 'Approved';
                $form_data['comment'] = $request->comment;
            }
        }

        DB::transaction(function () use ($leave, $form_data, $status, $step, $myRow, $now) {
            DB::table('leaves')->whereId($leave->id)->update($form_data);

            $seqQuery = DB::table('leave_approval_sequence')
                ->where('leave_id', $leave->id)
                ->where('approval_level', $step);

            if ($myRow) {
                $seqQuery->where('id', $myRow->id);
            }

            $seqQuery->update([
                'approval_status' => $status,
                'user_id'         => Auth::id(),
                'updated_at'      => $now,
            ]);

            if ($status == 'Rejected') {
                DB::table('leave_details')
                    ->where('emp_id', $leave->emp_id)
                    ->where('leave_type', $leave->leave_type)
                    ->increment('total_leave', $leave->no_of_days);
            }
        });

        if ($status == 'Rejected') {
            $response = ['success' => 'Leave Rejected'];
        } elseif ($isFinal) {
            $response = ['success' => 'Leave Approved'];
        } else {
            $response = ['success' => 'Level ' . $step . ' of ' . $total . ' Approved'];
        }

        if ($status == 'Rejected' || $isFinal) {
            $finalStatus = ($status == 'Rejected') ? 'Rejected' : 'Approved';

            try {
                $smsResult = $this->sendLeaveStatusSms($leave->fresh(), $finalStatus);
                if (is_array($smsResult) && empty($smsResult['success'])) {
                    $response['sms_warning'] = 'SMS not sent: ' . (isset($smsResult['message']) ? $smsResult['message'] : '');
                }
            } catch (\Exception $e) {
                \Log::error('Leave status SMS failed', [
                    'leave_id' => $leave->id,
                    'message'  => $e->getMessage()
                ]);
                $response['sms_warning'] = 'SMS not sent: ' . $e->getMessage();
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
     * Batch leave approval/rejection for User Account Summary -> Leave Approval tab.
     */
    public function leave_approve_batch(Request $request)
    {
        $permission = Auth::user()->can('leave-approve-batch');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }

        $user      = Auth::user();
        $userEmpId = $user->emp_id;
        $isAdmin   = $user->hasRole('Admin');

        $dataarry = $request->input('dataarry', []);
        $comment  = $request->input('comment');
        $status   = $request->input('status');
        $current_date_time = Carbon::now()->toDateTimeString();
        $mails = [];
        $smsWarnings = [];

        foreach ($dataarry as $row) {
            $empid     = $row['empid'];
            $laeaveid  = $row['laeaveid'];
            $app_level = $row['app_level'];

            $leave = Leave::find($laeaveid);
            if (!$leave) {
                continue;
            }

            if (config('app.name') == 'OpmaHRM' && (int) $leave->approve_total > 0) {
                $total = (int) $leave->approve_total;
                $step  = (int) $leave->approve_level;

                if ($leave->status == 'Rejected' || $step < 1 || $step > $total) {
                    continue;
                }

                $stepRows = DB::table('leave_approval_sequence')
                    ->where('leave_id', $leave->id)
                    ->where('approval_level', $step)
                    ->get();

                $myRow = null;
                foreach ($stepRows as $r) {
                    if ((string) $r->approver_emp_id === (string) $userEmpId) {
                        $myRow = $r;
                        break;
                    }
                }

                if (!$myRow && !$isAdmin) {
                    continue;
                }

                $isFinal = ($status == 'Approved' && $step >= $total);
                $form_data = [];

                if ($status == 'Rejected') {
                    $form_data['status']        = 'Rejected';
                    $form_data['comment']       = $comment;
                    $form_data['approve_level'] = $step;
                } else {
                    $form_data['approve_level'] = $step + 1;

                    if ($step == 1) {
                        $form_data['approve_01']      = 1;
                        $form_data['approve_01_time'] = $current_date_time;
                        $form_data['approve_01_by']   = Auth::id();
                    }
                    if ($step == 2) {
                        $form_data['approve_02']      = 1;
                        $form_data['approve_02_time'] = $current_date_time;
                        $form_data['approve_02_by']   = Auth::id();
                    }

                    if ($isFinal) {
                        $form_data['status']  = 'Approved';
                        $form_data['comment'] = $comment;
                    }
                }

                DB::transaction(function () use ($leave, $form_data, $status, $step, $myRow, $current_date_time) {
                    DB::table('leaves')->whereId($leave->id)->update($form_data);

                    $seqQuery = DB::table('leave_approval_sequence')
                        ->where('leave_id', $leave->id)
                        ->where('approval_level', $step);

                    if ($myRow) {
                        $seqQuery->where('id', $myRow->id);
                    }

                    $seqQuery->update([
                        'approval_status' => $status,
                        'user_id'         => Auth::id(),
                        'updated_at'      => $current_date_time,
                    ]);

                    if ($status == 'Rejected') {
                        DB::table('leave_details')
                            ->where('emp_id', $leave->emp_id)
                            ->where('leave_type', $leave->leave_type)
                            ->increment('total_leave', $leave->no_of_days);
                    }
                });

                if ($status == 'Rejected' || $isFinal) {
                    $finalStatus = ($status == 'Rejected') ? 'Rejected' : 'Approved';
                    $freshLeave = $leave->fresh();

                    try {
                        $smsResult = $this->sendLeaveStatusSms($freshLeave, $finalStatus);
                        if (is_array($smsResult) && empty($smsResult['success'])) {
                            $smsWarnings[] = isset($smsResult['message']) ? $smsResult['message'] : 'SMS failed';
                        }
                    } catch (\Exception $e) {
                        \Log::error('Leave status SMS failed', [
                            'leave_id' => $leave->id,
                            'message'  => $e->getMessage()
                        ]);
                        $smsWarnings[] = $e->getMessage();
                    }

                    if ($freshLeave) {
                        $mails[] = $this->buildLeaveMailData($freshLeave, $finalStatus, $comment);
                    }
                }

                continue;
            }

            if ($app_level == 1) {
                $form_data = [
                    'approve_01'      => 1,
                    'approve_01_time' => $current_date_time,
                    'approve_01_by'   => Auth::id(),
                ];
                if ($status == 'Rejected') {
                    $form_data['status']  = $status;
                    $form_data['comment'] = $comment;
                }
            } elseif ($app_level == 2) {
                $form_data = [
                    'approve_02'      => 1,
                    'approve_02_time' => $current_date_time,
                    'approve_02_by'   => Auth::id(),
                    'status'          => $status,
                    'comment'         => $comment
                ];
            } else {
                $form_data = [
                    'status'  => $status,
                    'comment' => $comment
                ];
            }

            Leave::whereId($laeaveid)->update($form_data);

            if ($status == 'Rejected') {
                $leaves = DB::table('leaves')
                    ->where('id', $laeaveid)
                    ->get();

                $to = Carbon::createFromFormat('Y-m-d', $leaves[0]->leave_from);
                $from = Carbon::createFromFormat('Y-m-d', $leaves[0]->leave_to);
                $diff_days = $to->diffInDays($from);

                DB::table('leave_details')
                    ->where('emp_id', $empid)
                    ->where('leave_type', $leaves[0]->leave_type)
                    ->increment('total_leave', $diff_days);
            }

            $freshLeave = Leave::find($laeaveid);
            if (($status == 'Rejected' || $app_level != 1) && $freshLeave) {
                $finalStatus = ($status == 'Rejected') ? 'Rejected' : 'Approved';
                if (config('app.name') == 'OpmaHRM') {
                    try {
                        $smsResult = $this->sendLeaveStatusSms($freshLeave, $finalStatus);
                        if (is_array($smsResult) && empty($smsResult['success'])) {
                            $smsWarnings[] = isset($smsResult['message']) ? $smsResult['message'] : 'SMS failed';
                        }
                    } catch (\Exception $e) {
                        \Log::error('Leave status SMS failed', [
                            'leave_id' => $laeaveid,
                            'message'  => $e->getMessage()
                        ]);
                        $smsWarnings[] = $e->getMessage();
                    }
                }
                $mails[] = $this->buildLeaveMailData($freshLeave, $finalStatus, $comment);
            }
        }

        $response = [
            'success' => $status == 'Rejected' ? 'Leave Rejected' : 'Leave Approved',
            'mails'   => $mails
        ];
        if (!empty($smsWarnings)) {
            $response['sms_warning'] = 'SMS not sent: ' . implode('; ', array_unique($smsWarnings));
        }

        return response()->json($response);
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
            \Log::warning('Job title lookup failed', [
                'emp_id' => $emp_id,
                'error'  => $e->getMessage(),
            ]);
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

        $smsService = new Opma_Sms_policyService();
        $result = $smsService->sendSms($mobile, $message);
        \Log::info('eSMS send result', [
            'emp_id' => $leave->emp_id,
            'mobile' => $mobile,
            'result' => $result,
        ]);

        return $result;
    }

    private function getCategoryResult($empId)
    {
        if (empty($empId)) {
            return null;
        }

        return DB::table('employees')
            ->leftJoin('job_categories', 'job_categories.id', '=', 'employees.job_category_id')
            ->leftJoin('companies', 'companies.id', '=', 'employees.emp_company')
            ->leftJoin('departments', 'departments.id', '=', 'employees.emp_department')
            ->leftJoin('employees as dept_heads', 'dept_heads.emp_id', '=', 'departments.dep_head_emp_id')
            ->select(
                'employees.job_category_id',
                'category',
                'employees.emp_email AS employee_email',
                'companies.email AS company_email',
                'companies.name AS company_name',
                'dept_heads.emp_email AS department_head_email'
            )
            ->where('employees.emp_id', $empId)
            ->first();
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

        $emails = [
            $emp ? $emp->employee_email : null,
            $emp ? $emp->company_email : null,
            $cov ? $cov->employee_email : null,
            $app ? $app->employee_email : null,
            $emp ? $emp->department_head_email : null
        ];
        $emails = array_values(array_unique(array_filter($emails)));

        $companyName = $emp ? $emp->company_name : '';

        return [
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
        ];
    }
}
