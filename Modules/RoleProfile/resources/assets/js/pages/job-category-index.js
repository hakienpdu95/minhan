function esc(v) {
    if (v == null) return '';
    return String(v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function flatten(nodes, out) {
    for (const node of nodes) {
        const { _children, ...rest } = node;
        out.push(rest);
        if (_children && _children.length) flatten(_children, out);
    }
    return out;
}

function buildColumns() {
    return [
        { title: 'Mã', field: 'code', width: 110, sorter: 'string' },
        { title: 'Tên nghề', field: 'name', minWidth: 300, sorter: 'string' },
        {
            title: 'Cấp', field: 'level_depth', width: 90, hozAlign: 'center', headerSort: false,
            formatter(cell) {
                return '<span class="badge badge-ghost badge-sm">Cấp ' + esc(cell.getValue()) + '</span>';
            },
        },
        {
            title: 'Yêu cầu trình độ quốc gia (QĐ34)', field: 'admin_skill_level_label', minWidth: 200, headerSort: false,
            formatter(cell) {
                const d = cell.getRow().getData();
                if (!d.admin_skill_level_label) return '<span class="text-base-content/25 text-xs">—</span>';
                const tooltip = (d.admin_skill_level_descriptions || []).join('\n');
                return '<span class="badge badge-ghost badge-sm" title="' + esc(tooltip) + '">' + esc(d.admin_skill_level_label) + '</span>';
            },
        },
        {
            title: 'Thao tác', field: 'id', width: 170, hozAlign: 'right', headerSort: false,
            formatter(cell) {
                const d = cell.getRow().getData();
                return '<a href="' + esc(d.create_position_url) + '" class="btn btn-ghost btn-xs">Tạo vị trí từ mã này</a>';
            },
        },
    ];
}

document.addEventListener('alpine:init', () => {
    Alpine.data('jobCategoryListPage', (serverData = {}) => {
        const { apiUrl = '' } = serverData;
        const COLUMNS = buildColumns();
        let tableInst = null;
        let treeData  = [];
        let flatData  = [];

        return {
            filters: { search: '' },

            init() {
                this.$nextTick(() => this._setup());
            },

            _setup() {
                tableInst = new window.Tabulator('#job-category-table', {
                    data: [],

                    dataTree:               true,
                    dataTreeChildField:     '_children',
                    dataTreeStartExpanded:  true,
                    dataTreeCollapseElement: '<span class="tabulator-tree-toggle">▾</span>',
                    dataTreeExpandElement:   '<span class="tabulator-tree-toggle">▸</span>',

                    pagination:             true,
                    paginationSize:         25,
                    paginationSizeSelector: [10, 25, 50, 100],
                    paginationCounter:      'rows',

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
                        + '<p class="text-sm">Không có mục nào</p></div>',
                });

                window.jobCategoryTable = tableInst;

                fetch(apiUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(r => r.json())
                    .then(res => {
                        treeData = res.data || [];
                        flatData = flatten(treeData, []);
                        tableInst.setData(treeData);
                    })
                    .catch(error => console.error('[job-category] load failed', error));
            },

            applyFilter() {
                const term = this.filters.search.trim().toLowerCase();
                if (!term) {
                    tableInst.setData(treeData);
                    return;
                }
                const matches = flatData.filter(row =>
                    row.code.toLowerCase().includes(term) || row.name.toLowerCase().includes(term)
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
