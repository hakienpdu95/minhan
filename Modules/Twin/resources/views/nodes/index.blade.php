@extends('layouts.backend')
@section('title', 'Bản sao số năng lực')

@section('content')
@php($level = \Modules\CompetencyFramework\Enums\ProficiencyScale::class)
@include('backend.partials.assessment-process')
@php($link = fn (array $change) => route('backend.twin.nodes.index', array_filter([...request()->only('q', 'organization_id', 'cycle', 'recheck', 'group', 'size', 'sort', 'dir'), ...$change])))

<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Bản sao số năng lực</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Mỗi người đang ở cấp nào, vị trí cần cấp nào và còn thiếu gì. Kết quả lấy từ các phiếu đánh giá đã chốt.</p>
</div>

@if ($cycle)
<div class="alert py-2 px-4 mb-4 text-sm flex flex-wrap justify-between gap-2">
    <span>Chỉ hiện người trong đợt <strong>{{ $cycle->name }}</strong>.</span>
    <span class="flex gap-3"><a href="{{ route('backend.appraisal-cycles.edit', $cycle) }}" class="link">Về đợt đánh giá</a><a href="{{ route('backend.twin.nodes.index') }}" class="link">Bỏ lọc</a></span>
</div>
@endif

@if ($recheck)
<div class="alert py-2 px-4 mb-4 text-sm flex flex-wrap justify-between gap-2">
    <span>Chỉ hiện người <strong>cần chấm lại</strong>: minh chứng làm căn cứ đã bị thu hồi, từ chối hoặc hết hạn. Lập đợt đánh giá mới cho họ.</span>
    <a href="{{ route('backend.twin.nodes.index') }}" class="link">Bỏ lọc</a>
</div>
@endif

<nav id="twin-groups" data-list-sync class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4" aria-label="Lọc theo kết luận">
    @foreach (['' => ['Tất cả', 'Người đã có kết quả và còn đồng ý cho dùng'], ...\Modules\Twin\Support\TwinOverview::GROUPS] as $key => [$label, $hint])
    <a href="{{ $link(['group' => $key]) }}" @if ((string) $group === $key) aria-current="true" @endif
       class="bg-base-100 border rounded-box p-4 hover:border-primary {{ (string) $group === $key ? 'border-primary' : 'border-base-200' }}">
        <span class="block text-sm font-semibold">{{ $label }}</span>
        <span class="block text-2xl font-bold my-0.5">{{ $key === '' ? $counts->sum() : $counts->get($key, 0) }} <span class="text-sm font-normal">người</span></span>
        <span class="block text-xs text-base-content/70">{{ $hint }}</span>
    </a>
    @endforeach
</nav>

@include('twin::nodes._legend')

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <form method="GET" data-list-filters class="flex flex-wrap items-end gap-3 p-4">
        @foreach (['cycle', 'recheck', 'group'] as $keep)
        @if (is_string(request($keep)))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
        @endforeach
        <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-semibold mb-1">Họ tên hoặc vị trí</span>
            <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        @if ($organizations->isNotEmpty())
        <div class="flex flex-col w-72"><label for="filter-organization" class="text-xs font-semibold mb-1">Đơn vị</label>
            <select id="filter-organization" name="organization_id" class="select select-bordered select-sm ts-init">
                <option value="">Tất cả đơn vị</option>
                @foreach ($organizations as $organization)
                <option value="{{ $organization->id }}" @selected(request('organization_id') === $organization->id)>{{ $organization->name }}</option>
                @endforeach
            </select></div>
        @endif
        <button class="btn btn-sm">Tìm</button>
    </form>
    <div class="overflow-x-auto border-t border-base-200 tabulator-daisy twin-people" data-list-holder>
        <table class="table table-sm" data-list-table data-page="{{ $people->currentPage() }}" data-last-page="{{ $people->lastPage() }}" data-total="{{ $people->total() }}" data-size="{{ $people->perPage() }}">
            <thead><tr>
                <th data-sort="name" data-min="200" data-grow="2" data-rank="0">Người, vị trí</th>
                <th data-sort="met" data-width="190" data-rank="1">Đạt yêu cầu</th>
                <th data-min="240" data-grow="3" data-rank="2">Cần chú ý</th>
                <th data-sort="updated" data-width="130" data-rank="3">Cập nhật</th>
                <th data-width="80" data-align="right" data-rank="0"></th>
            </tr></thead>
            <tbody>
                @forelse ($people as $person)
                @php($notes = $person->gaps->map(fn ($i) => "{$i->name}: {$i->label}, cần " . $level::text($i->target))->concat($person->unclear->map(fn ($i) => "{$i->name}: " . Str::lcfirst($i->category?->label() ?? $i->label))))
                <tr>
                    <td><a href="{{ route('backend.twin.nodes.show', $person->firstNodeId) }}" class="font-semibold link link-hover">{{ $person->name }}</a>
                        <span class="block text-xs text-base-content/70">{{ $person->position ?? 'Chưa có hồ sơ vị trí' }}{{ $canViewAll ? ' · ' . $person->organization : '' }}</span></td>
                    <td class="whitespace-nowrap">
                        @if ($person->required)
                        <span class="flex items-center gap-2"><progress class="progress progress-success w-20" value="{{ $person->met }}" max="{{ $person->required }}" aria-hidden="true"></progress>{{ $person->met }}/{{ $person->required }}</span>
                        @else
                        Chưa có yêu cầu để so
                        @endif
                    </td>
                    <td>
                        @if ($notes->isNotEmpty())
                        <ul class="space-y-0.5">@foreach ($notes->take(3) as $note)<li>{{ $note }}</li>@endforeach</ul>
                        @if ($notes->count() > 3)<span class="text-xs text-base-content/70">và {{ $notes->count() - 3 }} năng lực khác</span>@endif
                        @elseif ($person->required)
                        <span class="text-base-content/70">Không có</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">{{ $person->updatedAt?->format('d/m/Y') ?? 'Chưa có' }}</td>
                    <td class="text-right"><a href="{{ route('backend.twin.nodes.show', $person->firstNodeId) }}" class="btn btn-ghost btn-xs" aria-label="Xem {{ $person->name }}">Xem</a></td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-base-content/70 py-8">{{ request()->hasAny(['q', 'group', 'organization_id', 'cycle']) ? 'Không có ai khớp bộ lọc.' : 'Chưa có ai có kết quả. Kết quả xuất hiện khi một phiếu trong đợt đánh giá được chốt.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<div class="mt-4" data-list-links>{{ $people->links() }}</div>
@endsection

@include('backend.partials.list-table')
@push('styles')
    @vite(['Modules/Appraisal/resources/assets/sass/appraisal.scss'], 'build/backend')
@endpush

<x-form-widgets />
