<?php

namespace App\Http\Controllers;

use App\Commen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;

class AdministratordashboardController extends Controller
{
    public function index()
    {
        
    return view('Dashboard.administrator');
    }


    public function workrateview()
    {

        $user = Auth::user();
        $permission = $user->can('attendance-approve');
        if(!$permission){
            abort(403);
        }

       return view('Attendent.workrateview');
    }


}