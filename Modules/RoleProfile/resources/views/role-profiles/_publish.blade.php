{{-- Chỉ hiện việc làm được ở trạng thái hiện tại. Điểm rà soát và điều kiện chưa xác nhận là chặn (UpdateRoleProfileAction); các dòng khác để nhắc. --}}
@php
    use Modules\RoleProfile\Enums\RoleProfileStatus as Status;
    $status  = $roleProfile->status;
    $drafts  = $roleProfile->competencies->filter(fn ($item) => $item->competency && ! $item->competency->in_force)->count();
    $blocked = $status === Status::Draft && ($openIssues->isNotEmpty() || $unconfirmed);
    // tab => việc còn thiếu
    $todo = array_filter([
        'ra-soat'   => $openIssues->isEmpty() ? null : "Còn {$openIssues->count()} điểm rà soát" . ($editable ? ', phải xử lý hết mới cho hiệu lực được' : ''),
        'mo-ta'     => $hasScope ? null : 'Thiếu phạm vi trách nhiệm hoặc bản mô tả công việc',
        'nhiem-vu'  => $roleProfile->tasks->isNotEmpty() ? null : 'Chưa có nhiệm vụ',
        'nang-luc'  => $roleProfile->competencies->isEmpty() ? 'Chưa có yêu cầu năng lực' : ($drafts ? "Khung năng lực chưa ban hành ({$drafts} năng lực)" : null),
        'dieu-kien' => $roleProfile->requirements->isEmpty() ? 'Chưa có điều kiện đầu vào nên chưa nhận được ứng viên' . ($editable ? '; ban hành rồi thì không thêm được vào phiên bản này' : '; muốn thêm hãy tạo phiên bản mới') : ($unconfirmed ? "Còn {$unconfirmed} điều kiện đầu vào chưa xác nhận" . ($editable ? ', phải xác nhận hoặc xóa mới cho hiệu lực được' : '') : null),
    ]);
    if ($status === Status::Retired) {
        $todo = [];
    }
    $current = $versions->where('status', Status::Active)->where('id', '!=', $roleProfile->id)->pluck('version')->implode(', ');
    $ask     = "Cho hiệu lực phiên bản {$roleProfile->version} ngay bây giờ?" . ($current ? " Phiên bản {$current} đang dùng sẽ bị thu hồi." : '');
@endphp
<div class="max-w-2xl">
    <h2 class="font-semibold text-lg mb-2">Ban hành</h2>
    @if ($todo)
    <ul class="divide-y divide-base-200 text-sm mb-4">
        @foreach ($todo as $target => $text)
        <li class="flex items-center gap-3 py-2">
            <span class="size-2 shrink-0 rounded-full {{ $target === 'ra-soat' || ($target === 'dieu-kien' && $unconfirmed) ? 'bg-error' : 'bg-warning' }}" aria-hidden="true"></span>
            @if ($target === 'nang-luc' && $drafts && $frameworks->isNotEmpty())
            <a class="link flex-1" href="{{ route('backend.competency-frameworks.edit', $frameworks->first()) }}">{{ $text }}</a>
            @else
            <button type="button" class="link flex-1 text-left" @click="go('{{ $target }}')">{{ $text }}</button>
            @endif
        </li>
        @endforeach
    </ul>
    @elseif ($status === Status::Draft)
    <p class="text-sm mb-4">Hồ sơ đã đủ nội dung.</p>
    @endif

    @include('roleprofile::role-profiles._changes')

    @if ($status === Status::Draft)
    <form method="POST" action="{{ route('backend.role-profiles.update', $roleProfile) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($ask) }})" class="flex flex-wrap items-end gap-3">
        @csrf @method('PUT')
        <input type="hidden" name="status" value="{{ Status::Active->value }}">
        <label class="flex flex-col w-44"><span class="text-xs font-medium mb-1">Hiệu lực từ</span>
            <input name="effective_from" value="{{ old('effective_from', $roleProfile->effective_from?->format('Y-m-d')) }}" placeholder="Hôm nay" data-max-date="today" class="input input-bordered input-sm w-full fp-init"></label>
        <button class="btn btn-primary btn-sm" @disabled($blocked)>Cho hiệu lực</button>
    </form>
    <p class="text-sm text-base-content/70 mt-2">Có hiệu lực ngay khi ban hành, nên không chọn được ngày sau hôm nay.{{ $current ? " Phiên bản {$current} đang dùng sẽ bị thu hồi." : '' }}</p>
    @else
    <p class="text-sm mb-4">Hiệu lực từ {{ $roleProfile->effective_from?->format('d/m/Y') ?? 'ngày chưa ghi' }}{{ $roleProfile->effective_to ? " đến {$roleProfile->effective_to->format('d/m/Y')}" : '' }}.
        {{ $issued ? 'Tên vị trí, tổ chức, khung và năng lực trên trang là nội dung đã lưu lúc ban hành.' : 'Phiên bản này chưa lưu nội dung lúc ban hành, nên tên vị trí, khung và năng lực hiển thị theo danh mục hiện tại.' }}</p>
    @endif
    @if ($status === Status::Active)
    <form method="POST" action="{{ route('backend.role-profiles.update', $roleProfile) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from("Thu hồi phiên bản {$roleProfile->version}? Vị trí sẽ không còn phiên bản nào hiệu lực.") }})">
        @csrf @method('PUT')<button name="status" value="{{ Status::Retired->value }}" class="btn btn-ghost btn-sm text-error -ml-3">Thu hồi</button>
    </form>
    @elseif ($status === Status::Draft)
    <form method="POST" action="{{ route('backend.role-profiles.destroy', $roleProfile) }}" onsubmit="return confirm('Xóa hồ sơ vị trí phiên bản này?');" class="mt-6">
        @csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-error -ml-3">Xóa phiên bản này</button>
    </form>
    @endif
</div>
