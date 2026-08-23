<?php

namespace App\Http\Controllers;

use App\Support\BreakGlass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        BreakGlass::activate($data['reason']);

        ActivityLogger::log(
            'security', 'break_glass.activated', null,
            ['actor_id' => $request->user()->id], LogLevel::Critical, null, $data['reason'],
        );

        $intendedUrl = $request->session()->pull('break_glass_intended_url', route('backend.dashboard'));

        return redirect()->to($intendedUrl);
    }
}
