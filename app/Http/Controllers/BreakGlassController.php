<?php

namespace App\Http\Controllers;

use App\Support\BreakGlass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Enums\LogLevel;

class BreakGlassController extends Controller
{
    public function create(): View
    {
        return view('break-glass.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:255'],
        ]);

        // Ghi trước rồi mới mở: không ghi được nhật ký thì không mở.
        DB::transaction(fn () => ActivityLogger::record(
            'security', 'break_glass.activated', null,
            ['actor_id' => $request->user()->id], LogLevel::Critical, $data['reason'],
        ));
        BreakGlass::activate($data['reason']);

        $intendedUrl = $request->session()->pull('break_glass_intended_url', route('backend.dashboard'));

        return redirect()->to($intendedUrl);
    }
}
