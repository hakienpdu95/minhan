// Bảng đợt đánh giá: Tabulator tải từng trang từ máy chủ; bộ lọc nằm trên địa chỉ trang để gửi liên kết hoặc quay lại vẫn đúng.
const esc = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
const muted = (text) => (text ? `<div class="text-xs text-base-content/70 line-clamp-1" title="${esc(text)}">${esc(text)}</div>` : '');
const TONES = { success: 'var(--color-success)', warning: 'var(--color-warning)', error: 'var(--color-error)', info: 'var(--color-info)' };

function progress(d) {
    const badge = `<span class="badge badge-sm ${esc(d.status_badge)}">${esc(d.status_label)}</span>`;
    if (!d.total) return badge;
    const parts = [[d.completed, 'bg-success', 'Đã chốt'], [d.waiting, 'bg-warning', 'Chờ chốt'], [d.open - d.overdue, 'bg-base-300', 'Chưa nộp'], [d.overdue, 'bg-error', 'Quá hạn']].filter(([n]) => n > 0);
    const note = parts.map(([n, , name]) => `${name}: ${n}`).join(', ');
    return `${badge}<div class="mt-1">${d.people} người, chốt ${d.completed}/${d.total}</div>`
        + `<div class="flex h-1.5 mt-1 rounded-full overflow-hidden gap-0.5" role="img" aria-label="${note}" title="${note}">${parts.map(([n, color]) => `<span class="${color}" style="flex:${n}"></span>`).join('')}</div>`;
}

function result(d) {
    if (d.scored === null) return muted(d.completed ? 'Mở đợt để xem' : 'Có sau khi chốt phiếu');
    if (!d.scored) return muted('Chờ quản lý hoặc chuyên gia chấm');
    return d.lacking ? `<strong>${d.lacking}/${d.scored} người</strong> còn dưới cấp vị trí cần` : `${d.scored} người có kết quả, chưa thấy ai dưới cấp vị trí cần`;
}

const cell = (render) => (c) => `<div class="whitespace-normal">${render(c.getRow().getData())}</div>`;
const COLUMNS = [
    { title: 'Đợt', field: 'name', minWidth: 200, widthGrow: 3, formatter: cell((d) => `<a href="${esc(d.url)}" class="font-semibold link link-hover">${esc(d.name)}</a>${muted(d.organization)}${muted(d.retraining ? 'Đánh giá lại sau đào tạo' : d.positions)}`) },
    { title: 'Thời gian', field: 'start_date', width: 132, formatter: cell((d) => `${esc(d.start_date)}${d.end_date ? `<br>đến ${esc(d.end_date)}` : ''}${muted(d.time_left)}`) },
    { title: 'Tiến độ', field: 'status', width: 190, headerSort: false, formatter: cell(progress) },
    { title: 'Việc tiếp theo', field: 'next', minWidth: 180, widthGrow: 3, headerSort: false, formatter: cell((d) => esc(d.next)) },
    { title: 'Kết quả', field: 'lacking', minWidth: 130, widthGrow: 2, headerSort: false, formatter: cell(result) },
    { title: '', field: 'url', width: 118, headerSort: false, hozAlign: 'right', formatter: (c) => { const d = c.getRow().getData(); return `<a href="${esc(d.url)}" class="btn btn-xs ${d.status === 'completed' ? '' : 'btn-primary'}">${esc(d.action)}</a>`; } },
];

document.addEventListener('alpine:init', () => {
    Alpine.data('appraisalCycleList', (apiUrl) => ({
        filters: { q: '', status: '', year: '', organization_id: '' },
        counts: {},
        failed: false,
        get total() { return Object.values(this.counts).reduce((sum, n) => sum + Number(n), 0); },
        get filtered() { return !!(this.filters.q || this.filters.year || this.filters.organization_id); },

        init() {
            const query = new URLSearchParams(location.search);
            Object.keys(this.filters).forEach((key) => { this.filters[key] = query.get(key) ?? ''; });
            // Các tệp thư viện nạp sau, chờ trang xong mới dựng bảng.
            document.readyState === 'complete' ? this.build() : window.addEventListener('load', () => this.build(), { once: true });
        },

        build() {
            const active = () => Object.fromEntries(Object.entries(this.filters).filter(([, value]) => value));
            for (const key of ['year', 'organization_id']) {
                const select = document.getElementById(`filter-${key}`);
                if (select) {
                    select.value = this.filters[key];
                    window.createTs(select, { placeholder: select.options[0].text, onChange: (value) => { this.filters[key] = value ?? ''; } });
                }
            }
            const table = window.initTabulator('#appraisal-cycle-table', COLUMNS, null, { // null: để bảng tự gọi máy chủ ngay lần đầu
                ajaxURL: apiUrl, ajaxParams: active, ajaxConfig: { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } },
                ajaxResponse: (_url, _params, response) => { this.failed = false; this.counts = response.counts; return response; },
                paginationMode: 'remote', sortMode: 'remote', paginationSize: 20, paginationSizeSelector: [20, 50, 100], paginationCounter: (size, row, _page, rows) => (rows ? `${row} đến ${Math.min(row + size - 1, rows)} trong ${rows} đợt` : ''),
                renderVertical: 'basic', movableColumns: false, columnDefaults: { resizable: false, vertAlign: 'top' }, dataLoaderLoading: 'Đang tải…', dataLoaderError: 'Không tải được danh sách',
                placeholder: () => (this.filtered || this.filters.status ? 'Không có đợt nào khớp điều kiện lọc.' : 'Chưa có đợt đánh giá nào. Bấm "Tạo đợt đánh giá" để bắt đầu.'),
                rowFormatter: (row) => { row.getElement().style.boxShadow = `inset 4px 0 0 ${TONES[row.getData().tone]}`; },
            });
            table.on('dataLoadError', () => { this.failed = true; });
            this.$watch('filters', () => {
                const query = new URLSearchParams(active()).toString();
                history.replaceState(null, '', query ? `?${query}` : location.pathname);
                table.setPage(1); // về trang đầu và tải lại theo bộ lọc mới
            });
        },

        reset() {
            this.filters.q = '';
            for (const key of ['year', 'organization_id']) document.getElementById(`filter-${key}`)?.tomselect?.clear();
        },
    }));
});
