// Bảng danh sách kỳ báo cáo. Dữ liệu nằm sẵn trong data-rows nên tìm, lọc, sắp xếp ngay trên trang.
const table  = document.getElementById('period-table');
const search = document.getElementById('period-search');
const year   = document.getElementById('period-year');
const status = document.getElementById('period-status');

const esc    = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
// Gõ không dấu vẫn tìm được.
const plain  = (value) => String(value).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
const number = (value) => (value === null ? '–' : Number(value).toLocaleString('vi-VN'));
const wrap   = (render) => (cell) => {
    cell.getElement().style.whiteSpace = 'normal';

    return render(cell.getRow().getData());
};
const amount = (title, field, width, responsive, headerTooltip) => ({ title, field, width, responsive, headerTooltip, hozAlign: 'right', sorter: 'number',
    formatter: (cell) => esc((field === 'labor' && cell.getRow().getData().few) || number(cell.getValue())) });

const columns = [
    { title: 'Kỳ báo cáo', field: 'starts', minWidth: 165, widthGrow: 1, responsive: 0, sorter: 'string', variableHeight: true, headerTooltip: 'Sắp xếp theo ngày bắt đầu',
        formatter: wrap((d) => `<a class="font-semibold link link-hover" href="${esc(d.url)}">${esc(d.name)}</a><div class="text-xs text-base-content/70">${esc(d.dates)}</div><div class="text-xs text-base-content/70">Mã ${esc(d.code)}</div>`) },
    { title: 'Trạng thái', field: 'rank', width: 132, responsive: 1, sorter: 'number', headerTooltip: 'Kỳ cần xử lý xếp trước',
        formatter: (cell) => `<span class="badge badge-sm ${esc(cell.getRow().getData().badge)}">${esc(cell.getRow().getData().label)}</span>` },
    amount('Lao động', 'labor', 126, 3, 'Số người lao động của mọi đơn vị'),
    amount('Cần tuyển', 'demand', 130, 4, 'Số người doanh nghiệp cần tuyển'),
    amount('Ngành', 'majors', 102, 5, 'Số ngành đào tạo đã được xác nhận'),
    { title: 'Tình hình', field: 'note', minWidth: 170, widthGrow: 1, responsive: 2, headerSort: false, variableHeight: true,
        formatter: wrap((d) => (d.returned ? `<div class="text-error">${esc(d.returned)}</div>` : '') + `<div>${esc(d.note)}</div>`) },
    { title: 'Thao tác', field: 'url', width: 104, responsive: 0, headerSort: false,
        formatter: (cell) => {
            const d = cell.getRow().getData();

            return `<a class="btn btn-xs ${d.primary ? 'btn-primary' : 'btn-outline'}" href="${esc(d.url)}" aria-label="${esc(d.action)}: ${esc(d.name)}">${esc(d.action)}</a>`;
        } },
];

// Điện thoại: các cột bị ẩn gộp thành hai dòng ngắn dưới mỗi kỳ.
function collapsed(cells) {
    const box  = document.createElement('div');
    const put  = (parent, value) => (value instanceof Node ? parent.append(value) : parent.insertAdjacentHTML('beforeend', value));
    const line = document.createElement('div');
    const sums = [];
    for (const { field, title, value } of cells) {
        if (field === 'rank' || field === 'note') put(box, value);
        else if (value !== '–') sums.push(`${title} ${value}`);
    }
    line.className   = 'text-base-content/70';
    line.textContent = sums.join(' · ');
    box.append(line);

    return cells.length ? box : '';
}

if (table) {
    const rows = JSON.parse(table.dataset.rows);
    const grid = window.initTabulator(table, columns, rows, {
        pagination:     rows.length > 10,
        paginationSize: 10,
        movableColumns: false,
        responsiveLayoutCollapseFormatter: collapsed,
        placeholder:    rows.length ? 'Không có kỳ nào khớp.' : 'Chưa có kỳ báo cáo nào.',
    });
    const apply = () => grid.setFilter((row) => (! status.value || row.status === status.value)
        && (! year.value || row.years.includes(Number(year.value)))
        && plain(`${row.name} ${row.code}`).includes(plain(search.value.trim())));
    search.addEventListener('input', apply);
    [year, status].forEach((select) => select.addEventListener('change', apply));
}
