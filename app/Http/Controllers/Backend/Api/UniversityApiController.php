<?php

namespace App\Http\Controllers\Backend\Api;

use App\Http\Controllers\Controller;
use App\Models\University;
use Illuminate\Http\JsonResponse;

class UniversityApiController extends Controller
{
    public function index(): JsonResponse
    {
        $universities = University::query()
            ->orderBy('order_column')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'is_active'])
            ->map(fn (University $u) => [
                'id'        => $u->id,
                'code'      => $u->code,
                'name'      => $u->name,
                'is_active' => (bool) $u->is_active,
            ])
            ->values();

        return response()->json(['data' => $universities]);
    }
}
