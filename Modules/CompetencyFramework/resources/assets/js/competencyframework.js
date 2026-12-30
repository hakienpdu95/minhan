// Bảng danh sách khung năng lực. Dữ liệu nằm sẵn trong data-rows nên tìm, lọc, sắp xếp ngay trên trang.
const table  = document.getElementById('framework-table');
const search = document.getElementById('framework-search');
const status = document.getElementById('framework-status');

const esc   = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
// Gõ không dấu vẫn tìm được.
const plain = (value) => String(value).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
const wrap  = (render) => (cell) => {
    cell.getElement().style.whiteSpace = 'normal';

    return render(cell.getRow().getData());
};

const columns = [
    { title: 'Khung năng lực', field: 'name', minWidth: 165, widthGrow: 2, responsive: 0, sorter: 'string', variableHeight: true,
        formatter: wrap((d) => `<a class="font-semibold link link-hover" href="${esc(d.url)}">${esc(d.name)}</a><div class="text-xs text-base-content/70">${esc(d.code)}, phiên bản ${esc(d.version)}</div>`) },
    { title: 'Tổ chức', field: 'owner', minWidth: 130, widthGrow: 1, responsive: 3, sorter: 'string', variableHeight: true, formatter: wrap((d) => esc(d.owner)) },
    { title: 'Trạng thái', field: 'rank', width: 132, responsive: 1, sorter: 'number',
        formatter: (cell) => `<span class="badge badge-sm ${esc(cell.getRow().getData().badge)}">${esc(cell.getRow().getData().label)}</span>` },
    { title: 'Bộ chuẩn', field: 'standards', width: 118, hozAlign: 'right', responsive: 4, sorter: 'number' },
    { title: 'Hồ sơ', field: 'profiles', width: 90, hozAlign: 'right', responsive: 5, sorter: 'number', headerTooltip: 'Số hồ sơ vị trí đang chọn năng lực của khung' },
    { title: 'Tình trạng', field: 'note', minWidth: 160, widthGrow: 2, responsive: 2, headerSort: false, variableHeight: true,
        formatter: wrap((d) => (d.returned ? `<div class="text-error">${esc(d.returned)}</div>` : '') + `<div class="${d.missing ? 'text-error' : ''}">${esc(d.note)}</div>`) },
    { title: 'Thao tác', field: 'url', width: 146, responsive: 0, headerSort: false,
        formatter: (cell) => {
            const d = cell.getRow().getData();

            return `<a class="btn btn-xs ${d.primary ? 'btn-primary' : 'btn-outline'}" href="${esc(d.url)}" aria-label="${esc(d.action)}: ${esc(d.name)}">${esc(d.action)}</a>`
                + (d.delete ? `<button type="button" class="btn btn-xs btn-ghost text-error ml-1" data-delete aria-label="Xóa: ${esc(d.name)}">Xóa</button>` : '');
        },
        cellClick: (event, cell) => event.target.closest('[data-delete]') && askDelete(cell.getRow().getData()) },
];

function askDelete(row) {
    const dialog = document.getElementById('framework-delete');
    dialog.querySelector('form').action = row.delete;
    dialog.querySelector('[data-name]').textContent = `${row.name}, phiên bản ${row.version}`;
    dialog.querySelector('[data-used]').textContent = row.profiles ? `${row.profiles} hồ sơ vị trí đang dùng năng lực của khung này.` : '';
    dialog.showModal();
}

if (table) {
    const rows = JSON.parse(table.dataset.rows);
    const grid = window.initTabulator(table, columns, rows, {
        pagination:     rows.length > 25,
        movableColumns: false,
        initialSort:    [{ column: 'rank', dir: 'asc' }],
        placeholder:    rows.length ? 'Không có khung nào khớp.' : 'Chưa có khung năng lực nào.',
    });
    const apply = () => grid.setFilter((row) => (! status.value || row.status === status.value) && plain(`${row.name} ${row.code} ${row.owner}`).includes(plain(search.value.trim())));
    search.addEventListener('input', apply);
    status.addEventListener('change', apply);
}
