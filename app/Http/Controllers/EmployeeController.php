<?php

namespace App\Http\Controllers;

use App\Department;
use App\Employee;
use App\JobCategory;
use App\User;
use App\EmployeeDependent;
use App\EmployeeImmigration;
use App\EmployeePicture;
use App\EmploymentStatus;
use App\FingerprintDevice;
use App\Branch;
use App\JobTitle;
use App\JobStatus;
use App\Shift;
use App\ShiftType;
use App\Company;
use App\WorkCategory;
use Carbon\Carbon;
use App\DSDivision;
use App\GNSDivision;
use App\PayrollProfile;
use App\Policestation;
use App\CompanyHierarchy;
use App\FinancialCategory;
use App\EmployeeResignBy;
use App\PayrollProcessType;
use DB;
use Excel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Input;
use Validator;

use Illuminate\Http\Request;
use Session;
use Yajra\Datatables\Datatables;

use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }
    public function index()
    {
        $permission = Auth::user()->can('employee-list');
        if (!$permission) {
            abort(403);
        }

        $lastid = DB::table('employees')
            ->latest()
            ->first();
        $employmentstatus = EmploymentStatus::orderBy('id', 'asc')->get();
        $branch = Branch::orderBy('id', 'asc')->get();
        $title = JobTitle::orderBy('id', 'asc')->get();
        $shift_type = ShiftType::where('deleted', 0)->orderBy('id', 'asc')->get();

        $id = Auth::user()->id;
        $userCompanyIds = DB::table('user_has_companies')->where('user_id', $id)
            ->pluck('company_id')
            ->toArray();

        $company = Company::orderBy('id', 'asc')
            ->when(!empty($userCompanyIds), function ($query) use ($userCompanyIds) {
                $query->whereIn('id', $userCompanyIds);
            })
            ->get();

        $departments = Department::orderBy('id', 'asc')->get();
        $empposition = CompanyHierarchy::orderBy('order_number', 'asc')->get();
        $job_categories = JobCategory::orderBy('id', 'asc')->get();

        if (isset($lastid)) {

            $newid = ($lastid->id + 1);
        } else {

            $newid = '0001';
        }
        $device = FingerprintDevice::orderBy('id', 'asc')->where('status', '=', 1)->get();

        return view('Employee.employeeAdd', compact('newid', 'employmentstatus', 'branch', 'device', 'title', 'shift_type', 'company', 'departments', 'empposition', 'job_categories'));
    }

    public function employeelist()
    {
        $permission = Auth::user()->can('employee-list');
        if (!$permission) {
            abort(403);
        }
        $device = FingerprintDevice::orderBy('id', 'asc')->where('status', '=', 1)->get();
        $employee = DB::table('employees')
            ->join('employment_statuses', 'employees.emp_status', '=', 'employment_statuses.id')
            ->join('branches', 'employees.emp_location', '=', 'branches.id')
            ->select('employees.*', 'employment_statuses.emp_status', 'branches.branch')
            ->get();

        return view('Employee.employeeList', compact('employee', 'device'));
    }

    public function store(Request $request)
    {
        $permission = Auth::user()->can('employee-create');
        if (!$permission) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }
        $rules = array(
            'emp_id' => 'max:15|unique:employees,emp_id',
            'etfno' => [
                'nullable',
                Rule::unique('employees', 'emp_etfno')
                    ->where('emp_company', $request->input('employeecompany'))
                    ->where('emp_location', $request->input('location'))
                    ->where(function ($query) {
                        $query->where('emp_etfno', '!=', '0')
                            ->whereNotNull('emp_etfno');
                    })
            ],
            'emp_name_with_initial' => 'string|max:255',
            'calling_name' => 'string|max:255',
            'firstname' => 'string|max:255',
            'middlename' => 'max:255',
            'lastname' => 'max:255',
            'emp_id_card' => 'max:12',
            'emp_mobile' => 'max:10',
            'emp_work_telephone' => 'max:10',
            'telephone' => 'max:10',
            'status' => '',
            'photograph' => 'image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'location' => '',
            'employeejob' => '',
            'shift' => '',
            'employeecompany' => '',
            'department' => '',
//            'no_of_casual_leaves'  => 'required_if:status,2',
//            'no_of_annual_leaves'  => 'required_if:status,2'
        );

        $error = Validator::make($request->all(), $rules);

        if ($error->fails()) {
            return response()->json(['errors' => $error->errors()->all()]);
        }

        $nicValidation = $this->validateNIC($request->input('emp_id_card'), $request->input('emp_birthday'));
        if (!$nicValidation['valid']) {
            return response()->json(['errors' => [$nicValidation['message']]]);
        }

        $department = $request->input('department');
        if ($department) {
            $departmentData = Department::find($department);
            if ($departmentData && !empty($departmentData->max_employees)) {
                $currentCount = Employee::where('emp_department', $department)
                    ->where('deleted', 0)
                    ->count();
                if ($currentCount >= $departmentData->max_employees) {
                    return response()->json(['errors' => ['The selected department has reached its maximum employee limit (' . $departmentData->max_employees . ').']]);
                }
            }
        }

        if ($request->hasFile('photograph')) {
            $image = $request->file('photograph');
            $name = time() . '.' . $image->getClientOriginalExtension();
            $destinationPath = public_path('/images');
            $image->move($destinationPath, $name);

            $employeepicture = new EmployeePicture;
            $employeepicture->emp_id = $request->input('emp_id');
            $employeepicture->emp_pic_filename = $name;
            $employeepicture->save();

        }
        $Employee = new Employee;
        $Employee->emp_id = $request->input('emp_id');
        $Employee->emp_etfno = $request->input('etfno');
        $Employee->emp_name_with_initial = $request->input('emp_name_with_initial');
        $Employee->calling_name = $request->input('calling_name');
        $Employee->emp_first_name = $request->input('firstname');
        $Employee->emp_med_name = $request->input('middlename');
        $Employee->emp_last_name = $request->input('lastname');
        $Employee->emp_national_id = $request->input('emp_id_card');
        $Employee->emp_birthday = $request->input('emp_birthday');
        $Employee->emp_mobile = $request->input('emp_mobile');
        $Employee->emp_gender = $request->input('emp_gender');
        $Employee->emp_status = $request->input('status');
        $Employee->emp_join_date = $request->input('emp_join_date');
        $Employee->emp_location = $request->input('location');
        $Employee->emp_job_code = $request->input('employeejob');
        $Employee->emp_shift = $request->input('shift');
        $Employee->job_category_id = $request->input('job_category_id');
        $Employee->emp_company = $request->input('employeecompany');
        $Employee->emp_department = $request->input('department');
        $Employee->no_of_casual_leaves = 0; //$request->input('no_of_casual_leaves');
        $Employee->no_of_annual_leaves = 0; //$request->input('no_of_annual_leaves');
        $Employee->emp_work_telephone = $request->input('emp_work_telephone');
        $Employee->tp1 = $request->input('telephone');
        $Employee->emp_fullname = $request->input('emp_fullname');
        $Employee->hierarchy_id = $request->input('hierarchy_id');
        $Employee->save();
        $insertedId = $Employee->id;

        //Check that there is a profile ot not then Create Payroll profile
        $existingProfile = PayrollProfile::where('emp_id', $insertedId)->first();
        if(!$existingProfile){
            $payrollprofile = new PayrollProfile();
            $payrollprofile->emp_id = $insertedId;
            $payrollprofile->emp_etfno = $request->input('etfno');
            $payrollprofile->payroll_process_type_id = 1;
            $payrollprofile->payroll_act_id = 1;
            $payrollprofile->employee_bank_id = '0';
            $payrollprofile->employee_executive_level = 0;
            $payrollprofile->basic_salary =  0;
            $payrollprofile->day_salary =  0;
            $payrollprofile->epfetf_contribution = 'ACTIVE';
            $payrollprofile->created_by = Auth::id();
            $payrollprofile->updated_by = '0';
            $payrollprofile->save();
        }
        return response()->json(['success' => 'Data Added successfully.']);
    }

    private function get_emp_available_leaves($join_date_f, $emp_id){
        //$join_date_f = '2021-12-27';
        $join_year = Carbon::parse($join_date_f)->year;
        $join_month = Carbon::parse($join_date_f)->month;
        $join_date = Carbon::parse($join_date_f)->day;
        $full_date = '2022-'.$join_month.'-'.$join_date;

        $q_data = DB::table('quater_leaves')
            ->where('from_date', '<', $full_date)
            ->where('to_date', '>', $full_date)
            ->first();

        $total_taken_annual_leaves = DB::table('leaves')
            ->where('leaves.emp_id', '=', $emp_id)
            ->where('leaves.leave_type', '=', '1')
            ->sum('no_of_days');

        $leaves = 0;
        if($join_year == date('y')){
            $leaves = $q_data->leaves;
        }else{
            $leaves = 14;
        }
        // - taken leaves for current year
        // + leaves from previous year
        return $leaves;
    }

    public function show($id)
    {
        $permission = Auth::user()->can('employee-list');
        if (!$permission) {
            abort(403);
        }
        
        try {
            $employee = Employee::where('id', $id)->first();
            
            if (!$employee) {
                Session::flash('error', 'Employee not found');
                return redirect()->route('addEmployee'); 
            }
            
            $branch = Branch::orderBy('id', 'asc')->get();
            $shift_type = ShiftType::where('deleted', 0)->orderBy('id', 'asc')->get();
            $employmentstatus = EmploymentStatus::orderBy('id', 'asc')->get();
            $jobtitles = JobTitle::orderBy('id', 'asc')->get();

            $userId = Auth::user()->id;
            $userCompanyIds = DB::table('user_has_companies')->where('user_id', $userId)
                ->pluck('company_id')
                ->toArray();

            $company = Company::orderBy('id', 'asc')
                ->when(!empty($userCompanyIds), function ($query) use ($userCompanyIds) {
                    $query->whereIn('id', $userCompanyIds);
                })
                ->get();

            $departments = Department::orderBy('id', 'asc')->get();
            $job_categories = JobCategory::orderBy('id', 'asc')->get();
            $work_categories = WorkCategory::orderBy('id', 'asc')->get();
            $dsdivisions = DSDivision::orderBy('id', 'asc')->where('status', '=', 1)->get();
            $gsndivision = GNSDivision::orderBy('id', 'asc')->where('status', '=', 1)->get();
            $policestation = Policestation::orderBy('id', 'asc')->where('status', '=', 1)->get();
            $empposition = CompanyHierarchy::orderBy('order_number', 'asc')->get();
            $empfinancial = FinancialCategory::orderBy('id', 'asc')->get();
            $payroll_process_type=PayrollProcessType::orderBy('id', 'asc')->get();

           $deviceCheck = DB::table('employee_devices_mac_id')
                ->where('emp_id', $employee->emp_id)
                ->where('status', 1)
                ->first();



            return view('Employee.viewEmployee', compact('job_categories', 'employee', 'id', 'jobtitles', 'employmentstatus', 'branch', 'shift_type', 'company', 'departments', 'work_categories', 'dsdivisions', 'gsndivision', 'policestation', 'empposition', 'empfinancial','deviceCheck','payroll_process_type'));
            
        } catch (\Exception $e) {
            \Log::error('Error loading employee view: ' . $e->getMessage());
            Session::flash('error', 'Error loading employee details. Please try again.');
            return redirect()->back();
        }
    }

    public function edit(REQUEST $request)
    {
        $permission = Auth::user()->can('employee-edit');
        if (!$permission) {
            abort(403);
        }
        $id = $request->id;
        // Add validation rules
        $validator = Validator::make($request->all(), [
            'emp_id' => 'required|max:15|unique:employees,emp_id,'.$id,
            'emp_etfno' => [
            'nullable',
            Rule::unique('employees', 'emp_etfno')
                ->ignore($id)
                ->where(function ($query) use ($request) {
                    $query->where('emp_company', $request->input('employeecompany'))
                        ->where('emp_etfno', '!=', '0')
                        ->whereNotNull('emp_etfno');
                    if ($request->input('location')) {
                        $query->where('emp_location', $request->input('location'));
                    }
                })
        ],
            'photograph' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:100',
        ], 
        [
            'emp_id.unique' => 'The employee ID already exists',
            'emp_etfno.unique' => 'The EPF number already exists',
            'photograph.image' => 'The file must be an image',
            'photograph.mimes' => 'Only jpeg, png, jpg, gif files are allowed',
            'photograph.max' => 'The image must be less than 100KB',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                        ->withErrors($validator)
                        ->withInput();
        }

        $nicValidation = $this->validateNIC($request->nicnumber, $request->birthday);
        if (!$nicValidation['valid']) {
            return redirect()->back()
                        ->withErrors(['nic_validation' => $nicValidation['message']])
                        ->withInput();
        }

        $id = $request->id;
        $emp_id = $request->emp_id;
        $emp_etfno = $request->emp_etfno;
        $emp_name_with_initial = $request->emp_name_with_initial;
        $calling_name = $request->calling_name;
        $firstname = $request->firstname;
        $middlename = $request->middlename;
        $lastname = $request->lastname;
        $fullname = $request->fullname;
        $nicnumber = $request->nicnumber;
        $licensenumber = $request->licensenumber;
        $licenseexpiredate = $request->licenseexpiredate;
        $address1 = $request->address1;
        $address2 = $request->address2;
        $gender = $request->gender;
        $marital_status = $request->marital_status;
        $nationality = $request->nationality;
        $birthday = $request->birthday;
        $joindate = $request->joindate;
        $jobtitle = $request->jobtitle;
        $jobstatus = $request->jobstatus;
        $payroll_process_type_id = $request->payroll_process_type_id;
        $dateassign = $request->dateassign;
        $location = $request->location;
        $shift = $request->shift;
        $employeecompany = $request->employeecompany;
        $department = $request->department;

        if ($department) {
            $departmentData = Department::find($department);
            if ($departmentData && !empty($departmentData->max_employees)) {
                $currentCount = Employee::where('emp_department', $department)
                    ->where('id', '!=', $id)
                    ->where('deleted', 0)
                    ->count();
                if ($currentCount >= $departmentData->max_employees) {
                    Session::flash('error', 'The selected department has reached its maximum employee limit (' . $departmentData->max_employees . ').');
                    return redirect()->back()->withInput();
                }
            }
        }
        
        $job_category_id = $request->job_category_id;
        $work_category_id = $request->work_category_id;
        $leave_approve_person = $request->leave_approve_person;
        $ot_applicable = $request->ot_applicable;
        $is_epf_applicable = $request->is_epf_applicable;
        $emergency_contact_person = $request->emergency_contact_person;
        $emergency_contact_tp = $request->emergency_contact_tp;
        $dsdivision = $request->dsdivision;
        $gsndivision = $request->gsndivision;
        $gsnname = $request->gsnname;
        $gsncontactno = $request->gsncontactno;
        $policestation = $request->policestation;
        $policecontat = $request->policecontat;
        $hierarchy_id = $request->hierarchy_id;
        $financial_id = $request->financial_id;
        $employee_r = $request->employee_r;
        $employee = Employee::find($id);

        if($jobstatus != 2){
            $errors = array();
            if($request->no_of_casual_leaves > 0){
                $errors[] = 'No of casual leaves allows only for permanent employees';
                Session::flash('error', $errors);
                return redirect('viewEmployee/' . $id);
            }
            if($request->no_of_annual_leaves > 0){
                $errors[] = 'No of annual leaves allows only for permanent employees';
                Session::flash('error', $errors);
                return redirect('viewEmployee/' . $id);
            }
        }

        $employee->emp_id = $emp_id;
        $employee->emp_etfno = $emp_etfno;
        $employee->emp_name_with_initial = $emp_name_with_initial;
        $employee->calling_name = $calling_name;
        $employee->emp_first_name = $firstname;
        $employee->emp_med_name = $middlename;
        $employee->emp_last_name = $lastname;
        $employee->emp_fullname = $fullname;
        $employee->emp_national_id = $nicnumber;
        $employee->emp_drive_license = $licensenumber;
        $employee->emp_license_expire_date = $licenseexpiredate;
        $employee->emp_address = $address1;
        $employee->emp_address_2 = $address2;
        $employee->emp_gender = $gender;
        $employee->emp_marital_status = $marital_status;
        $employee->emp_nationality = $nationality;
        $employee->emp_birthday = $birthday;
        $employee->emp_join_date = $joindate;
        $employee->emp_job_code = $jobtitle;
        $employee->emp_status = $jobstatus;
        $employee->payroll_process_type_id = $payroll_process_type_id;
        $employee->emp_location = $location;
        $employee->emp_shift = $shift;
        $employee->emp_company = $employeecompany;
        $employee->emp_department = $department;
        $employee->job_category_id = $job_category_id;
        $employee->work_category_id = $work_category_id;
        $employee->ds_divition = $dsdivision;
        $employee->gsn_divition = $gsndivision;
        $employee->gsn_name = $gsnname;
        $employee->gsn_contactno = $gsncontactno;
        $employee->police_station = $policestation;
        $employee->police_contactno = $policecontat;
        $employee->leave_approve_person = $leave_approve_person;
        $employee->ot_applicable = $ot_applicable;
        $employee->is_epf_applicable = $is_epf_applicable;
        $employee->emp_work_telephone = $request->input('emp_work_telephone');
        $employee->tp1 = $request->input('telephone');
        $employee->emp_mobile = $request->input('emp_mobile');
        $employee->emp_etfno_a = $emp_etfno;
        $employee->emp_email = $request->input('employee_mail');
        $employee->emp_other_email = $request->input('employee_other_mail');
        
        if($request->input('is_resigned') !== null){
            $employee->is_resigned = $request->input('is_resigned');
        }else{
            $employee->is_resigned = 0;
        }
        $employee->emp_addressT1 = $request->addressT1;
        $employee->emp_address_T2 = $request->addressT2;
        if ($jobstatus == 2) {
            $employee->emp_permanent_date = $dateassign;
        }
        $employee->emp_assign_date = $dateassign;

        $employee->hierarchy_id = $hierarchy_id;
        $employee->financial_id = $financial_id;
        $employee->report_person_id = $employee_r;
        
        // backup data
        $originalEmployee = Employee::find($id);

        $backupFields = [
            'emp_id'                => ['old' => $originalEmployee->emp_id,                'new' => $emp_id],
            'emp_etfno'             => ['old' => $originalEmployee->emp_etfno,              'new' => $emp_etfno],
            'emp_name_with_initial' => ['old' => $originalEmployee->emp_name_with_initial,  'new' => $emp_name_with_initial],
            'calling_name'          => ['old' => $originalEmployee->calling_name,           'new' => $calling_name],
            'emp_status'            => ['old' => $originalEmployee->emp_status,             'new' => $jobstatus],
            'emp_birthday'          => ['old' => $originalEmployee->emp_birthday ? Carbon::parse($originalEmployee->emp_birthday)->toDateString() : null, 'new' => $birthday],
            'emp_nationality'       => ['old' => $originalEmployee->emp_nationality,        'new' => $nationality],
            'emp_join_date'         => ['old' => $originalEmployee->emp_join_date ? Carbon::parse($originalEmployee->emp_join_date)->toDateString() : null, 'new' => $joindate],
            'emp_permanent_date'    => ['old' => $originalEmployee->emp_permanent_date,     'new' => ($jobstatus == 2 ? $dateassign : $originalEmployee->emp_permanent_date)],
            'emp_assign_date'       => ['old' => $originalEmployee->emp_assign_date,        'new' => $dateassign],
            'emp_address'           => ['old' => $originalEmployee->emp_address,            'new' => $address1],
            'emp_department'        => ['old' => $originalEmployee->emp_department,         'new' => $department],
            'no_of_casual_leaves'   => ['old' => $originalEmployee->no_of_casual_leaves,   'new' => $request->no_of_casual_leaves],
            'no_of_annual_leaves'   => ['old' => $originalEmployee->no_of_annual_leaves,   'new' => $request->no_of_annual_leaves],
            'emp_email'             => ['old' => $originalEmployee->emp_email,              'new' => $request->input('employee_mail')],
            'emp_location'          => ['old' => $originalEmployee->emp_location,           'new' => $location],
            'emp_shift'             => ['old' => $originalEmployee->emp_shift,              'new' => $shift],
            'emp_job_code'          => ['old' => $originalEmployee->emp_job_code,           'new' => $jobtitle],
            'emp_company'           => ['old' => $originalEmployee->emp_company,            'new' => $employeecompany],
            'job_category_id'       => ['old' => $originalEmployee->job_category_id,        'new' => $job_category_id],
            'work_category_id'      => ['old' => $originalEmployee->work_category_id,       'new' => $work_category_id],
            'leave_approve_person'  => ['old' => $originalEmployee->leave_approve_person,   'new' => $leave_approve_person],
            'ot_applicable'          => ['old' => $originalEmployee->ot_applicable,           'new' => $ot_applicable],
            'is_epf_applicable'     => ['old' => $originalEmployee->is_epf_applicable,        'new' => $is_epf_applicable],
            'hierarchy_id'          => ['old' => $originalEmployee->hierarchy_id,           'new' => $hierarchy_id],
            'financial_id'          => ['old' => $originalEmployee->financial_id,           'new' => $financial_id],
            'report_person_id'      => ['old' => $originalEmployee->report_person_id,       'new' => $employee_r],
        ];

        $changedFields = [];
        foreach ($backupFields as $field => $values) {
            if ((string)$values['old'] !== (string)$values['new']) {
                $changedFields[$field] = $values['old'];
            }
        }

        if (!empty($changedFields)) {
            $backupInsert = $changedFields;
            $backupInsert['emp_auto_id'] = $id;
            $backupInsert['created_by']  = Auth::user()->name;
            $backupInsert['updated_by']  = Auth::user()->name;
            $backupInsert['created_at']  = Carbon::now()->toDateTimeString();
            $backupInsert['updated_at']  = Carbon::now()->toDateTimeString();

            DB::table('employee_backup_records')->insert($backupInsert);

            // Send SMS notification only when fields actually changed and app is OpmaHRM
            $appName = config('app.name');
            if ($appName == 'OpmaHRM') {
                $this->sendEmployeeUpdateSms($id, $backupFields, $changedFields);
            }
        }

        $employee->save();

        $jobstatus = new JobStatus;
        $jobstatus->emp_id = $request->input('id');
        $jobstatus->emp_job_status = $request->input('jobstatus');
        $jobstatus->emp_assign_date = $request->input('dateassign');

        $jobstatus->save();

        if ($request->hasFile('photograph')) {
            $image = $request->file('photograph');
            
            if ($image->isValid()) {
                $name = time() . '_' . $id . '.' . $image->getClientOriginalExtension();
                $destinationPath = public_path('/images');
                if (!file_exists($destinationPath)) {
                    mkdir($destinationPath, 0755, true);
                }
                if ($image->move($destinationPath, $name)) {
                    $employeePic = EmployeePicture::where('emp_id', $id)->first();
                    
                    if ($employeePic) {
                        if ($employeePic->emp_pic_filename) {
                            $oldImagePath = public_path('/images/' . $employeePic->emp_pic_filename);
                            if (file_exists($oldImagePath)) {
                                unlink($oldImagePath);
                            }
                        }
                        
                        DB::table('employee_pictures')
                            ->where('emp_id', $id)
                            ->update([
                                'emp_pic_filename' => $name,
                                'update_user' => Auth::id(),
                                'update_date' => Carbon::now()->toDateTimeString(),
                                'updated_at' => Carbon::now()->toDateTimeString()
                            ]);
                    } else {
                        DB::table('employee_pictures')->insert([
                            'emp_id' => $id,
                            'emp_pic_filename' => $name,
                            'insert_user' => Auth::id(),
                            'created_at' => Carbon::now()->toDateTimeString(),
                            'updated_at' => Carbon::now()->toDateTimeString()
                        ]);
                    }
                } else {
                    Session::flash('error', 'Failed to upload image. Please try again.');
                    return redirect('viewEmployee/' . $id);
                }
            } else {
                Session::flash('error', 'Invalid image file. Please select a valid image.');
                return redirect('viewEmployee/' . $id);
            }
        }

        // Handle Mobile Device MAC ID
        $mac_id = $request->input('mac_id');

        if ($mac_id) {
            $employeeUser = DB::table('users')->where('emp_id', $emp_id)->first();
            $userId = $employeeUser->id ?? null;

            $existingDevice = DB::table('employee_devices_mac_id')
                ->where('emp_id', $emp_id)
                ->where('status', 1)
                ->latest('id')
                ->first();

            if (!$existingDevice) {
                // No active record -> insert new
                DB::table('employee_devices_mac_id')->insert([
                    'emp_id' => $emp_id,
                    'user_id' => $userId,
                    'mac_id' => $mac_id,
                    'status' => 1,
                    'created_at' => Carbon::now()->toDateTimeString(),
                    'updated_at' => Carbon::now()->toDateTimeString(),
                ]);
            } elseif ($existingDevice->mac_id === $mac_id) {
                // Same mac_id -> just update (touch updated_at / ensure active)
                DB::table('employee_devices_mac_id')
                    ->where('id', $existingDevice->id)
                    ->update([
                        'status' => 1,
                        'updated_at' => Carbon::now()->toDateTimeString(),
                    ]);
            } else {
                // Different mac_id -> deactivate the currently active record, insert new one
                DB::table('employee_devices_mac_id')
                    ->where('id', $existingDevice->id)
                    ->update([
                        'status' => 3,
                        'updated_at' => Carbon::now()->toDateTimeString(),
                    ]);

                DB::table('employee_devices_mac_id')->insert([
                    'emp_id' => $emp_id,
                    'user_id' => $userId,
                    'mac_id' => $mac_id,
                    'status' => 1,
                    'created_at' => Carbon::now()->toDateTimeString(),
                    'updated_at' => Carbon::now()->toDateTimeString(),
                ]);
            }
        } else {
            // mac_id empty -> deactivate this employee's device record(s)
            DB::table('employee_devices_mac_id')
                ->where('emp_id', $emp_id)
                ->update([
                    'status' => 3,
                    'updated_at' => Carbon::now()->toDateTimeString(),
                ]);
        }


        Session::flash('success', 'The Employee Details Successfully Updated');
        return redirect('viewEmployee/' . $id);

    }

    public function destroy($id)
    {
        $permission = Auth::user()->can('employee-delete');
        if ($permission == false) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        }

        DB::table('employees')
            ->where('id', $id)
            ->update(['deleted' => 1]);

        Session::flash('success', 'The Employee Details Successfuly Updated');
    }
            
    public function employeeresignation(Request $request){
             
        $permission = Auth::user()->can('employee-edit');
        if ($permission == false) {
            return response()->json(['error' => 'UnAuthorized'], 401);
        } 
            $emp_id = $request->input('recordID');
            $resignationdate = $request->input('resignationdate');
            $resignationremark = $request->input('resignationremark');
            $resignationtype = $request->input('resignationtype', '1'); // 1 = Normal, 2 = Black List

        // Validate resignation type: must be 1 (Normal) or 2 (Black List)
        if (!in_array($resignationtype, ['1', '2'])) {
            $resignationtype = '1';
        }

        $current_date_time = Carbon::now()->toDateTimeString();

        $employee = Employee::where('emp_id', $emp_id)->first();

        if (!$employee) {
            return response()->json(['errors' => ['Employee not found.']]);
        }

        $employee->update([
                'resignation_date' =>  $resignationdate,
                'resignation_remark' =>  $resignationremark,
                'is_resigned' =>  $resignationtype,
                'updated_at' => $current_date_time,
            ]);

        EmployeeResignBy::create([
            'emp_id'     => $employee->emp_id,
            'updated_by' => Auth::id(),
        ]);
            
        return response()->json(['success' => 'Employee successfully Resigned']);
    
    }
    public function getEmployeeJoinDate(Request $request)
    {
        $emp_id = $request->input('id');
        $employee = Employee::select('emp_join_date')->where('emp_id', $emp_id)->first();

        if ($employee) {
            return response()->json(['join_date' => $employee->emp_join_date]);
        }

        return response()->json(['error' => 'Employee not found'], 404);
    }

    public function checkEmployeeUser(Request $request)
    {
        $permission = Auth::user()->can('employee-create');
        if (!$permission) {
            return response()->json(['errors' => ['Unauthorized access']], 403);
        }

        $emp_id = $request->input('emp_id');
        $existingUser = User::where('emp_id', $emp_id)->first();

        if ($existingUser) {
            return response()->json([
                'exists'   => true,
                'email'    => $existingUser->email,
                'user_id'  => $existingUser->id,
            ]);
        }

        return response()->json(['exists' => false]);
    }

    public function usercreate(Request $request)
    {
        $permission = Auth::user()->can('employee-create');
        if (!$permission) {
            return response()->json(['errors' => ['Unauthorized access']], 403);
        }

        $rules = array(
            'userid'     => 'required',
            'name'       => 'required|string|max:255',
            'company_id' => 'required',
            'email'      => 'required|string|email|max:255|unique:users',
            'password'   => 'required|string|min:6|confirmed'
        );

        $error = Validator::make($request->all(), $rules);

        if ($error->fails()) {
            return response()->json(['errors' => $error->errors()->all()]);
        }

        $existingUser = User::where('emp_id', $request->input('userid'))->first();
        if ($existingUser) {
            return response()->json(['errors' => ['User login already exists for this employee']]);
        }

        try {
            $user = new User;
            $user->emp_id      = $request->input('userid');
            $user->name        = $request->input('name');
            $user->email       = $request->input('email');
            $user->company_id  = $request->input('company_id');
            $user->password    = bcrypt($request->input('password'));
            $user->save();

            $user->assignRole('Employee');

            return response()->json(['success' => 'User Login is successfully Created']);

        } catch (\Exception $e) {
            return response()->json(['errors' => ['Failed to create user login: ' . $e->getMessage()]]);
        }
    }

    public function userupdate(Request $request)
    {
        $permission = Auth::user()->can('employee-create');
        if (!$permission) {
            return response()->json(['errors' => ['Unauthorized access']], 403);
        }

        $rules = array(
            'userid'    => 'required',
            'hidden_id' => 'required|integer',
            'email'     => 'required|string|email|max:255',
            'password'  => 'nullable|string|min:6|confirmed',
        );

        $error = Validator::make($request->all(), $rules);

        if ($error->fails()) {
            return response()->json(['errors' => $error->errors()->all()]);
        }

        $user = User::find($request->input('hidden_id'));

        if (!$user || (string)$user->emp_id !== (string)$request->input('userid')) {
            return response()->json(['errors' => ['User record not found']]);
        }

        // Check email uniqueness (exclude current user)
        $emailTaken = User::where('email', $request->input('email'))
            ->where('id', '!=', $user->id)
            ->exists();

        if ($emailTaken) {
            return response()->json(['errors' => ['The email has already been taken']]);
        }

        $oldEmail    = $user->email;
        $newEmail    = $request->input('email');
        $newPassword = $request->input('password');

        $emailChanged    = $oldEmail !== $newEmail;
        $passwordChanged = !empty($newPassword);

        if (!$emailChanged && !$passwordChanged) {
            return response()->json(['errors' => ['No changes detected']]);
        }

        try {
            // Update user record
            if ($emailChanged) {
                $user->email = $newEmail;
            }
            if ($passwordChanged) {
                $user->password = bcrypt($newPassword);
            }
            $user->save();

            // Log the change to employee_user_changes
            DB::table('employee_user_changes')->insert([
                'emp_id'     => $user->emp_id,
                'old_email'  => $oldEmail,
                'new_email'  => $newEmail,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
                'created_at' => Carbon::now()->toDateTimeString(),
                'updated_at' => Carbon::now()->toDateTimeString(),
            ]);

            return response()->json(['success' => 'User Login is successfully Updated']);

        } catch (\Exception $e) {
            return response()->json(['errors' => ['Failed to update user login: ' . $e->getMessage()]]);
        }
    }

    private function validateNIC($nicNo, $dob)
    {
        if (empty($nicNo) || empty($dob)) {
            return ['valid' => true]; 
        }

        $nicLength = strlen($nicNo);
        
        if ($nicLength != 10 && $nicLength != 12) {
            return ['valid' => false, 'message' => 'Invalid NIC number format'];
        }
        
        if ($nicLength == 10 && !is_numeric(substr($nicNo, 0, 9))) {
            return ['valid' => false, 'message' => 'Invalid NIC number format'];
        }
        
        if ($nicLength == 10) {
            $year = "19" . substr($nicNo, 0, 2);
            $dayText = intval(substr($nicNo, 2, 3));
        } else {
            $year = substr($nicNo, 0, 4);
            $dayText = intval(substr($nicNo, 4, 3));
        }
        
        // Adjust for gender
        if ($dayText > 500) {
            $dayText = $dayText - 500;
        }
        
        // Validate day range
        if ($dayText < 1 || $dayText > 366) {
            return ['valid' => false, 'message' => 'Invalid NIC number'];
        }
        
        // Calculate month and day
        if ($dayText > 335) {
            $day = $dayText - 335;
            $month = "12";
        } elseif ($dayText > 305) {
            $day = $dayText - 305;
            $month = "11";
        } elseif ($dayText > 274) {
            $day = $dayText - 274;
            $month = "10";
        } elseif ($dayText > 244) {
            $day = $dayText - 244;
            $month = "09";
        } elseif ($dayText > 213) {
            $day = $dayText - 213;
            $month = "08";
        } elseif ($dayText > 182) {
            $day = $dayText - 182;
            $month = "07";
        } elseif ($dayText > 152) {
            $day = $dayText - 152;
            $month = "06";
        } elseif ($dayText > 121) {
            $day = $dayText - 121;
            $month = "05";
        } elseif ($dayText > 91) {
            $day = $dayText - 91;
            $month = "04";
        } elseif ($dayText > 60) {
            $day = $dayText - 60;
            $month = "03";
        } elseif ($dayText < 32) {
            $month = "01";
            $day = $dayText;
        } else {
            $day = $dayText - 31;
            $month = "02";
        }
        
        $day = str_pad($day, 2, '0', STR_PAD_LEFT);
        $createdDob = $year . '-' . $month . '-' . $day;
        
        if ($createdDob != $dob) {
            return [
                'valid' => false, 
                'message' => 'Birthday does not match with NIC number. Correct birthday according to NIC is: ' . $createdDob
            ];
        }
        
        return ['valid' => true];
    }

     
    /**
     * Send an SMS notification when an Employee record is updated.
     *
     * @param int   $empId            employees.id of the affected employee
     * @param array $allFieldDiff     full ['field' => ['old'=>…, 'new'=>…], …] map
     * @param array $changedFieldsOld only the fields that actually changed (old values)
     */
    private function sendEmployeeUpdateSms($empId, array $allFieldDiff, array $changedFieldsOld)
    {
        // Human-readable labels for each tracked field
        $fieldLabels = [
            'emp_id'                => 'Employee ID',
            'emp_etfno'             => 'EPF No.',
            'emp_name_with_initial' => 'Name with Initials',
            'calling_name'          => 'Calling Name',
            'emp_status'            => 'Employment Status',
            'emp_birthday'          => 'Birthday',
            'emp_nationality'       => 'Nationality',
            'emp_join_date'         => 'Join Date',
            'emp_permanent_date'    => 'Permanent Date',
            'emp_assign_date'       => 'Assign Date',
            'emp_address'           => 'Address',
            'emp_department'        => 'Department',
            'no_of_casual_leaves'   => 'Casual Leaves',
            'no_of_annual_leaves'   => 'Annual Leaves',
            'emp_email'             => 'Email',
            'emp_location'          => 'Location',
            'emp_shift'             => 'Shift',
            'emp_job_code'          => 'Job Title',
            'emp_company'           => 'Company',
            'job_category_id'       => 'Job Category',
            'work_category_id'      => 'Work Category',
            'leave_approve_person'  => 'Leave Approver',
            'ot_applicable'         => 'OT Applicable',
            'is_epf_applicable'     => 'EPF Applicable',
            'hierarchy_id'          => 'Hierarchy',
            'financial_id'          => 'Financial Category',
        ];

        try {
            $employee = Employee::find($empId);

            $empName = $employee
                ? ($employee->emp_name_with_initial ?? $employee->emp_first_name ?? 'Employee')
                : 'Employee';

            // Build the list of changed fields with old → new values
            $changeLines = [];
            foreach ($changedFieldsOld as $field => $oldValue) {
                $label    = $fieldLabels[$field] ?? $field;
                $newValue = $allFieldDiff[$field]['new'] ?? '';
                $changeLines[] = $label . ': ' . $oldValue . ' -> ' . $newValue;
            }

            $message = 'Employee Updated - ' . $empName . '. '
                . 'Changes: ' . implode(', ', $changeLines) . '.';

            $mobile = '775084722';
            // Normalise to 9-digit local format expected by the SMS gateway
            $mobile = preg_replace('/[^0-9]/', '', $mobile);
            if (strlen($mobile) == 10 && $mobile[0] == '0') {
                $mobile = substr($mobile, 1);
            } elseif (strlen($mobile) == 11 && substr($mobile, 0, 2) == '94') {
                $mobile = substr($mobile, 2);
            }

            $smsService = new \App\Services\Opma_Sms_policyService();
            $result = $smsService->sendSms($mobile, $message);

            \Log::info('Employee update SMS sent', [
                'emp_id'  => $empId,
                'mobile'  => $mobile,
                'changes' => $changeLines,
                'result'  => $result,
            ]);
        } catch (\Exception $e) {
            \Log::error('Employee update SMS failed', [
                'emp_id' => $empId,
                'error'  => $e->getMessage(),
            ]);
        }
    }

}

