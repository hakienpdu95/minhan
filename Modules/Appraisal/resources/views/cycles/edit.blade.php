@extends('layouts.backend')
@section('title', $cycle->name)
@section('crumb', $cycle->name)

@section('content')
@php
    use Modules\Appraisal\Enums\AssessmentMethod as Method;
    use Modules\Appraisal\Support\CyclePeople;
    use Modules\CompetencyFramework\Enums\ProficiencyScale;

    $lacking  = $scored->where('group', 'gap')->count();
    $ready    = $candidates->whereNull('blocked');
    $peoplePage = \App\Support\Navigation::link('backend.people.index', auth()->user()) !== null;
    $blocked  = $candidates->whereNotNull('blocked')->groupBy('blocked');
    $weight   = fn (Method $m) => match (true) {
        $shares === null        => null,
        $shares[$m->value] == 0 => 'chỉ tham khảo',
        default                 => 'chiếm ' . round($shares[$m->value] * 100) . '%',
    };
    $listed   = 12; // ít người thì hiện cả danh sách để tích, nhiều hơn thì gõ để tìm
    $latest   = $cycle->end_date?->format('Y-m-d');
    $dates    = $cycle->start_date->format('d/m/Y') . ($cycle->end_date ? ' đến ' . $cycle->end_date->format('d/m/Y') : '');
    $manual   = $cycle->training_order_id === null; // đợt đánh giá lại lấy người từ đơn đào tạo
    $panel    = match (true) {
        $errors->hasAny(['name', 'start_date', 'end_date']) || old('_method') === 'PUT' => 'edit',
        $manual && ($progress->total === 0 || old('subject_person_ids') || old('due_date')) => 'assign',
        default => '',
    };
    $link     = fn (array $change) => route('backend.appraisal-cycles.edit', [$cycle, ...array_filter([...request()->only('q', 'group', 'size'), ...$change])]);
@endphp

<div x-data="{ panel: '{{ $panel }}' }">
<div class="flex flex-wrap items-start justify-between gap-3 mt-3 mb-4">
    <div class="max-w-3xl">
        <h1 class="text-2xl font-bold text-base-content">{{ $cycle->name }} <span class="badge badge-sm {{ $cycle->status->badgeClass() }} align-middle">{{ $cycle->status->label() }}</span></h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $cycle->organization->name }} · {{ $dates }}{{ $progress->isFinished() ? '' : ' · ' . $progress->timeLeft() }}</p>
        @unless ($manual)
        <p class="text-sm mt-1">Đánh giá lại sau đào tạo, chỉ chấm năng lực đã học. <a href="{{ route('backend.training-orders.show', $cycle->training_order_id) }}" class="link">Mở đơn đào tạo</a></p>
        @endunless
    </div>
    <div class="flex flex-wrap gap-2">
        <button type="button" class="btn btn-ghost btn-sm" @click="panel = panel === 'edit' ? '' : 'edit'" x-bind:aria-expanded="panel === 'edit'" aria-controls="panel-edit">Sửa đợt</button>
        @if ($manual && $progress->total)
        <button type="button" class="btn btn-sm" @click="panel = panel === 'assign' ? '' : 'assign'" x-bind:aria-expanded="panel === 'assign'" aria-controls="panel-assign">Giao thêm</button>
        @endif
    </div>
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif
@if ($errors->any())
<div class="alert alert-error py-2 px-4 mb-4 text-sm"><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if ($progress->total + $progress->voided > 0 || ! $manual)
<section class="card bg-base-100 border border-base-200 border-l-4 {{ ['success' => 'border-l-success', 'warning' => 'border-l-warning', 'error' => 'border-l-error', 'info' => 'border-l-info'][$progress->tone()] }} p-5 mb-4" aria-label="Tình trạng đợt">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-lg font-semibold">
            @if ($progress->isFinished() && $scored->isNotEmpty())
            {{ $lacking ? "{$lacking} trên {$scored->count()} người còn thiếu năng lực so với vị trí" : "{$scored->count()} người có kết quả, không ai dưới mức vị trí cần" }}
            @else
            {{ $progress->next() }}
            @endif
        </p>
        @if ($scored->isNotEmpty())
        <div class="flex flex-wrap gap-2">
            @if ($resultsUrl)<a href="{{ $resultsUrl }}" class="btn btn-sm">Bản sao số của đợt</a>@endif
            @if ($summaryUrl && $lacking && $progress->isFinished())<a href="{{ $summaryUrl }}" class="btn btn-primary btn-sm">Tổng hợp khoảng cách</a>@endif
        </div>
        @endif
    </div>
    @unless ($progress->isFinished() || $progress->total === 0)<x-work-steps :steps="$progress->steps($scored->count())" label="Các bước của đợt" />@endunless
    @if ($unclear->isNotEmpty())
    <p class="text-sm mt-3"><strong>Năng lực người chấm chưa đủ căn cứ:</strong> {{ $unclear->take(5)->map(fn ($count, $name) => $count > 1 ? "{$name} ({$count} lượt)" : $name)->join(', ') }}{{ $unclear->count() > 5 ? ' và ' . $unclear->count() - 5 . ' năng lực khác' : '' }}. Cần thêm minh chứng rồi chấm lại.</p>
    @endif
</section>
@endif

<section id="panel-edit" x-show="panel === 'edit'" @if ($panel !== 'edit') style="display: none" @endif class="card bg-base-100 border border-base-200 p-5 mb-4" aria-label="Sửa đợt">

        <form method="POST" action="{{ route('backend.appraisal-cycles.update', $cycle) }}" class="flex flex-wrap items-end gap-3">
            @csrf @method('PUT')
            <label class="flex flex-col grow min-w-60"><span class="text-sm font-semibold mb-1">Tên đợt</span><input name="name" value="{{ old('name', $cycle->name) }}" maxlength="255" required class="input input-bordered input-sm w-full"></label>
            <div class="flex flex-col"><label for="start_date" class="text-sm font-semibold mb-1">Bắt đầu</label><input id="start_date" name="start_date" value="{{ old('start_date', $cycle->start_date->format('Y-m-d')) }}" required class="input input-bordered input-sm w-36 fp-init"></div>
            <div class="flex flex-col"><label for="end_date" class="text-sm font-semibold mb-1">Kết thúc</label><input id="end_date" name="end_date" value="{{ old('end_date', $latest) }}" class="input input-bordered input-sm w-36 fp-init"></div>
            <button class="btn btn-primary btn-sm">Lưu</button>
        </form>
        @if ($progress->completed === 0)
        <form method="POST" action="{{ route('backend.appraisal-cycles.destroy', $cycle) }}" class="mt-4" onsubmit="return confirm('Xóa đợt này cùng mọi phiếu chưa chốt?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-error">Xóa đợt</button></form>
        @else
        <p class="text-sm text-base-content/70 mt-3">Không xóa được vì đã có phiếu chốt vào Bản sao số.</p>
        @endif
</section>

@if ($manual)
<section id="panel-assign" @if ($progress->total) x-show="panel === 'assign'" @endif @if ($progress->total && $panel !== 'assign') style="display: none" @endif class="card bg-base-100 border border-base-200 p-5 mb-4" aria-label="Giao việc chấm">
    <h2 class="text-lg font-semibold mb-4">Giao việc chấm</h2>
    <form method="POST" action="{{ route('backend.appraisal-cycles.assignments.store', $cycle) }}" class="grid gap-6 lg:grid-cols-2">
        @csrf
        <div class="min-w-0">
            @if ($candidates->count() <= $listed)
            <fieldset x-data="{ all: false }">
                <legend class="font-semibold text-sm mb-1.5">1. Người được đánh giá</legend>
                <ul class="border border-base-200 rounded-lg divide-y divide-base-200 text-sm">
                    @if ($ready->count() > 1)
                    <li><label class="flex items-center gap-3 px-3 py-2 cursor-pointer"><input type="checkbox" class="checkbox checkbox-sm" x-model="all" @change="$root.querySelectorAll('[name]').forEach((box) => { box.checked = all })"> Chọn cả {{ $ready->count() }} người</label></li>
                    @endif
                    @foreach ($ready->concat($blocked->flatten(1)) as $person)
                    <li><label class="flex items-start gap-3 px-3 py-2 {{ $person->blocked ? '' : 'cursor-pointer hover:bg-base-200' }}">
                        <input type="checkbox" @if ($person->blocked) disabled @else name="subject_person_ids[]" value="{{ $person->id }}" @change="all = false" @checked(in_array($person->id, (array) old('subject_person_ids'), true)) @endif class="checkbox checkbox-sm mt-0.5">
                        <span><span class="{{ $person->blocked ? 'text-base-content/70' : 'font-semibold' }}">{{ $person->name }}</span>
                            @if ($person->position)<span class="block text-xs text-base-content/70">{{ $person->position }}</span>@endif
                            @if ($person->blocked)<span class="block text-xs">Chưa giao được: {{ Str::lcfirst($person->blocked) }}</span>@endif</span>
                    </label></li>
                    @endforeach
                </ul>
                @if ($candidates->isEmpty())<p class="text-sm">Đơn vị chưa có ai để đánh giá.</p>@endif
            </fieldset>
            @else
            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                <label for="subject_person_ids" class="font-semibold text-sm">1. Người được đánh giá</label>
                @if ($ready->isNotEmpty())<button type="button" class="btn btn-ghost btn-xs" onclick="const s = document.getElementById('subject_person_ids').tomselect; s.setValue(Object.keys(s.options))">Chọn cả {{ $ready->count() }} người</button>@endif
            </div>
            <select id="subject_person_ids" name="subject_person_ids[]" multiple required class="ts-init w-full" data-ts-placeholder="Gõ tên hoặc vị trí">
                @foreach ($ready as $person)
                <option value="{{ $person->id }}" @selected(in_array($person->id, (array) old('subject_person_ids'), true))>{{ $person->name }}, {{ $person->position }}</option>
                @endforeach
            </select>
            @endif
            @if ($blocked->isNotEmpty())
            <details class="text-sm mt-3" @if ($ready->isEmpty()) open @endif>
                <summary class="cursor-pointer w-fit link">{{ $blocked->flatten(1)->count() }} người chưa giao được</summary>
                <ul class="mt-2 space-y-1">
                    @foreach ($blocked as $reason => $stuck)
                    <li class="flex flex-wrap items-center justify-between gap-2"><span>{{ $reason }}: <strong>{{ $stuck->count() }} người</strong></span>
                        @if ($peoplePage)<a href="{{ route('backend.people.index', ['state' => $stuck->first()->stuckAt] + (\App\Support\AreaScope::allOrganizations(auth()->user()) ? ['organization_id' => $cycle->organization_id] : [])) }}" class="btn btn-outline btn-xs">Xem và xử lý</a>@endif</li>
                    @endforeach
                </ul>
            </details>
            @endif
        </div>

        <div class="min-w-0 space-y-5 text-sm">
            <fieldset class="space-y-3">
                <legend class="font-semibold mb-1.5">2. Người chấm <span class="font-normal text-base-content/70">(ít nhất một)</span></legend>
                @foreach (['manager_person_id' => Method::Manager, 'expert_person_id' => Method::Expert] as $field => $method)
                <div>
                    <label for="{{ $field }}" class="block mb-1">{{ $method->label() }} @if ($weight($method))<span class="text-base-content/70">({{ $weight($method) }})</span>@endif</label>
                    <select id="{{ $field }}" name="{{ $field }}" class="ts-init w-full">
                        <option value="">Không dùng</option>
                        @foreach ($assessors as $id => $name)<option value="{{ $id }}" @selected(old($field) === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                @endforeach
                <label class="flex items-center gap-2 cursor-pointer w-fit"><input type="checkbox" name="self" value="1" class="checkbox checkbox-sm" @checked(old('self'))> Yêu cầu tự đánh giá @if ($weight(Method::Self))<span class="text-base-content/70">({{ $weight(Method::Self) }})</span>@endif</label>
                @if ($assessors->isEmpty())<p class="text-error">Đơn vị chưa có tài khoản nào có quyền chấm phiếu.</p>@endif
            </fieldset>
            <div>
                <label for="due_date" class="block font-semibold mb-1.5">3. Hạn nộp phiếu</label>
                <input id="due_date" name="due_date" value="{{ old('due_date', $latest) }}" required data-min-date="{{ $cycle->start_date->format('Y-m-d') }}" @if ($latest) data-max-date="{{ $latest }}" @endif class="input input-bordered input-sm w-44 fp-init">
            </div>
            <button class="btn btn-primary btn-sm" @disabled($ready->isEmpty())>Giao việc chấm</button>
        </div>
    </form>
</section>
@endif

@if ($progress->total + $progress->voided > 0)
<section class="card bg-base-100 border border-base-200" aria-label="Người trong đợt">
    <nav id="cycle-groups" data-list-sync class="flex flex-wrap gap-2 p-4" aria-label="Lọc theo tình trạng">
        @foreach (['' => 'Tất cả', ...CyclePeople::GROUPS] as $key => $name)
        @php $number = $key === '' ? $counts->sum() : $counts->get($key, 0); @endphp
        @if ($key === '' || $number || $group === $key)
        <a href="{{ $link(['group' => $key]) }}" @if ((string) $group === $key) aria-current="true" @endif class="btn btn-sm {{ (string) $group === $key ? 'btn-primary' : 'btn-ghost border-base-300' }}">{{ $name }} <span class="font-normal">{{ $number }}</span></a>
        @endif
        @endforeach
    </nav>
    @if ($counts->sum() > 10 || request()->filled('q'))
    <form method="GET" data-list-filters class="flex flex-wrap items-end gap-3 px-4 pb-4">
        @if ($group)<input type="hidden" name="group" value="{{ $group }}">@endif
        <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-semibold mb-1">Họ tên hoặc vị trí</span>
            <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        <button class="btn btn-sm">Tìm</button>
    </form>
    @endif
    <div class="overflow-x-auto border-t border-base-200 tabulator-daisy cycle-people" data-list-holder>
        <table class="table table-sm" data-list-table data-page="{{ $people->currentPage() }}" data-last-page="{{ $people->lastPage() }}" data-total="{{ $people->total() }}" data-size="{{ $people->perPage() }}">
            <thead><tr>
                <th data-min="190" data-grow="2" data-rank="0">Người được đánh giá</th>
                <th data-min="290" data-grow="3" data-rank="1">Phiếu chấm</th>
                <th data-width="150" data-rank="2">Đạt yêu cầu</th>
                <th data-min="230" data-grow="3" data-rank="3">Cần chú ý</th>
                <th data-width="80" data-align="right" data-rank="0"></th>
            </tr></thead>
            <tbody>
                @forelse ($people as $person)
                @php
                    $result = $person->result;
                    $notes  = $result ? $result->gaps->map(fn ($i) => "{$i->name}: {$i->label}, cần " . ProficiencyScale::text($i->target))->concat($result->unclear->map(fn ($i) => "{$i->name}: " . Str::lcfirst($i->category?->label() ?? $i->label))) : collect();
                @endphp
                <tr>
                    <td>
                        @if ($person->agreed)<a href="{{ route('backend.appraisal-cycles.subjects.show', [$cycle, $person->id]) }}" class="font-semibold link link-hover">{{ $person->name }}</a>@else<span class="font-semibold">{{ $person->name ?? 'Học viên đã rút đồng ý' }}</span>@endif
                        <span class="block text-xs text-base-content/70">{{ $person->position }}</span>
                    </td>
                    <td>
                        @include('appraisal::cycles._tasks')
                    </td>
                    <td>
                        @if (! $person->agreed)
                        <span class="text-base-content/70">Đã rút đồng ý</span>
                        @elseif ($result?->required)
                        <span class="flex items-center gap-2"><progress class="progress progress-success w-16" value="{{ $result->met }}" max="{{ $result->required }}" aria-hidden="true"></progress>{{ $result->met }}/{{ $result->required }}</span>
                        @if (! $person->closed)<span class="block text-xs text-base-content/70">Kết quả từ đợt trước</span>@endif
                        @elseif ($result)
                        Chưa có yêu cầu để so
                        @else
                        <span class="text-base-content/70">{{ $person->closed ? 'Chờ quản lý hoặc chuyên gia chấm' : 'Có sau khi chốt phiếu' }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($notes->isNotEmpty())
                        <ul class="space-y-0.5">@foreach ($notes->take(3) as $note)<li>{{ $note }}</li>@endforeach</ul>
                        @if ($notes->count() > 3)<span class="text-xs text-base-content/70">và {{ $notes->count() - 3 }} năng lực khác</span>@endif
                        @elseif ($result?->required)
                        <span class="text-base-content/70">Không có</span>
                        @endif
                    </td>
                    <td>@if ($person->agreed)<a href="{{ route('backend.appraisal-cycles.subjects.show', [$cycle, $person->id]) }}" class="btn btn-ghost btn-xs" aria-label="Xem {{ $person->name }} trong đợt">Xem</a>@endif</td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-base-content/70 py-8">Không có ai khớp bộ lọc.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<div class="mt-4" data-list-links>{{ $people->links() }}</div>
@endif
</div>
@endsection

<x-form-widgets />
@include('backend.partials.list-table')

@push('styles')
    @vite(['Modules/Appraisal/resources/assets/sass/appraisal.scss'], 'build/backend')
@endpush
