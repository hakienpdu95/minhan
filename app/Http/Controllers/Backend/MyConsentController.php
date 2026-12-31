<?php

namespace App\Http\Controllers\Backend;

use App\Enums\DataCategory;
use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Models\Person;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Người dùng xem và rút lại đồng ý của chính mình; không cần quyền riêng. */
class MyConsentController extends Controller
{
    public function index(Request $request): View
    {
        $consents = Consent::whereIn('person_id', Person::groupOf($request->user()->person?->id))->with(['scopes', 'organization:id,name'])->latest('granted_at')->get();

        return view('backend.my-consents.index', ['consents' => $consents]);
    }

    public function withdraw(Request $request, string $consent): RedirectResponse
    {
        // Tra qua chính người đang đăng nhập: đồng ý của người khác trả 404.
        $consent = Consent::whereKey($consent)->whereIn('person_id', Person::groupOf($request->user()->person?->id))->firstOrFail();

        $category = $request->validate(['category' => ['nullable', Rule::enum(DataCategory::class)]])['category'] ?? null;

        try {
            $consent->withdraw($request->user(), $category ? [DataCategory::from($category)] : []);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', 'Đã rút lại đồng ý. Có hiệu lực ngay.');
    }
}
