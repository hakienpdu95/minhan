{{-- Bản nháp: danh sách việc cần làm trước khi gửi duyệt, chỉ nút của bước kế tiếp được tô đậm. Bản khác: thông tin ban hành và phần duyệt. --}}
@php
    use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus as Status;
    $period = $framework->effective_from ? 'Từ ' . $framework->effective_from->format('d/m/Y') . ($framework->effective_to ? ' đến ' . $framework->effective_to->format('d/m/Y') : '') : null;
    $facts  = array_filter([
        'Căn cứ ban hành'   => $framework->legal_basis,
        'Hiệu lực'          => $framework->status === Status::Active ? null : $period, // đang hiệu lực thì đã nói ở dòng đầu
        'Mô tả'             => $framework->description,
        'Gửi duyệt'         => $framework->submitter ? $framework->submitter->name . ', ' . $framework->submitted_at->format('d/m/Y H:i') : null,
        'Duyệt'             => $framework->approver ? $framework->approver->name . ', ' . $framework->approved_at->format('d/m/Y H:i') : null,
        'Thay bằng'         => $framework->replaced_by_code,
    ]);
    $has      = fn (string ...$keys) => array_intersect_key($missing, array_flip($keys));
    $infoGap  = $has('legal_basis', 'effective_from');
    $listGap  = $has('standards', 'definition', 'levels');
    // Bước kế tiếp: mục bắt buộc còn thiếu đầu tiên; đủ hết thì là gửi duyệt.
    $next     = $infoGap ? 'info' : ($listGap ? 'list' : 'submit');
    $button   = fn (string $step) => 'btn btn-sm w-full sm:w-40 ' . ($next === $step ? 'btn-primary' : 'btn-outline');
    $total    = $framework->framework_competencies_count;
@endphp
@if ($framework->returned_reason && ($editable || $framework->status === Status::InReview))
<p class="alert alert-warning py-2 px-4 mb-4 text-sm block">Bị trả lại {{ $framework->returned_at->format('d/m/Y') }}: {{ $framework->returned_reason }}</p>
@endif
@if ($editable)
<section class="card bg-base-100 border border-base-200 mb-4" aria-label="Việc cần làm trước khi gửi duyệt"><div class="card-body p-4 sm:p-6 gap-0 text-sm">
    <div x-show="! info">
        <h2 class="font-semibold text-lg mb-1">Việc cần làm trước khi gửi duyệt</h2>
        <ol class="divide-y divide-base-200">
            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                <div class="grow basis-60 min-w-0"><h3 class="font-medium">1. Thông tin ban hành</h3>
                    @if ($infoGap)<p class="text-error">{{ implode(' ', $infoGap) }}</p>@endif
                    <p class="text-base-content/70 break-words">{{ implode('. ', array_filter([$framework->legal_basis, $period])) }}</p></div>
                <button type="button" class="{{ $button('info') }}" @click="info = true">{{ $infoGap ? 'Điền thông tin' : 'Sửa' }}</button>
            </li>
            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                <div class="grow basis-60 min-w-0"><h3 class="font-medium">2. Bộ chuẩn và định nghĩa</h3>
                    @forelse ($listGap as $text)<p class="text-error">{{ $text }}</p>@empty<p class="text-base-content/70">Cả {{ $total }} Bộ chuẩn đã có định nghĩa.</p>@endforelse
                    @if ($unscored->isNotEmpty() && ! isset($listGap['standards']))<p class="text-base-content/70">{{ $unscored->count() }}/{{ $total }} chưa có tiêu chí: vẫn gửi duyệt được, nhưng chưa giao đánh giá được. <a class="link text-base-content" href="{{ route('backend.competency-frameworks.import', ['framework' => $framework->id]) }}">Bổ sung bằng file</a></p>@endif</div>
                @if (isset($listGap['standards']))
                <button type="button" class="{{ $button('list') }}" @click="adding = true; $nextTick(() => $refs.add.scrollIntoView({ block: 'center' }))">Thêm Bộ chuẩn</button>
                @elseif (isset($listGap['definition']) && $todo->isNotEmpty())
                <button type="button" class="{{ $button('list') }}" @click="write(@js($todo->first()))">Viết định nghĩa</button>
                @elseif (isset($listGap['definition']))
                <a class="{{ $button('list') }}" href="{{ route('backend.competency-frameworks.edit', $framework) }}">Xem tất cả</a>
                @endif
            </li>
            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 pt-3">
                <div class="grow basis-60 min-w-0"><h3 class="font-medium">3. Gửi duyệt</h3>
                    <p class="text-base-content/70">{{ $missing ? 'Làm xong ' . implode(' và ', array_filter([$infoGap ? 'mục 1' : null, $listGap ? 'mục 2' : null])) . ' thì gửi được.' : 'Người duyệt phải khác người gửi. Trong lúc chờ duyệt không sửa được.' }}</p></div>
                <form method="POST" action="{{ route('backend.competency-frameworks.submit', $framework) }}" class="w-full sm:w-auto" onsubmit="return confirm('Gửi duyệt khung này? Trong lúc chờ duyệt sẽ không sửa được.')">@csrf
                    <button class="{{ $button('submit') }}" @disabled($missing)>Gửi duyệt</button></form>
            </li>
        </ol>
    </div>
        <h2 x-show="info" x-cloak class="font-semibold text-lg mb-3">Thông tin ban hành</h2>
        <form x-show="info" x-cloak method="POST" action="{{ route('backend.competency-frameworks.update', $framework) }}" class="grid gap-3 sm:grid-cols-2">
            @csrf @method('PUT')
            @if ($owners)<div class="sm:col-span-2 min-w-0">@include('competencyframework::competency-frameworks._owner', ['id' => 'owner', 'value' => old('owner', $framework->organization_id ?? $framework::SHARED), 'required' => true, 'hint' => 'Gửi duyệt xong thì không đổi được.'])</div>@endif
            <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Tên khung</span>
                <input name="name" value="{{ $adding ? $framework->name : old('name', $framework->name) }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Căn cứ ban hành</span>
                <input name="legal_basis" value="{{ old('legal_basis', $framework->legal_basis) }}" maxlength="500" placeholder="Số, ngày quyết định" class="input input-bordered input-sm w-full"></label>
            @foreach (['effective_from' => 'Hiệu lực từ', 'effective_to' => 'Đến ngày (nếu có)'] as $field => $label)
            <div class="flex flex-col"><span class="flex justify-between text-xs mb-1"><span class="font-medium">{{ $label }}</span>
                <button type="button" class="link" @click="$refs.{{ $field }}._flatpickr.clear()" aria-label="Bỏ ngày: {{ $label }}">Bỏ ngày</button></span>
                <input x-ref="{{ $field }}" name="{{ $field }}" value="{{ old($field, $framework->$field?->toDateString()) }}" aria-label="{{ $label }}" placeholder="Chọn ngày" class="input input-bordered input-sm w-full fp-init"></div>
            @endforeach
            <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Mô tả</span>
                <textarea name="description" rows="3" maxlength="5000" class="textarea textarea-bordered textarea-sm w-full">{{ old('description', $framework->description) }}</textarea></label>
            <div class="sm:col-span-2 flex justify-end gap-2">
                <button type="button" class="btn btn-ghost btn-sm" @click="info = false">Hủy</button>
                <button class="btn btn-primary btn-sm">Lưu thông tin</button>
            </div>
        </form>
</div></section>
@else
@php
    $used  = $usage->profiles ? "{$usage->profiles} hồ sơ vị trí đang dùng" : 'chưa có hồ sơ vị trí nào dùng';
    $state = $framework->status === Status::Active && $period ? 'Đang hiệu lực ' . mb_lcfirst($period) : $framework->status->label();
@endphp
<div @class(['grid gap-4 mb-4', 'lg:grid-cols-3' => $framework->status === Status::InReview])>
    <section class="card bg-base-100 border border-base-200 border-l-4 {{ $framework->status !== Status::Active ? 'border-l-base-300' : ($unscored->isEmpty() ? 'border-l-success' : 'border-l-warning') }} p-5 lg:col-span-2 text-sm" aria-label="Tình trạng">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 grow basis-80">
                <p class="text-lg font-semibold">{{ $state }}, {{ $used }}.</p>
                @if ($unscored->isNotEmpty())<p class="mt-1">{{ $unscored->count() === $total ? ($total > 1 ? "Cả {$total} Bộ chuẩn" : 'Bộ chuẩn duy nhất') : "{$unscored->count()}/{$total} Bộ chuẩn" }} chưa có tiêu chí nên chưa giao đánh giá được.{{ $canUpdate && $framework->status === Status::Active ? ' Tạo phiên bản mới, rồi bổ sung tiêu chí bằng file.' : '' }}</p>@endif
            </div>
            @if ($canUpdate)<button type="button" class="btn btn-sm {{ $framework->status === Status::Active && $unscored->isNotEmpty() ? 'btn-primary' : 'btn-outline' }}" onclick="document.getElementById('new-version').showModal()">Tạo phiên bản mới</button>@endif
        </div>
        @if ($facts)
        <dl class="grid sm:grid-cols-[9rem_1fr] gap-x-4 gap-y-1 mt-3">
            @foreach ($facts as $label => $value)
            <dt class="text-base-content/70">{{ $label }}</dt><dd class="max-w-4xl mb-2 sm:mb-0 wrap-anywhere">{{ $value }}</dd>
            @endforeach
        </dl>
        @endif
    </section>
    @if ($framework->status === Status::InReview)
    <section class="card bg-base-100 border border-base-200" aria-label="Duyệt khung"><div class="card-body p-4 sm:p-6 gap-3 text-sm">
        <h2 class="font-semibold text-lg">Duyệt khung</h2>
        @can('approve', $framework)
        @if ($framework->submitted_by === auth()->id())
        <p>Bạn là người gửi nên cần người khác duyệt.</p>
        @elseif ($framework->effective_from->isAfter(today()))
        <p>Khung có hiệu lực từ {{ $framework->effective_from->format('d/m/Y') }}, đến ngày đó mới duyệt được.</p>
        @else
        <form method="POST" action="{{ route('backend.competency-frameworks.approve', $framework) }}" onsubmit="return confirm('Duyệt khung này? Khung sẽ được công bố, không sửa được nữa và thay phiên bản đang hiệu lực cùng mã.')">@csrf
            <button class="btn btn-primary btn-sm">Duyệt, công bố</button></form>
        @endif
        <form method="POST" action="{{ route('backend.competency-frameworks.return', $framework) }}" class="flex items-end gap-2">@csrf
            <label class="flex flex-col grow min-w-0"><span class="text-xs font-medium mb-1">Lý do trả lại</span>
                <input name="reason" required maxlength="500" class="input input-bordered input-sm w-full"></label>
            <button class="btn btn-outline btn-sm">Trả lại</button></form>
        @else
        <p>Đang chờ người có quyền duyệt xem xét.</p>
        @endcan
    </div></section>
    @endif
</div>
@endif
