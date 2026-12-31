<?php

namespace App\Exceptions;

use App\Enums\ConsentPurpose;
use App\Enums\PermissionEnum;
use App\Models\Person;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chưa có, hoặc đã rút, đồng ý cho dùng dữ liệu vào Bản sao số tại một đơn vị. $personId là đúng dòng hồ sơ cần ghi phiếu.
 * Không phải DomainException, để controller bắt lỗi nghiệp vụ chung không nuốt mất liên kết ghi phiếu.
 */
class ConsentMissing extends RuntimeException
{
    public function __construct(string $message, public readonly string $personId, public readonly string $organizationId)
    {
        parent::__construct($message);
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }
        if ($request->isMethod('GET')) {
            return response()->view('errors.consent-missing', ['message' => $this->getMessage(), 'link' => $this->recordLink($request)], 403);
        }

        return back()->withInput($request->except('national_id'))->withErrors(['error' => $this->getMessage()])->with('consent_link', $this->recordLink($request));
    }

    public function report(): bool
    {
        return true; // lỗi nghiệp vụ, không ghi vào log lỗi
    }

    /** Chỉ đưa liên kết cho người ghi được phiếu tại chính đơn vị này. */
    private function recordLink(Request $request): ?string
    {
        $user = $request->user();
        if (! $user?->can(PermissionEnum::CONSENT_RECORD->value) || $user->current_organization_id !== $this->organizationId || ! Person::whereKey($this->personId)->exists()) {
            return null;
        }

        return route('backend.paper-consents.create', ['purpose' => ConsentPurpose::CompetencyTwin->value, 'person' => $this->personId]);
    }
}
