{{-- Một Bộ chuẩn, nhận mảng $standard của FrameworkContent::standard(). --}}
@php
    $scale    = \Modules\CompetencyFramework\Enums\ProficiencyScale::class;
    $byLevel  = fn (array $criteria) => collect($criteria)->groupBy('level');
    $criteria = $byLevel($standard['criteria']);
    // Mô tả chung đã giải thích một lần ở _scale, ở đây chỉ giữ phần riêng của Bộ chuẩn.
    $own = collect($standard['levels'])->mapWithKeys(function ($level) use ($scale) {
        $default = $scale::from((int) substr($level['level'], 1))->defaults();

        return [$level['level'] => array_filter([$level['behavior'] === $default['behavior'] ? null : $level['behavior'], $level['autonomy'] === $default['autonomy'] ? null : $level['autonomy']])];
    })->filter(fn ($texts, $level) => $texts || $criteria->has($level));
    $ranges  = isset($usage) ? $usage->byStandard->get($standard['code'], collect()) : collect();
    $defined = $standard['definition'] !== \Modules\CompetencyFramework\Models\CompetencyFramework::NO_DEFINITION;
@endphp
<div class="flex flex-wrap items-start gap-x-4 gap-y-1 py-2.5 text-sm" id="{{ $standard['code'] }}">
    <details class="min-w-0 grow basis-full sm:basis-60" @if ($standards->total() === 1) open @endif>
        <summary class="cursor-pointer">
            <span class="font-medium">{{ $standard['name'] }}</span>
            <span class="font-mono text-xs text-base-content/70 ml-1 whitespace-nowrap">{{ $standard['ref_code'] }}</span>
            @if ($standard['skills'])<span class="text-xs text-base-content/70 ml-1">{{ count($standard['skills']) }} kỹ năng</span>@endif
            @if (isset($unscored) && $unscored->count() < $framework->framework_competencies_count && $unscored->contains($standard['ref_code']))<span class="badge badge-sm badge-warning ml-1">Chưa có tiêu chí</span>@endif
            @if ($defined)<span class="block text-base-content/70 max-w-prose">{{ $standard['definition'] }}</span>
            @elseif (! $editable)<span class="block text-base-content/70">Chưa có định nghĩa.</span>@endif
        </summary>
        <div class="mt-3 pl-4 space-y-4">
            @if ($ranges->isNotEmpty())
            <dl class="space-y-2">
                @foreach ($ranges as $range => $profiles)
                <div><dt class="text-xs text-base-content/70">{{ $profiles->count() }} hồ sơ cần {{ $range }}</dt>
                    <dd>@foreach ($profiles->take(8) as $profile)<a class="link" href="{{ route('backend.role-profiles.edit', $profile->id) }}#nang-luc">{{ $profile->name }}</a>{{ $loop->last ? '' : '; ' }}@endforeach{{ $profiles->count() > 8 ? ' và ' . ($profiles->count() - 8) . ' hồ sơ khác' : '' }}.</dd></div>
                @endforeach
            </dl>
            @endif
            <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-2">
                @foreach (['Phạm vi và loại trừ' => $standard['scope_and_exclusion'], 'Chủ thể kiến tạo' => $standard['lead_agencies'], 'Đối tượng áp dụng' => $standard['target_audience'], 'Chuẩn đánh giá' => $standard['assessment_basis'], 'Mã bất biến' => $standard['code']] as $label => $value)
                @if ($value)<div><dt class="text-xs text-base-content/70">{{ $label }}</dt><dd @class(['font-mono' => $label === 'Mã bất biến'])>{{ $value }}</dd></div>@endif
                @endforeach
            </dl>

            @if ($standard['skills'])
            <div>
                <h4 class="font-semibold mb-1">Kỹ năng</h4>
                @foreach ($standard['skills'] as $skill)
                <div class="border-l-2 border-base-300 pl-3 mb-3">
                    <p><span class="font-medium">{{ $skill['name'] }}</span> <span class="font-mono text-xs text-base-content/70">{{ implode(' ', array_filter([$skill['ref_code'], $skill['code']])) }}</span>
                        @if ($skill['replaced_by_code'])<span class="badge badge-warning badge-sm">Đã thay bằng {{ $skill['replaced_by_code'] }}</span>@endif</p>
                    @if ($skill['definition'])<p class="text-base-content/80">{{ $skill['definition'] }}</p>@endif
                    @foreach ($byLevel($skill['criteria']) as $level => $items)
                    <p class="mt-1 font-medium">{{ $scale::name($level) }}</p>
                    <ul class="list-disc list-inside">@foreach ($items as $item)<li>{{ $item['description'] }}</li>@endforeach</ul>
                    @endforeach
                </div>
                @endforeach
            </div>
            @endif

            @if ($own->isNotEmpty())
            <div>
                <h4 class="font-semibold mb-1">Yêu cầu theo mức</h4>
                <dl class="space-y-2">
                    @foreach ($own as $level => $texts)
                    <div><dt class="font-medium">{{ $scale::name($level) }}</dt>
                        <dd>@foreach ($texts as $text)<p>{{ $text }}</p>@endforeach
                            @if ($criteria->has($level))<ul class="list-disc list-inside">@foreach ($criteria[$level] as $item)<li>{{ $item['description'] }}</li>@endforeach</ul>@endif</dd></div>
                    @endforeach
                </dl>
            </div>
            @elseif (! array_filter(array_column($standard['skills'], 'criteria')))
            <p class="text-base-content/70">Chưa có mô tả riêng cho từng cấp độ, đang dùng thang chung.</p>
            @endif
            @if ($editable)
            <form method="POST" action="{{ route('backend.competency-frameworks.standards.destroy', [$framework, $standard['code'], ...request()->query->all()]) }}" onsubmit="return confirm('Gỡ Bộ chuẩn này khỏi khung?')">@csrf @method('DELETE')
                <button class="btn btn-ghost btn-xs text-error -ml-2">Gỡ khỏi khung</button></form>
            @endif
        </div>
    </details>
    @isset ($usage)
    <span class="grow pl-4 sm:pl-0 sm:grow-0 sm:w-52 text-base-content/70">{{ $ranges->count() === 1 ? $usage->lines($standard['code'])[0] : ($ranges->isEmpty() ? 'Chưa dùng' : "{$usage->count($standard['code'])} hồ sơ dùng") }}</span>
    @endisset
    @if ($editable)
    <button type="button" class="btn btn-xs btn-ghost sm:w-32" @click="write(@js($standard['code']))" aria-label="{{ $defined ? 'Sửa' : 'Viết định nghĩa' }}: {{ $standard['name'] }}">{{ $defined ? 'Sửa' : 'Viết định nghĩa' }}</button>
    @endif
</div>
