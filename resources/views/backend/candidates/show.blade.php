@extends('layouts.backend')
@section('title', 'Ứng viên ' . $candidate->code)

@section('crumb', $candidate->code)

@section('content')
@php
    use App\Enums\RequirementOutcome as Outcome;
    use Modules\RoleProfile\Enums\RequirementLevel as Level;
    use Modules\RoleProfile\Enums\RequirementType as Type;
    use Modules\RoleProfile\Enums\RoleProfileStatus as Status;
    $profile = $candidate->roleProfile;
@endphp
<div x-data="{ type: @js(old('type', 'education')), declare(type) { this.type = type; this.$nextTick(() => document.getElementById('khai').scrollIntoView({ behavior: 'smooth' })); } }">
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold">Ứng viên {{ $candidate->code }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">Dự tuyển @can('view', $profile)<a class="link" href="{{ route('backend.role-profiles.edit', $profile) }}">{{ $profile->positionName() }} {{ $profile->version }}</a>@else{{ $profile->positionName() }} {{ $profile->version }}@endcan · {{ $profile->organization?->name }} · ngày {{ $candidate->applied_on->format('d/m/Y') }}</p>
        @if ($profile->status !== Status::Active)<p class="text-sm mt-1">Hồ sơ vị trí này {{ $profile->status === Status::Draft ? 'còn là bản nháp, điều kiện có thể còn đổi.' : 'không còn hiệu lực. Ứng viên vẫn đối chiếu theo đúng phiên bản lúc dự tuyển.' }}</p>@endif
    </div>
    <div class="flex gap-2">
        <form method="POST" action="{{ route('backend.candidates.destroy', $candidate) }}" onsubmit="return confirm('Xóa ứng viên này cùng thông tin khai và kết luận?')">@csrf @method('DELETE')
            <button class="btn btn-ghost btn-sm text-error">Xóa ứng viên</button></form>
        <a href="{{ route('backend.candidates.index', ['profile' => $profile->id]) }}" class="btn btn-ghost btn-sm">Về danh sách</a>
    </div>
</div>
@include('backend.candidates._messages')

<section class="card bg-base-100 border border-base-200 border-l-4 {{ ['success' => 'border-l-success', 'warning' => 'border-l-warning', 'error' => 'border-l-error', 'info' => 'border-l-info'][$standing->tone()] }} p-5 mb-4" aria-label="Tình trạng">
    <h2 class="text-lg font-bold">{{ $standing->headline() }}</h2>
    <p class="mt-1"><strong>Việc tiếp theo:</strong> {{ $standing->next() }}</p>
    <x-work-steps :steps="$standing->steps()" label="Các bước của ứng viên" />
</section>

<section class="card bg-base-100 border border-base-200 mb-4" aria-label="Đối chiếu điều kiện">
    <div class="p-5 pb-3">
        <h2 class="font-semibold">Vị trí cần gì, ứng viên có gì</h2>
        <p class="text-sm text-base-content/70 mt-0.5">Tính tại ngày dự tuyển {{ $candidate->applied_on->format('d/m/Y') }}. Kết luận của người xem thay cho kết quả của máy, và phải ghi căn cứ.</p>
        @if ($standing->unconfirmed)<p class="text-sm mt-2">Vị trí còn {{ $standing->unconfirmed }} điều kiện chưa xác nhận nên chưa đối chiếu.@can('update', $profile) <a class="link" href="{{ route('backend.role-profiles.edit', $profile) }}#dieu-kien">Mở hồ sơ vị trí để xác nhận</a>@endcan</p>@endif
    </div>
    @foreach ([Level::Mandatory, Level::Preferred] as $level)
    @php $conditions = $standing->at($level); @endphp
    @if ($conditions->isNotEmpty())
    <h3 class="px-5 py-2 bg-base-200 text-sm font-semibold">{{ $level === Level::Mandatory ? 'Bắt buộc' : 'Ưu tiên, không có cũng không bị coi là thiếu điều kiện' }}</h3>
    <ul class="divide-y divide-base-200">
        @foreach ($conditions as $condition)
        <li class="p-5 space-y-4">
            @foreach ($condition['rows'] as $row)
            @php
                $item    = $row['requirement'];
                $settled = $condition['outcome'] === Outcome::Met && $row['outcome'] !== Outcome::Met; // đã đạt nhờ điều kiện tương đương
                $waiting = $row['outcome'] === Outcome::Review && ! $settled;
            @endphp
            <div @class(['grid gap-x-6 gap-y-2 md:grid-cols-[1fr_1fr_8rem] text-sm', 'opacity-70' => $settled])>
                <div>
                    <p class="text-xs text-base-content/70">{{ $loop->first ? 'Vị trí cần' : 'Hoặc thay bằng' }} · {{ Str::lower($item->type->label()) }}</p>
                    <p class="font-semibold">{{ $item->summary() }}</p>
                    @if ($item->note)<p class="text-xs text-base-content/70">Căn cứ: {{ $item->note }}</p>@endif
                </div>
                <div>
                    <p class="text-xs text-base-content/70">Ứng viên có</p>
                    <p>{{ $row['reason'] }}</p>
                    @if ($row['review'])
                    <p class="mt-1">{{ $row['stale'] ? 'Kết luận cũ, không còn dùng vì thông tin đã đổi' : 'Người xem kết luận' }}: <strong>{{ $row['review']->outcome->label() }}</strong>. {{ $row['review']->note }}
                        <span class="block text-xs text-base-content/70">{{ $row['review']->reviewer->name }}, {{ $row['review']->updated_at->format('d/m/Y H:i') }}. Máy: {{ Str::lower($row['automatic']->label()) }}</span></p>
                    @endif
                    @if (! $settled && $row['outcome'] !== Outcome::Met && in_array($item->type, Type::declarable(), true))
                    <button type="button" class="link text-sm mt-1" @click="declare('{{ $item->type->value }}')">Khai thêm {{ Str::lower($item->type === Type::Education ? 'bằng cấp' : $item->type->label()) }}</button>
                    @endif
                </div>
                <div class="md:text-right">
                    @if ($settled)<span class="text-xs">Không cần xét, đã đạt điều kiện tương đương</span>
                    @else<span class="badge badge-sm whitespace-nowrap {{ $row['outcome']->badgeClass() }}">{{ $row['outcome']->label() }}</span>@endif
                </div>
                @unless ($settled)
                <details class="md:col-span-3" @if ($waiting) open @endif>
                    <summary class="cursor-pointer w-fit {{ $waiting ? 'font-semibold' : 'text-xs text-base-content/70' }}">{{ $row['review'] && ! $row['stale'] ? 'Đổi kết luận' : ($waiting ? 'Kết luận của người xem' : 'Kết quả của máy chưa đúng? Ghi kết luận khác') }}</summary>
                    <form method="POST" action="{{ route('backend.candidates.review', [$candidate, $item]) }}" class="flex flex-wrap items-end gap-2 mt-2">@csrf @method('PUT')
                        <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                        <label class="flex flex-col grow basis-60"><span class="text-xs font-semibold mb-1">Căn cứ (bắt buộc khi chọn Đạt hoặc Thiếu)</span>
                            <input name="note" maxlength="500" autocomplete="off" class="input input-bordered input-sm w-full"></label>
                        <button name="outcome" value="met" class="btn btn-sm btn-success">Đạt</button>
                        <button name="outcome" value="missing" class="btn btn-sm btn-outline btn-error">Thiếu</button>
                        @if ($row['review'])<button name="outcome" value="" class="btn btn-ghost btn-sm">Bỏ kết luận, dùng kết quả của máy</button>@endif
                    </form>
                </details>
                @endunless
            </div>
            @endforeach
        </li>
        @endforeach
    </ul>
    @endif
    @endforeach
    @if ($standing->conditions->isEmpty())<p class="px-5 pb-5 text-sm">Vị trí chưa có điều kiện nào được xác nhận.</p>@endif
</section>

<section id="khai" class="card bg-base-100 border border-base-200 p-5 scroll-mt-20" aria-label="Thông tin khai">
    <h2 class="font-semibold">Thông tin ứng viên khai</h2>
    <p class="text-sm text-base-content/70 mt-0.5">Thêm hoặc xóa là đối chiếu lại ngay. Kết luận của người xem ở các điều kiện cùng loại sẽ hết hiệu lực và phải xem lại.</p>
    @if ($candidate->qualifications->isNotEmpty())
    <div class="overflow-x-auto mt-3"><table class="table table-sm">
        <thead><tr><th>Loại</th><th>Nội dung</th><th>Thời gian</th><th></th></tr></thead>
        <tbody>
            @foreach ($candidate->qualifications as $item)
            @php $expired = $item->type === Type::Certificate && $item->ends_on?->lt($candidate->applied_on); @endphp
            <tr>
                <td class="whitespace-nowrap">{{ $item->type === Type::Education ? 'Bằng cấp' : $item->type->label() }}</td>
                <td class="min-w-48">{{ $item->summary() }}</td>
                <td>
                    @if ($item->type === Type::Experience)
                    {{ $item->starts_on->format('d/m/Y') }} đến {{ $item->ends_on?->format('d/m/Y') ?? 'nay' }}
                    @else
                    {{ $item->starts_on ? 'Cấp ' . $item->starts_on->format('d/m/Y') : 'Không ghi ngày cấp' }}{{ $item->ends_on ? ', hạn đến ' . $item->ends_on->format('d/m/Y') : '' }}
                    @endif
                    @if ($expired)<span class="badge badge-sm badge-error whitespace-nowrap">Hết hạn khi dự tuyển</span>@endif
                </td>
                <td class="text-right"><form method="POST" action="{{ route('backend.candidates.qualifications.destroy', [$candidate, $item]) }}" onsubmit="return confirm('Xóa dòng này?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs text-error" aria-label="Xóa {{ $item->summary() }}">Xóa</button></form></td>
            </tr>
            @endforeach
        </tbody>
    </table></div>
    @endif
    <form method="POST" action="{{ route('backend.candidates.qualifications.store', $candidate) }}" class="mt-4 pt-4 border-t border-base-200">@csrf
        <fieldset class="flex flex-wrap gap-2 mb-3"><legend class="text-xs font-semibold mb-1">Khai thêm</legend>
            @foreach (Type::declarable() as $case)
            <label class="btn btn-sm" :class="type === '{{ $case->value }}' ? 'btn-primary' : 'btn-outline'"><input type="radio" name="type" value="{{ $case->value }}" x-model="type" class="sr-only">{{ $case === Type::Education ? 'Bằng cấp' : $case->label() }}</label>
            @endforeach
        </fieldset>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end">
            @include('backend.candidates._fields')
            <label class="flex flex-col"><span class="text-xs font-semibold mb-1" x-text="type === 'experience' ? 'Bắt đầu làm' : 'Ngày cấp'"></span>
                <input name="starts_on" value="{{ old('starts_on') }}" data-max-date="{{ $candidate->applied_on->toDateString() }}" class="input input-bordered input-sm w-full fp-init"></label>
            <label class="flex flex-col" x-show="type !== 'education'"><span class="text-xs font-semibold mb-1" x-text="type === 'experience' ? 'Thôi làm (trống: đang làm)' : 'Hết hạn (nếu có)'"></span>
                <input name="ends_on" value="{{ old('ends_on') }}" class="input input-bordered input-sm w-full fp-init"></label>
            <button class="btn btn-primary btn-sm justify-self-start">Thêm</button>
        </div>
    </form>
</section>
</div>
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

<x-form-widgets />
