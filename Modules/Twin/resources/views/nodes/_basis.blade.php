{{-- Phiếu và minh chứng đã dùng để tính một kết quả. --}}
<div class="overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>Người chấm</th><th>Điểm</th><th>Tin cậy</th><th>Tỷ trọng</th><th class="w-1/2">Minh chứng</th></tr></thead>
        <tbody>
            @foreach ($snapshot->inputs as $input)
            @php($result = $input->criterionResult)
            @php($assignment = $result?->form?->assignment)
            <tr>
                <td>{{ $assignment?->assessor?->full_name ?? 'Không rõ' }}<span class="block text-xs text-base-content/70">{{ $assignment?->assessment_method?->label() }}</span></td>
                <td>{{ $result === null ? 'Không rõ' : ($result->is_insufficient_data ? 'Chưa đủ dữ liệu' : $result->numeric_score . '/5') }}</td>
                <td>{{ \Modules\Twin\Support\TwinOverview::confidenceLabel($result?->confidence_level) }}</td>
                <td>{{ (float) $input->contribution_weight > 0 ? number_format($input->contribution_weight * 100, 0) . '%' : 'Tham khảo' }}</td>
                <td>
                    @forelse ($result?->resultEvidences ?? [] as $used)
                    @if ($evidence = $used->mapping?->evidence)
                    @can('view', $evidence)<a href="{{ route('backend.evidences.show', $evidence) }}" class="link block">{{ $evidence->title }}</a>@else<span class="block">{{ $evidence->title }}</span>@endcan
                    @elseif ($used->justification_reason)
                    <span class="block">Không có minh chứng. Lý do: {{ $used->justification_reason }}</span>
                    @endif
                    @empty
                    <span class="text-base-content/70">Không có</span>
                    @endforelse
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
