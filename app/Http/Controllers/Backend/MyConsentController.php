<?php

namespace App\Http\Controllers\Backend;

use App\Enums\DataCategory;
use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Models\Person;
use App\Services\PaperConsentRecorder;
use App\Shared\Tenancy\Models\Organization;
use App\Support\RealDataGate;
use App\Support\TwinConsent;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Người dùng xem, rút lại đồng ý của chính mình và tự đồng ý Bản sao số; không cần quyền riêng. */
class MyConsentController extends Controller
{
    public function index(Request $request): View
    {
        $consents = Consent::whereIn('person_id', Person::groupOf($request->user()->person?->id))->with(['scopes', 'organization:id,name'])->latest('granted_at')->get();

        return view('backend.my-consents.index', ['consents' => $consents, 'pending' => config('navigation.show_phase_two') ? $this->unitsWithoutTwinConsent($request->user()->person) : collect()]);
    }

    /** Tự đồng ý Bản sao số tại một đơn vị mình đang thuộc; không cần phiếu giấy. */
    public function grantTwin(Request $request, PaperConsentRecorder $recorder): RedirectResponse
    {
        $data = $request->validate(['organization_id' => ['required', 'uuid', 'exists:organizations,id'], 'agree' => ['accepted']],
            ['agree.accepted' => 'Đánh dấu vào ô "Tôi đã đọc và đồng ý" trước khi gửi.']);
        $organization = Organization::findOrFail($data['organization_id']);

        try {
            $recorder->recordOwnTwin($organization, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', "Đã ghi nhận bạn đồng ý cho {$organization->name}. Giờ bạn nộp minh chứng được.");
    }

    /** Đơn vị mà ít nhất một dòng hồ sơ của người này chưa có đồng ý. @return Collection<int, Organization> */
    private function unitsWithoutTwinConsent(?Person $person): Collection
    {
        return $person === null ? collect() : $person->currentOrganizations()->filter(function (Organization $unit) use ($person) {
            $rows = Person::activeIn($unit->id)->whereIn('persons.id', $person->groupIds())->pluck('persons.id')->all();

            return count(TwinConsent::peopleIn($unit->id, $rows)) < count($rows);
        })->each(fn (Organization $unit) => $unit->setAttribute('blocked', ! RealDataGate::fromOrigin($person->id, $unit->id)))->values();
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
