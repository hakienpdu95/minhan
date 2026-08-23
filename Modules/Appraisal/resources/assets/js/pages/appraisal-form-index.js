function esc(v) {
    if (v == null) return '';
    return String(v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function buildColumns() {
    return [
        {
            title: 'Đợt đánh giá', field: 'cycle_name', minWidth: 200, sorter: 'string',
            formatter(cell) { return esc(cell.getValue()); },
        },
        {
            title: 'Người được đánh giá', field: 'subject_name', minWidth: 200, headerSort: false,
            formatter(cell) { return esc(cell.getValue()); },
        },
        {
            title: 'Phương pháp', field: 'method_value', width: 160, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<span class="badge badge-sm ' + esc(d.method_badge) + '">' + esc(d.method_label) + '</span>';
            },
        },
        {
            title: 'Trạng thái phiếu', field: 'status_value', width: 150, hozAlign: 'center', sorter: 'string',
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<span class="badge badge-sm ' + esc(d.status_badge) + '">' + esc(d.status_label) + '</span>';
            },
        },
        {
            title: 'Ngày tạo', field: 'created_at', width: 110, hozAlign: 'center', sorter: 'string',
        },
        {
            title: 'Thao tác', field: 'id', width: 110, hozAlign: 'center', headerSort: false, frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<a href="' + esc(d.show_url) + '" class="btn btn-ghost btn-xs">Mở phiếu</a>';
            },
        },
    ];
}

const LS_COLS = 'appraisal-form-list-hidden-cols';

document.addEventListener('alpine:init', () => {

    Alpine.data('appraisalFormListPage', (serverData = {}) => {
        const { apiUrl = '', statuses = [], methods = [] } = serverData;

        const COLUMNS = buildColumns();

        let tableInst    = null;
        let statusTsInst = null;
        let methodTsInst = null;

        return {
            filters: { search: '', status: '', assessment_method: '' },
            hiddenCols: [],

            get toggleableCols() {
                return COLUMNS
                    .filter(c => c.field !== 'id' && c.field !== 'cycle_name')
                    .map(c => ({ field: c.field, title: c.title }));
            },

            get hasFilters() {
                const f = this.filters;
                return !!(f.search || f.status || f.assessment_method);
            },

            get activeChips() {
                const chips = [], f = this.filters;
                if (f.search) chips.push({ key: 'search', label: 'Tìm: ' + f.search });
                if (f.status) {
                    const st = statuses.find(s => s.value === f.status);
                    chips.push({ key: 'status', label: st ? st.text : f.status });
                }
                if (f.assessment_method) {
                    const m = methods.find(m => m.value === f.assessment_method);
                    chips.push({ key: 'assessment_method', label: m ? m.text : f.assessment_method });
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

                tableInst = new window.Tabulator('#appraisal-form-table', {
                    ajaxURL:    apiUrl,
                    ajaxConfig: { headers: { 'X-Requested-With': 'XMLHttpRequest' } },
                    ajaxParams() {
                        const p = {}, f = self.filters;
                        if (f.search)            p.search            = f.search;
                        if (f.status)            p.status            = f.status;
                        if (f.assessment_method) p.assessment_method = f.assessment_method;
                        return p;
                    },
                    ajaxResponse: (_u, _p, res) => res,
                    ajaxError: (error) => console.error('[appraisal-form] API error', error),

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
                        + '<svg class="w-12 h-12 mx-auto mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h3m-7 5h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-3.414-3.414A1 1 0 0012.586 3H6a2 2 0 00-2 2v13a2 2 0 002 2z"/></svg>'
                        + '<p class="text-sm">Bạn chưa được phân công phiếu đánh giá nào</p></div>',
                });

                window.appraisalFormTable = tableInst;
                self.hiddenCols.forEach(field => tableInst.hideColumn(field));

                statusTsInst = new window.TomSelect('#filter-status', {
                    dropdownParent: 'body',
                    placeholder:    'Tất cả trạng thái...',
                    plugins:        ['clear_button'],
                    options:        statuses,
                    items:          self.filters.status ? [self.filters.status] : [],
                    onChange(val) {
                        self.filters.status = val || '';
                        self.saveState();
                        self.refresh();
                    },
                });

                methodTsInst = new window.TomSelect('#filter-method', {
                    dropdownParent: 'body',
                    placeholder:    'Tất cả phương pháp...',
                    plugins:        ['clear_button'],
                    options:        methods,
                    items:          self.filters.assessment_method ? [self.filters.assessment_method] : [],
                    onChange(val) {
                        self.filters.assessment_method = val || '';
                        self.saveState();
                        self.refresh();
                    },
                });
            },

            loadState() {
                const p = new URLSearchParams(location.search);
                if (p.has('q'))  this.filters.search            = p.get('q');
                if (p.has('st')) this.filters.status             = p.get('st');
                if (p.has('m'))  this.filters.assessment_method  = p.get('m');
            },

            saveState() {
                const p = new URLSearchParams(), f = this.filters;
                if (f.search)            p.set('q',  f.search);
                if (f.status)            p.set('st', f.status);
                if (f.assessment_method) p.set('m',  f.assessment_method);
                const qs = p.toString();
                history.replaceState(null, '', qs ? '?' + qs : location.pathname);
            },

            refresh()        { tableInst?.replaceData(); },
            onFilterChange() { this.saveState(); this.refresh(); },
            clearSearch()    { this.filters.search = ''; this.saveState(); this.refresh(); },

            removeChip(key) {
                if (key === 'search')            this.filters.search = '';
                if (key === 'status')            { this.filters.status = '';            statusTsInst?.clear(true); }
                if (key === 'assessment_method') { this.filters.assessment_method = ''; methodTsInst?.clear(true); }
                this.saveState();
                this.refresh();
            },

            reset() {
                this.filters = { search: '', status: '', assessment_method: '' };
                statusTsInst?.clear(true);
                methodTsInst?.clear(true);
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
