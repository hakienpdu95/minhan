import { initAllTomSelects } from '@shared/tom-select-factory.js';
import { createTreeSelect } from '@shared/tree-select.js';

document.addEventListener('DOMContentLoaded', () => {
    const roleProfileForm = document.querySelector('[data-role-profile-form]');
    if (roleProfileForm) {
        initFormValidation('[data-role-profile-form]');
        initAllTomSelects(roleProfileForm);
        initCompetencySources(roleProfileForm);
        initPositionTree(roleProfileForm);
    }
});

// Cây vị trí: đã chọn tổ chức thì chỉ còn vị trí riêng của tổ chức đó và vị trí dùng chung theo nhóm nghề; chưa chọn thì hiện hết, chọn vị trí riêng thì tổ chức đi theo.
async function initPositionTree(form) {
    const select = form.querySelector('[name=job_position_id]');
    if (!select) return;

    const organization = form.querySelector('[name=organization_id]');
    const hint         = form.querySelector('[data-position-hint]');
    const owner        = () => organization?.value || select.dataset.organization;
    let   picked       = null;
    let   tree;

    const help = () => {
        if (!owner()) return 'Chọn tổ chức trước để chỉ thấy vị trí của tổ chức đó.';
        const own = tree.nodes.find((node) => node.id === `org:${owner()}`)?.total ?? 0;

        return own ? `Tổ chức này có ${own} vị trí riêng, đứng đầu danh sách. Bên dưới là vị trí dùng chung.` : 'Tổ chức này chưa có vị trí riêng. Hãy chọn vị trí dùng chung hoặc tạo vị trí mới.';
    };
    const describe = (groups) => {
        const mine  = picked?.profiles.find((item) => item.organization_id === owner()) ?? null;
        const parts = [document.createTextNode(picked ? (groups.length ? 'Thuộc: ' + groups.map((group) => group.name).join(' › ') + '.' : '') : help())];
        if (mine) {
            const link = Object.assign(document.createElement('a'), { href: mine.url, className: 'link', textContent: 'Mở hồ sơ đó' });
            parts.push(Object.assign(document.createElement('span'), { className: 'block text-warning-content bg-warning/30 rounded px-2 py-1 mt-1', textContent: `Vị trí này đã có hồ sơ ${mine.version} (${mine.status}). ` }));
            parts.at(-1).append(link, ' để sửa hoặc tạo phiên bản mới; không tạo thêm hồ sơ thứ hai được.');
        }
        hint.replaceChildren(...parts);
    };
    let groupsOf = [];
    const onPick = (node, groups) => {
        picked   = node;
        groupsOf = groups;
        if (organization && picked?.organization_id && organization.value !== picked.organization_id) organization.tomselect.setValue(picked.organization_id);
        describe(groups);
    };

    try {
        const response = await fetch(select.dataset.url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(response.status);
        const { groups, data } = await response.json();
        tree = createTreeSelect(select, { nodes: [...groups, ...data], unit: 'vị trí', onPick, placeholder: 'Chọn vị trí', empty: 'Không có vị trí nào khớp.' });
    } catch (error) {
        console.error('[role-profile] load positions failed', error);
        hint.textContent = 'Không tải được danh sách vị trí. Hãy tải lại trang.';

        return;
    }
    const narrow = () => {
        tree.filter((node) => !owner() || !String(node.id).startsWith('org:') || node.id === `org:${owner()}`);
        tree.expand(`org:${owner()}`);
    };
    narrow();
    describe([]);

    organization?.addEventListener('change', () => {
        // Vị trí riêng của tổ chức khác thì không dùng được cho tổ chức vừa chọn.
        if (picked?.organization_id && organization.value && picked.organization_id !== organization.value) tree.ts.clear();
        narrow();
        describe(groupsOf);
    });

    const old  = select.dataset.value;
    const node = tree.nodes.find((item) => item.id === old && !item.group);
    if (!node) return;
    if (select.dataset.restoring) tree.restore(node);
    else tree.ts.setValue(old);
}

// Chọn tổ chức xong thì chỉ còn khung của tổ chức đó và khung dùng chung, điền sẵn khung phù hợp; chọn khung xong thì liệt kê vị trí cùng khung để chép năng lực.
function initCompetencySources(form) {
    const box = form.querySelector('[data-competency-sources]');
    if (!box) return;

    const organization = form.querySelector('[name=organization_id]');
    const framework    = form.querySelector('[name=framework_code]').tomselect;
    const source       = form.querySelector('[name=copy_from]').tomselect;
    const hint         = box.querySelector('[data-hint]');
    let   profiles     = [];
    let   suggested    = null;
    let   request      = 0;

    const preview = () => {
        const levels = profiles.find((item) => item.id === source.getValue())?.levels ?? {};
        box.querySelector('[data-preview]').replaceChildren(...Object.entries(levels).flatMap(([level, names]) => {
            const dt = document.createElement('dt'), dd = document.createElement('dd');
            dt.className   = 'font-medium';
            dt.textContent = level;
            dd.className   = 'text-base-content/70 mb-2';
            dd.textContent = names;

            return [dt, dd];
        }));
    };
    const list = (selected = '') => {
        const usable = profiles.filter((item) => item.framework === framework.getValue());
        source.clear(true);
        source.clearOptions();
        source.addOptions(usable.map((item) => ({ value: item.id, text: item.text })));
        if (usable.some((item) => item.id === selected)) source.setValue(selected, true);
        box.querySelector('[data-source]').hidden = usable.length === 0;
        preview();
    };
    const offer = (items, message, value = '') => {
        framework.clear(true);
        framework.clearOptions();
        framework.addOptions(items);
        framework.setValue(value, true);
        hint.textContent = message;
    };
    const load = async (keep) => {
        const current = ++request;
        profiles  = [];
        suggested = null;
        list();
        if (organization && !organization.value) return void offer([], 'Chọn tổ chức trước để thấy các khung dùng được.');

        try {
            const response = await fetch(`${box.dataset.url}?organization_id=${encodeURIComponent(organization?.value ?? '')}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(response.status);
            const data = await response.json();
            if (current !== request) return; // đã chọn tổ chức khác

            profiles  = data.profiles;
            suggested = data.framework;
            const message = !data.frameworks.length ? 'Chưa có khung nào cho tổ chức này. Hãy nhờ quản trị khung tạo khung trước.'
                : !data.framework ? 'Tổ chức này chưa có khung riêng. Hãy chọn một khung dùng chung.'
                : data.own ? 'Đã điền sẵn khung riêng của tổ chức này.' : 'Đã điền sẵn khung dùng chung mà tổ chức này đang theo.';
            offer(data.frameworks, keep ? '' : message, keep ? framework.getValue() : data.framework ?? '');
            list(keep ? box.dataset.selected : '');
        } catch {
            if (current === request) offer([], 'Không tải được danh sách khung. Hãy chọn lại tổ chức.');
        }
    };

    framework.on('change', (code) => {
        hint.textContent = suggested && code && code !== suggested ? 'Khác với khung đang điền sẵn cho tổ chức này.' : '';
        list();
    });
    source.on('change', preview);
    organization?.addEventListener('change', () => load(false));
    load(framework.getValue() !== '');
}

document.addEventListener('DOMContentLoaded', () => window.initAllDatePickers?.());
