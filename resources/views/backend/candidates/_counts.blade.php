@foreach (\App\Enums\RequirementOutcome::cases() as $case)
@if ($counts[$case->value])<span class="badge badge-sm {{ $case->badgeClass() }} whitespace-nowrap">{{ $case->label() }}: {{ $counts[$case->value] }}</span>@endif
@endforeach
@if (! array_sum($counts))<span class="text-xs text-base-content/70">Không có điều kiện bắt buộc</span>@endif
