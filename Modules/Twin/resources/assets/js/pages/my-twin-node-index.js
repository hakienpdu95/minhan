function esc(v) {
    if (v == null) return '';
    return String(v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function buildColumns() {
    return [
        {
            title: 'Năng lực', field: 'competency_name', minWidth: 240, sorter: 'string', frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<a href="' + esc(d.show_url) + '" class="font-semibold text-sm hover:text-primary transition-colors">' + esc(d.competency_name) + '</a>';
            },
        },
        {
            title: 'Đơn vị', field: 'organization_name', minWidth: 160, headerSort: false,
            formatter(cell) { return esc(cell.getValue()); },
        },
        {
            title: 'Mức hiện hành', field: 'level_code', minWidth: 220, headerSort: false,
            formatter(cell) {
                const d = cell.getRow().getData();
                let html = d.level_code
                    ? '<span class="badge badge-sm ' + (d.below_first_level ? 'badge-error' : 'badge-success') + '">' + esc(d.level_code) + '</span>'
                    : '<span class="badge badge-sm badge-neutral">Chưa đủ dữ liệu</span>';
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
            title: 'Thao tác', field: 'id', width: 150, hozAlign: 'center', headerSort: false, frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<a href="' + esc(d.show_url) + '" class="btn btn-ghost btn-xs">Xem trục thời gian</a>';
            },
        },
    ];
}

const LS_COLS = 'my-twin-node-list-hidden-cols';

document.addEventListener('alpine:init', () => {

    Alpine.data('myTwinNodeListPage', (serverData = {}) => {
        const { apiUrl = '' } = serverData;

        const COLUMNS = buildColumns();

        let tableInst = null;

        return {
            filters: { search: '' },
            hiddenCols: [],

            get toggleableCols() {
                return COLUMNS
                    .filter(c => c.field !== 'id' && c.field !== 'competency_name')
                    .map(c => ({ field: c.field, title: c.title }));
            },

            get hasFilters() { return !!this.filters.search; },

            get activeChips() {
                const chips = [];
                if (this.filters.search) chips.push({ key: 'search', label: 'Tìm: ' + this.filters.search });
                return chips;
            },

            init() {
                this.loadState();
                try { this.hiddenCols = JSON.parse(localStorage.getItem(LS_COLS) || '[]'); } catch (_) {}
                this.$nextTick(() => this._setup());
            },

            _setup() {
                const self = this;

                tableInst = new window.Tabulator('#my-twin-node-table', {
                    ajaxURL:    apiUrl,
                    ajaxConfig: { headers: { 'X-Requested-With': 'XMLHttpRequest' } },
                    ajaxParams() {
                        const p = {};
                        if (self.filters.search) p.search = self.filters.search;
                        return p;
                    },
                    ajaxResponse: (_u, _p, res) => res,
                    ajaxError: (error) => console.error('[my-twin-node] API error', error),

                    pagination:             true,
                    paginationMode:         'remote',
                    paginationSize:         25,
                    paginationSizeSelector: [10, 25, 50, 100],
                    paginationCounter:      'rows',
                    sortMode:               'remote',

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
                        + '<p class="text-sm">Chưa có Bản sao số nào — cần ít nhất 1 phiếu đánh giá đã được chốt</p></div>',
                });

                window.myTwinNodeTable = tableInst;
                self.hiddenCols.forEach(field => tableInst.hideColumn(field));
            },

            loadState() {
                const p = new URLSearchParams(location.search);
                if (p.has('q')) this.filters.search = p.get('q');
            },

            saveState() {
                const p = new URLSearchParams();
                if (this.filters.search) p.set('q', this.filters.search);
                const qs = p.toString();
                history.replaceState(null, '', qs ? '?' + qs : location.pathname);
            },

            refresh()        { tableInst?.replaceData(); },
            onFilterChange() { this.saveState(); this.refresh(); },
            clearSearch()    { this.filters.search = ''; this.saveState(); this.refresh(); },

            removeChip(key) {
                if (key === 'search') this.filters.search = '';
                this.saveState();
                this.refresh();
            },

            reset() {
                this.filters = { search: '' };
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
