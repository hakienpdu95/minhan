{{-- Thang mức dùng chung, giải thích một lần cho cả khung. --}}
<details class="text-sm">
    <summary class="cursor-pointer text-base-content/70">Thang 5 mức: mỗi mức nghĩa là gì</summary>
    <div class="overflow-x-auto mt-2">
        <table class="table table-xs">
            <thead><tr><th>Mức</th><th>Người ở mức này</th><th class="hidden sm:table-cell">Thường ứng với</th></tr></thead>
            <tbody>@foreach (\Modules\CompetencyFramework\Enums\ProficiencyScale::cases() as $level)
                <tr><th class="sm:whitespace-nowrap">{{ $level->value }}. {{ $level->label() }}</th><td>{{ $level->standard() }}<span class="block sm:hidden text-base-content/70">{{ $level->labourMarket() }}</span></td><td class="hidden sm:table-cell">{{ $level->labourMarket() }}</td></tr>@endforeach
            </tbody>
        </table>
    </div>
</details>
