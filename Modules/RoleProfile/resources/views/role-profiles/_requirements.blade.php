{{-- Điều kiện đầu vào để đối chiếu ứng viên. Người phụ trách nhập theo văn bản rồi xác nhận từng điều kiện. --}}
@php
    use Modules\RoleProfile\Enums\RequirementLevel as Level;
    $requirements = $roleProfile->requirements;
    $bases        = $requirements->whereNull('alternative_of_id');
    $source       = array_filter(array_intersect_key($roleProfile->job_description ?? [], array_flip(['education', 'training', 'experience', 'other_requirements'])));
@endphp
<div id="dieu-kien" class="card bg-base-100 shadow-sm border border-base-200 mb-6" x-data="{ type: @js(old('type', 'education')), level: @js(old('level', 'mandatory')) }"><div class="card-body">
    <h2 class="font-semibold mb-1">Điều kiện đầu vào</h2>
    <p class="text-xs text-base-content/70 mb-3">Dùng để đối chiếu <a class="link link-primary" href="{{ route('backend.candidates.index') }}">ứng viên</a>. Chỉ điều kiện đã xác nhận mới được dùng.</p>
    @if ($source)
    <details class="border border-base-200 rounded-box mb-3 text-sm"><summary class="cursor-pointer px-4 py-2">Bản mô tả công việc ghi gì</summary>
        <dl class="px-4 pb-3 space-y-2">@foreach ($source as $key => $text)<div><dt class="text-xs text-base-content/70">{{ \Modules\RoleProfile\Models\RoleProfile::SECTIONS[$key] }}</dt><dd class="whitespace-pre-line">{{ $text }}</dd></div>@endforeach</dl></details>
    @endif
    <div class="overflow-x-auto mb-3"><table class="table table-sm">
        <thead><tr><th>Điều kiện</th><th>Mức</th><th>Xác nhận</th><th></th></tr></thead>
        <tbody>
            @forelse ($bases->flatMap(fn ($base) => $requirements->where('alternative_of_id', $base->id)->prepend($base)) as $item)
            <tr>
                <td @class(['min-w-56', 'pl-8' => $item->alternative_of_id])>{{ $item->alternative_of_id ? 'hoặc ' : '' }}{{ $item->summary() }}
                    <span class="block text-xs text-base-content/70">{{ $item->type->label() }}{{ $item->note ? " · {$item->note}" : '' }}</span></td>
                <td>{{ $item->level->label() }}</td>
                <td class="text-sm">@if ($item->confirmed_at){{ $item->confirmer->name }}, {{ $item->confirmed_at->format('d/m/Y') }}
                    @else<form method="POST" action="{{ route('backend.role-profiles.requirements.confirm', [$roleProfile, $item]) }}">@csrf<button class="btn btn-outline btn-xs">Xác nhận</button></form>@endif</td>
                <td class="text-right"><form method="POST" action="{{ route('backend.role-profiles.requirements.destroy', [$roleProfile, $item]) }}" onsubmit="return confirm('Xóa điều kiện này?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs text-error">Xóa</button></form></td>
            </tr>
            @empty
            <tr><td colspan="4" class="text-center py-4 text-base-content/70">Chưa có điều kiện nào.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <form method="POST" action="{{ route('backend.role-profiles.requirements.store', $roleProfile) }}" class="grid gap-3 sm:grid-cols-4 items-end">@csrf
        <label class="flex flex-col"><span class="text-xs font-medium mb-1">Loại</span>
            <select name="type" x-model="type" class="select select-bordered select-sm w-full">
                @foreach (\Modules\RoleProfile\Enums\RequirementType::cases() as $case)<option value="{{ $case->value }}">{{ $case->label() }}</option>@endforeach
            </select></label>
        @include('backend.candidates._fields', ['majorGroups' => true])
        <label class="flex flex-col" x-show="type === 'experience'"><span class="text-xs font-medium mb-1">Số tháng tối thiểu</span>
            <input type="number" name="min_months" value="{{ old('min_months') }}" min="1" max="600" :disabled="type !== 'experience'" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col"><span class="text-xs font-medium mb-1">Mức</span>
            <select name="level" x-model="level" class="select select-bordered select-sm w-full">
                @foreach (Level::cases() as $case)@continue($case === Level::Equivalent && $bases->isEmpty())<option value="{{ $case->value }}">{{ $case->label() }}</option>@endforeach
            </select></label>
        <label class="flex flex-col min-w-0 sm:col-span-2" x-show="level === 'equivalent'"><span class="text-xs font-medium mb-1">Thay cho điều kiện</span>
            <select name="alternative_of_id" :disabled="level !== 'equivalent'" class="select select-bordered select-sm w-full"><option value="">Chọn</option>
                @foreach ($bases as $base)<option value="{{ $base->id }}" @selected(old('alternative_of_id') === $base->id)>{{ $base->summary() }}</option>@endforeach
            </select></label>
        <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Căn cứ (mục, trang trong văn bản)</span>
            <input name="note" value="{{ old('note') }}" maxlength="500" class="input input-bordered input-sm w-full"></label>
        <button class="btn btn-outline btn-sm">Thêm điều kiện</button>
    </form>
</div></div>
