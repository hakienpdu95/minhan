{{-- Mỗi loại điều kiện một khối: văn bản ghi gì, đã nhập gì. Người phụ trách nhập theo văn bản rồi xác nhận từng điều kiện để đối chiếu ứng viên. --}}
@php
    use Modules\RoleProfile\Enums\RequirementType as Type;
    $requirements = $roleProfile->requirements;
    $bases        = $requirements->whereNull('alternative_of_id');
    $said         = array_column($issued['requirements'] ?? [], 'summary', 'id');
    $sources      = ['education' => 'education', 'certificate' => 'training', 'experience' => 'experience', 'other' => 'other_requirements'];
@endphp
<div x-data="{ adding: @js(old('type', '')) }">
    <h2 class="font-semibold text-lg">Điều kiện đầu vào</h2>
    <p class="text-sm text-base-content/70 mb-2">{{ $editable ? 'Nhập theo văn bản rồi xác nhận. ' : '' }}Chỉ điều kiện đã xác nhận mới dùng để đối chiếu <a class="link link-primary" href="{{ route('backend.candidates.index', $unconfirmed < $requirements->count() ? ['profile' => $roleProfile->id] : []) }}">ứng viên</a>.</p>
    <div class="divide-y divide-base-200">
        @foreach (Type::cases() as $type)
        @php
            $items = $bases->where('type', $type)->flatMap(fn ($base) => $requirements->where('alternative_of_id', $base->id)->prepend($base));
            $text  = $roleProfile->job_description[$sources[$type->value]] ?? null;
        @endphp
        <div class="py-4">
            <div class="flex items-center justify-between gap-3">
                <h3 class="font-medium text-sm">{{ $type->label() }}</h3>
                @if ($editable)<button type="button" class="btn btn-ghost btn-xs" x-show="adding !== '{{ $type->value }}'" @click="adding = '{{ $type->value }}'" aria-label="Thêm {{ mb_strtolower($type->label()) }}">Thêm</button>@endif
            </div>
            @if (filled($text))
            <div x-data="{ full: false }" class="text-sm text-base-content/70 max-w-prose">
                <p class="whitespace-pre-line break-words" :class="full || 'line-clamp-2'">{{ $text }}</p>
                @if (mb_strlen($text) > 160)<button type="button" class="link" @click="full = !full" x-text="full ? 'Thu gọn' : 'Xem hết'"></button>@endif
            </div>
            @endif
            @if ($items->isNotEmpty())
            <ul class="mt-2 space-y-2">
                @foreach ($items as $item)
                <li @class(['flex flex-wrap items-center gap-x-3 gap-y-1 text-sm', 'pl-6' => $item->alternative_of_id])>
                    <span class="min-w-0 flex-1 basis-60">{{ $item->alternative_of_id ? 'hoặc ' : '' }}{{ $said[$item->id] ?? $item->summary() }}
                        @if ($item->level === \Modules\RoleProfile\Enums\RequirementLevel::Preferred)<span class="badge badge-sm badge-ghost">Ưu tiên</span>@endif
                        @if ($item->note)<span class="block text-xs text-base-content/70">{{ $item->note }}</span>@endif</span>
                    @if ($item->confirmed_at)
                    <span class="text-xs text-base-content/70">{{ $item->confirmer?->name }} xác nhận {{ $item->confirmed_at->format('d/m/Y') }}</span>
                    @elseif (! $editable)
                    <span class="text-xs text-base-content/70">Chưa xác nhận</span>
                    @else
                    <form method="POST" action="{{ route('backend.role-profiles.requirements.confirm', [$roleProfile, $item]) }}">@csrf<button class="btn btn-outline btn-xs">Xác nhận</button></form>
                    @endif
                    @if ($editable)<form method="POST" action="{{ route('backend.role-profiles.requirements.destroy', [$roleProfile, $item]) }}" onsubmit="return confirm('Xóa điều kiện này?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs text-error" aria-label="Xóa {{ $item->summary() }}">Xóa</button></form>@endif
                </li>
                @endforeach
            </ul>
            @elseif (! $editable)
            <p class="text-sm text-base-content/70">Chưa nhập điều kiện.</p>
            @endif
            @if ($editable)<div x-show="adding === '{{ $type->value }}'" x-cloak>@include('roleprofile::role-profiles._requirement_form')</div>@endif
        </div>
        @endforeach
    </div>
</div>
