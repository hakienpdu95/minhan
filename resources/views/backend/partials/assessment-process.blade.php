{{-- Quy trình đánh giá và phát triển năng lực, đặt đầu các trang danh sách của quy trình. Cùng ẩn hiện với menu Giai đoạn 2. --}}
@if (config('navigation.show_phase_two'))
<section aria-label="Quy trình đánh giá và phát triển" class="card bg-base-100 border border-base-200 mt-3 mb-4">
    <x-process-steps :steps="app(\App\Services\AssessmentFlow::class)->steps(auth()->user())" />
    @if (\App\Support\AreaScope::allOrganizations(auth()->user()))
    <p class="px-4 pb-2 text-xs text-base-content/70">Tài khoản quản trị không thấy số việc ở từng bước, vì dữ liệu từng người chỉ mở sau khi nêu lý do. Muốn theo dõi công việc thì dùng tài khoản của đơn vị.</p>
    @endif
</section>
@endif
