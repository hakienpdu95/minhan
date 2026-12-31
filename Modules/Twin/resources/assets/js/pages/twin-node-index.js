function esc(v) {
    if (v == null) return '';
    return String(v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function buildColumns() {
    return [
        {
            title: 'Nhân sự', field: 'person_name', minWidth: 200, sorter: 'string', frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<a href="' + esc(d.show_url) + '" class="font-semibold text-sm hover:text-primary transition-colors">' + esc(d.person_name) + '</a>';
            },
        },
        {
            title: 'Năng lực', field: 'competency_name', minWidth: 220, headerSort: false,
            formatter(cell) { return esc(cell.getValue()); },
        },
        {
            title: 'Đơn vị', field: 'organization_name', minWidth: 160, headerSort: false,
            formatter(cell) { return esc(cell.getValue()); },
        },
        {
            title: 'Mức hiện hành', field: 'level_code', width: 150, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                const d = cell.getRow().getData();
                let html = '<span class="badge badge-sm ' + (d.below_first_level ? 'badge-error' : d.level_code ? 'badge-success' : 'badge-neutral') + '">' + esc(d.level_code || 'Chưa đủ dữ liệu') + '</span>';
                if (d.has_invalidated) {
                    html += ' <span class="tooltip" data-tip="Chứa minh chứng đã bị thu hồi/hết hạn"><span class="badge badge-error badge-sm">⚠️</span></span>';
                }
                return html;
            },
        },
        {
            title: 'Điểm số', field: 'numeric_score', width: 100, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                const v = cell.getValue();
                return v != null ? esc(v) : '<span class="text-base-content/25 text-xs">—</span>';
            },
        },
        {
            title: 'Độ tin cậy', field: 'confidence_level', width: 100, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                const v = cell.getValue();
                return v != null ? 'C' + esc(v) : '<span class="text-base-content/25 text-xs">—</span>';
            },
        },
        {
            title: 'Cập nhật', field: 'updated_at', width: 150, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                return esc(cell.getValue()) || '<span class="text-base-content/25 text-xs">—</span>';
            },
        },
        {
            title: 'Thao tác', field: 'id', width: 150, hozAlign: 'center', headerSort: false, frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<a href="' + esc(d.show_url) + '" class="btn btn-ghost btn-xs">Xem trục thời gian</a>';
            },
        },
    ];
}

const LS_COLS = 'twin-node-list-hidden-cols';

document.addEventListener('alpine:init', () => {

    Alpine.data('twinNodeListPage', (serverData = {}) => {
        const { apiUrl = '', organizations = [], canViewAll = false } = serverData;

        const COLUMNS = buildColumns();

        let tableInst = null;
        let orgTsInst = null;

        return {
            filters: { search: '', organization_id: '' },
            hiddenCols: [],

            get toggleableCols() {
                return COLUMNS
                    .filter(c => c.field !== 'id' && c.field !== 'person_name')
                    .map(c => ({ field: c.field, title: c.title }));
            },

            get hasFilters() {
                const f = this.filters;
                return !!(f.search || f.organization_id);
            },

            get activeChips() {
                const chips = [], f = this.filters;
                if (f.search) chips.push({ key: 'search', label: 'Tìm: ' + f.search });
                if (f.organization_id) {
                    const org = organizations.find(o => o.id === f.organization_id);
                    chips.push({ key: 'organization', label: org ? org.name : f.organization_id });
                }
                return chips;
            },

            init() {
                this.loadState();
                try { this.hiddenCols = JSON.parse(localStorage.getItem(LS_COLS) || '[]'); } catch (_) {}
                this.$nextTick(() => this._setup());
            },

            _setup() {
                const self = this;

                tableInst = new window.Tabulator('#twin-node-table', {
                    ajaxURL:    apiUrl,
                    ajaxConfig: { headers: { 'X-Requested-With': 'XMLHttpRequest' } },
                    ajaxParams() {
                        const p = {}, f = self.filters;
                        if (f.search)          p.search          = f.search;
                        if (f.organization_id) p.organization_id = f.organization_id;
                        return p;
                    },
                    ajaxResponse: (_u, _p, res) => res,
                    ajaxError: (error) => console.error('[twin-node] API error', error),

                    pagination:             true,
                    paginationMode:         'remote',
                    paginationSize:         25,
                    paginationSizeSelector: [10, 25, 50, 100],
                    paginationCounter:      'rows',
                    sortMode:               'remote',
                    initialSort:            [{ column: 'person_name', dir: 'asc' }],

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
                        + '<svg class="w-12 h-12 mx-auto mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>'
                        + '<p class="text-sm">Chưa có Bản sao số nào</p></div>',
                });

                window.twinNodeTable = tableInst;
                self.hiddenCols.forEach(field => tableInst.hideColumn(field));

                if (canViewAll) {
                    orgTsInst = new window.TomSelect('#filter-organization', {
                        dropdownParent: 'body',
                        placeholder:    'Tất cả tổ chức...',
                        maxOptions:     null,
                        searchField:    ['text'],
                        plugins:        ['clear_button'],
                        options:        organizations.map(o => ({ value: o.id, text: o.name })),
                        items:          self.filters.organization_id ? [self.filters.organization_id] : [],
                        onChange(val) {
                            self.filters.organization_id = val || '';
                            self.saveState();
                            self.refresh();
                        },
                        render: { no_results: () => '<div class="no-results p-3 text-sm opacity-50">Không tìm thấy</div>' },
                    });
                }
            },

            loadState() {
                const p = new URLSearchParams(location.search);
                if (p.has('q'))   this.filters.search          = p.get('q');
                if (p.has('org')) this.filters.organization_id = p.get('org');
            },

            saveState() {
                const p = new URLSearchParams(), f = this.filters;
                if (f.search)          p.set('q',   f.search);
                if (f.organization_id) p.set('org', f.organization_id);
                const qs = p.toString();
                history.replaceState(null, '', qs ? '?' + qs : location.pathname);
            },

            refresh()        { tableInst?.replaceData(); },
            onFilterChange() { this.saveState(); this.refresh(); },
            clearSearch()    { this.filters.search = ''; this.saveState(); this.refresh(); },

            removeChip(key) {
                if (key === 'search')       this.filters.search = '';
                if (key === 'organization') { this.filters.organization_id = ''; orgTsInst?.clear(true); }
                this.saveState();
                this.refresh();
            },

            reset() {
                this.filters = { search: '', organization_id: '' };
                orgTsInst?.clear(true);
                history.replaceState(null, '', location.pathname);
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
