@extends('layouts.backend')
@section('title', 'Nộp minh chứng năng lực')

@php
    $fixedOrganization = $organizations->count() === 1 ? $organizations->first() : null;
    $maySubmit         = $consented->isNotEmpty() || $ownersWithConsent !== [];
    $category          = old('evidence_category', $resubmitOf?->evidence_category->value);
    $source            = old('source_category', $resubmitOf?->source->source_category->value);
@endphp

@section('content')
<div class="max-w-3xl">

<div class="flex items-start justify-between gap-4 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Nộp minh chứng năng lực</h1>
        <p class="text-sm text-base-content/70 mt-1">Minh chứng cho thấy bạn làm được việc ở mức nào, là căn cứ để chấm năng lực theo vị trí đang giữ.</p>
        <p class="text-sm text-base-content/70 mt-1">Sau khi nộp: hệ thống kiểm tra tệp, người xác minh của đơn vị duyệt, rồi người đánh giá mới dùng để chấm.</p>
    </div>
    <a href="{{ route('backend.evidences.index') }}" class="btn btn-ghost btn-sm shrink-0">Quay lại</a>
</div>

@if (session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif
@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">
    <div>
        <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        <p class="mt-1">Tệp đã chọn không được giữ lại, hãy chọn lại tệp.</p>
    </div>
</div>
@endif

@if ($resubmitOf)
<div class="alert alert-warning py-3 px-4 mb-4 text-sm">
    <div>
        <p class="font-semibold">Nộp lại cho "{{ $resubmitOf->title }}"</p>
        @if ($reason = $resubmitOf->stateTransitions()->latest('transitioned_at')->first()?->transition_reason)<p class="mt-1">Lý do bản cũ không dùng được: {{ $reason }}</p>@endif
        <p class="mt-1">Bản cũ vẫn được giữ trong lịch sử.</p>
    </div>
</div>
@endif

@if (! $maySubmit)
<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="card-body">
        @if ($organizations->isEmpty())
        <h2 class="font-semibold">Chưa nộp được: bạn chưa thuộc đơn vị nào</h2>
        <p class="text-sm">Minh chứng luôn nộp cho một đơn vị. Hãy đề nghị đơn vị thêm bạn làm thành viên.</p>
        @else
        <h2 class="font-semibold">Chưa nộp được: chưa có đồng ý của bạn</h2>
        <p class="text-sm">{{ $organizations->pluck('name')->join(', ', ' và ') }} chỉ được dùng thông tin năng lực khi bạn đã đồng ý. Bạn đồng ý được ngay trên hệ thống, hoặc ký phiếu giấy với người phụ trách của đơn vị.</p>
        <div><a href="{{ route('backend.my-consents.index') }}" class="btn btn-primary btn-sm">Đọc và đồng ý</a></div>
        @endif
    </div>
</div>
@else
<form method="POST" action="{{ route('backend.evidences.store') }}" enctype="multipart/form-data"
      x-data="evidenceForm({{ Js::from(['guide' => $guide, 'person' => old('person_id', request('person_id')) ?? '', 'organization' => old('organization_id') ?? $consented->first()?->id ?? '', 'staffOrganization' => auth()->user()->current_organization_id, 'criterion' => old('criterion_id', request('criterion_id')) ?? '']) }})">
    @csrf
    @if ($resubmitOf)<input type="hidden" name="resubmitted_from_evidence_id" value="{{ $resubmitOf->id }}">@endif

    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body space-y-5">
            <p class="alert alert-warning py-2 px-3 text-sm block"><strong>Chỉ nộp tệp giả lập.</strong> Hệ thống chưa nhận dữ liệu thật: không nộp giấy tờ, ảnh, chữ ký hay số định danh của người có thật.</p>

            @if ($onBehalfOf !== null)
            <div>
                <label for="person_id" class="block font-medium text-sm mb-1.5">Nộp cho ai</label>
                <select id="person_id" name="person_id" x-model="person" class="select select-bordered select-sm w-full ts-init" @required($consented->isEmpty())>
                    <option value="">{{ $consented->isEmpty() ? 'Chọn người' : 'Của tôi' }}</option>
                    @foreach ($onBehalfOf as $owner)<option value="{{ $owner->id }}" @selected(old('person_id', request('person_id')) === $owner->id) @disabled(! in_array($owner->id, $ownersWithConsent, true))>{{ $owner->full_name }}{{ in_array($owner->id, $ownersWithConsent, true) ? '' : ' (chưa đồng ý)' }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-base-content/70">Người nộp thay không được xác minh minh chứng đó.</p>
            </div>
            @endif

            <div @if ($onBehalfOf !== null) x-show="person === ''" @endif>
                @if ($fixedOrganization)
                <p class="text-sm">Đơn vị nhận: <strong>{{ $fixedOrganization->name }}</strong></p>
                <input type="hidden" name="organization_id" value="{{ $fixedOrganization->id }}">
                @elseif ($organizations->isNotEmpty())
                <label for="organization_id" class="block font-medium text-sm mb-1.5">Đơn vị nhận</label>
                <select id="organization_id" name="organization_id" x-model="organization" class="select select-bordered select-sm w-full ts-init">
                    @foreach ($organizations as $item)<option value="{{ $item->id }}" @disabled(! $consented->contains($item))>{{ $item->name }}{{ $consented->contains($item) ? '' : ' (bạn chưa đồng ý)' }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-base-content/70">Chỉ đơn vị này thấy và dùng được. Muốn dùng ở nơi khác thì nộp thêm một lần.</p>
                @endif
            </div>

            <div>
                <label for="criterion_id" class="block font-medium text-sm mb-1.5">Chứng minh cho năng lực nào</label>
                <template x-if="profile">
                    <div>
                        <select id="criterion_id" name="criterion_id" class="w-full" x-init="$nextTick(() => fill($el)); $watch('profile', () => fill($el))"></select>
                        <p class="mt-1 text-xs text-base-content/70">Theo yêu cầu của vị trí <span x-text="profile.position"></span><span x-show="chosen">, năng lực <strong x-text="chosen?.name"></strong></span>. Người xác minh sẽ xác nhận lại.</p>
                        <div x-show="picked?.signs.length" class="mt-2 text-sm">
                            <p class="font-medium">Tệp nên cho thấy người này</p>
                            <ul class="list-disc list-inside mt-1"><template x-for="text in picked?.signs ?? []" :key="text"><li x-text="text"></li></template></ul>
                        </div>
                        <div x-show="suggestions.length" class="mt-2 rounded-lg bg-base-200 p-3 text-sm">
                            <p class="font-medium">Nên nộp một trong các loại sau cho năng lực <span x-text="chosen?.name"></span></p>
                            <ul class="list-disc list-inside mt-1"><template x-for="text in suggestions" :key="text"><li x-text="text"></li></template></ul>
                        </div>
                    </div>
                </template>
                <p x-show="! profile" class="text-sm text-base-content/70">Vị trí này chưa có yêu cầu năng lực đang hiệu lực. Vẫn nộp được, người xác minh sẽ gắn năng lực sau.</p>
            </div>

            <div>
                <label for="title" class="block font-medium text-sm mb-1.5">Tên minh chứng <span class="text-error">*</span></label>
                <input id="title" type="text" name="title" value="{{ old('title', $resubmitOf?->title) }}" maxlength="255" required
                       class="input input-bordered input-sm w-full @error('title') input-error @enderror" placeholder="VD: Bảng kiểm kê kho quý 3/2026 do tôi lập">
            </div>

            <div>
                <label for="description" class="block font-medium text-sm mb-1.5">Minh chứng này cho thấy điều gì <span class="text-error">*</span></label>
                <textarea id="description" name="description" rows="3" maxlength="2000" required class="textarea textarea-bordered textarea-sm w-full @error('description') textarea-error @enderror"
                          placeholder="VD: Tôi tự lập bảng kiểm kê 320 mặt hàng, phát hiện 6 mặt hàng lệch và đã báo thủ kho điều chỉnh.">{{ old('description', $resubmitOf?->description) }}</textarea>
                <p class="mt-1 text-xs text-base-content/70">Đã làm việc gì, khi nào, kết quả ra sao. Người xác minh và người chấm đọc phần này trước khi mở tệp.</p>
            </div>

            @foreach (['evidence_category' => ['Loại minh chứng', $categories, $category], 'source_category' => ['Ai xác nhận nội dung', $sources, $source]] as $field => [$legend, $options, $chosen])
            <fieldset>
                <legend class="font-medium text-sm mb-1.5">{{ $legend }} <span class="text-error">*</span></legend>
                <div class="grid sm:grid-cols-2 gap-2">
                    @foreach ($options as $option)
                    <label class="flex items-start gap-2.5 rounded-lg border border-base-300 p-3 cursor-pointer has-[:checked]:border-primary has-[:checked]:bg-primary/5">
                        <input type="radio" name="{{ $field }}" value="{{ $option->value }}" class="radio radio-sm radio-primary mt-0.5" required @checked($chosen === $option->value)>
                        <span class="text-sm"><span class="font-medium">{{ $option->label() }}</span><span class="block text-base-content/70">{{ $option->hint() }}</span></span>
                    </label>
                    @endforeach
                </div>
            </fieldset>
            @endforeach

            <div>
                <label for="evidence-files" class="block font-medium text-sm mb-1.5">Tệp <span class="text-error">*</span></label>
                <input type="file" id="evidence-files" name="files[]" multiple accept="{{ \Modules\Evidence\Support\AllowedMimeTypes::EXTENSIONS }}">
                <p class="mt-1 text-xs text-base-content/70">{{ \Modules\Evidence\Support\AllowedMimeTypes::LABEL }}. Tối đa 10 tệp, mỗi tệp 50 MB.</p>
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2 mt-4">
        <a href="{{ route('backend.evidences.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
        <button type="submit" class="btn btn-primary btn-sm">Nộp minh chứng</button>
    </div>
</form>
@endif

</div>
@endsection

@if ($maySubmit)
@push('styles')
@vite(['Modules/Evidence/resources/assets/sass/evidence.scss'], 'build/backend')
@endpush
<x-form-widgets />
@push('scripts')
@vite(['resources/js/modules/filepond.js'], 'build/backend')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('evidenceForm', ({ guide, person, organization, staffOrganization, criterion }) => ({
        person, organization, criterion,
        get profile() {
            const unit = this.person === '' ? this.organization : staffOrganization;
            return guide.profiles[guide.targets[`${this.person}|${unit}`]] ?? null;
        },
        get chosen() {
            return this.profile?.competencies.find((c) => c.criteria.some((i) => i.id === this.criterion)) ?? null;
        },
        get suggestions() {
            return this.picked?.suggestions ?? [];
        },
        get picked() {
            return this.chosen?.criteria.find((i) => i.id === this.criterion) ?? null;
        },
        // Danh sách đổi theo người và đơn vị nên dựng lại ô chọn mỗi lần đổi vị trí.
        fill(el) {
            const groups = this.profile?.competencies ?? [];
            if (! groups.some((g) => g.criteria.some((c) => c.id === this.criterion))) this.criterion = '';
            el.tomselect?.destroy();
            el.innerHTML = '<option value=""></option>';
            window.createTs(el, {
                placeholder: 'Chưa rõ, để người xác minh chọn',
                options: groups.flatMap((g) => g.criteria.map((c) => ({ value: c.id, text: c.label, group: g.name }))),
                optgroups: groups.map((g) => ({ value: g.name, label: g.name })),
                optgroupField: 'group', lockOptgroupOrder: true, searchField: ['text', 'group'],
                items: this.criterion ? [this.criterion] : [],
                onChange: (value) => { this.criterion = value; },
            });
        },
    }));
});
document.addEventListener('DOMContentLoaded', () => {
    window.initFilePond('#evidence-files', {
        maxFiles: 10,
        maxFileSize: '50MB',
        storeAsFile: true,
        labelIdle: 'Kéo thả tệp vào đây hoặc <span class="filepond--label-action">chọn tệp</span>',
    });
});
</script>
@endpush
@endif
