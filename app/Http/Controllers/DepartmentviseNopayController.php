<?php

namespace App\Http\Controllers;

use App\Helpers\UserHelper;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Leave;
use App\LeaveType;
use Illuminate\Support\Facades\Auth;
use Validator;
use DB;
use Datatables;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class DepartmentviseNopayController extends Controller
{
    public function index()
    {
        $permission = Auth::user()->can('Absent-Nopay-list');
        if (!$permission) {
            abort(403);
        }
        $leavetype = LeaveType::orderBy('id', 'asc')->get();
        return view('Attendent.absentnopay', compact('leavetype'));
    }


    public function getabsetnopay(Request $request)
    {
        $permission = Auth::user()->can('Absent-Nopay-list');
        if (!$permission) {
            abort(403);
        }

        $department = $request->input('department');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $period = CarbonPeriod::create($fromDate, $toDate)->toArray();

        // Get accessible employee IDs based on user access rights
        $userId = Auth::id();
        $accessibleEmployeeIds = UserHelper::getAccessibleEmployeeIds($userId);

        // Return empty data if no accessible employees
        if (empty($accessibleEmployeeIds)) {
            return response()->json(['data' => []]);
        }

        $userBranchIds = DB::table('user_has_companies')
            ->where('user_id', $userId)
            ->pluck('branch_id')
            ->toArray();

        // Holiday dates for the selected range
        $holidays = DB::table('holidays')
            ->whereDate('date', '>=', $fromDate)
            ->whereDate('date', '<=', $toDate)
            ->pluck('date')
            ->map(function ($date) {
                return substr($date, 0, 10);
            })
            ->flip()
            ->all();

        $datareturn = [];

        $query = DB::table('employees')
            ->leftJoin('job_categories', 'job_categories.id', '=', 'employees.job_category_id')
            ->select(
                'employees.emp_name_with_initial as emp_name',
                'employees.id as emp_autoid',
                'employees.emp_department',
                'employees.emp_id as empid',
                'employees.emp_location',
                'job_categories.is_sun_ot_type_as_act'
            )
            ->where('employees.emp_department', $department)
            ->where('employees.deleted', 0)
            ->where('employees.is_resigned', 0)
            ->whereIn('employees.emp_id', $accessibleEmployeeIds)
            ->when(!empty($userBranchIds), function ($q) use ($userBranchIds) {
                return $q->whereIn('employees.emp_location', $userBranchIds);
            })
            ->get();

        foreach ($query as $row) {
            $empId = $row->empid;
            $empName = $row->emp_name;
            $empautoid = $row->emp_autoid;
            $skipSunday = $row->is_sun_ot_type_as_act == 1;

            foreach ($period as $date) {
                // format('N'): 1 = Monday ... 7 = Sunday
                if ($skipSunday && $date->format('N') == 7) {
                    continue;
                }

                $firstDate = $date->format('Y-m-d');

                // Skip holidays
                if (isset($holidays[$firstDate])) {
                    continue;
                }

                $attendance = DB::table('attendances')
                    ->where('uid', $empId)
                    ->where('date', $firstDate)
                    ->whereNull('deleted_at')
                    ->exists();

                if ($attendance) {
                    continue;
                }

                $leave = DB::table('leaves')
                    ->where('emp_id', $empId)
                    ->where('leave_from', '<=', $firstDate)
                    ->where('leave_to', '>=', $firstDate)
                    ->where('status', 'Approved')
                    ->exists();

                if (!$leave) {
                    $datareturn[] = [
                        'empid' => $empId,
                        'emp_name' => $empName,
                        'emp_autoid' => $empautoid,
                        'emp_date' => $firstDate,
                    ];
                }
            }
        }

        return response()->json(['data' => $datareturn]);
    }

    public function applyabsentnopay(Request $request)
    {

        $permission = Auth::user()->can('Absent-Nopay-list');
        if (!$permission) {
            abort(403);
        }


        $dataarry = $request->input('dataarry');
        $leavedate =  $request->input('from_date');
        $leavetype =  $request->input('leavetype');
        $half_short = $request->input('half_short');

        $current_date_time = Carbon::now()->toDateTimeString();

        foreach ($dataarry as $row) {

            $empid = $row['empid'];
            $epfno = $row['emp_name'];
            $emp_autoid = $row['emp_autoid'];
            $emp_date = $row['emp_date'];

            $jobcategory = DB::table('employees')
                ->leftjoin('job_categories', 'employees.job_category_id', '=', 'job_categories.id')
                ->where('emp_id', $empid)
                ->select('job_categories.is_sat_ot_type_as_act')
                ->first();

            $no_of_days = !empty($half_short) ? (float) $half_short : 1;

            $isSaturday = Carbon::parse($emp_date)->isSaturday();

            if ($isSaturday && $jobcategory && $jobcategory->is_sat_ot_type_as_act == 1) {
                $no_of_days = min($no_of_days, 0.5);
            }


            $leave = Leave::where('emp_id', $empid)
              ->where('leave_type', $leavetype)
              ->whereDate('leave_from', '<=', $emp_date)
              ->whereDate('leave_to', '>=', $emp_date)
              ->where('status', 'Approved')
              ->first();
              if ($leave) {
                $leave->update([
                    'no_of_days' => $no_of_days,
                    'reson' => 'No Covering',
                    'leave_approv_person' => Auth::id(),
                    'status' => 'Approved',
                    'updated_at' =>$current_date_time,
                    'approve_01' => 1,
                    'approve_01_time' =>$current_date_time,
                    'approve_01_by' => Auth::id(),
                    'approve_02' => 1,
                    'approve_02_time' =>$current_date_time,
                    'approve_02_by' => Auth::id(),
                    
                ]);
            } else {  

            $leave = new Leave;
            $leave->emp_id = $empid;
            $leave->leave_type = $leavetype;
            $leave->leave_from = $emp_date;
            $leave->leave_to = $emp_date;
            $leave->no_of_days = $no_of_days;
            $leave->half_short = $no_of_days;
            $leave->reson = 'No Covering';
            $leave->comment = '';
            $leave->emp_covering = '';
            $leave->leave_approv_person = Auth::id();
            $leave->status = 'Approved';
            $leave->approve_01 =  1;
            $leave->approve_01_time = $current_date_time;
            $leave->approve_01_by = Auth::id();
            $leave->approve_02 =  1;
            $leave->approve_02_time = $current_date_time;
            $leave->approve_02_by = Auth::id();
            $leave->save();
            }
        }
        return response()->json(['success' => 'Absent Leave is successfully Approved']);
    }
}
