{{-- Thang cấp độ dùng chung, giải thích một lần cho cả khung. --}}
<details class="card bg-base-100 border border-base-200 mb-4 text-sm">
    <summary class="cursor-pointer px-4 py-3">Thang cấp độ dùng chung cho mọi Bộ chuẩn: L1–L5</summary>
    <div class="overflow-x-auto px-4 pb-3">
        <table class="table table-xs">
            <thead><tr><th>Cấp độ</th><th>Yêu cầu chung</th><th>Khả năng tham gia thị trường lao động</th></tr></thead>
            <tbody>@foreach (\Modules\CompetencyFramework\Enums\ProficiencyScale::cases() as $level)
                <tr><th class="whitespace-nowrap">{{ $level->code() }} {{ $level->label() }}</th><td>{{ $level->standard() }}</td><td>{{ $level->labourMarket() }}</td></tr>@endforeach
            </tbody>
        </table>
    </div>
</details>
