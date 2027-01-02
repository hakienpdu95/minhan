@extends('layouts.backend')
@section('title', 'Ứng viên ' . $candidate->code)

@section('crumb', $candidate->code)

@section('content')
@php
    use App\Enums\RequirementOutcome as Outcome;
    use App\Support\CandidateStanding;
    use Modules\RoleProfile\Enums\RequirementLevel as Level;
    use Modules\RoleProfile\Enums\RequirementType as Type;
    use Modules\RoleProfile\Enums\RoleProfileStatus as Status;
    $profile    = $candidate->roleProfile;
    $undeclared = $standing->group === 'undeclared';
    $rows       = $standing->conditions->flatMap(fn (array $condition) => $condition['rows']);
    // Căn cứ giống hệt nhau ở mọi điều kiện thì chỉ nêu một lần.
    $notes      = $rows->map(fn (array $row) => $row['requirement']->note)->unique();
    $sharedNote = $rows->count() > 1 && $notes->count() === 1 ? $notes->first() : null;
    // Đổi thông tin loại nào thì kết luận của điều kiện loại đó hết hiệu lực; "điều kiện khác" phụ thuộc mọi loại (CandidateMatcher::fingerprint).
    $reviewed   = $rows->filter(fn (array $row) => $row['review'] && ! $row['stale'])->map(fn (array $row) => $row['requirement']->type);
    $affected   = collect(Type::declarable())->filter(fn (Type $type) => $reviewed->contains($type) || $reviewed->contains(Type::Other))->map->value->values();
    $typeName   = fn (Type $type) => $type === Type::Education ? 'Bằng cấp' : $type->label();
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <h1 class="text-2xl font-bold">Ứng viên {{ $candidate->code }}</h1>
            <span class="badge badge-{{ $standing->tone() }} whitespace-nowrap">{{ CandidateStanding::GROUPS[$standing->group][0] }}</span>
        </div>
        <p class="text-sm text-base-content/70 mt-1">@can('view', $profile)<a class="link" href="{{ route('backend.role-profiles.edit', $profile) }}">{{ $profile->positionName() }} {{ $profile->version }}</a>@else{{ $profile->positionName() }} {{ $profile->version }}@endcan{{ $profile->status === Status::Active ? '' : ($profile->status === Status::Draft ? ' (bản nháp, điều kiện có thể đổi)' : ' (không còn hiệu lực)') }} · {{ $profile->organization?->name }} · Dự tuyển {{ $candidate->applied_on->format('d/m/Y') }}</p>
    </div>
    <form method="POST" action="{{ route('backend.candidates.destroy', $candidate) }}" onsubmit="return confirm('Xóa ứng viên này cùng thông tin khai và kết luận?')">@csrf @method('DELETE')
        <button class="btn btn-ghost btn-sm text-error">Xóa ứng viên</button></form>
</div>
@include('backend.candidates._messages')

<p class="bg-base-100 border border-base-200 border-l-4 rounded-box px-5 py-3 mb-4 {{ ['success' => 'border-l-success', 'warning' => 'border-l-warning', 'error' => 'border-l-error', 'info' => 'border-l-info'][$standing->tone()] }}">
    <strong>{{ $standing->headline() }}</strong> {{ $standing->next() }}
    @if ($standing->unconfirmed)<span class="block text-sm mt-1">{{ $standing->unconfirmed }} điều kiện của vị trí chưa xác nhận nên chưa đối chiếu.@can('update', $profile) <a class="link" href="{{ route('backend.role-profiles.edit', $profile) }}#dieu-kien">Mở để xác nhận</a>@endcan</span>@endif
</p>

<div class="grid gap-4 items-start lg:grid-cols-[22rem_minmax(0,1fr)]">
<section class="card bg-base-100 border border-base-200 min-w-0" aria-labelledby="khai-title"
    x-data="{
        type: @js(old('type', 'education')), open: @js($undeclared || ($errors->any() && old('type'))), names: @js(collect(Type::declarable())->mapWithKeys(fn (Type $type) => [$type->value => Str::lower($typeName($type))])), affected: @js($affected),
        add(type) { this.type = type; this.open = true; this.$nextTick(() => this.$refs.form.scrollIntoView({ behavior: 'smooth', block: 'nearest' })); },
    }">
    <h2 id="khai-title" class="font-semibold px-5 pt-4 pb-2">Ứng viên khai</h2>
    @foreach (Type::declarable() as $type)
    @php $items = $candidate->qualifications->where('type', $type); @endphp
    <div class="px-5 py-3 border-t border-base-200 text-sm">
        <div class="flex items-center justify-between gap-2">
            <h3 class="font-semibold">{{ $typeName($type) }}</h3>
            <button type="button" class="btn btn-xs btn-outline" aria-label="Thêm {{ Str::lower($typeName($type)) }}" @click="add('{{ $type->value }}')">Thêm</button>
        </div>
        @forelse ($items as $item)
        <div class="flex items-start justify-between gap-2 mt-2">
            <div class="min-w-0">
                <p class="break-words">{{ $item->summary() }}</p>
                <p class="text-xs text-base-content/70">
                    @if ($type === Type::Experience)
                    {{ $item->starts_on->format('d/m/Y') }} đến {{ $item->ends_on?->format('d/m/Y') ?? 'nay' }}
                    @else
                    {{ $item->starts_on ? 'Cấp ' . $item->starts_on->format('d/m/Y') : 'Không ghi ngày cấp' }}{{ $item->ends_on ? ', hạn đến ' . $item->ends_on->format('d/m/Y') : '' }}
                    @endif
                </p>
                @if ($type === Type::Certificate && $item->ends_on?->lt($candidate->applied_on))<span class="badge badge-sm badge-error whitespace-nowrap">Hết hạn khi dự tuyển</span>@endif
            </div>
            <form method="POST" action="{{ route('backend.candidates.qualifications.destroy', [$candidate, $item]) }}" onsubmit="return confirm('{{ $affected->contains($type->value) ? 'Xóa mục này? Kết luận đã ghi ở điều kiện liên quan sẽ phải xem lại.' : 'Xóa mục này?' }}')">@csrf @method('DELETE')
                <button class="btn btn-ghost btn-xs text-error" aria-label="Xóa {{ $item->summary() }}">Xóa</button></form>
        </div>
        @empty
        <p class="text-base-content/70 mt-1">Chưa khai</p>
        @endforelse
    </div>
    @endforeach
    <form x-ref="form" x-show="open" @unless ($undeclared || ($errors->any() && old('type'))) style="display: none" @endunless method="POST" action="{{ route('backend.candidates.qualifications.store', $candidate) }}" class="p-5 border-t border-base-200 space-y-3">@csrf
        <input type="hidden" name="type" :value="type">
        <h3 class="font-semibold text-sm" aria-live="polite">Thêm <span x-text="names[type]"></span></h3>
        <div class="grid grid-cols-2 gap-3 *:col-span-2">@include('backend.candidates._fields')</div>
        <div class="grid grid-cols-2 gap-3 items-end">
            <label class="flex flex-col"><span class="text-xs font-semibold mb-1" x-text="type === 'experience' ? 'Bắt đầu làm' : 'Ngày cấp'"></span>
                <input name="starts_on" value="{{ old('starts_on') }}" data-max-date="{{ $candidate->applied_on->toDateString() }}" class="input input-bordered input-sm w-full fp-init"></label>
            <label class="flex flex-col" x-show="type !== 'education'"><span class="text-xs font-semibold mb-1" x-text="type === 'experience' ? 'Thôi làm (nếu có)' : 'Hết hạn (nếu có)'"></span>
                <input name="ends_on" value="{{ old('ends_on') }}" class="input input-bordered input-sm w-full fp-init"></label>
        </div>
        <p class="text-xs" x-show="affected.includes(type)" style="display: none">Lưu xong, kết luận đã ghi ở điều kiện liên quan sẽ phải xem lại.</p>
        <div class="flex gap-2">
            <button class="btn btn-primary btn-sm">Lưu</button>
            <button type="button" class="btn btn-ghost btn-sm" @click="open = false">Đóng</button>
        </div>
    </form>
</section>

<section class="card bg-base-100 border border-base-200 min-w-0" aria-labelledby="doi-chieu-title">
    <div class="px-5 pt-4 pb-3">
        <h2 id="doi-chieu-title" class="font-semibold">Đối chiếu với điều kiện của vị trí</h2>
        @if ($sharedNote)<p class="text-xs text-base-content/70 mt-0.5">Căn cứ: {{ $sharedNote }}</p>@endif
    </div>
    @foreach ([Level::Mandatory, Level::Preferred] as $level)
    @php $conditions = $standing->at($level); @endphp
    @if ($conditions->isNotEmpty())
    <h3 class="flex justify-between gap-3 px-5 py-2 bg-base-200 text-sm font-semibold"><span>{{ $level === Level::Mandatory ? 'Bắt buộc' : 'Ưu tiên, không bắt buộc' }}</span><span>Đạt {{ $conditions->where('outcome', Outcome::Met)->count() }}/{{ $conditions->count() }}</span></h3>
    <ul class="divide-y divide-base-200 text-sm">
        @foreach ($conditions as $condition)
        @php
            $group = collect($condition['rows']);
            // Mọi lựa chọn cùng một lý do (thường là chưa khai) thì nêu lý do một lần ở dòng cuối.
            $same  = $group->pluck('reason')->unique()->count() === 1 && $group->every(fn (array $row) => $row['review'] === null);
        @endphp
        <li class="flex items-start gap-4 px-5 py-4">
            <div class="grow min-w-0 space-y-3">
                @foreach ($group as $row)
                @php
                    $item    = $row['requirement'];
                    $settled = $condition['outcome'] === Outcome::Met && $row['outcome'] !== Outcome::Met; // đã đạt nhờ điều kiện tương đương
                    $current = $row['review'] && ! $row['stale'];
                    // Chưa khai gì mà kết luận trước thì khai xong phải kết luận lại, nên chưa mở sẵn ô ghi.
                    $waiting = $row['outcome'] === Outcome::Review && ! $settled && ! $undeclared;
                    $action  = $current ? 'Đổi kết luận' : ($row['outcome'] === Outcome::Review ? 'Ghi kết luận' : 'Sửa kết quả');
                @endphp
                <div x-data="{ open: @js($waiting) }">
                    <p @class(['font-semibold' => ! $settled, 'text-base-content/70' => $settled])>@unless ($loop->first)<span class="font-normal">hoặc</span> @endunless{{ $item->summary() }}</p>
                    @unless ($settled)
                    @if ($item->note && ! $sharedNote)<p class="text-xs text-base-content/70">Căn cứ: {{ $item->note }}</p>@endif
                    @if (! $same || $loop->last)<p class="mt-0.5">{{ $row['reason'] }}</p>@endif
                    @if ($row['review'])
                    <p class="mt-1">{{ $current ? 'Người xem kết luận' : 'Kết luận cũ, hết hiệu lực vì thông tin đã đổi' }}: <strong>{{ $row['review']->outcome->label() }}</strong>. {{ $row['review']->note }}
                        <span class="block text-xs text-base-content/70">{{ $row['review']->reviewer->name }}, {{ $row['review']->updated_at->format('d/m/Y H:i') }}</span></p>
                    @endif
                    @if (! $undeclared || $item->type === Type::Other)
                    @unless ($waiting)
                    <button type="button" class="link text-xs text-base-content/70 mt-1" @click="open = ! open" :aria-expanded="open" aria-label="{{ $action }}: {{ $item->summary() }}">{{ $action }}</button>
                    @endunless
                    <form x-show="open" @unless ($waiting) style="display: none" @endunless method="POST" action="{{ route('backend.candidates.review', [$candidate, $item]) }}" class="flex flex-wrap items-end gap-2 mt-2">@csrf @method('PUT')
                        <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                        <label class="flex flex-col grow basis-60"><span class="text-xs font-semibold mb-1">Căn cứ kết luận</span>
                            <input name="note" required maxlength="500" autocomplete="off" class="input input-bordered input-sm w-full"></label>
                        <button name="outcome" value="met" class="btn btn-sm btn-success">Đạt</button>
                        <button name="outcome" value="missing" class="btn btn-sm btn-outline btn-error">Thiếu</button>
                        @if ($row['review'])<button name="outcome" value="" formnovalidate class="btn btn-ghost btn-sm">Bỏ kết luận</button>@endif
                    </form>
                    @endif
                    @endunless
                </div>
                @endforeach
            </div>
            <span class="badge badge-sm whitespace-nowrap shrink-0 {{ $condition['outcome']->badgeClass() }}">{{ $condition['outcome']->label() }}</span>
        </li>
        @endforeach
    </ul>
    @endif
    @endforeach
    @if ($standing->conditions->isEmpty())<p class="px-5 pb-5 text-sm">Vị trí chưa có điều kiện nào được xác nhận.</p>@endif
</section>
</div>
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

<x-form-widgets />
