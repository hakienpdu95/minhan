/**
 * resources/js/shared/tree-select.js
 * Ô chọn dạng cây trên TomSelect: nhóm để mở, thu; mục trong nhóm thì chọn được. Gõ thì hiện mục khớp kèm các nhóm chứa nó.
 * Bàn phím: ↑ ↓ di chuyển, → mở nhóm, ← thu nhóm, Enter chọn. Cần `@use 'tree-select'` trong scss của module.
 *
 *   const tree = createTreeSelect('#ts-x', { nodes, unit: 'nghề', onPick: (node, groups) => {} });
 *   nodes: [{ id, parent, name, code?, note?, group? }] theo thứ tự hiển thị; parent là id nhóm cha, group = true là nhóm.
 */
import { createTs } from './tom-select-factory.js';

const plain = (text) => String(text ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');

export function createTreeSelect(selector, { nodes: rows, unit = 'mục', createLabel = null, placeholder = 'Mở nhóm để chọn, hoặc gõ để tìm', empty = 'Không có mục nào khớp.', onPick = () => {} }) {
    const nodes = new Map(rows.map((row) => [row.id, { ...row, text: plain(`${row.code ?? ''} ${row.name}`), children: [] }]));
    let   roots = [];
    for (const node of nodes.values()) (nodes.get(node.parent)?.children ?? roots).push(node);

    // Bỏ nhóm không có mục nào, đánh số bậc và đếm mục.
    const prepare = (list, depth) => list.filter((node) => {
        node.depth    = depth;
        node.children = prepare(node.children, depth + 1);
        node.total    = node.children.reduce((sum, child) => sum + (child.group ? 0 : 1) + child.total, 0);
        if (node.group && ! node.total) nodes.delete(node.id);

        return ! node.group || node.total > 0;
    });
    roots = prepare(roots, 0);

    const path = (node) => {
        const out = [];
        for (let up = nodes.get(node?.parent); up; up = nodes.get(up.parent)) out.unshift(up);

        return out;
    };

    const browsing  = new Set(); // nhóm đang mở khi chưa gõ
    let   searching = new Set(); // nhóm người dùng mở thêm trong lúc tìm
    let   shown     = new Set(); // nhóm đang hiện con
    let   query     = '';
    let   allowed   = () => true; // lọc nhóm ngoài cùng

    const visible = (text) => {
        // Có dòng chứa đúng cụm từ thì chỉ lấy theo cụm từ; không có thì chỉ cần đủ các từ.
        const phrase  = plain(text).trim().replace(/\s+/g, ' ');
        const top     = roots.filter(allowed);
        const has     = (list) => list.some((node) => node.text.includes(phrase) || has(node.children));
        const words   = ! phrase ? [] : has(top) ? [phrase] : phrase.split(' ');
        const matched = new Map();
        const match   = (node) => {
            const self  = words.every((word) => node.text.includes(word));
            const below = node.children.map(match).some(Boolean);
            matched.set(node, { self, below });

            return self || below;
        };
        if (words.length) top.forEach(match);

        const out  = [];
        const walk = (list, all) => list.forEach((node) => {
            const hit = matched.get(node);
            if (words.length && ! all && ! hit.self && ! hit.below) return;
            out.push(node.id);
            if (! node.group) return walk(node.children, all || ! words.length || hit.self);
            const open = words.length ? searching.has(node.id) : browsing.has(node.id);
            if (open || hit?.below) {
                shown.add(node.id);
                walk(node.children, open);
            }
        });
        shown = new Set();
        walk(top, false);

        return out;
    };

    const ts = createTs(selector, {
        create:      createLabel ? (name) => ({ id: name, name }) : false,
        valueField:  'id',
        labelField:  'name',
        searchField: ['name'],
        maxOptions:  null,
        options:     [...nodes.values()].map(({ id, name }) => ({ id, name })),
        placeholder,
        render: {
            option(data, escape) {
                const node = nodes.get(data.id);
                if (! node) return `<div>${escape(data.name)}</div>`;
                const row  = (cls, more, body, side) => `<div class="${cls}" style="--depth:${node.depth}" data-depth="${node.depth}"${more}>${body}<span>${escape(node.name)}</span><small>${escape(side)}</small></div>`;
                const open = shown.has(node.id);

                return node.group ? row('tree-group', ` aria-expanded="${open}"`, `<i aria-hidden="true">${open ? '▾' : '▸'}</i>`, `${node.total} ${unit}`)
                    : row('tree-leaf', '', '', [node.note, node.code].filter(Boolean).join(' · '));
            },
            option_create: (data, escape) => `<div class="create">${escape(createLabel ?? '')}: <b>${escape(data.input)}</b></div>`,
            no_results:    (data, escape) => `<div class="no-results">${escape(empty)}</div>`,
        },
        onChange(id) {
            const node = nodes.get(id);
            path(node).forEach((group) => browsing.add(group.id));
            onPick(node ?? (id ? { name: ts.options[id]?.name ?? id } : null), path(node), false);
        },
    });
    if (! ts) return null;

    const search = ts.search;
    ts.search = function (text) {
        const result = search.call(this, text);
        if (text !== query) {
            query     = text;
            searching = new Set();
        }
        const items = visible(text).map((id) => ({ id, score: 1 }));
        this.clearCache(); // mũi tên đổi theo trạng thái mở

        return { ...result, items, total: items.length };
    };

    // Đang tìm thì Enter chọn mục khớp đầu tiên, không phải nhóm chứa nó.
    const refresh = ts.refreshOptions;
    ts.refreshOptions = function (...args) {
        refresh.apply(this, args);
        const leaf = query.trim() && this.activeOption?.classList.contains('tree-group') && this.dropdown_content.querySelector('.tree-leaf');
        if (leaf) this.setActiveOption(leaf, false);
    };

    const open = (node, state, set) => {
        if (! state) return set.delete(node.id);
        // Nhóm chỉ có một nhóm con thì mở luôn nhóm con đó.
        for (let next = node; next?.group; next = next.children.length === 1 ? next.children[0] : null) set.add(next.id);
    };
    const toggle = (node, state) => {
        const set = query.trim() ? searching : browsing;
        open(node, state ?? ! set.has(node.id), set);
        const top = ts.dropdown_content.scrollTop;
        ts.refreshOptions(false);
        ts.dropdown_content.scrollTop = top;
        const row = ts.getOption(node.id);
        if (! row) return;
        ts.setActiveOption(row, false);
        // Mở ra mà các mục con nằm ngoài khung nhìn thì kéo nhóm lên đầu.
        const hidden = row.offsetTop + row.offsetHeight * 3 > ts.dropdown_content.scrollTop + ts.dropdown_content.clientHeight;
        if (shown.has(node.id) && hidden) ts.dropdown_content.scrollTop = row.offsetTop;
    };

    const select = ts.onOptionSelect;
    ts.onOptionSelect = function (event, option) {
        const node = nodes.get(option?.dataset.value);

        return node?.group ? toggle(node) : select.call(this, event, option);
    };

    const key = ts.onKeyDown;
    ts.onKeyDown = function (event) {
        const node = this.isOpen && ! query.trim() && nodes.get(this.activeOption?.dataset.value);
        if (node && (event.key === 'ArrowRight' || event.key === 'ArrowLeft')) {
            event.preventDefault();
            const target = event.key === 'ArrowLeft' && ! (node.group && browsing.has(node.id)) ? nodes.get(node.parent) : node;
            if (target?.group) toggle(target, event.key === 'ArrowRight');

            return;
        }
        key.call(this, event);
    };

    return {
        ts,
        nodes: [...nodes.values()],
        /** Chỉ hiện các nhóm ngoài cùng thỏa điều kiện. */
        filter: (test) => { allowed = test; },
        /** Mở sẵn một nhóm và các nhóm chứa nó. */
        expand: (id) => nodes.has(id) && [...path(nodes.get(id)), nodes.get(id)].forEach((node) => node.group && open(node, true, browsing)),
        /** Đặt lại giá trị cũ mà không coi là người dùng vừa chọn: onPick nhận restoring = true. */
        restore(node) {
            if (! nodes.has(node.id)) ts.addOption({ id: node.id, name: node.name });
            const groups = path(nodes.get(node.id));
            groups.forEach((group) => browsing.add(group.id));
            ts.setValue(node.id, true);
            onPick(nodes.get(node.id) ?? node, groups, true);
        },
    };
}
