<?php

namespace App\Http\Controllers;

use App\EmployeeTermPayment;
use App\Helpers\EmployeeHelper;
use App\Helpers\UserHelper;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Holiday;
use App\Mealallowanceapproved;
use Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class MealallowanceapproveController extends Controller
{
    public function index(){
        $user = auth()->user();
        $permission = $user->can('MealAllowanceApprove-list');

        if(!$permission) {
            abort(403);
        }

        $companies=DB::table('companies')->select('*')->get();
        $departments=DB::table('departments')->select('*')->get();
        $remunerations=DB::table('remunerations')->select('*')->where('allocation_method', 'TERMS')->get();
        return view('Mealandattendanceapprove.mealallowance', compact('companies','departments','remunerations'));
    }

    public function mealalowance(Request $request){
        $permission = \Auth::user()->can('MealAllowanceApprove-create');
        if (!$permission) {
            abort(403);
        }

        $department=$request->input('department');
        $remunerationtype=$request->input('remunerationtype');
        $selectedmonth=$request->input('selectedmonth');

        if ($selectedmonth) {
            $firstDate = Carbon::createFromFormat('Y-m', $selectedmonth)->startOfMonth()->toDateString();
            $lastDate = Carbon::createFromFormat('Y-m', $selectedmonth)->endOfMonth()->toDateString();
            $month = $selectedmonth;
        }else{
            $firstDate =  $request->input('from_date');
            $lastDate = $request->input('to_date');
            $month = Carbon::parse($firstDate)->format('Y-m');
        }
        
        // Get accessible employee IDs based on user access rights
        $userId = Auth::id();
        $accessibleEmployeeIds = UserHelper::getAccessibleEmployeeIds($userId);

         $userBranchIds = DB::table('user_has_companies')
            ->where('user_id', $userId)
            ->pluck('branch_id')
            ->toArray();


        $datareturn = [];

        // DB::enableQueryLog();
        $query = DB::table('employees')
        ->join('payroll_profiles', 'employees.id', '=', 'payroll_profiles.emp_id')
        ->select(
            'employees.emp_id as empid',
            'employees.emp_name_with_initial as emp_name',
            'employees.calling_name',
            'employees.emp_location',
            'payroll_profiles.basic_salary as basicsalary',
            'payroll_profiles.id as payroll_profiles_id')
        ->where('employees.emp_department', '=', $department)
        //->where('payroll_profiles.payroll_process_type_id', '=',1)
        ->where('employees.deleted', '=',0)
        ->where('employees.is_resigned', '=',0)
        ->whereIn('employees.emp_id', $accessibleEmployeeIds)
        ->when(!empty($userBranchIds), function($q) use ($userBranchIds) {
                return $q->whereIn('employees.emp_location', $userBranchIds);
            })
        ->orderBy('employees.id')
        ->get();
        // dd(DB::getQueryLog());

       
        foreach ($query as $row) {
            // if($row->empid==7){
                $empId = $row->empid;
                $empName = $row->emp_name;
                $payrollProfileId = $row->payroll_profiles_id;

                $employeeObj = (object)[
                    'emp_id' => $row->empid,
                    'emp_name_with_initial' => $row->emp_name,
                    'calling_name' => $row->calling_name
                ];

                $totalamount = 0;
                $monthlyremain = 0;
                $allowancetype = null;
                $allowanceamount = 0;
                $allowleave = 0;
                $totalLeaveDays = 0;

                $emp = DB::table('employees')
                ->leftJoin('job_categories', 'job_categories.id' , '=', 'employees.job_category_id')
                ->select('job_categories.id as job_categoryid','job_categories.emp_payroll_workdays as workingdays', 'employees.emp_join_date')
                ->where('employees.emp_id', $empId)
                ->first();

                if ($emp) {
                    $jobCategoryId = $emp->job_categoryid;
                    $workingDays = $emp->workingdays;
                    $joindate = $emp->emp_join_date;
                }

                $allowance = DB::table('salary_adjustments')
                    ->select('salary_adjustments.*')
                    ->where('emp_id', $empId)
                    //->where('job_id', $jobCategoryId)
                    ->where('remuneration_id', $remunerationtype)
                    ->where('approved_status', 1)
                    ->first();

                if ($allowance) {
                    $allowancetype = $allowance->allowance_type;
                    $allowanceamount = $allowance->amount;
                    $allowleave = $allowance->allowleave;
                    $allowanceid = $allowance->id;
                }
                else{
                    $allowance = DB::table('salary_adjustments')
                    ->select('salary_adjustments.*')
                    ->where('emp_id', 0)
                    ->where('job_id', $jobCategoryId)
                    ->where('remuneration_id', $remunerationtype)
                    ->where('approved_status', 1)
                    ->first();
                    if ($allowance) {
                        $allowancetype = $allowance->allowance_type;
                        $allowanceamount = $allowance->amount;
                        $allowleave = $allowance->allowleave;
                        $allowanceid = $allowance->id;
                    }

                }
            
                //check meal allowance approved on given date range
                // $approvedallowance = DB::table('meal_allowances_approved')
                //     ->where('emp_id', $empId)
                //     ->where('remuneration_id', $remunerationtype)
                //     ->whereBetween('from_date', [$firstDate, $lastDate]) 
                //     ->whereBetween('to_date', [$firstDate, $lastDate])  
                //     ->first();
                // $approvedallowancestatus = $approvedallowance ? 1 : 0;
                $approvedallowancestatus = 0;
                

                

                  $appName = config('app.name');
                    if($appName == 'OpmaHRM'){
                       $totalWorkingDays = (new \App\ProductionModule_Opma\OpmaAttendance)->get_work_days($empId, $month, $lastDate);
                    }else{
                       $totalWorkingDays = (new \App\Attendance)->get_work_days($empId, $month, $lastDate);
                    }

                $leavecount = DB::table('leaves')
                    ->select(DB::raw('IFNULL(SUM(no_of_days), 0) as total_days'))
                    ->where('emp_id', $empId)
                    ->whereBetween('leave_from', [$firstDate, $lastDate])
                    ->where('status', 'Approved')
                    ->whereNotIn('leave_type', ['7', '6'])
                    ->first();
                $totalLeaveDays = $leavecount->total_days;
                
                if($allowancetype==3){//Custom salary adjustment deductions
                    $checkweekendleave = DB::table('leaves')
                        ->select(DB::raw('*'))
                        ->whereBetween('leave_from', [$firstDate, $lastDate])
                        ->where('emp_id', $empId)
                        ->where('status', 'Approved')
                        ->whereNotIn('leave_type', ['7', '1'])
                        ->get();
                        
                    $empallowleave = $allowleave;
                    $checkweekenddates = [];
                    
                    foreach($checkweekendleave as $checkleave){
                        $leavefromdate = $checkleave->leave_from;
                        $leavetodate = $checkleave->leave_to;

                        $leaveperiod = CarbonPeriod::create($leavefromdate, $leavetodate);
                        
                        foreach ($leaveperiod as $date) {                                     
                            $checkholiday = DB::table('holidays')
                                ->where('date', $date->format('Y-m-d'))
                                ->first();
                                
                            if($checkholiday){
                                $checkweekenddates[] = $date->format('Y-m-d');
                            }
                            else if (in_array(Carbon::parse($date)->dayOfWeek, [5, 6, 0])) {
                                $checkweekenddates[] = $date->format('Y-m-d');
                            }
                        }
                    }

                    if($allowleave>=$totalLeaveDays && empty($checkweekenddates)){ //Leave within allowed limit
                        $totalamount = $allowanceamount;
                        $monthlyremain = $totalamount;
                    }
                    else{ //Excess leave deductions
                        $salaryadujestinfo = DB::table('custom_leaves')
                            ->select('type','description','deduction')
                            ->where('idsalary_adjustments', $allowanceid)
                            ->get();
                        
                        $leaveinfo = DB::table('leaves')
                            ->select(DB::raw('*'))
                            ->whereBetween('leave_from', [$firstDate, $lastDate])
                            ->where('emp_id', $empId)
                            ->where('status', 'Approved')
                            ->whereNotIn('leave_type', ['7', '1'])
                            ->get();
                        
                        $empallowleave = $allowleave;
                        $dates = [];
                        $daycount = 0;
                        
                        foreach($leaveinfo as $leave){
                            // if($leave->no_of_days > $empallowleave){
                                $leavefromdate = $leave->leave_from;
                                $leavetodate = $leave->leave_to;

                                $leaveperiod = CarbonPeriod::create($leavefromdate, $leavetodate);
                                
                                foreach ($leaveperiod as $date) {                                     
                                    $checkholiday = DB::table('holidays')
                                        ->where('date', $date->format('Y-m-d'))
                                        ->first();
                                        
                                    if($checkholiday){
                                        $dates[] = $date->format('Y-m-d');
                                        // $daycount++;
                                    }
                                    else if (in_array(Carbon::parse($date)->dayOfWeek, [5, 6, 0])) {
                                        $dates[] = $date->format('Y-m-d');
                                        // $daycount++;
                                    }
                                    else{
                                        if($daycount < $empallowleave){
                                            $daycount++;
                                            continue;
                                        }
                                        else{
                                            $dates[] = $date->format('Y-m-d');
                                            // $daycount++;
                                        }
                                    }
                                }
                                
                                // $excessleavedays = $leave->no_of_days - $empallowleave;

                                // $empallowleave = 0;
                                // $dayno = 0;
                            // }
                        }
                        
                        foreach($dates as $leavedate){ 
                            $dayNumber = Carbon::parse($leavedate)->dayOfWeek;
                            
                            $checkholiday = DB::table('holidays')
                                ->where('date', $leavedate)
                                ->first();
                            
                            foreach($salaryadujestinfo as $salaryadj){ 
                                if($checkholiday){
                                    if($salaryadj->type == 1){
                                        $totalamount += $salaryadj->deduction;
                                        $monthlyremain = $totalamount;
                                    }
                                }
                                else{
                                    if($salaryadj->type == 0){
                                        $arraydescription = explode(',', $salaryadj->description);
                                        if (in_array($dayNumber, $arraydescription)) {
                                            $totalamount += $salaryadj->deduction;
                                            $monthlyremain = $allowanceamount - $totalamount;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                else if($allowancetype==4){

                    $settings = DB::table('hrm_general_settings as settings')
                        ->join('hrm_general_settings_key_list as key_list', 'settings.key_id', '=', 'key_list.id')
                        ->where('key_list.config_key', 'SAL_ADJ')
                        ->where('settings.status', 1)
                        ->select('settings.config_value' )
                        ->first();

                     if($settings &&  $settings->config_value == 1){
                        //manula pst deduction 
                        // Get entitle working days from job category
                            $entitleDays = $workingDays;
                            
                            if ($entitleDays > 0) {
                                $attendancePercentage = ($totalWorkingDays / $entitleDays) * 100;
                            } else {
                                $attendancePercentage = 0;
                            }

                            if ($attendancePercentage >= 100) {
                                $totalamount = 10000.00;
                            } elseif ($attendancePercentage >= 95) {
                                $totalamount = 8000.00;
                            } elseif ($attendancePercentage >= 90) {
                                $totalamount = 6000.00;
                            } elseif ($attendancePercentage >= 85) {
                                $totalamount = 4000.00;
                            } else {
                                $totalamount = 0;
                            }
                            $monthlyremain = $totalamount;
                            $allowanceamount = $totalamount;

                     }else{
                        $dayallowanceamount = $workingDays > 0 ? ($allowanceamount / $workingDays) : 0;
                        $workallawanceamount = $totalWorkingDays * $dayallowanceamount;
                        // Using Query Builder
                        $avgCompletionPercentage = DB::table('opma_daily_production_summary')
                            ->select(
                                DB::raw('AVG((produce / NULLIF(target, 0)) * 100) as avg_completion_percentage')
                            )
                            ->where('emp_id', $empId)
                            ->whereBetween('date', [$firstDate, $lastDate])
                            ->value('avg_completion_percentage');

                        if (empty($avgCompletionPercentage) || (float) $avgCompletionPercentage <= 0) {
                                $totalamount   = $workallawanceamount;
                                $monthlyremain = $totalamount;
                            } else {
                                $monthlyremain = ($avgCompletionPercentage / 100) * $workallawanceamount;
                                $totalamount   = $workallawanceamount - $monthlyremain;
                            }

                            $monthlyremain   = round($monthlyremain, 2);
                            $totalamount     = round($totalamount, 2);
                            $allowanceamount = round($workallawanceamount, 2);

                     }
                    
                }
                else if($allowancetype==5){
                    // Using Query Builder
                        $count = DB::table('employee_roster_details as erd')
                            ->where('erd.emp_id', $empId)
                            ->whereBetween('erd.work_date', [$firstDate, $lastDate])
                            ->where('erd.shift_id', 4)
                            ->whereExists(function ($query) use ($empId) {
                                $query->select(DB::raw(1))
                                    ->from('attendances as a')
                                    ->whereRaw('a.emp_id = erd.emp_id')
                                    ->whereRaw('DATE(a.date) = erd.work_date')
                                    ->whereNull('a.deleted_at'); 
                            })
                            ->whereExists(function ($query) use ($empId) {
                                $query->select(DB::raw(1))
                                    ->from('opma_daily_approval_summary as das')
                                    ->whereRaw('das.emp_id = erd.emp_id')
                                    ->whereRaw('das.date = erd.work_date')
                                     ->whereNotNull('das.daily_target')
                                    ->whereNotNull('das.daily_produce')
                                    ->whereNotNull('das.daily_average')
                                    ->where('das.daily_average', '>=', 50);
                            })
                            ->count();

                        $totalWorkingDays = $count;
                        $totalamount = $count * $allowanceamount;
                        $monthlyremain = $totalamount;
                }
                else{//Daily or monthly salary adjustment deductions
                    if($remunerationtype == 21){
                        $totalWeekDays = DB::table('leaves')
                            ->select(DB::raw('IFNULL(SUM(no_of_days), 0) as total_days'))
                            ->whereBetween('leave_from', [$firstDate, $lastDate])
                            ->where('emp_id', $empId)
                            ->where('status', 'Approved')
                            ->where('leave_type', '!=', '7')
                            ->where('no_of_days', '>=', 1)
                            ->whereRaw('DAYOFWEEK(leave_from) BETWEEN 2 AND 6')
                            ->first();

                        $totalWeekendDays = DB::table('leaves')
                            ->select(DB::raw("
                                IFNULL(SUM(CASE 
                                    WHEN no_of_days < 1 THEN 1 
                                    ELSE no_of_days 
                                END), 0) as total_days
                            "))
                            ->whereBetween('leave_from', [$firstDate, $lastDate])
                            ->where('emp_id', $empId)
                            ->where('status', 'Approved')
                            ->where('leave_type', '!=', '7')
                            ->whereRaw('DAYOFWEEK(leave_from) = 7')
                            ->first();

                        $totalLeaveDays = $totalWeekDays->total_days + $totalWeekendDays->total_days;
                    }
                    else if($remunerationtype == 22){
                        $totalDays = DB::table('leaves')
                            ->select(DB::raw('IFNULL(SUM(no_of_days), 0) as total_days'))
                            ->whereBetween('leave_from', [$firstDate, $lastDate])
                            ->where('emp_id', $empId)
                            ->where('status', 'Approved')
                            ->where('leave_type', '!=', '7')
                            ->where('no_of_days', '>', $allowleave)
                            ->first();

                        $totalLeaveDays = $totalDays->total_days;
                    }else if($remunerationtype == 33 && $appName == 'OpmaHRM'){
                          $totalWorkingDays = (new \App\ProductionModule_Opma\OpmaAttendance)->get_work_days_for_transport($empId, $month, $lastDate);
                           $totalamount = $totalWorkingDays * $allowanceamount;
                            $monthlyremain = $totalamount;
                    }else{

                        if($allowancetype == 1){
                            
                            $totalamount = $totalWorkingDays * $allowanceamount;
                            $monthlyremain = $totalamount;

                        }else{
                            if($workingDays>0){
                                $daliyamount = $allowanceamount /  $workingDays;
                                
                                if($totalWorkingDays>0 && $totalWorkingDays<20){
                                    if($joindate<$firstDate){
                                        $totalamount = ($workingDays-$totalLeaveDays) * $daliyamount;
                                    }
                                    else{
                                        $totalamount = $totalWorkingDays * $daliyamount;
                                    }
                                }
                                else if($totalWorkingDays>0){$totalamount = ($workingDays-$totalLeaveDays) * $daliyamount;}
                                else{$totalamount = 0;}
                                $monthlyremain = $totalamount;
                                
                                // $totalamount = $totalDays->total_days * $daliyamount;
                                // $monthlyremain = $allowanceamount -  $totalamount;
                            }
                        }

                    }
                }                
                
                $datareturn[] = [
                    'approvedallowancestatus' => $approvedallowancestatus,
                    'empid' => $empId,
                    'emp_name' => EmployeeHelper::getDisplayName($employeeObj),
                    'payroll_Profile' => $payrollProfileId,
                    'allowance_type' => $allowancetype,
                    'working_Days' => $totalWorkingDays,
                    'allowance_amount' => $allowanceamount,
                    'remuneration_id' => $remunerationtype,
                    'total_amount' => number_format($totalamount, 2),
                    'monthly_remain' => number_format($monthlyremain, 2)  
                ];   

            // }
        }

        return response()->json([ 'data' => $datareturn ]);
    }

    public function approveallowances(Request $request)
    {
        $permission = \Auth::user()->can('MealAllowanceApprove-approve');
        if (!$permission) {
            abort(403);
        }

        $dataarry = $request->input('dataarry');
        $selectedmonth = $request->input('selectedmonth');

        $current_date_time = Carbon::now()->toDateTimeString();

        if ($selectedmonth) {
            $firstDate = Carbon::createFromFormat('Y-m', $selectedmonth)->startOfMonth()->toDateString();
            $lastDate = Carbon::createFromFormat('Y-m', $selectedmonth)->endOfMonth()->toDateString();
        }else{
            $firstDate =  $request->input('from_date');
            $lastDate = $request->input('to_date');
        }

        foreach ($dataarry as $row) {
            $empid = $row['empid'];
            $epfno = $row['emp_name'];
            $working_Days = $row['working_Days'];
            $allowanceamount = str_replace([','], '', $row['allowance_amount']);
            $totalamount = str_replace([','], '', $row['total_amount']);
            $monthlyremain = str_replace([','], '', $row['monthly_remain']);
            $payrollProfile = $row['payroll_Profile'];
            $allowancetype = $row['allowance_type'];
            $remunerationid = $row['remuneration_id'];

            if( $totalamount != 0){

                $allowance = DB::table('meal_allowances_approved')
                ->where('emp_id', $empid)
                ->where('remuneration_id', $remunerationid)
                ->whereBetween('from_date', [$firstDate, $lastDate]) 
                ->whereBetween('to_date', [$firstDate, $lastDate])  
                ->first();
    
                if($allowance){
                    DB::table('meal_allowances_approved')
                    ->where('emp_id', $empid)
                    ->where('from_date', [$firstDate, $lastDate])
                    ->where('to_date',[$firstDate, $lastDate])
                    ->update([
                        'allowance_type' => $allowancetype,
                        'total_worked_days' => $working_Days,
                        'total_amount' => $totalamount,
                        'monthly_remain' => $monthlyremain,
                        'remuneration_id' => $remunerationid,
                        'updated_at' => $current_date_time
                    ]);
    
                    $paysliplast = DB::table('employee_payslips')
                    ->select('emp_payslip_no')
                    ->where('payroll_profile_id', $payrollProfile)
                    ->where('payslip_cancel', 0)
                    ->orderBy('id', 'desc')
                    ->first();

                    if ($paysliplast) {
                        $emp_payslipno = $paysliplast->emp_payslip_no;
                        $newpaylispno =  $emp_payslipno +1;
                    }else{
                        $newpaylispno = 1;
                    }

                    $termpaymentcheck = DB::table('employee_term_payments')
                    ->select('id')
                    ->where('payroll_profile_id', $payrollProfile)
                    ->where('emp_payslip_no', $newpaylispno)
                    ->where('remuneration_id', $remunerationid)
                    ->first();
                    
                    DB::table('employee_term_payments')
                    ->where('id', $termpaymentcheck->id)
                    ->update([
                        'payment_amount' => $monthlyremain,
                        'payment_cancel' => '0',
                        'updated_by' => Auth::id(),
                        'updated_at' => $current_date_time
                    ]);    
    
                }else{
                    $approvedmeal = new Mealallowanceapproved();
                    $approvedmeal->emp_id = $empid;
                    $approvedmeal->from_date = $firstDate;
                    $approvedmeal->to_date = $lastDate;
                    $approvedmeal->allowance_type = $allowancetype;
                    $approvedmeal->total_worked_days = $working_Days;
                    $approvedmeal->total_amount = $totalamount;
                    $approvedmeal->monthly_remain = $monthlyremain;
                    $approvedmeal->remuneration_id = $remunerationid;
                    $approvedmeal->created_at = $current_date_time;
                    $approvedmeal->save();

                    $paysliplast = DB::table('employee_payslips')
                    ->select('emp_payslip_no')
                    ->where('payroll_profile_id', $payrollProfile)
                    ->where('payslip_cancel', 0)
                    ->orderBy('id', 'desc')
                    ->first();

                    if ($paysliplast) {
                        $emp_payslipno = $paysliplast->emp_payslip_no;
                        $newpaylispno =  $emp_payslipno +1;
                    }else{
                        $newpaylispno = 1;
                    }

                    $termpaymentcheck = DB::table('employee_term_payments')
                    ->select('id')
                    ->where('payroll_profile_id', $payrollProfile)
                    ->where('emp_payslip_no', $newpaylispno)
                    ->where('remuneration_id', $remunerationid)
                    ->first();
                    
                    if($termpaymentcheck){
                        DB::table('employee_term_payments')
                        ->where('id', $termpaymentcheck->id)
                        ->update([
                            'payment_amount' => $monthlyremain,
                            'payment_cancel' => '0',
                            'updated_by' => Auth::id(),
                            'updated_at' => $current_date_time
                        ]);
                    }
                    else{
                        $termpayment = new EmployeeTermPayment();
                        $termpayment->remuneration_id = $remunerationid;
                        $termpayment->payroll_profile_id = $payrollProfile;
                        $termpayment->emp_payslip_no = $newpaylispno;
                        $termpayment->payment_amount = $monthlyremain;
                        $termpayment->payment_cancel = 0;
                        $termpayment->created_by = Auth::id();
                        $termpayment->created_at = $current_date_time;
                        $termpayment->save(); 
                    }
                }
            }
        }
        return response()->json(['success' => 'Salary Adjustments is successfully Approved']);

    }
}
