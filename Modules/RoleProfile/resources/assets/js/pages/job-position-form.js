import { initAllTomSelects } from '@shared/tom-select-factory.js';
import { createTreeSelect } from '@shared/tree-select.js';

const FORM_SEL = '[data-job-position-form]';

function updateCategoryHint(selectEl, hintEl) {
    const option = selectEl.querySelector('option[value="' + CSS.escape(selectEl.value) + '"]');
    const summary = option?.dataset.adminLevel;

    if (summary) {
        hintEl.textContent = summary;
        hintEl.classList.remove('hidden');
    } else {
        hintEl.classList.add('hidden');
    }
}

function initCategoryHint(form) {
    const selectEl = form.querySelector('#ts-job_category_code');
    const hintEl   = form.querySelector('#job-category-hint');
    if (!selectEl || !hintEl) return null;

    updateCategoryHint(selectEl, hintEl);
    selectEl.tomselect?.on('change', () => updateCategoryHint(selectEl, hintEl));

    return { selectEl, hintEl };
}

function initPositionNameSelect(form, categoryHint) {
    const selectEl = form.querySelector('#ts-name');
    if (!selectEl) return;

    const codeEl = form.querySelector('#job-position-code');
    const nameEl = form.querySelector('input[name=name]');
    const hintEl = form.querySelector('#job-position-path');
    let   filled = ''; // mã do hệ thống điền, đổi nghề thì được thay; mã người dùng tự gõ thì giữ

    const onPick = (node, groups, restoring = false) => {
        nameEl.value = node?.name ?? '';
        hintEl.textContent = groups.length ? 'Thuộc: ' + groups.map((group) => group.name).join(' › ') : hintEl.dataset.help;
        if (restoring) return;
        if (codeEl && (codeEl.value === '' || codeEl.value === filled)) codeEl.value = filled = node?.code ?? '';
        if (node?.job_category_code && categoryHint?.selectEl.tomselect) {
            categoryHint.selectEl.tomselect.setValue(node.job_category_code, true);
            updateCategoryHint(categoryHint.selectEl, categoryHint.hintEl);
        }
    };

    fetch(selectEl.dataset.suggestionsUrl, { headers: { Accept: 'application/json' } })
        .then((response) => response.ok ? response.json() : Promise.reject(response.status))
        .then((res) => {
            hintEl.dataset.help = 'Mở từng nhóm để chọn, hoặc gõ tên hay mã nghề để tìm.' + (res.allow_create ? ' Không có thì gõ tên mới.' : '');
            hintEl.textContent  = hintEl.dataset.help;
            const tree = createTreeSelect(selectEl, { nodes: [...res.groups, ...res.data], unit: 'nghề', createLabel: res.allow_create ? 'Dùng tên mới' : null, onPick,
                placeholder: 'Mở nhóm nghề để chọn, hoặc gõ để tìm', empty: 'Không có nghề nào khớp.' });
            tree && restoreName(tree, selectEl.dataset.value, selectEl.dataset.category);
        })
        .catch((error) => {
            console.error('[job-position] load suggestions failed', error);
            hintEl.textContent = 'Không tải được danh mục nghề. Hãy tải lại trang.';
        });
}

// Điền lại tên và nghề đã nhập, hoặc chọn sẵn nghề khi sang từ trang danh mục nghề.
function restoreName(tree, name, code) {
    const named = tree.nodes.filter((node) => !node.group && node.name === name);
    if (name) return tree.restore(named.find((node) => node.job_category_code === code) ?? named[0] ?? { id: name, name });
    if (!code) return;

    const byCode = (value) => tree.nodes.find((node) => (node.group ? node.code : node.job_category_code) === value);
    const node   = byCode(code) ?? byCode(code.slice(0, 4));
    if (node?.group) tree.expand(node.id);
    else if (node) tree.ts.setValue(node.id);
}

document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector(FORM_SEL);
    if (!form) return;

    initFormValidation(FORM_SEL);
    initAllTomSelects(form);
    const categoryHint = initCategoryHint(form);
    initPositionNameSelect(form, categoryHint);
});
