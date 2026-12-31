@extends('layouts.backend')
@section('title', $cycle->name)
@section('crumb', $cycle->name)

@section('content')
@php
    use App\Support\TwinConsent;
    use Modules\Appraisal\Enums\AppraisalFormStatus as FormStatus;
    use Modules\Appraisal\Enums\AssessmentMethod as Method;

    $lacking  = $scored->where('group', 'gap')->count();
    $ready    = $candidates->whereNull('blocked');
    $blocked  = $candidates->whereNotNull('blocked')->groupBy('blocked');
    $weight   = fn (Method $m) => match (true) {
        $shares === null             => null,
        $shares[$m->value] == 0      => 'Chỉ để tham khảo, không tính vào cấp.',
        default                      => 'Chiếm ' . round($shares[$m->value] * 100) . '% kết quả khi đủ các nguồn chấm.',
    };
    $dates    = $cycle->start_date->format('d/m/Y') . ($cycle->end_date ? ' đến ' . $cycle->end_date->format('d/m/Y') : '');
    $latest   = $cycle->end_date?->format('Y-m-d');
    $editing  = $errors->hasAny(['name', 'start_date', 'end_date']) || old('_method') === 'PUT';
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div class="max-w-3xl">
        <h1 class="text-2xl font-bold text-base-content">{{ $cycle->name }} <span class="badge badge-sm {{ $cycle->status->badgeClass() }} align-middle">{{ $cycle->status->label() }}</span></h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $cycle->organization->name }} · {{ $dates }} · {{ $progress->timeLeft() }}</p>
        @if ($cycle->training_order_id)
        <p class="text-sm mt-1">Đánh giá lại sau đào tạo, mỗi phiếu chỉ chấm các năng lực đã học. <a href="{{ route('backend.training-orders.show', $cycle->training_order_id) }}" class="link">Mở đơn đào tạo</a></p>
        @endif
    </div>
    <a href="{{ route('backend.appraisal-cycles.index') }}" class="btn btn-ghost btn-sm">Về danh sách đợt</a>
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif
@if ($errors->any())
<div class="alert alert-error py-2 px-4 mb-4 text-sm"><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<section class="card bg-base-100 border border-base-200 border-l-4 {{ ['success' => 'border-l-success', 'warning' => 'border-l-warning', 'error' => 'border-l-error', 'info' => 'border-l-info'][$progress->tone()] }} p-5 mb-4" aria-label="Tình trạng đợt">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-lg font-semibold">{{ $progress->next() }}</p>
            <p class="text-sm mt-1">
                @if ($scored->isNotEmpty())
                <strong>Kết quả hiện tại:</strong> {{ $lacking ? "{$lacking} trên {$scored->count()} người còn dưới cấp vị trí cần" : "{$scored->count()} người có kết quả, chưa thấy ai dưới cấp vị trí cần" }}.
                @else
                Đợt này cho biết từng người đang ở cấp nào so với yêu cầu của vị trí, làm căn cứ chọn người đi đào tạo.
                @endif
            </p>
        </div>
        @if ($scored->isNotEmpty() && $resultsUrl)<a href="{{ $resultsUrl }}" class="btn btn-sm {{ $progress->isFinished() ? 'btn-primary' : '' }}">Bản sao số của đợt</a>@endif
    </div>
    <x-work-steps :steps="$progress->steps($scored->count())" label="Các bước của đợt" />
    <div class="mt-4 empty:hidden">@include('appraisal::cycles._progress')</div>
</section>

@if ($cycle->training_order_id === null)
<details class="card bg-base-100 border border-base-200 mb-4" @if ($progress->total === 0 || old('subject_person_ids') || old('due_date')) open @endif>
    <summary class="p-5 cursor-pointer font-semibold">Giao việc chấm <span class="font-normal text-sm text-base-content/70">Chọn nhiều người một lần. Yêu cầu và tiêu chí lấy theo vị trí từng người đang giữ.</span></summary>
    <form method="POST" action="{{ route('backend.appraisal-cycles.assignments.store', $cycle) }}" class="px-5 pb-5 space-y-5">
        @csrf
        @if ($ready->isEmpty())
        <p class="text-sm">Chưa giao được cho ai. Xử lý các phần dưới đây trước.</p>
        @else
        <div>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                <label for="subject_person_ids" class="font-semibold text-sm">1. Người được đánh giá</label>
                <button type="button" class="btn btn-ghost btn-xs" onclick="const s = document.getElementById('subject_person_ids').tomselect; s.setValue(Object.keys(s.options))">Chọn cả {{ $ready->count() }} người</button>
            </div>
            <select id="subject_person_ids" name="subject_person_ids[]" multiple required class="ts-init w-full" data-ts-placeholder="Gõ tên hoặc vị trí">
                @foreach ($ready as $person)
                <option value="{{ $person->id }}" @selected(in_array($person->id, (array) old('subject_person_ids'), true))>{{ $person->name }}, {{ $person->position }}</option>
                @endforeach
            </select>
        </div>

        <fieldset>
            <legend class="font-semibold text-sm mb-1.5">2. Người chấm <span class="font-normal text-base-content/70">Chọn ít nhất một nguồn, mỗi nguồn là một phiếu riêng</span></legend>
            <div class="grid md:grid-cols-3 gap-4 text-sm">
                @foreach (['manager_person_id' => Method::Manager, 'expert_person_id' => Method::Expert] as $field => $method)
                <div class="border border-base-200 rounded-lg p-3">
                    <label for="{{ $field }}" class="font-semibold">{{ $method->label() }}</label>
                    <p class="text-base-content/70 mb-2">{{ $method->hint() }} {{ $weight($method) }}</p>
                    <select id="{{ $field }}" name="{{ $field }}" class="ts-init w-full">
                        <option value="">Không dùng nguồn này</option>
                        @foreach ($assessors as $id => $name)<option value="{{ $id }}" @selected(old($field) === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                @endforeach
                <div class="border border-base-200 rounded-lg p-3">
                    <span class="font-semibold">{{ Method::Self->label() }}</span>
                    <p class="text-base-content/70 mb-2">{{ Method::Self->hint() }} {{ $weight(Method::Self) }}</p>
                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="self" value="1" class="checkbox checkbox-sm" @checked(old('self'))> Yêu cầu tự đánh giá</label>
                </div>
            </div>
            @if ($assessors->isEmpty())<p class="text-sm text-error mt-2">Đơn vị chưa có tài khoản nào có quyền chấm phiếu.</p>@endif
        </fieldset>

        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <label for="due_date" class="block font-semibold text-sm mb-1.5">3. Hạn nộp phiếu</label>
                <input id="due_date" name="due_date" value="{{ old('due_date', $latest) }}" required data-min-date="{{ $cycle->start_date->format('Y-m-d') }}" @if ($latest) data-max-date="{{ $latest }}" @endif class="input input-bordered input-sm w-44 fp-init">
                <p class="text-xs text-base-content/70 mt-1">Trong thời gian của đợt, {{ $dates }}.</p>
            </div>
            <button class="btn btn-primary btn-sm">Giao việc chấm</button>
        </div>
        @endif

        @if ($blocked->isNotEmpty())
        <details class="text-sm" @if ($ready->isEmpty()) open @endif>
            <summary class="cursor-pointer w-fit link">{{ $blocked->flatten(1)->count() }} người chưa giao được, vì sao?</summary>
            <ul class="mt-2 space-y-1">
                @foreach ($blocked as $reason => $group)
                <li><strong>{{ $reason }} ({{ $group->count() }}):</strong> {{ $group->take(8)->pluck('name')->join(', ') }}{{ $group->count() > 8 ? ' và ' . $group->count() - 8 . ' người khác' : '' }}</li>
                @endforeach
            </ul>
        </details>
        @endif
    </form>
</details>
@endif

@if ($people->isNotEmpty())
<section class="card bg-base-100 border border-base-200 mb-4" aria-labelledby="people">
    <div class="p-5 pb-3">
        <h2 id="people" class="font-semibold">Từng người trong đợt</h2>
        <p class="text-sm text-base-content/70">Người còn phiếu quá hạn hoặc chưa nộp đứng trước. Mở phiếu để xem căn cứ chấm, chốt hoặc hủy.</p>
    </div>
    <div class="overflow-x-auto border-t border-base-200">
        <table class="table table-sm">
            <thead><tr><th>Người được đánh giá</th><th class="min-w-96">Phiếu chấm</th><th>So với yêu cầu vị trí</th></tr></thead>
            <tbody>
                @foreach ($people as $personId => $own)
                @php
                    $agreed = in_array($personId, $consented, true);
                    $hidden = $cycle->training_order_id && ! $agreed;
                    $result = $results[$personId] ?? null;
                    $closed = $own->contains(fn ($a) => $a->form?->status === FormStatus::Completed);
                @endphp
                <tr class="align-top">
                    <td><strong>{{ $hidden ? 'Học viên đã rút đồng ý' : $own[0]->subject->full_name }}</strong><span class="block text-xs text-base-content/70">{{ $own[0]->roleProfile?->positionName() }}</span></td>
                    <td>
                        <ul class="space-y-1.5">
                            @foreach ($own as $task)
                            @php $state = $task->form?->status; @endphp
                            <li class="flex flex-wrap items-center gap-x-2 whitespace-nowrap">
                                <span class="badge badge-sm {{ $task->isOverdue() ? 'badge-error' : ($state?->badgeClass() ?? 'badge-ghost') }}">{{ $task->isOverdue() ? 'Quá hạn' : ($task->isOpen() ? 'Chưa nộp' : ($state === FormStatus::Submitted ? 'Chờ chốt' : $state->label())) }}</span>
                                <span>{{ $task->assessment_method->label() }}{{ $task->isSelfAssessment() ? '' : ': ' . $task->assessor->full_name }}</span>
                                @if ($task->isOpen() && $task->due_date)<span class="text-xs text-base-content/70">hạn {{ $task->due_date->format('d/m/Y') }}</span>@endif
                                @if ($task->form)<a href="{{ route('backend.appraisal-forms.show', $task->form) }}" class="link text-xs">{{ $state === FormStatus::Submitted ? 'Xem và chốt' : 'Mở phiếu' }}</a>@endif
                                @if ($state !== FormStatus::Completed && ! $cycle->training_order_id)
                                <form method="POST" action="{{ route('backend.appraisal-cycles.assignments.destroy', [$cycle, $task]) }}" onsubmit="return confirm('Gỡ phiếu này khỏi đợt? Điểm đã chấm trong phiếu sẽ không dùng nữa.')">@csrf @method('DELETE')<button class="link text-xs text-error" aria-label="Gỡ phiếu {{ $task->assessment_method->label() }} của {{ $hidden ? 'học viên' : $own[0]->subject->full_name }}">Gỡ</button></form>
                                @endif
                            </li>
                            @endforeach
                        </ul>
                    </td>
                    <td>
                        @if (! $agreed)
                        <span class="text-base-content/70">Đã rút đồng ý, không hiện kết quả</span>
                        @elseif ($result)
                        <p>{{ $closed ? '' : 'Kết quả từ đợt trước: ' }}{{ $result->required ? ($closed ? 'Đạt' : 'đạt') . " {$result->met}/{$result->required} năng lực vị trí cần" : 'Có kết quả, chưa có yêu cầu để so' }}</p>
                        @if ($result->gaps->isNotEmpty())<p class="text-xs text-base-content/70">Còn thiếu: {{ $result->gaps->take(2)->map(fn ($i) => "{$i->name} ({$i->label}, cần L{$i->target})")->join('; ') }}{{ $result->gaps->count() > 2 ? ' và ' . $result->gaps->count() - 2 . ' năng lực khác' : '' }}</p>@endif
                        <p class="flex gap-3 text-xs mt-0.5">
                            @if ($resultsUrl)<a href="{{ route('backend.twin.nodes.show', $result->firstNodeId) }}" class="link" aria-label="Xem Bản sao số của {{ $own[0]->subject->full_name }}">Bản sao số</a>@endif
                            @if ($closed)<a href="{{ route('backend.appraisal-cycles.subjects.show', [$cycle, $personId]) }}" class="link">So điểm các nguồn</a>@endif
                        </p>
                        @elseif ($closed)
                        <span>Chờ quản lý hoặc chuyên gia chấm</span> <a href="{{ route('backend.appraisal-cycles.subjects.show', [$cycle, $personId]) }}" class="link text-xs">Xem điểm tự đánh giá</a>
                        @else
                        <span class="text-base-content/70">Có sau khi chốt phiếu</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="p-4 empty:hidden">{{ $people->fragment('people')->links() }}</div>
</section>
@endif

@if ($unclear->isNotEmpty())
<section class="card bg-base-100 border border-base-200 p-5 mb-4" aria-labelledby="unclear">
    <h2 id="unclear" class="font-semibold">Năng lực người chấm chưa đủ căn cứ</h2>
    <p class="text-sm text-base-content/70">Cần thêm minh chứng cho các năng lực này rồi chấm lại.</p>
    <ul class="mt-2 text-sm space-y-1">@foreach ($unclear->take(5) as $name => $count)<li>{{ $name }}: <strong>{{ $count }}</strong> lượt chấm</li>@endforeach</ul>
</section>
@endif

<details class="card bg-base-100 border border-base-200" @if ($editing) open @endif>
    <summary class="p-5 cursor-pointer font-semibold">Sửa tên, thời gian hoặc xóa đợt</summary>
    <div class="px-5 pb-5">
        <form method="POST" action="{{ route('backend.appraisal-cycles.update', $cycle) }}" class="flex flex-wrap items-end gap-3">
            @csrf @method('PUT')
            <label class="flex flex-col grow min-w-60"><span class="text-sm font-semibold mb-1">Tên đợt</span><input name="name" value="{{ old('name', $cycle->name) }}" maxlength="255" required class="input input-bordered input-sm w-full"></label>
            <div class="flex flex-col"><label for="start_date" class="text-sm font-semibold mb-1">Bắt đầu</label><input id="start_date" name="start_date" value="{{ old('start_date', $cycle->start_date->format('Y-m-d')) }}" required class="input input-bordered input-sm w-36 fp-init"></div>
            <div class="flex flex-col"><label for="end_date" class="text-sm font-semibold mb-1">Kết thúc</label><input id="end_date" name="end_date" value="{{ old('end_date', $latest) }}" class="input input-bordered input-sm w-36 fp-init"></div>
            <button class="btn btn-sm">Lưu</button>
        </form>
        @if ($progress->completed === 0)
        <form method="POST" action="{{ route('backend.appraisal-cycles.destroy', $cycle) }}" class="mt-4" onsubmit="return confirm('Xóa đợt này cùng mọi phiếu chưa chốt?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-error">Xóa đợt</button></form>
        @else
        <p class="text-sm text-base-content/70 mt-3">Đợt có {{ $progress->completed }} phiếu đã chốt đang là căn cứ của Bản sao số nên không xóa được.</p>
        @endif
    </div>
</details>
@endsection

<x-form-widgets />

@push('styles')
    @vite(['Modules/Appraisal/resources/assets/sass/appraisal.scss'], 'build/backend')
@endpush
