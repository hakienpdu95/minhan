{{-- Một Bộ chuẩn, nhận mảng $standard của FrameworkContent::standard(). $removeUrl: địa chỉ gỡ khỏi khung, chỉ có ở bản nháp. --}}
@php
    $byLevel  = fn (array $criteria) => collect($criteria)->groupBy('level');
    $generic  = fn (array $level) => \Modules\CompetencyFramework\Enums\ProficiencyScale::isGeneric($level);
    $criteria = $byLevel($standard['criteria']);
    $levels   = array_filter($standard['levels'], fn ($level) => ! $generic($level) || $criteria->has($level['level']));
@endphp
<details class="card bg-base-100 border border-base-200 shadow-sm mb-3 group" @if ($open ?? false) open @endif>
    <summary class="cursor-pointer p-4 list-none flex flex-wrap items-start gap-x-3 gap-y-1">
        <span class="font-mono text-xs badge badge-ghost badge-sm mt-0.5">{{ $standard['ref_code'] }}</span>
        <span class="font-semibold grow basis-60">{{ $standard['name'] }}</span>
        <span class="text-xs text-base-content/70">{{ $standard['group']['name'] }} · {{ count($standard['skills']) }} kỹ năng</span>
        <span class="text-sm text-base-content/80 basis-full">{{ $standard['definition'] }}</span>
    </summary>
    <div class="px-4 pb-4 text-sm space-y-4">
        <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-2">
            @foreach (['Mã bất biến' => $standard['code'], 'Phạm vi và loại trừ' => $standard['scope_and_exclusion'], 'Chủ thể kiến tạo' => $standard['lead_agencies'], 'Đối tượng áp dụng' => $standard['target_audience'], 'Chuẩn đánh giá' => $standard['assessment_basis']] as $label => $value)
            @if ($value)<div><dt class="text-xs text-base-content/70">{{ $label }}</dt><dd @class(['font-mono' => $label === 'Mã bất biến'])>{{ $value }}</dd></div>@endif
            @endforeach
        </dl>

        <div>
            <h3 class="font-semibold mb-1">Kỹ năng</h3>
            @forelse ($standard['skills'] as $skill)
            <div class="border-l-2 border-base-300 pl-3 mb-3">
                <p><span class="font-medium">{{ $skill['name'] }}</span> <span class="font-mono text-xs text-base-content/70">{{ implode(' · ', array_filter([$skill['ref_code'], $skill['code']])) }}</span>
                    @if ($skill['replaced_by_code'])<span class="badge badge-warning badge-sm">Đã thay bằng {{ $skill['replaced_by_code'] }}</span>@endif</p>
                @if ($skill['definition'])<p class="text-base-content/80">{{ $skill['definition'] }}</p>@endif
                @foreach ($byLevel($skill['criteria']) as $level => $items)
                <p class="mt-1"><b>{{ $level }}</b></p>
                <ul class="list-disc list-inside">@foreach ($items as $item)<li>{{ $item['description'] }}@if ($item['is_critical']) <span class="text-xs">(bắt buộc)</span>@endif</li>@endforeach</ul>
                @endforeach
            </div>
            @empty
            <p class="text-base-content/70">Chưa có kỹ năng.</p>
            @endforelse
        </div>

        {{-- Mô tả chung đã giải thích một lần ở _scale, ở đây chỉ hiện phần riêng của Bộ chuẩn. --}}
        @if ($levels)
        <div class="overflow-x-auto">
            <h3 class="font-semibold mb-1">Cấp độ</h3>
            <table class="table table-xs">
                <tbody>@foreach ($levels as $level)
                    <tr><th class="align-top w-10">{{ $level['level'] }}</th><td>
                        @unless ($generic($level))<p>{{ $level['behavior'] }}</p><p class="text-base-content/70">{{ $level['autonomy'] }}</p>@endunless
                        @if ($criteria->has($level['level']))<ul class="list-disc list-inside mt-1">@foreach ($criteria[$level['level']] as $item)<li>{{ $item['description'] }}@if ($item['is_critical']) <span class="text-xs">(bắt buộc)</span>@endif</li>@endforeach</ul>@endif
                    </td></tr>@endforeach
                </tbody>
            </table>
        </div>
        @elseif (! array_filter(array_column($standard['skills'], 'criteria')))
        <p class="text-base-content/70">Chưa có mô tả riêng cho từng cấp độ.</p>
        @endif
        @isset ($removeUrl)
        <form method="POST" action="{{ $removeUrl }}" class="text-right" onsubmit="return confirm('Gỡ Bộ chuẩn này khỏi khung?')">@csrf @method('DELETE')
            <button class="btn btn-ghost btn-xs text-error">Gỡ khỏi khung</button></form>
        @endisset
    </div>
</details>
