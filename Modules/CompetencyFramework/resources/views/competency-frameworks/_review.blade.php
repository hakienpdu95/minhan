{{-- Thông tin ban hành và các bước duyệt của một phiên bản khung. --}}
@php
    use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus as Status;
    $editable = $framework->status->isEditable() && auth()->user()->can('update', $framework);
@endphp
@if ($errors->any())
<div role="alert" class="alert alert-error py-3 px-4 mb-4 text-sm"><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if ($framework->returned_reason)
<div class="alert alert-warning py-3 px-4 mb-4 text-sm">Bị trả lại {{ $framework->returned_at->format('d/m/Y H:i') }}: {{ $framework->returned_reason }}</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200 mb-4"><div class="card-body p-4 gap-3">
    <h2 class="text-sm font-semibold">Thông tin ban hành</h2>
    @if ($editable)
    <form method="POST" action="{{ route('backend.competency-frameworks.update', $framework) }}" class="grid gap-3 sm:grid-cols-4 items-end">
        @csrf @method('PUT')
        <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Tên khung</span>
            <input name="name" value="{{ old('name', $framework->name) }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Căn cứ ban hành</span>
            <input name="legal_basis" value="{{ old('legal_basis', $framework->legal_basis) }}" maxlength="500" placeholder="Số, ngày quyết định" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col"><span class="text-xs font-medium mb-1">Hiệu lực từ</span>
            <input type="date" name="effective_from" value="{{ old('effective_from', $framework->effective_from?->toDateString()) }}" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col"><span class="text-xs font-medium mb-1">Đến ngày (nếu có)</span>
            <input type="date" name="effective_to" value="{{ old('effective_to', $framework->effective_to?->toDateString()) }}" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Quy tắc chấm điểm</span>
            <select name="scoring_rule_version_id" class="select select-bordered select-sm w-full" title="Chưa gắn thì chưa giao đánh giá được. Duyệt khung rồi thì không đổi được.">
                <option value="">Chưa gắn</option>
                @foreach ($rules as $rule)<option value="{{ $rule->id }}" @selected(old('scoring_rule_version_id', $framework->scoring_rule_version_id) === $rule->id)>{{ $rule->family->name }} {{ $rule->version_number }} ({{ $rule->status->label() }})</option>@endforeach
            </select></label>
        <label class="flex flex-col sm:col-span-4"><span class="text-xs font-medium mb-1">Mô tả</span>
            <textarea name="description" rows="2" maxlength="5000" class="textarea textarea-bordered textarea-sm w-full">{{ old('description', $framework->description) }}</textarea></label>
        <div class="sm:col-span-4"><button class="btn btn-outline btn-sm">Lưu thông tin</button></div>
    </form>
    @else
    @if ($framework->description)<p class="text-sm">{{ $framework->description }}</p>@endif
    <dl class="grid sm:grid-cols-2 gap-3 text-sm">
        @foreach ([
            'Căn cứ ban hành' => $framework->legal_basis,
            'Hiệu lực'        => $framework->effective_from ? 'từ ' . $framework->effective_from->format('d/m/Y') . ($framework->effective_to ? ' đến ' . $framework->effective_to->format('d/m/Y') : '') : null,
            'Quy tắc chấm điểm' => $framework->scoringRuleVersion ? trim($framework->scoringRuleVersion->family?->name . ' ' . $framework->scoringRuleVersion->version_number) : null,
            'Người gửi duyệt' => $framework->submitter ? $framework->submitter->name . ', ' . $framework->submitted_at->format('d/m/Y H:i') : null,
            'Người duyệt'     => $framework->approver ? $framework->approver->name . ', ' . $framework->approved_at->format('d/m/Y H:i') : null,
            'Thay bằng'       => $framework->replaced_by_code,
        ] as $label => $value)
        @if ($value)<div><dt class="text-xs text-base-content/70">{{ $label }}</dt><dd>{{ $value }}</dd></div>@endif
        @endforeach
    </dl>
    @endif

    @if ($editable)
    <div class="border-t border-base-200 pt-3 text-sm">
        @if ($missing)
        <p>Cần bổ sung trước khi gửi duyệt:</p>
        <ul class="list-disc list-inside">@foreach ($missing as $item)<li>{{ $item }}</li>@endforeach</ul>
        @else
        <form method="POST" action="{{ route('backend.competency-frameworks.submit', $framework) }}" onsubmit="return confirm('Gửi duyệt khung này? Trong lúc chờ duyệt sẽ không sửa được.')">@csrf
            <button class="btn btn-primary btn-sm">Gửi duyệt</button></form>
        @endif
    </div>
    @elseif ($framework->status === Status::InReview)
    <div class="border-t border-base-200 pt-3 text-sm">
        @can('approve', $framework)
        <div class="flex flex-wrap items-end gap-3">
            @if ($framework->submitted_by === auth()->id())
            <p>Bạn là người gửi nên cần người khác duyệt.</p>
            @else
            <form method="POST" action="{{ route('backend.competency-frameworks.approve', $framework) }}" onsubmit="return confirm('Duyệt khung này? Khung sẽ được công bố, không sửa được nữa và thay phiên bản đang hiệu lực cùng mã.')">@csrf
                <button class="btn btn-primary btn-sm">Duyệt, công bố</button></form>
            @endif
            <form method="POST" action="{{ route('backend.competency-frameworks.return', $framework) }}" class="flex flex-wrap items-end gap-2 grow">@csrf
                <label class="flex flex-col grow"><span class="text-xs font-medium mb-1">Lý do trả lại</span>
                    <input name="reason" required maxlength="500" class="input input-bordered input-sm w-full"></label>
                <button class="btn btn-outline btn-sm">Trả lại</button></form>
        </div>
        @else
        <p>Đang chờ người có quyền duyệt xem xét.</p>
        @endcan
    </div>
    @endif
</div></div>
