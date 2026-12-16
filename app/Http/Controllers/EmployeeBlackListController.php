<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Employee;

class EmployeeBlackListController extends Controller
{
    public function index()
    {

        $user = auth()->user();
        $permission = $user->can('emp-blacklist-list');
        if (!$permission) {
            abort(403);
        }

        return view('Employee.blackList');
    }

    public function removeBlacklistedEmp(Request $request)
    {
        $user = auth()->user();
        $permission = $user->can('emp-blacklist-edit');
        if (!$permission) {
            abort(403);
        }

        $emp_id = $request->input('emp_id');

        $employee = Employee::where('emp_id', $emp_id)->where('is_resigned', 2)->first();

        if ($employee) {
            $employee->is_resigned = 1;
            $employee->save();

            return response()->json(['success' => true, 'message' => 'Employee removed from blacklist.']);
        } else {
            return response()->json(['success' => false, 'message' => 'Employee not found.'], 404);
        }
    }
}
