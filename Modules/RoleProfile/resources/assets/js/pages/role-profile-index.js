function esc(v) {
    if (v == null) return '';
    return String(v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function buildColumns(canDelete) {
    return [
        {
            title: 'Vị trí', field: 'job_position_name', minWidth: 220, sorter: 'string', frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<a href="' + esc(d.edit_url) + '" class="font-semibold text-sm hover:text-primary transition-colors">' + esc(d.job_position_name) + '</a>'
                    + (d.job_position_code ? '<div class="text-xs text-base-content/60">' + esc(d.job_position_code) + '</div>' : '');
            },
        },
        { title: 'Phiên bản', field: 'version', width: 95, sorter: 'string' },
        {
            title: 'Tổ chức', field: 'organization_name', minWidth: 140, headerSort: false,
            formatter(cell) {
                return esc(cell.getValue()) || '<span class="text-base-content/25 text-xs">Dùng chung toàn hệ thống</span>';
            },
        },
        {
            title: 'Nhiệm vụ', field: 'tasks_count', width: 95, hozAlign: 'center', sorter: 'number',
            formatter(cell) {
                return '<span class="badge badge-ghost badge-sm">' + esc(cell.getValue()) + '</span>';
            },
        },
        {
            title: 'Năng lực', field: 'competencies_count', width: 90, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                return '<span class="badge badge-ghost badge-sm">' + esc(cell.getValue()) + '</span>';
            },
        },
        {
            title: 'Cần rà soát', field: 'open_issues_count', width: 105, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                return cell.getValue() ? '<span class="badge badge-warning badge-sm">' + esc(cell.getValue()) + '</span>' : '<span class="text-base-content/30">0</span>';
            },
        },
        {
            title: 'Trạng thái', field: 'status_value', width: 115, hozAlign: 'center', sorter: 'string',
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<span class="badge badge-sm badge-soft ' + esc(d.status_badge) + '">' + esc(d.status_label) + '</span>';
            },
        },
        { title: 'Ngày tạo', field: 'created_at', width: 100, hozAlign: 'center', sorter: 'string' },
        {
            title: 'Thao tác', field: 'id', width: 90, hozAlign: 'center', headerSort: false, frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                let html = '<div class="flex items-center justify-center gap-1">';

                html += '<a href="' + esc(d.edit_url) + '" class="btn btn-ghost btn-xs btn-square text-base-content/40 hover:text-warning" title="Sửa">'
                    + '<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>'
                    + '</a>';

                if (canDelete && d.can_delete) {
                    html += '<button class="btn btn-ghost btn-xs btn-square text-error/30 hover:text-error" title="Xóa"'
                        + ' data-url="' + esc(d.delete_url) + '" data-name="' + esc(d.job_position_name) + ' (' + esc(d.version) + ')"'
                        + ' onclick="window.roleProfileDeleteConfirm(this.dataset.url, this.dataset.name)">'
                        + '<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>'
                        + '</button>';
                }

                html += '</div>';
                return html;
            },
        },
    ];
}

let pendingDeleteUrl = null;

window.roleProfileDeleteConfirm = function (url, name) {
    pendingDeleteUrl = url;
    const nameEl = document.getElementById('deleteItemName');
    if (nameEl) nameEl.textContent = '"' + name + '"';
    document.getElementById('deleteModal')?.showModal();
};

document.addEventListener('DOMContentLoaded', () => {
    const confirmBtn = document.getElementById('confirmDeleteBtn');
    if (!confirmBtn) return;

    confirmBtn.addEventListener('click', async function () {
        if (!pendingDeleteUrl) return;

        const csrf = document.querySelector('meta[name=csrf-token]')?.content ?? '';
        this.disabled    = true;
        this.textContent = 'Đang xóa...';

        try {
            const res = await fetch(pendingDeleteUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN':     csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept':           'application/json',
                    'Content-Type':     'application/x-www-form-urlencoded',
                },
                body: '_method=DELETE',
            });

            const data = await res.json().catch(() => ({}));

            if (res.ok) {
                document.getElementById('deleteModal')?.close();
                window.roleProfileTable?.replaceData();
            } else {
                alert(data.message || 'Xóa thất bại. Vui lòng thử lại.');
            }
        } catch (e) {
            console.error('[role-profile] delete failed', e);
            alert('Lỗi kết nối. Vui lòng thử lại.');
        } finally {
            this.disabled    = false;
            this.textContent = 'Xóa';
            pendingDeleteUrl = null;
        }
    });
});

const LS_COLS = 'role-profile-list-hidden-cols';

document.addEventListener('alpine:init', () => {
    Alpine.data('roleProfileListPage', (serverData = {}) => {
        const {
            apiUrl          = '',
            statuses        = [],
            organizations   = [],
            isGlobalManager = false,
        } = serverData;

        const COLUMNS = buildColumns(isGlobalManager);

        let tableInst    = null;
        let orgTsInst    = null;
        let statusTsInst = null;

        return {
            filters: { search: '', organization_id: '', status: '' },
            hiddenCols: [],

            get toggleableCols() {
                return COLUMNS
                    .filter(c => c.field !== 'id' && c.field !== 'job_position_name')
                    .map(c => ({ field: c.field, title: c.title }));
            },

            get hasFilters() {
                const f = this.filters;
                return !!(f.search || f.organization_id || f.status);
            },

            get activeChips() {
                const chips = [], f = this.filters;
                if (f.search) chips.push({ key: 'search', label: 'Tìm: ' + f.search });
                if (f.organization_id) {
                    const org = organizations.find(o => String(o.id) === String(f.organization_id));
                    chips.push({ key: 'organization', label: org ? org.name : f.organization_id });
                }
                if (f.status) {
                    const st = statuses.find(s => s.value === f.status);
                    chips.push({ key: 'status', label: st ? st.text : f.status });
                }
                return chips;
            },

            init() {
                try { this.hiddenCols = JSON.parse(localStorage.getItem(LS_COLS) || '[]'); } catch (_) {}
                this.$nextTick(() => this._setup());
            },

            _setup() {
                const self = this;

                tableInst = new window.Tabulator('#role-profile-table', {
                    ajaxURL:    apiUrl,
                    ajaxConfig: { headers: { 'X-Requested-With': 'XMLHttpRequest' } },
                    ajaxParams() {
                        const p = {}, f = self.filters;
                        if (f.search)          p.search          = f.search;
                        if (f.organization_id) p.organization_id = f.organization_id;
                        if (f.status)           p.status          = f.status;
                        return p;
                    },
                    ajaxResponse: (_u, _p, res) => res,
                    ajaxError: (error) => console.error('[role-profile] API error', error),

                    pagination:             true,
                    paginationMode:         'remote',
                    paginationSize:         25,
                    paginationSizeSelector: [10, 25, 50, 100],
                    paginationCounter:      'rows',
                    sortMode:               'remote',
                    initialSort:            [{ column: 'created_at', dir: 'desc' }],

                    layout:           'fitColumns',
                    responsiveLayout: 'collapse',
                    movableColumns:   true,
                    height:           '68vh',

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
                        + '<p class="text-sm">Không có hồ sơ vị trí nào</p></div>',
                });

                window.roleProfileTable = tableInst;
                self.hiddenCols.forEach(field => tableInst.hideColumn(field));

                if (isGlobalManager) {
                    orgTsInst = new window.TomSelect('#filter-organization', {
                        dropdownParent: 'body',
                        placeholder:    'Tất cả tổ chức...',
                        maxOptions:     null,
                        searchField:    ['text'],
                        plugins:        ['clear_button'],
                        options:        organizations.map(o => ({ value: o.id, text: o.name })),
                        onChange(val) {
                            self.filters.organization_id = val || '';
                            self.refresh();
                        },
                        render: { no_results: () => '<div class="no-results p-3 text-sm opacity-50">Không tìm thấy</div>' },
                    });
                }

                statusTsInst = new window.TomSelect('#filter-status', {
                    dropdownParent: 'body',
                    placeholder:    'Tất cả trạng thái...',
                    plugins:        ['clear_button'],
                    options:        statuses,
                    onChange(val) {
                        self.filters.status = val || '';
                        self.refresh();
                    },
                });
            },

            refresh()        { tableInst?.replaceData(); },
            onFilterChange() { this.refresh(); },
            clearSearch()    { this.filters.search = ''; this.refresh(); },

            removeChip(key) {
                if (key === 'search') this.filters.search = '';
                if (key === 'organization') { this.filters.organization_id = ''; orgTsInst?.clear(true); }
                if (key === 'status') { this.filters.status = ''; statusTsInst?.clear(true); }
                this.refresh();
            },

            reset() {
                this.filters = { search: '', organization_id: '', status: '' };
                orgTsInst?.clear(true);
                statusTsInst?.clear(true);
                this.refresh();
            },

            toggleCol(field) {
                if (this.hiddenCols.includes(field)) {
                    this.hiddenCols = this.hiddenCols.filter(f => f !== field);
                    tableInst?.showColumn(field);
                } else {
                    this.hiddenCols.push(field);
                    tableInst?.hideColumn(field);
                }
                try { localStorage.setItem(LS_COLS, JSON.stringify(this.hiddenCols)); } catch (_) {}
            },
        };
    });
});
