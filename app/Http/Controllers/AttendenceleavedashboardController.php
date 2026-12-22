<?php

namespace App\Http\Controllers;

use App\Commen;
use Illuminate\Http\Request;
use App\Helpers\UserHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use DB;

class AttendenceleavedashboardController extends Controller
{
    public function index()
    {
        $selectedmonth = date('Y-m');

        // get most department wise attendance

         $userId = Auth::id();
        $accessibleEmployeeIds = UserHelper::getAccessibleEmployeeIds($userId);

        $userCompanyIds = DB::table('user_has_companies')
            ->where('user_id', $userId)
            ->pluck('company_id')
            ->toArray();

        $userBranchIds = DB::table('user_has_companies')
            ->where('user_id', $userId)
            ->pluck('branch_id')
            ->toArray();


        $mostattendance = DB::table('attendances')
            ->leftjoin('employees', 'attendances.emp_id', '=', 'employees.emp_id')
            ->leftJoin('departments', 'employees.emp_department', '=', 'departments.id')
            ->select(
                'employees.emp_id',
                'employees.emp_name_with_initial',
                'employees.emp_department',
                'departments.name as dept_name',
                'employees.emp_company',
                'employees.emp_location',
                DB::raw('YEAR(attendances.date) as year'),
                DB::raw('MONTH(attendances.date) as month'),
                DB::raw('MIN(attendances.timestamp) as first_checkin'),
                DB::raw('MAX(attendances.timestamp) as lasttimestamp')
            );

        $mostattendance->whereYear('attendances.date', '=', date('Y', strtotime($selectedmonth)))
            ->whereMonth('attendances.date', '=', date('m', strtotime($selectedmonth)));


        if (!empty($userCompanyIds)) {
            $mostattendance->whereIn('employees.emp_company', $userCompanyIds);
        }
        if (!empty($userBranchIds)) {
            $mostattendance->whereIn('employees.emp_location', $userBranchIds);
        }

        $mostattendance->groupBy('attendances.date', 'attendances.emp_id');

        $datamostattendance = $mostattendance->get();

        $groupedDatamostattendance = [];
        foreach ($datamostattendance as $row) {
            $monthKey = sprintf('%04d-%02d', $row->year, $row->month);
            if (!isset($groupedDatamostattendance[$row->dept_name])) {
                $groupedDatamostattendance[$row->dept_name] = [
                    'dept_id' => $row->emp_department,
                    'dept_name' => $row->dept_name,
                    'attendance_count' => [],
                ];
            }
            if (!isset($groupedDatamostattendance[$row->dept_name]['attendance_count'][$monthKey])) {
                $groupedDatamostattendance[$row->dept_name]['attendance_count'][$monthKey] = 0;
            }

            $groupedDatamostattendance[$row->dept_name]['attendance_count'][$monthKey] += 1;
        }
        $departmentWithMostAttendance = collect($groupedDatamostattendance)
            ->sortByDesc('attendance_count')
            ->take(5)
            ->toArray();


        // get most leaves data
        $getmostleaves = DB::table('leaves')
            ->select(DB::raw('SUM(no_of_days) as total'), 'employees.emp_etfno','employees.emp_id', 'employees.emp_name_with_initial','departments.name as dept_name')
            ->leftJoin('employees', 'employees.emp_id', '=', 'leaves.emp_id')
            ->leftJoin('departments', 'employees.emp_department', '=', 'departments.id')
            ->where('leaves.status', 'Approved')
            ->where('leaves.leave_from', 'like', $selectedmonth . '%')
            ->where('leaves.leave_type', '!=', '7')
            ->groupBy('leaves.emp_id')
            ->orderBy('total', 'desc')
            ->limit(10);

        if (!empty($userCompanyIds)) {
            $getmostleaves->whereIn('employees.emp_company', $userCompanyIds);
        }
        if (!empty($userBranchIds)) {
            $getmostleaves->whereIn('employees.emp_location', $userBranchIds);
        }

        $getmostleaves = $getmostleaves->get();


        // get most ot
        $getmostot = DB::table('ot_approved')
            ->select(DB::raw('SUM(hours) as normaltotal'), DB::raw('SUM(double_hours) as doubletotal'), 'employees.emp_etfno', 'employees.emp_name_with_initial')
            ->leftJoin('employees', 'employees.emp_id', '=', 'ot_approved.emp_id')
            ->where('ot_approved.date', 'like', $selectedmonth . '%')
            ->groupBy('ot_approved.emp_id')
            ->orderBy('normaltotal', 'desc')
            ->limit(10);

        if (!empty($userCompanyIds)) {
            $getmostot->whereIn('employees.emp_company', $userCompanyIds);
        }
        if (!empty($userBranchIds)) {
            $getmostot->whereIn('employees.emp_location', $userBranchIds);
        }

        $getmostot = $getmostot->get();


        $currentMonth = Carbon::now()->month;
        $currentYear = Carbon::now()->year;

        $leavedatalist = DB::table('leaves')
            ->leftJoin('leave_types', 'leave_types.id', '=', 'leaves.leave_type')
            ->leftJoin('employees', 'employees.emp_id', '=', 'leaves.emp_id')
            ->leftJoin('employee_pictures', 'employee_pictures.emp_id', '=', 'employees.id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.emp_department')
            ->whereMonth('leaves.leave_from', $currentMonth)
            ->whereYear('leaves.leave_from', $currentYear)
            ->where('leaves.status', 'Approved')
            ->where('leaves.leave_type','!=',7)
            ->select(
                'employees.emp_id',
                'leave_types.leave_type',
                'leaves.leave_from',
                'leaves.leave_to',
                'leaves.no_of_days',
                'leaves.reson',
                'employees.emp_name_with_initial',
                'employees.emp_company',
                'employees.emp_location',
                'employee_pictures.emp_pic_filename',
                'departments.name as department'
            )
            ->orderBy('leaves.leave_from', 'DESC');

            if (!empty($userCompanyIds)) {
                $leavedatalist->whereIn('employees.emp_company', $userCompanyIds);
            }
            if (!empty($userBranchIds)) {
                $leavedatalist->whereIn('employees.emp_location', $userBranchIds);
            }

            $leavedatalist = $leavedatalist->get();


        return view('Dashboard.attendance', compact('departmentWithMostAttendance', 'getmostleaves','getmostot','leavedatalist'));
    }

    // approved leaves for one month, grouped by date (used by the calendar)
    public function calendarLeaves(Request $request)
    {

        $monthStart = Carbon::createFromFormat('Y-m-d', $request->month . '-01')->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $userId = Auth::id();

        $userCompanyIds = DB::table('user_has_companies')
            ->where('user_id', $userId)
            ->pluck('company_id')
            ->toArray();

        $userBranchIds = DB::table('user_has_companies')
            ->where('user_id', $userId)
            ->pluck('branch_id')
            ->toArray();

        $query = DB::table('leaves')
            ->leftJoin('leave_types', 'leave_types.id', '=', 'leaves.leave_type')
            ->leftJoin('employees', 'employees.emp_id', '=', 'leaves.emp_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.emp_department')
            ->where('leaves.status', 'Approved')
            ->where('leaves.leave_type', '!=', 7)
            // any leave that overlaps this month
            ->whereDate('leaves.leave_from', '<=', $monthEnd->toDateString())
            ->where(function ($q) use ($monthStart) {
                $q->whereDate('leaves.leave_to', '>=', $monthStart->toDateString())
                    ->orWhereDate('leaves.leave_from', '>=', $monthStart->toDateString());
            })
            ->select(
                'employees.emp_name_with_initial',
                'departments.name as department',
                'leave_types.leave_type',
                'leaves.leave_from',
                'leaves.leave_to',
                'leaves.no_of_days',
                'leaves.reson'
            )
            ->orderBy('employees.emp_name_with_initial');

        if (!empty($userCompanyIds)) {
            $query->whereIn('employees.emp_company', $userCompanyIds);
        }
        if (!empty($userBranchIds)) {
            $query->whereIn('employees.emp_location', $userBranchIds);
        }

        $leavesByDate = [];
        foreach ($query->get() as $leave) {
            $from = Carbon::parse($leave->leave_from)->startOfDay();
            $to = $leave->leave_to ? Carbon::parse($leave->leave_to)->startOfDay() : $from->copy();
            if ($to->lt($from)) {
                $to = $from->copy();
            }

            // add the leave to every date from leave_from to leave_to
            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                if ($day->between($monthStart, $monthEnd)) {
                    $leavesByDate[$day->toDateString()][] = $leave;
                }
            }
        }

        return response()->json((object) $leavesByDate);
    }
}