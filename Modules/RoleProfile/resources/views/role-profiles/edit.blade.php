@extends('layouts.backend')
@section('title', 'Hồ sơ vị trí — ' . $roleProfile->jobPosition->name . ' ' . $roleProfile->version)

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $roleProfile->jobPosition->name }} — {{ $roleProfile->version }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            {{ $roleProfile->organization?->name }}
            · <span class="badge badge-sm {{ $roleProfile->status->badgeClass() }}">{{ $roleProfile->status->label() }}</span>
        </p>
    </div>
    <a href="{{ route('backend.role-profiles.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
</div>
@endif

<form method="POST" action="{{ route('backend.role-profiles.update', $roleProfile) }}" class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    @csrf @method('PUT')
    <div class="card-body space-y-4">

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Giá trị đầu ra / Mục tiêu vị trí</span></label>
            <input type="text" name="target_output" value="{{ old('target_output', $roleProfile->target_output) }}" class="input input-bordered input-sm w-full">
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Phạm vi trách nhiệm</span></label>
            <textarea name="responsibility_scope" rows="3" class="textarea textarea-bordered textarea-sm w-full">{{ old('responsibility_scope', $roleProfile->responsibility_scope) }}</textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Hiệu lực từ</span></label>
                <input type="datetime-local" name="effective_from"
                       value="{{ old('effective_from', $roleProfile->effective_from?->format('Y-m-d\TH:i')) }}"
                       class="input input-bordered input-sm w-full">
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Hiệu lực đến</span></label>
                <input type="datetime-local" name="effective_to"
                       value="{{ old('effective_to', $roleProfile->effective_to?->format('Y-m-d\TH:i')) }}"
                       class="input input-bordered input-sm w-full">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="form-control">
                <label class="label py-0 pb-1.5">
                    <span class="label-text font-medium">Chu kỳ rà soát</span>
                    <span class="label-text-alt text-xs text-base-content/40">Số tháng</span>
                </label>
                <input type="number" name="review_cycle_months" min="1" max="60"
                       value="{{ old('review_cycle_months', $roleProfile->review_cycle_months) }}"
                       class="input input-bordered input-sm w-full @error('review_cycle_months') input-error @enderror">
                @error('review_cycle_months')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Người phê duyệt</span></label>
                <select name="approver_id" class="select select-bordered select-sm w-full @error('approver_id') select-error @enderror">
                    <option value="">— Chưa chọn —</option>
                    @foreach($approvers as $approver)
                    <option value="{{ $approver->id }}" {{ old('approver_id', $roleProfile->approver_id) == $approver->id ? 'selected' : '' }}>{{ $approver->name }}</option>
                    @endforeach
                </select>
                @error('approver_id')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Trạng thái</span></label>
            <select name="status" class="select select-bordered select-sm w-full">
                @foreach($statuses as $s)
                <option value="{{ $s['value'] }}" {{ old('status', $roleProfile->status->value) === $s['value'] ? 'selected' : '' }}>{{ $s['text'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2">
            <button type="submit" class="btn btn-primary btn-sm">Lưu thay đổi</button>
        </div>

    </div>
</form>

<div class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    <div class="card-body">
        <h2 class="font-semibold text-base-content mb-1">Nhiệm vụ chính</h2>
        <p class="text-xs text-base-content/50 mb-4">Các nhiệm vụ chủ yếu của vị trí này, theo bối cảnh doanh nghiệp</p>

        <div class="overflow-x-auto mb-4">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Nhiệm vụ</th>
                        <th>Tần suất</th>
                        <th>Mô tả</th>
                        <th>Độ phức tạp</th>
                        <th>Độ rủi ro</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($roleProfile->tasks as $task)
                    <tr>
                        <td class="font-medium">{{ $task->name }}</td>
                        <td class="text-xs">{{ $task->frequency ?? '—' }}</td>
                        <td class="text-xs">{{ $task->description ?? '—' }}</td>
                        <td>
                            @if($task->complexity_level)
                            <span class="badge badge-sm {{ $task->complexity_level->badgeClass() }}">{{ $task->complexity_level->label() }}</span>
                            @else
                            <span class="text-base-content/30 text-xs">—</span>
                            @endif
                        </td>
                        <td>
                            @if($task->risk_level)
                            <span class="badge badge-sm {{ $task->risk_level->badgeClass() }}">{{ $task->risk_level->label() }}</span>
                            @else
                            <span class="text-base-content/30 text-xs">—</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('backend.role-profiles.tasks.destroy', [$roleProfile, $task]) }}"
                                  onsubmit="return confirm('Xóa nhiệm vụ này?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-ghost btn-xs text-error">Xóa</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center text-base-content/40 py-4">Chưa có nhiệm vụ nào.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <form method="POST" action="{{ route('backend.role-profiles.tasks.store', $roleProfile) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            @csrf
            <div class="form-control sm:col-span-2">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Tên nhiệm vụ</span></label>
                <input type="text" name="name" required class="input input-bordered input-sm w-full">
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Tần suất</span></label>
                <input type="text" name="frequency" placeholder="VD: Hàng ngày" class="input input-bordered input-sm w-full">
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Độ phức tạp</span></label>
                <select name="complexity_level" class="select select-bordered select-sm w-full">
                    <option value="">— Không đặt —</option>
                    @foreach(\Modules\RoleProfile\Enums\TaskComplexityLevel::cases() as $level)
                    <option value="{{ $level->value }}">{{ $level->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Độ rủi ro</span></label>
                <select name="risk_level" class="select select-bordered select-sm w-full">
                    <option value="">— Không đặt —</option>
                    @foreach(\Modules\RoleProfile\Enums\TaskRiskLevel::cases() as $level)
                    <option value="{{ $level->value }}">{{ $level->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-control sm:col-span-3">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Mô tả</span></label>
                <input type="text" name="description" class="input input-bordered input-sm w-full">
            </div>
            <button type="submit" class="btn btn-outline btn-sm">Thêm nhiệm vụ</button>
        </form>
    </div>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    <div class="card-body">
        <h2 class="font-semibold text-base-content mb-1">Yêu cầu năng lực</h2>
        <p class="text-xs text-base-content/50 mb-4">Mức tối thiểu và mức mục tiêu theo thang 5 cấp độ (L1–L5)</p>

        <div class="overflow-x-auto mb-4">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Năng lực</th>
                        <th>Mức tối thiểu</th>
                        <th>Mức mục tiêu</th>
                        <th>Bắt buộc</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($roleProfile->competencies as $competency)
                    <tr>
                        <td class="font-medium">{{ $competency->competency_label }}</td>
                        <td>L{{ $competency->min_level }}</td>
                        <td>L{{ $competency->target_level }}</td>
                        <td>
                            @if($competency->is_mandatory)
                            <span class="badge badge-sm badge-warning">Bắt buộc</span>
                            @else
                            <span class="badge badge-sm badge-ghost">Bổ trợ</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('backend.role-profiles.competencies.destroy', [$roleProfile, $competency]) }}"
                                  onsubmit="return confirm('Xóa yêu cầu năng lực này?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-ghost btn-xs text-error">Xóa</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center text-base-content/40 py-4">Chưa có yêu cầu năng lực nào.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <form method="POST" action="{{ route('backend.role-profiles.competencies.store', $roleProfile) }}" data-competency-form class="grid grid-cols-1 sm:grid-cols-6 gap-3 items-end">
            @csrf
            <div class="form-control min-w-0 sm:col-span-3">
                <label class="label py-0 pb-1" for="competency_id"><span class="label-text text-xs">Bộ chuẩn trong khung năng lực</span></label>
                <select id="competency_id" name="competency_id" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chọn bộ chuẩn</option>
                    @foreach($standards as $domain => $items)
                    <optgroup label="{{ $domain }}">
                        @foreach($items as $item)<option value="{{ $item->id }}" @selected(old('competency_id') === $item->id)>{{ $item->code }} – {{ $item->name }}{{ $item->in_force ? '' : ' (nháp)' }}</option>@endforeach
                    </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="form-control sm:col-span-3">
                <label class="label py-0 pb-1" for="competency_label"><span class="label-text text-xs">Hoặc tên năng lực chưa có trong khung (không dùng để chấm điểm)</span></label>
                <input type="text" id="competency_label" name="competency_label" value="{{ old('competency_label') }}" maxlength="255" class="input input-bordered input-sm w-full">
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Mức tối thiểu (1–5)</span></label>
                <input type="number" id="min_level" name="min_level" value="{{ old('min_level') }}" min="1" max="5" required class="input input-bordered input-sm w-full">
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Mức mục tiêu (1–5)</span></label>
                <input type="number" id="target_level" name="target_level" value="{{ old('target_level') }}" min="1" max="5" required class="input input-bordered input-sm w-full">
                <p id="competency-level-error" class="mt-1 text-xs text-error hidden">Mức mục tiêu phải ≥ Mức tối thiểu.</p>
            </div>
            <div class="form-control">
                <label class="label cursor-pointer justify-start gap-2 py-0 pb-1">
                    <input type="checkbox" name="is_mandatory" value="1" checked class="checkbox checkbox-sm">
                    <span class="label-text text-xs">Bắt buộc</span>
                </label>
                <button type="submit" class="btn btn-outline btn-sm">Thêm yêu cầu</button>
            </div>
        </form>
    </div>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    <div class="card-body">
        <h2 class="font-semibold text-base-content mb-1">Tạo phiên bản mới</h2>
        <p class="text-xs text-base-content/50 mb-4">
            Không sửa trực tiếp phiên bản đang hiệu lực — tạo bản mới sẽ sao chép toàn bộ nhiệm vụ và yêu cầu
            năng lực hiện tại sang phiên bản nháp để bạn chỉnh sửa, không ảnh hưởng bản sao số đã chấm ở phiên bản cũ.
        </p>
        <form method="POST" action="{{ route('backend.role-profiles.new-version', $roleProfile) }}" class="flex gap-3 items-end">
            @csrf
            <div class="form-control">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Số phiên bản mới</span></label>
                <input type="text" name="version" required class="input input-bordered input-sm w-full">
            </div>
            <button type="submit" class="btn btn-outline btn-sm">Tạo phiên bản mới</button>
        </form>
    </div>
</div>

<form method="POST" action="{{ route('backend.role-profiles.destroy', $roleProfile) }}"
      onsubmit="return confirm('Xóa hồ sơ vị trí phiên bản này?');">
    @csrf @method('DELETE')
    <button type="submit" class="btn btn-ghost btn-sm text-error">Xóa phiên bản này</button>
</form>

@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite([
        'resources/js/modules/tom-select.js',
        'Modules/RoleProfile/resources/assets/js/role-profile.js',
    ], 'build/backend')
@endpush
