{{-- Nghĩa của mức tối thiểu và mục tiêu. $min, $max: số mức. Truyền $live (tên biến Alpine dạng "2 đến 3") thì đổi theo ô chọn. --}}
@php($scale = \Modules\CompetencyFramework\Enums\ProficiencyScale::class)
@isset($live)
<dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-sm" x-data="{ scale: @js(collect($scale::cases())->mapWithKeys(fn ($level) => [$level->value => $level->line()])) }">
    <dt class="text-base-content/70" x-show="{{ $live }}[0] !== {{ $live }}.slice(-1)">Tối thiểu</dt><dd x-show="{{ $live }}[0] !== {{ $live }}.slice(-1)" x-text="scale[{{ $live }}[0]]"></dd>
    <dt class="text-base-content/70">Mục tiêu</dt><dd x-text="scale[{{ $live }}.slice(-1)]"></dd>
</dl>
@else
<dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-sm">
    @if ($min !== $max)<dt class="text-base-content/70">Tối thiểu</dt><dd>{{ $scale::from($min)->line() }}</dd>@endif
    <dt class="text-base-content/70">Mục tiêu</dt><dd>{{ $scale::from($max)->line() }}</dd>
</dl>
@endisset
