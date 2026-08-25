<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;

class UniversityController extends Controller
{
    public function index()
    {
        return view('backend.universities.index');
    }
}
