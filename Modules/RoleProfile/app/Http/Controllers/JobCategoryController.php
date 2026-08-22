<?php

namespace Modules\RoleProfile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class JobCategoryController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(
            $request->user()->can('cfm.full') || $request->user()->can('role_profile.manage_own'),
            403,
        );

        return view('roleprofile::job-categories.index');
    }
}
