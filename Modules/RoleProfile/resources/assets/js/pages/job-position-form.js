import { createTs, initAllTomSelects } from '@shared/tom-select-factory.js';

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
    const codeEl   = form.querySelector('#job-position-code');
    if (!selectEl) return;

    const url          = selectEl.dataset.suggestionsUrl;
    const initialValue = selectEl.dataset.value || '';

    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(res => {
            const suggestions = res.data || [];
            const byName      = new Map(suggestions.map(s => [s.name, s]));

            const ts = createTs(selectEl, {
                create:      !!res.allow_create,
                valueField:  'name',
                labelField:  'name',
                searchField: ['name'],
                options:     suggestions,
                items:       initialValue ? [initialValue] : [],
                placeholder: 'Chọn hoặc nhập tên vị trí...',
                onChange(value) {
                    const match = byName.get(value);

                    if (match) {
                        if (codeEl) { codeEl.value = match.code || ''; codeEl.readOnly = true; }
                        if (match.job_category_code && categoryHint?.selectEl.tomselect) {
                            categoryHint.selectEl.tomselect.setValue(match.job_category_code, true);
                            updateCategoryHint(categoryHint.selectEl, categoryHint.hintEl);
                        }
                    } else if (codeEl) {
                        codeEl.readOnly = false;
                    }
                },
            });

            if (initialValue && !byName.has(initialValue)) {
                ts.addOption({ name: initialValue });
                ts.addItem(initialValue, true);
            }
        })
        .catch(error => console.error('[job-position] load suggestions failed', error));
}

document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector(FORM_SEL);
    if (!form) return;

    initFormValidation(FORM_SEL);
    initAllTomSelects(form);
    const categoryHint = initCategoryHint(form);
    initPositionNameSelect(form, categoryHint);
});
