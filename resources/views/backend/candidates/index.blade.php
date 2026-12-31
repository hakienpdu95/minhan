@extends('layouts.backend')
@section('title', 'Ứng viên')

@section('content')
@php
    use App\Enums\RequirementOutcome as Outcome;
    use App\Support\CandidateStanding;
    $link = fn (array $change) => route('backend.candidates.index', array_filter([...request()->only('q', 'profile', 'group', 'size', 'sort', 'dir'), ...$change]));
    $name = fn ($item) => $item->positionName() . " {$item->version}" . ($allUnits ? ", {$item->organization?->name}" : '') . ($item->status === \Modules\RoleProfile\Enums\RoleProfileStatus::Active ? '' : " ({$item->status->label()})");
@endphp
<div class="mb-4 max-w-3xl">
    <h1 class="text-2xl font-bold">Ứng viên</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Mỗi ứng viên đã đủ điều kiện của vị trí chưa, còn thiếu gì và điều kiện nào cần người xem. Hệ thống không xếp hạng và không loại ai.</p>
</div>
<div class="alert alert-warning py-2 px-4 mb-4 text-sm">Hiện chỉ nhận ứng viên giả lập. Không nhập họ tên, liên hệ hay thông tin của người thật.</div>
@include('backend.candidates._messages')

<nav id="candidate-groups" data-list-sync class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-4" aria-label="Lọc theo kết quả">
    @foreach (['' => ['Tất cả', 'Mỗi dòng là một lần dự tuyển'], ...CandidateStanding::GROUPS] as $key => [$label, $hint])
    <a href="{{ $link(['group' => $key]) }}" @if ((string) $group === $key) aria-current="true" @endif
       class="bg-base-100 border rounded-box p-4 hover:border-primary {{ (string) $group === $key ? 'border-primary' : 'border-base-200' }}">
        <span class="block text-sm font-semibold">{{ $label }}</span>
        <span class="block text-2xl font-bold my-0.5">{{ $key === '' ? $counts->sum() : $counts->get($key, 0) }}</span>
        <span class="block text-xs text-base-content/70">{{ $hint }}</span>
    </a>
    @endforeach
</nav>

<details class="card bg-base-100 border border-base-200 mb-4" @if ($errors->any()) open @endif>
    <summary class="cursor-pointer p-4"><span class="font-semibold">Thêm ứng viên giả lập</span> <span class="text-sm text-base-content/70">Chọn vị trí và ngày dự tuyển, sau đó khai bằng cấp, chứng chỉ, kinh nghiệm.</span></summary>
    <div class="px-4 pb-4">
    @if ($selectable->isEmpty())
        <p class="text-sm">Chưa có hồ sơ vị trí nào đang hiệu lực và có điều kiện đầu vào đã xác nhận, nên chưa thêm được ứng viên.</p>
        @if ($drafts->isNotEmpty())
        <p class="text-sm mt-2">Các hồ sơ sau đã có điều kiện nhưng còn là bản nháp, ban hành xong là dùng được:</p>
        <ul class="list-disc list-inside text-sm mt-1">@foreach ($drafts->take(5) as $item)<li><a class="link" href="{{ route('backend.role-profiles.edit', $item) }}">{{ $name($item) }}</a>, {{ $item->confirmed_count }} điều kiện</li>@endforeach</ul>
        @else
        <p class="text-sm mt-2">Mở một <a class="link" href="{{ route('backend.role-profiles.index') }}">hồ sơ vị trí</a>, xác nhận mục "Điều kiện đầu vào" rồi ban hành.</p>
        @endif
    @else
        <form method="POST" action="{{ route('backend.candidates.store') }}" class="flex flex-wrap gap-3 items-end">@csrf
            <div class="flex flex-col grow min-w-64 max-w-xl"><label for="role_profile_id" class="text-xs font-semibold mb-1">Vị trí dự tuyển</label>
                <select id="role_profile_id" name="role_profile_id" required class="select select-bordered select-sm w-full ts-init"><option value="">Gõ tên vị trí</option>
                    @foreach ($selectable as $item)<option value="{{ $item->id }}" @selected(old('role_profile_id', $profile?->id) === $item->id)>{{ $name($item) }}, {{ $item->confirmed_count }} điều kiện</option>@endforeach
                </select></div>
            <label class="flex flex-col w-40"><span class="text-xs font-semibold mb-1">Ngày dự tuyển</span>
                <input name="applied_on" value="{{ old('applied_on', today()->toDateString()) }}" data-max-date="{{ today()->toDateString() }}" required class="input input-bordered input-sm w-full fp-init"></label>
            <button class="btn btn-primary btn-sm">Thêm và khai thông tin</button>
        </form>
        <p class="text-xs text-base-content/70 mt-2">Ngày dự tuyển là mốc tính hạn chứng chỉ và số tháng kinh nghiệm.</p>
    @endif
    </div>
</details>

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <form method="GET" data-list-filters class="flex flex-wrap items-end gap-3 p-4">
        @if ($group)<input type="hidden" name="group" value="{{ $group }}">@endif
        <label class="flex flex-col grow sm:max-w-xs"><span class="text-xs font-semibold mb-1">Mã ứng viên hoặc vị trí</span>
            <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        @if ($profiles->isNotEmpty())
        <div class="flex flex-col grow min-w-64 max-w-lg"><label for="profile" class="text-xs font-semibold mb-1">Vị trí</label>
            <select id="profile" name="profile" class="select select-bordered select-sm w-full ts-init"><option value="">Tất cả vị trí</option>
                @foreach ($profiles as $item)<option value="{{ $item->id }}" @selected($profile?->id === $item->id)>{{ $name($item) }}</option>@endforeach
            </select></div>
        @endif
        <button class="btn btn-sm">Tìm</button>
    </form>

    <div id="position-needs" data-list-sync>
        @if ($needs->isNotEmpty())
        <div class="border-t border-base-200 p-4">
            <h2 class="font-semibold text-sm">Vị trí này cần gì, bao nhiêu ứng viên đạt</h2>
            <ul class="mt-2 space-y-2 text-sm">
                @foreach ($needs as $need)
                <li class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                    <span class="grow basis-80">{{ $need['requirement']->summary() }}@foreach ($need['alternatives'] as $other) <span class="text-base-content/70">hoặc</span> {{ $other->summary() }}@endforeach
                        <span class="text-xs text-base-content/70">({{ Str::lower($need['requirement']->level->label()) }})</span></span>
                    <span class="whitespace-nowrap"><strong>{{ $need['counts']->get('met', 0) }}/{{ $need['total'] }}</strong> đạt{{ $need['counts']->get('review') ? ", {$need['counts']['review']} cần xem" : '' }}</span>
                </li>
                @endforeach
            </ul>
        </div>
        @endif
    </div>

    <div class="overflow-x-auto border-t border-base-200 tabulator-daisy" data-list-holder>
        <table class="table table-sm" data-list-table data-page="{{ $candidates->currentPage() }}" data-last-page="{{ $candidates->lastPage() }}" data-total="{{ $candidates->total() }}" data-size="{{ $candidates->perPage() }}">
            <thead><tr>
                <th data-sort="code" data-width="150" data-rank="0">Ứng viên</th>
                <th data-min="180" data-grow="2" data-rank="3">Vị trí</th>
                <th data-min="190" data-grow="2" data-rank="0">Kết quả</th>
                <th data-min="220" data-grow="3" data-rank="1">Đang vướng</th>
                <th data-sort="applied" data-width="130" data-rank="4">Dự tuyển</th>
                <th data-width="110" data-align="right" data-rank="0"></th>
            </tr></thead>
            <tbody>
                @forelse ($candidates as $standing)
                @php $candidate = $standing->candidate; @endphp
                <tr>
                    <td><a class="font-semibold link link-hover whitespace-nowrap" href="{{ route('backend.candidates.show', $candidate) }}">{{ $candidate->code }}</a></td>
                    <td>{{ $candidate->roleProfile->positionName() }} {{ $candidate->roleProfile->version }}@if ($allUnits)<span class="block text-xs text-base-content/70">{{ $candidate->roleProfile->organization?->name }}</span>@endif</td>
                    <td><span class="badge badge-sm badge-{{ $standing->tone() }} whitespace-nowrap">{{ CandidateStanding::GROUPS[$standing->group][0] }}</span>
                        <span class="block text-xs text-base-content/70 mt-1">{{ $standing->required ? "Đạt {$standing->met}/{$standing->required} điều kiện bắt buộc" : 'Không có điều kiện bắt buộc' }}</span></td>
                    <td>
                        @if ($standing->group === 'undeclared')
                        <span class="text-base-content/70">Khai thông tin để đối chiếu</span>
                        @elseif (($notes = $standing->obstacles())->isNotEmpty())
                        <ul class="space-y-0.5">@foreach ($notes->take(3) as $note)<li>{{ $note }}</li>@endforeach</ul>
                        @if ($notes->count() > 3)<span class="text-xs text-base-content/70">và {{ $notes->count() - 3 }} điều kiện khác</span>@endif
                        @else
                        <span class="text-base-content/70">{{ $standing->group === 'met' ? 'Không có' : 'Điều kiện của vị trí chưa xác nhận' }}</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">{{ $candidate->applied_on->format('d/m/Y') }}</td>
                    <td class="text-right"><a href="{{ route('backend.candidates.show', $candidate) }}" class="btn btn-xs whitespace-nowrap {{ $standing->group === 'met' ? 'btn-ghost' : 'btn-primary' }}" aria-label="Mở {{ $candidate->code }}">{{ ['review' => 'Kết luận', 'undeclared' => 'Khai'][$standing->group] ?? 'Xem' }}</a></td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-8 text-base-content/70">{{ request()->hasAny(['q', 'profile', 'group']) ? 'Không có ứng viên nào khớp bộ lọc.' : 'Chưa có ứng viên nào. Mở mục "Thêm ứng viên giả lập" để bắt đầu.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<div class="mt-4" data-list-links>{{ $candidates->links() }}</div>
@endsection

@include('backend.partials.list-table')
@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

<x-form-widgets />
