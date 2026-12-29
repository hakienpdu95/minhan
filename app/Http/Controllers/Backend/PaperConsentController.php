<?php

namespace App\Http\Controllers\Backend;

use App\Enums\DataCategory;
use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Services\PaperConsentRecorder;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaperConsentController extends Controller
{
    public function index(): View
    {
        return view('backend.paper-consents.index', [
            'organizations' => $this->allOrganizations() ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'consents' => $this->consents()->with(['person.identifiers', 'scopes'])
                ->latest('created_at')->latest('id')->paginate(20),
        ]);
    }

    public function store(Request $request, PaperConsentRecorder $recorder): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf($this->allOrganizations()), 'nullable', 'uuid', 'exists:organizations,id'],
            'full_name'       => ['required', 'string', 'max:255'],
            'national_id'     => ['required', 'digits:12'],
            'categories'      => ['required', 'array'],
            'categories.*'    => ['distinct', Rule::enum(DataCategory::class)],
            'proof_reference' => ['required', 'string', 'max:255'],
            'signed_on'       => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_on'      => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ], [
            'national_id.digits'        => 'Số định danh cá nhân phải gồm đúng 12 chữ số.',
            'categories.required'       => 'Chọn ít nhất một nhóm dữ liệu.',
            'signed_on.before_or_equal' => 'Ngày ký không được ở tương lai.',
            'expires_on.after'          => 'Phiếu đã hết hạn thì không ghi nhận được.',
        ]);

        try {
            $recorder->record(
                Organization::findOrFail($this->allOrganizations() ? $data['organization_id'] : $this->organizationId()), $request->user(), $data['full_name'], $data['national_id'],
                array_map(DataCategory::from(...), array_values($data['categories'])), $data['proof_reference'],
                Carbon::parse($data['signed_on'])->startOfDay(),
                isset($data['expires_on']) ? Carbon::parse($data['expires_on'])->endOfDay() : null,
            );
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput($request->except('national_id'));
        }

        return back()->with('success', 'Đã ghi nhận phiếu đồng ý.');
    }

    public function withdraw(Request $request, string $consent): RedirectResponse
    {
        $consent = $this->consents()->active()->findOrFail($consent);
        $data    = $request->validate([
            'reference' => ['required', 'string', 'max:255'],
            'category'  => ['nullable', Rule::enum(DataCategory::class)],
        ], ['reference.required' => 'Nhập mã phiếu yêu cầu rút lại.']);

        try {
            $consent->withdraw(
                $request->user(), isset($data['category']) ? [DataCategory::from($data['category'])] : [], $data['reference'],
            );
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận rút lại đồng ý. Có hiệu lực ngay.');
    }

    /** Đồng ý của người không có tài khoản, do tổ chức đang làm việc thu thập. */
    private function consents(): Builder
    {
        return AreaScope::for(request()->user())->limitConsents(Consent::when(! $this->allOrganizations(), fn ($q) => $q->where('organization_id', $this->organizationId()))
            ->whereHas('person', fn ($q) => $q->whereNull('user_id')));
    }

    private function allOrganizations(): bool
    {
        return AreaScope::allOrganizations(request()->user());
    }

    private function organizationId(): string
    {
        abort_unless(TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return TenantContext::getOrganizationId();
    }
}
