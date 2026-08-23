@extends('layouts.backend')
@section('title', 'Phiếu đánh giá của tôi')

@section('content')

<div class="mb-6">
    <h1 class="text-2xl font-bold text-base-content">Phiếu đánh giá của tôi</h1>
    <p class="text-sm text-base-content/50 mt-0.5">Các phiếu bạn được phân công chấm điểm</p>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Đợt đánh giá</th>
                    <th>Người được đánh giá</th>
                    <th>Phương pháp</th>
                    <th>Trạng thái phiếu</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($forms as $form)
                <tr>
                    <td>{{ $form->assignment->cycle->name }}</td>
                    <td>{{ $form->assignment->subject->full_name }}</td>
                    <td><span class="badge badge-sm {{ $form->assignment->assessment_method->badgeClass() }}">{{ $form->assignment->assessment_method->label() }}</span></td>
                    <td><span class="badge badge-sm {{ $form->status->badgeClass() }}">{{ $form->status->label() }}</span></td>
                    <td class="text-right">
                        <a href="{{ route('backend.appraisal-forms.show', $form) }}" class="btn btn-ghost btn-xs">Mở phiếu</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-base-content/40 py-6">Bạn chưa được phân công phiếu đánh giá nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
