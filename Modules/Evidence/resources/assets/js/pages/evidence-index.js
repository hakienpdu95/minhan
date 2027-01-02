function esc(v) {
    if (v == null) return '';
    return String(v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function buildColumns(canDelete) {
    return [
        {
            title: 'Tên minh chứng', field: 'title', minWidth: 240, sorter: 'string', frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<a href="' + esc(d.show_url) + '" class="font-semibold text-sm hover:text-primary transition-colors">' + esc(d.title) + '</a>'
                    + (d.owner ? '<div class="text-xs text-base-content/70">Nộp thay ' + esc(d.owner) + '</div>' : '');
            },
        },
        {
            title: 'Loại', field: 'category_label', width: 170, sorter: 'string',
            formatter(cell) { return esc(cell.getValue()); },
        },
        {
            title: 'Nguồn gốc', field: 'source_category_label', width: 160, headerSort: false,
            formatter(cell) {
                return esc(cell.getValue()) || '<span class="text-base-content/25 text-xs">—</span>';
            },
        },
        {
            title: 'Trạng thái hệ thống', field: 'intake_status_value', width: 170, hozAlign: 'center', sorter: 'string',
            formatter(cell) {
                const d = cell.getRow().getData();
                let html = '<span class="badge badge-sm gap-1 ' + esc(d.intake_status_badge) + '">';
                if (d.intake_processing) {
                    html += '<svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>';
                }
                html += esc(d.intake_status_label) + '</span>';
                return html;
            },
        },
        {
            title: 'Trạng thái phê duyệt', field: 'verification_status_value', width: 170, hozAlign: 'center', sorter: 'string',
            formatter(cell) {
                const d = cell.getRow().getData();
                if (!d.verification_status_value) return '<span class="text-base-content/30 text-xs">—</span>';
                return '<span class="badge badge-sm ' + esc(d.verification_status_badge) + '">' + esc(d.verification_status_label) + '</span>';
            },
        },
        {
            title: 'Tệp đính kèm', field: 'files_count', width: 120, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                return '<span class="badge badge-ghost badge-sm">' + esc(cell.getValue()) + ' tệp</span>';
            },
        },
        {
            title: 'Ngày nhận', field: 'received_at', width: 110, hozAlign: 'center', sorter: 'string',
        },
        {
            title: 'Thao tác', field: 'id', width: 140, hozAlign: 'center', headerSort: false, frozen: true,
            formatter(cell) {
                const d = cell.getRow().getData();
                let html = '<div class="flex items-center justify-center gap-1">';

                html += '<a href="' + esc(d.show_url) + '" class="btn btn-ghost btn-xs btn-square text-base-content/40 hover:text-info" title="Xem">'
                    + '<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>'
                    + '</a>';

                if (canDelete && d.can_delete) {
                    html += '<button class="btn btn-ghost btn-xs btn-square text-error/30 hover:text-error" title="Xóa"'
                        + ' data-url="' + esc(d.delete_url) + '" data-name="' + esc(d.title) + '"'
                        + ' onclick="window.evidenceDeleteConfirm(this.dataset.url, this.dataset.name)">'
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

window.evidenceDeleteConfirm = function (url, name) {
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
                window.evidenceTable?.replaceData();
            } else {
                alert(data.message || 'Xóa thất bại. Vui lòng thử lại.');
            }
        } catch (e) {
            console.error('[evidence] delete failed', e);
            alert('Lỗi kết nối. Vui lòng thử lại.');
        } finally {
            this.disabled    = false;
            this.textContent = 'Xóa';
            pendingDeleteUrl = null;
        }
    });
});

const NEEDS = { reply: 'Cần trả lời', resubmit: 'Cần nộp lại' };

const LS_COLS = 'evidence-list-hidden-cols';

document.addEventListener('alpine:init', () => {

    Alpine.data('evidenceListPage', (serverData = {}) => {
        const {
            apiUrl                = '',
            intakeStatuses        = [],
            verificationStatuses  = [],
            canDelete             = false,
        } = serverData;

        const COLUMNS = buildColumns(canDelete);

        let tableInst           = null;
        let intakeTsInst        = null;
        let verificationTsInst  = null;

        return {
            filters: { search: '', intake_status: '', verification_status: '', need: '' },
            hiddenCols: [],

            get toggleableCols() {
                return COLUMNS
                    .filter(c => c.field !== 'id' && c.field !== 'title')
                    .map(c => ({ field: c.field, title: c.title }));
            },

            get hasFilters() {
                const f = this.filters;
                return !!(f.search || f.intake_status || f.verification_status || f.need);
            },

            get activeChips() {
                const chips = [], f = this.filters;
                if (f.search) chips.push({ key: 'search', label: 'Tìm: ' + f.search });
                if (f.need) chips.push({ key: 'need', label: NEEDS[f.need] ?? f.need });
                if (f.intake_status) {
                    const st = intakeStatuses.find(s => s.value === f.intake_status);
                    chips.push({ key: 'intake_status', label: st ? st.text : f.intake_status });
                }
                if (f.verification_status) {
                    const st = verificationStatuses.find(s => s.value === f.verification_status);
                    chips.push({ key: 'verification_status', label: st ? st.text : f.verification_status });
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

                tableInst = new window.Tabulator('#evidence-table', {
                    ajaxURL:    apiUrl,
                    ajaxConfig: { headers: { 'X-Requested-With': 'XMLHttpRequest' } },
                    ajaxParams() {
                        const p = {}, f = self.filters;
                        if (f.search)              p.search              = f.search;
                        if (f.intake_status)       p.intake_status       = f.intake_status;
                        if (f.verification_status) p.verification_status = f.verification_status;
                        if (f.need)                p.need                = f.need;
                        return p;
                    },
                    ajaxResponse: (_u, _p, res) => res,
                    ajaxError: (error) => console.error('[evidence] API error', error),

                    pagination:             true,
                    paginationMode:         'remote',
                    paginationSize:         25,
                    paginationSizeSelector: [10, 25, 50, 100],
                    paginationCounter:      'rows',
                    sortMode:               'remote',
                    initialSort:            [{ column: 'received_at', dir: 'desc' }],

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
                        + '<p class="text-sm">Chưa có minh chứng nào</p></div>',
                });

                window.evidenceTable = tableInst;
                self.hiddenCols.forEach(field => tableInst.hideColumn(field));

                intakeTsInst = new window.TomSelect('#filter-intake-status', {
                    dropdownParent: 'body',
                    placeholder:    'Tất cả...',
                    plugins:        ['clear_button'],
                    options:        intakeStatuses,
                    items:          self.filters.intake_status ? [self.filters.intake_status] : [],
                    onChange(val) {
                        self.filters.intake_status = val || '';
                        self.saveState();
                        self.refresh();
                    },
                });

                verificationTsInst = new window.TomSelect('#filter-verification-status', {
                    dropdownParent: 'body',
                    placeholder:    'Tất cả...',
                    plugins:        ['clear_button'],
                    options:        verificationStatuses,
                    items:          self.filters.verification_status ? [self.filters.verification_status] : [],
                    onChange(val) {
                        self.filters.verification_status = val || '';
                        self.saveState();
                        self.refresh();
                    },
                });
            },

            loadState() {
                const p = new URLSearchParams(location.search);
                if (p.has('q'))  this.filters.search              = p.get('q');
                if (p.has('is')) this.filters.intake_status        = p.get('is');
                if (p.has('vs')) this.filters.verification_status  = p.get('vs');
                if (NEEDS[p.get('need')]) this.filters.need        = p.get('need');
            },

            saveState() {
                const p = new URLSearchParams(), f = this.filters;
                if (f.search)              p.set('q',  f.search);
                if (f.intake_status)       p.set('is', f.intake_status);
                if (f.verification_status) p.set('vs', f.verification_status);
                if (f.need)                p.set('need', f.need);
                const qs = p.toString();
                history.replaceState(null, '', qs ? '?' + qs : location.pathname);
            },

            refresh()        { tableInst?.replaceData(); },
            onFilterChange() { this.saveState(); this.refresh(); },
            clearSearch()    { this.filters.search = ''; this.saveState(); this.refresh(); },

            removeChip(key) {
                if (key === 'search' || key === 'need') this.filters[key] = '';
                if (key === 'intake_status')       { this.filters.intake_status = '';       intakeTsInst?.clear(true); }
                if (key === 'verification_status') { this.filters.verification_status = ''; verificationTsInst?.clear(true); }
                this.saveState();
                this.refresh();
            },

            reset() {
                this.filters = { search: '', intake_status: '', verification_status: '', need: '' };
                intakeTsInst?.clear(true);
                verificationTsInst?.clear(true);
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
