/**
 * Biến <table data-list-table> do máy chủ dựng thành bảng Tabulator, lấy từng trang từ chính đường dẫn đang mở.
 * Máy chủ vẫn quyết định nội dung và quyền của từng ô; không có JavaScript thì bảng gốc vẫn dùng được.
 *
 * <table>: data-page, data-last-page, data-total, data-size
 * <th>:    data-sort khóa sắp xếp, data-width | data-min, data-grow, data-align, data-rank (0 = luôn hiện, số lớn ẩn trước trên màn hình hẹp)
 * Form lọc: data-list-filters
 * Phần ngoài bảng đổi theo bộ lọc (số đếm, liên kết): data-list-sync, có id
 */
const source = document.querySelector('table[data-list-table]');

function read(table) {
    const rows  = [...table.tBodies[0].rows];
    const empty = rows.find((row) => row.querySelector('td[colspan]'));

    return {
        empty:     empty?.textContent.trim() ?? 'Không có dòng nào.',
        data:      rows.filter((row) => row !== empty).map((row) => Object.fromEntries([...row.cells].map((cell, i) => [`c${i}`, cell.innerHTML.trim()]))),
        last_page: Number(table.dataset.lastPage),
        last_row:  Number(table.dataset.total),
    };
}

if (source) {
    const filters = document.querySelector('form[data-list-filters]');
    const heads   = [...source.tHead.rows[0].cells];
    const keys    = Object.fromEntries(heads.map((th, i) => [`c${i}`, th.dataset.sort]));
    const query   = new URLSearchParams(location.search);
    let first     = read(source);
    let empty     = first.empty;
    let latest    = 0;

    const holder = document.createElement('div');
    source.closest('[data-list-holder]').replaceChildren(holder);
    document.querySelector('[data-list-links]')?.remove();

    async function load(_url, _config, params) {
        if (first) {
            const page = first;
            first = null;

            return page;
        }
        const turn = ++latest;
        const url  = new URL(location.href);
        url.searchParams.delete('edit');
        new FormData(filters ?? undefined).forEach((value, key) => (value === '' ? url.searchParams.delete(key) : url.searchParams.set(key, value)));
        const [sort] = params.sort ?? [];
        const wanted = { page: params.page, size: params.size, sort: sort && keys[sort.field], dir: sort?.dir };
        Object.entries(wanted).forEach(([key, value]) => (value ? url.searchParams.set(key, value) : url.searchParams.delete(key)));

        const response = await fetch(url, { headers: { Accept: 'text/html' } });
        const fresh    = new DOMParser().parseFromString(await response.text(), 'text/html');
        const table    = fresh.querySelector('table[data-list-table]');
        if (!table) {
            location.href = url; // hết phiên hoặc lỗi: mở thẳng để thấy thông báo của máy chủ
            throw new Error('Không đọc được danh sách.');
        }
        const page = read(table);
        if (turn === latest) {
            empty = page.empty;
            document.querySelectorAll('[data-list-sync]').forEach((part) => part.replaceWith(fresh.getElementById(part.id) ?? ''));
            history.replaceState(null, '', url); // xác nhận, sửa xong quay lại đúng trang và bộ lọc này
        }

        return page;
    }

    const initial = heads.findIndex((th) => th.dataset.sort && th.dataset.sort === query.get('sort'));
    const grid    = window.initTabulator(holder, heads.map((th, i) => ({
        title:          th.textContent.trim(),
        field:          `c${i}`,
        headerSort:     Boolean(th.dataset.sort),
        ...(th.dataset.width ? { width: Number(th.dataset.width) } : { minWidth: Number(th.dataset.min ?? 130), widthGrow: Number(th.dataset.grow ?? 1) }),
        hozAlign:       th.dataset.align ?? 'left',
        responsive:     Number(th.dataset.rank ?? i),
        variableHeight: true,
        formatter:      (cell) => {
            cell.getElement().style.whiteSpace = 'normal';

            return cell.getValue();
        },
    })), null, { // null: để Tabulator tự gọi ajaxRequestFunc
        ajaxURL:                location.pathname,
        ajaxRequestFunc:        load,
        paginationMode:         'remote',
        sortMode:               'remote',
        paginationSize:         Number(source.dataset.size),
        paginationSizeSelector: [10, 25, 50],
        paginationInitialPage:  Number(source.dataset.page),
        paginationCounter:      (_size, _row, _page, total) => `${Number(total ?? 0).toLocaleString('vi-VN')} dòng`,
        ...(initial >= 0 ? { initialSort: [{ column: `c${initial}`, dir: query.get('dir') === 'desc' ? 'desc' : 'asc' }] } : {}),
        movableColumns:         false,
        placeholder:            () => empty,
    });

    // Dòng đã chọn không giữ qua trang khác, nên ô "Chọn tất cả" cũng bỏ theo.
    grid.on('dataLoaded', () => document.querySelectorAll('#confirm-form [type=checkbox]').forEach((box) => { box.checked = false; }));

    let timer;
    const refresh = () => grid.setPage(1);
    filters?.addEventListener('submit', (event) => { event.preventDefault(); refresh(); });
    filters?.addEventListener('change', (event) => event.target.type !== 'search' && refresh());
    filters?.addEventListener('input', (event) => {
        if (event.target.type !== 'search') return;
        clearTimeout(timer);
        timer = setTimeout(refresh, 300);
    });
    // Mở phần chi tiết trong ô thì dòng phải cao theo.
    holder.addEventListener('toggle', (event) => {
        const row = event.target.closest('.tabulator-row');
        if (row) grid.getRow(row)?.normalizeHeight();
    }, true);
}
