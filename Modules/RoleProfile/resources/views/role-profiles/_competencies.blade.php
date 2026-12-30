@php
    $saved    = array_column($issued['competencies'] ?? [], null, 'id');
    $own      = fn ($item) => $saved[$item->competency_id ?? '']['own_levels'] ?? $item->ownLevelTexts();
    $items    = $roleProfile->competencies->sortBy(fn ($item) => $item->competency?->code ?? $item->competency_label, SORT_NATURAL);
    $optional = $items->where('is_mandatory', false)->count();
    // Mức gợi ý: mức đang dùng nhiều nhất trong hồ sơ.
    $levels   = old('min_level') ? old('min_level') . ' đến ' . old('target_level') : ($items->countBy(fn ($item) => "{$item->min_level} đến {$item->target_level}")->sortDesc()->keys()->first() ?? '2 đến 3');
    $adding   = $editable && $standards->isNotEmpty() && ($items->isEmpty() || $errors->hasAny(['competency_id', 'min_level', 'target_level']));
@endphp
<div x-data="{ framework: @js(old('framework_code', $frameworks->first()?->code) ?? ''), outside: @js($outside), get removed() { return this.outside[this.framework] ?? [] }, choosing: @js($frameworks->isEmpty() || $errors->has('framework_code')), adding: @js($adding), levels: @js($levels), row: {}, change(row) { this.row = row; this.$refs.change.showModal() } }">
    <div class="flex flex-wrap sm:flex-nowrap items-start justify-between gap-3 mb-4">
        <div>
            <h2 class="font-semibold text-lg">Yêu cầu năng lực</h2>
            <p class="text-sm text-base-content/70">
                @if ($issued && $issued['frameworks'])
                Theo khung {{ implode(', ', array_map(fn ($item) => "{$item['name']} {$item['version']}", $issued['frameworks'])) }}.
                @elseif ($frameworks->isNotEmpty())
                Theo khung
                @foreach ($frameworks as $framework)<a class="link link-primary" href="{{ route('backend.competency-frameworks.edit', $framework) }}">{{ $framework->name }} {{ $framework->version }}</a> ({{ mb_strtolower($framework->status->label()) }}){{ $loop->last ? '.' : ', ' }}@endforeach
                @if ($editable)<button type="button" class="link" x-show="!choosing" @click="choosing = true">Đổi khung</button>@endif
                @elseif ($roleProfile->framework_code)
                Khung {{ $roleProfile->framework_code }} không còn phiên bản nào dùng được.
                @else
                Hồ sơ chưa chọn khung năng lực.
                @endif
                {{ $optional || $items->isEmpty() ? '' : 'Tất cả đều bắt buộc.' }}
            </p>
            @if ($items->isNotEmpty() && $items->every(fn ($item) => ! $own($item)))
            <p class="text-sm text-base-content/70">Khung chưa mô tả riêng từng năng lực, nên các mức dưới đây dùng mô tả chung của thang 5 mức.</p>
            @endif
        </div>
        @if ($editable && $standards->isNotEmpty())<button type="button" class="btn btn-outline btn-sm" x-show="!adding" @click="adding = true">Thêm năng lực</button>@endif
    </div>

    @if ($editable)
    <form x-show="choosing" x-cloak method="POST" action="{{ route('backend.role-profiles.framework', $roleProfile) }}" class="flex flex-wrap items-end gap-3 border border-base-300 rounded-box p-4 mb-4">
        @csrf @method('PUT')
        <div class="flex flex-col min-w-0 w-full sm:w-auto sm:flex-1"><label for="framework_code" class="text-xs font-medium mb-1">Khung năng lực của hồ sơ</label>
            <select id="framework_code" name="framework_code" x-model="framework" required class="select select-bordered select-sm w-full ts-init">
                <option value="">Chọn khung</option>
                @foreach ($options as $item)<option value="{{ $item->code }}" @selected(old('framework_code', $frameworks->first()?->code) === $item->code)>{{ \Modules\RoleProfile\Support\SelectableCompetencies::label($item) }}</option>@endforeach
            </select></div>
        <div x-show="removed.length" class="order-last w-full text-sm rounded-box bg-warning/20 p-3" role="status">
            <p class="font-medium">Khung này không có <span x-text="removed.length"></span> năng lực đang ghi trong hồ sơ. Đổi khung sẽ gỡ các năng lực đó cùng mức cần đạt:</p>
            <ul class="list-disc pl-5 my-2 sm:columns-2"><template x-for="name in removed"><li x-text="name"></li></template></ul>
            <p>Sau đó thêm lại năng lực theo khung mới. Chọn lại khung cũ không tự khôi phục các năng lực đã gỡ.</p>
        </div>
        <input type="hidden" name="remove" :value="removed.length">
        <div class="flex flex-wrap justify-end gap-2 ml-auto">
            @if ($frameworks->isNotEmpty())<button type="button" class="btn btn-ghost btn-sm" @click="choosing = false">Hủy</button>@endif
            <button class="btn btn-sm" :class="removed.length ? 'btn-warning' : 'btn-primary'" x-text="removed.length ? `Đổi khung và gỡ ${removed.length} năng lực` : 'Lưu khung'">Lưu khung</button>
        </div>
    </form>
    <form x-show="adding" x-cloak method="POST" action="{{ route('backend.role-profiles.competencies.store', $roleProfile) }}" class="border border-base-300 rounded-box p-4 mb-4">
        @csrf
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex flex-col min-w-0 w-full lg:w-auto lg:flex-1"><label for="competency_id" class="text-xs font-medium mb-1">Bộ chuẩn</label>
                <select id="competency_id" name="competency_id" required class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chọn trong {{ $standards->flatten(1)->count() }} Bộ chuẩn chưa dùng</option>
                    @foreach ($standards as $domain => $options)
                    <optgroup label="{{ $domain }}">
                        @foreach ($options as $item)<option value="{{ $item->id }}" @selected(old('competency_id') === $item->id)>{{ $item->code }} – {{ $item->name }}</option>@endforeach
                    </optgroup>
                    @endforeach
                </select></div>
            <div class="flex flex-col w-full sm:w-72"><label for="levels" class="text-xs font-medium mb-1">Mức cần đạt</label>
                <select id="levels" x-model="levels" class="select select-bordered select-sm w-full ts-init">
                    @include('roleprofile::role-profiles._level_options', ['selected' => $levels])
                </select>
                <input type="hidden" name="min_level" :value="levels[0]"><input type="hidden" name="target_level" :value="levels.slice(-1)"></div>
            <label class="flex items-center gap-2 h-8 text-sm cursor-pointer"><input type="hidden" name="is_mandatory" value="0"><input type="checkbox" name="is_mandatory" value="1" checked class="checkbox checkbox-sm"> Bắt buộc</label>
            <div class="flex gap-2 ml-auto">
                <button type="button" class="btn btn-ghost btn-sm" @click="adding = false">Hủy</button>
                <button class="btn btn-primary btn-sm">Thêm</button>
            </div>
        </div>
        <div class="mt-3">@include('roleprofile::role-profiles._levels', ['live' => 'levels'])</div>
    </form>
    @endif

    @if ($items->isEmpty())<p class="text-sm text-base-content/70 py-4">Chưa có yêu cầu năng lực nào.</p>@endif
    {{-- Gộp theo mức cần đạt để mỗi mức chỉ giải thích một lần. --}}
    @foreach ($items->groupBy(fn ($item) => "{$item->min_level} đến {$item->target_level}")->sortKeysDesc() as $range => $same)
    <section class="mt-6">
        <h3 class="font-semibold">{{ \Modules\CompetencyFramework\Enums\ProficiencyScale::range($range) }} <span class="font-normal text-sm text-base-content/70">({{ $same->count() }} năng lực)</span></h3>
        @if ($same->contains(fn ($item) => count($own($item)) < count(array_unique([$item->min_level, $item->target_level]))))
        <div class="mt-1">@include('roleprofile::role-profiles._levels', ['min' => $same->first()->min_level, 'max' => $same->first()->target_level])</div>
        @endif
        <div class="grid gap-x-10 gap-y-4 lg:grid-cols-2 mt-3">
            @foreach ($same->groupBy(fn ($item) => $item->competency ? ($item->competency->domain?->name ?? 'Chưa phân nhóm') : 'Không còn trong khung') as $domain => $group)
            <div class="min-w-0">
                <h4 class="text-sm text-base-content/70 border-b border-base-300 pb-1">{{ $domain }}</h4>
                <ul class="divide-y divide-base-200">
                    @foreach ($group as $item)
                    <li class="flex items-start gap-3 py-1.5 text-sm">
                        <div class="min-w-0 flex-1" @if ($item->competency) title="{{ $item->competency->code }}" @endif>{{ $saved[$item->competency_id ?? '']['name'] ?? $item->competency?->name ?? $item->competency_label }}
                            @unless ($item->is_mandatory)<span class="badge badge-sm badge-ghost">Bổ trợ</span>@endunless
                            @if ($item->competency && $flagged->contains("competencies.{$item->competency->code}"))<a href="#ra-soat" @click.prevent="go('ra-soat')" class="badge badge-sm badge-warning">Cần rà soát</a>@endif
                            @foreach ($own($item) as $value => $text)<p class="text-base-content/70">{{ $value === $item->target_level ? 'Mục tiêu' : 'Tối thiểu' }}: {{ $text }}</p>@endforeach
                        </div>
                        @if ($editable)
                        <button type="button" class="btn btn-ghost btn-xs" aria-label="Đổi mức {{ $item->competency?->name ?? $item->competency_label }}"
                            @click="change(@js(['url' => route('backend.role-profiles.competencies.update', [$roleProfile, $item]), 'name' => $item->competency?->name ?? $item->competency_label, 'now' => $item->levelRange(), 'min' => $item->min_level, 'max' => $item->target_level, 'must' => $item->is_mandatory, 'was' => [$item->min_level, $item->target_level, $item->is_mandatory], 'own' => (object) $item->ownLevelTexts(true)]))">Đổi mức</button>
                        <form method="POST" action="{{ route('backend.role-profiles.competencies.destroy', [$roleProfile, $item]) }}" onsubmit="return confirm('Xóa yêu cầu năng lực này?');">
                            @csrf @method('DELETE')<button class="btn btn-ghost btn-xs text-error" aria-label="Xóa {{ $item->competency_label }}">Xóa</button>
                        </form>
                        @endif
                    </li>
                    @endforeach
                </ul>
            </div>
            @endforeach
        </div>
    </section>
    @endforeach

    @if ($editable && $items->isNotEmpty())
    <dialog x-ref="change" class="modal" aria-labelledby="change-title">
        <form method="POST" :action="row.url" class="modal-box max-w-2xl">
            @csrf @method('PUT')
            <h3 id="change-title" class="font-semibold text-lg" x-text="row.name"></h3>
            <p class="text-sm text-base-content/70">Đang ghi: <span x-text="row.now"></span></p>
            <table class="w-full text-sm mt-4">
                <thead><tr class="border-b border-base-300 text-left"><th class="py-2 font-medium">Mức</th><th class="w-20 text-center font-medium">Tối thiểu</th><th class="w-20 text-center font-medium">Mục tiêu</th></tr></thead>
                <tbody class="divide-y divide-base-200">
                    @foreach (\Modules\CompetencyFramework\Enums\ProficiencyScale::cases() as $level)
                    <tr :class="row.min <= {{ $level->value }} && {{ $level->value }} <= row.max && 'bg-base-200'">
                        <td class="p-2"><span class="font-medium">{{ $level->value }}. {{ $level->label() }}</span>
                            <span class="block text-base-content/70" x-text="row.own?.[{{ $level->value }}] ?? @js($level->standard())"></span></td>
                        <td class="text-center"><input type="radio" name="min_level" value="{{ $level->value }}" x-model.number="row.min" @change="row.max = Math.max(row.min, row.max)" aria-label="Tối thiểu: {{ $level->label() }}" class="radio radio-sm"></td>
                        <td class="text-center"><input type="radio" name="target_level" value="{{ $level->value }}" x-model.number="row.max" @change="row.min = Math.min(row.min, row.max)" aria-label="Mục tiêu: {{ $level->label() }}" class="radio radio-sm radio-primary"></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            <label class="flex items-center gap-2 mt-4 text-sm cursor-pointer"><input type="hidden" name="is_mandatory" value="0"><input type="checkbox" name="is_mandatory" value="1" x-model="row.must" class="checkbox checkbox-sm"> Bắt buộc</label>
            <div class="modal-action mt-4">
                <button type="button" class="btn btn-ghost btn-sm" @click="$refs.change.close()">Hủy</button>
                <button class="btn btn-primary btn-sm" :disabled="String([row.min, row.max, row.must]) === String(row.was)">Lưu</button>
            </div>
        </form>
        <div class="modal-backdrop" @click="$refs.change.close()"></div>
    </dialog>
    @endif
</div>
