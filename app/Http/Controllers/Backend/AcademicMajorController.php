<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;

class AcademicMajorController extends Controller
{
    public function index()
    {
        return view('backend.academic-majors.index');
    }
}
