{{-- Mức tối thiểu đến mức mục tiêu trong một ô chọn; giá trị dạng "2 đến 3". --}}
@foreach (range(1, 5) as $min)@foreach (range($min, 5) as $max)<option value="{{ $min }} đến {{ $max }}" @selected($selected === "{$min} đến {$max}")>{{ \Modules\CompetencyFramework\Enums\ProficiencyScale::range("{$min} đến {$max}") }}</option>@endforeach @endforeach
