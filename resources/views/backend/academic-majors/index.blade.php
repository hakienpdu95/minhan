@extends('layouts.backend')
@section('title', 'Danh mục ngành đào tạo')

@section('content')
<div x-data="academicMajorListPage({{ Js::from([
    'apiUrl' => route('backend.api.academic-majors'),
]) }})">

    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold text-base-content">Danh mục ngành đào tạo</h1>
            <p class="text-sm text-base-content/50 mt-0.5">Mã ngành đào tạo Đại học/Thạc sĩ/Tiến sĩ — phân cấp 3 bậc, chỉ đọc</p>
        </div>
        <div class="flex items-center gap-2" x-show="!loading">
            <span class="badge badge-ghost badge-lg gap-1.5">
                <span class="font-semibold" x-text="totalCount"></span>
                <span class="text-base-content/50">ngành</span>
            </span>
        </div>
    </div>

    <div class="card bg-base-100 shadow-sm border border-base-200 mb-4">
        <div class="card-body py-3 px-4">
            <div class="flex flex-wrap items-end gap-3">
                <div class="form-control max-w-md grow">
                    <label class="label py-0.5">
                        <span class="label-text text-xs font-medium">Tìm kiếm</span>
                        <span class="label-text-alt text-xs text-base-content/40">Mã hoặc tên ngành — tìm toàn bộ danh mục</span>
                    </label>
                    <div class="input input-sm input-bordered flex items-center gap-2 bg-base-100">
                        <svg class="w-3.5 h-3.5 text-base-content/40 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <input type="text" x-model="filters.search" @input.debounce.250ms="applyFilter()"
                               placeholder="Nhập mã hoặc tên ngành..."
                               class="grow bg-transparent outline-none text-sm"/>
                        <button x-show="filters.search" @click="clearSearch()"
                                class="text-base-content/30 hover:text-base-content transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="form-control">
                    <label class="label py-0.5">
                        <span class="label-text text-xs font-medium">Trình độ</span>
                    </label>
                    <select x-model="filters.educationLevel" @change="applyFilter()"
                            class="select select-sm select-bordered bg-base-100 min-w-[160px]">
                        <option value="">Tất cả trình độ</option>
                        <option value="bachelor">Đại học</option>
                        <option value="master">Thạc sĩ</option>
                        <option value="doctorate">Tiến sĩ</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card bg-base-100 shadow-sm border border-base-200 relative">
        <div class="card-body p-0 overflow-hidden rounded-2xl tabulator-daisy">
            <div id="academic-major-table"></div>
        </div>

        <div x-show="loading" x-transition.opacity
             class="absolute inset-0 flex items-center justify-center bg-base-100/70 rounded-2xl z-10">
            <span class="loading loading-spinner loading-md text-base-content/40"></span>
        </div>

        <div x-show="error" x-cloak
             class="absolute inset-0 flex items-center justify-center bg-base-100/90 rounded-2xl z-10">
            <div class="text-center px-6">
                <p class="text-sm text-error font-medium">Không tải được danh mục</p>
                <button class="btn btn-xs btn-outline mt-2" @click="reload()">Thử lại</button>
            </div>
        </div>
    </div>

</div>
@endsection

@push('styles')
    <x-tabulator-theme />
@endpush

@push('scripts')
    @vite(['resources/js/modules/tabulator.js'], 'build/backend')
    <script>
    function esc(v) {
        if (v == null) return '';
        return String(v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function flattenAcademicMajors(nodes, out) {
        for (const node of nodes) {
            const { _children, ...rest } = node;
            out.push(rest);
            if (_children && _children.length) flattenAcademicMajors(_children, out);
        }
        return out;
    }

    document.addEventListener('alpine:init', () => {
        Alpine.data('academicMajorListPage', (serverData = {}) => {
            const { apiUrl = '' } = serverData;
            let tableInst = null;
            let treeData  = [];
            let flatData  = [];

            const LEVEL_LABELS = ['', 'Nhóm ngành', 'Nhóm ngành hẹp', 'Ngành'];
            const EDU_LABELS   = { bachelor: 'Đại học', master: 'Thạc sĩ', doctorate: 'Tiến sĩ' };

            const COLUMNS = [
                {
                    title: 'Mã', field: 'code', width: 110, minWidth: 90, resizable: false,
                    sorter: 'string',
                    formatter(cell) {
                        return '<span class="font-mono text-xs font-medium bg-base-200 rounded px-1.5 py-0.5 whitespace-nowrap">'
                            + esc(cell.getValue()) + '</span>';
                    },
                },
                {
                    title: 'Tên ngành', field: 'name', minWidth: 320, sorter: 'string',
                    formatter(cell) {
                        const d = cell.getRow().getData();
                        const weight = d.level <= 1 ? 'font-semibold' : (d.level === 2 ? 'font-medium' : '');
                        return '<span class="' + weight + '">' + esc(d.name) + '</span>';
                    },
                },
                {
                    title: 'Trình độ', field: 'education_level', width: 110, hozAlign: 'center', headerSort: false,
                    formatter(cell) {
                        return '<span class="badge badge-outline badge-sm">' + esc(EDU_LABELS[cell.getValue()] ?? cell.getValue()) + '</span>';
                    },
                },
                {
                    title: 'Cấp', field: 'level', width: 130, hozAlign: 'center', headerSort: false,
                    formatter(cell) {
                        const lvl = cell.getValue();
                        return '<span class="badge badge-ghost badge-sm">' + esc(LEVEL_LABELS[lvl] ?? ('Cấp ' + lvl)) + '</span>';
                    },
                },
                {
                    title: 'Trạng thái', field: 'is_active', width: 130, hozAlign: 'center', headerSort: false,
                    formatter(cell) {
                        return cell.getValue()
                            ? '<span class="badge badge-success badge-sm badge-outline">Đang dùng</span>'
                            : '<span class="badge badge-ghost badge-sm">Ngừng dùng</span>';
                    },
                },
            ];

            return {
                filters:    { search: '', educationLevel: '' },
                loading:    true,
                error:      false,
                totalCount: 0,

                init() {
                    this.$nextTick(() => this._setup());
                },

                _setup() {
                    tableInst = new window.Tabulator('#academic-major-table', {
                        data: [],

                        // Toàn bộ cây đã được nạp sẵn (server trả 1 lần, không lazy-load
                        // từng cấp) — index theo 'id' để Tabulator diff nhanh khi setData().
                        index: 'id',

                        dataTree:                true,
                        dataTreeChildField:      '_children',
                        dataTreeElementColumn:   'name', // thu gọn/thụt lề gắn vào cột Tên, KHÔNG đụng cột Mã
                        dataTreeStartExpanded:   true,
                        dataTreeCollapseElement: false,
                        dataTreeExpandElement:   false,
                        dataTreeChildIndent:     16,

                        // Phân trang theo dòng gốc — con cháu của dòng đang mở
                        // vẫn hiển thị đầy đủ bên trong trang đó (không dropdown/thu gọn).
                        pagination:             true,
                        paginationSize:         25,
                        paginationSizeSelector: [10, 25, 50, 100],
                        paginationCounter:      'rows',

                        // renderVertical mặc định 'virtual' khi có height cố định
                        // → chỉ render DOM cho các dòng trong viewport, giữ hiệu năng
                        // ổn định dù một trang có nhiều dòng con đã mở toàn bộ.
                        height:           '68vh',
                        layout:           'fitColumns',
                        responsiveLayout: 'collapse',
                        movableColumns:   false,

                        locale: 'vi-VN',
                        langs: {
                            'vi-VN': {
                                pagination: {
                                    page_size: 'Dòng/trang', page_title: 'Trang',
                                    first: '«', last: '»', prev: '‹', next: '›',
                                    first_title: 'Trang đầu', last_title: 'Trang cuối',
                                    prev_title: 'Trang trước', next_title: 'Trang sau',
                                    counter: { showing: '', of: 'trong', rows: 'dòng', pages: 'trang' },
                                },
                            },
                        },

                        columns: COLUMNS,
                        placeholder: '<div class="py-16 text-center opacity-40">'
                            + '<p class="text-sm">Không có mục nào</p></div>',
                    });

                    this._load();
                },

                _load() {
                    this.loading = true;
                    this.error   = false;

                    fetch(apiUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                        .then(r => {
                            if (!r.ok) throw new Error('HTTP ' + r.status);
                            return r.json();
                        })
                        .then(res => {
                            treeData        = res.data || [];
                            flatData        = flattenAcademicMajors(treeData, []);
                            this.totalCount = flatData.length;
                            tableInst.setData(treeData);
                        })
                        .catch(err => {
                            console.error('[academic-major] load failed', err);
                            this.error = true;
                        })
                        .finally(() => { this.loading = false; });
                },

                reload() {
                    this._load();
                },

                applyFilter() {
                    const term = this.filters.search.trim().toLowerCase();
                    const edu  = this.filters.educationLevel;

                    if (!term) {
                        // Không có từ khóa: lọc theo trình độ ngay ở cấp gốc, giữ nguyên
                        // cấu trúc cây (mỗi nhánh chỉ thuộc một trình độ duy nhất).
                        const rootData = edu ? treeData.filter(node => node.education_level === edu) : treeData;
                        tableInst.setData(rootData);
                        return;
                    }

                    const matches = flatData.filter(row =>
                        (!edu || row.education_level === edu)
                        && (row.code.toLowerCase().includes(term) || row.name.toLowerCase().includes(term))
                    );
                    tableInst.setData(matches);
                },

                clearSearch() {
                    this.filters.search = '';
                    this.applyFilter();
                },
            };
        });
    });
    </script>
@endpush
