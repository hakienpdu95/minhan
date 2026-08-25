<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;

class IndustrySectorController extends Controller
{
    public function index()
    {
        return view('backend.industry-sectors.index');
    }
}
