@extends('layouts.backend')
@section('title', 'Quy tắc tính điểm')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Phiên bản & Quy tắc tính điểm</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Họ quy tắc → Phiên bản → Biến số — dùng để tính điểm minh chứng năng lực</p>
    </div>
    @can('create', \Modules\RulesEngine\Models\ScoringRuleFamily::class)
    <a href="{{ route('backend.scoring-rule-families.create') }}" class="btn btn-primary btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Tạo họ quy tắc
    </a>
    @endcan
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="card-body p-0 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Tên quy tắc</th>
                    <th>Mô tả</th>
                    <th class="text-center">Số phiên bản</th>
                    <th class="text-right">Hành động</th>
                </tr>
            </thead>
            <tbody>
                @forelse($families as $family)
                <tr>
                    <td class="font-mono text-sm">{{ $family->code }}</td>
                    <td>{{ $family->name }}</td>
                    <td class="text-base-content/60">{{ $family->description }}</td>
                    <td class="text-center">{{ $family->versions_count }}</td>
                    <td class="text-right">
                        <a href="{{ route('backend.scoring-rule-families.edit', $family) }}" class="btn btn-ghost btn-xs">Mở</a>
                        @can('delete', $family)
                        <form method="POST" action="{{ route('backend.scoring-rule-families.destroy', $family) }}"
                              class="inline" onsubmit="return confirm('Xóa họ quy tắc &quot;{{ $family->code }}&quot;?');">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-ghost btn-xs text-error">Xóa</button>
                        </form>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-base-content/50 py-8">Chưa có họ quy tắc nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($families->hasPages())
<div class="mt-4">{{ $families->links() }}</div>
@endif

@endsection
