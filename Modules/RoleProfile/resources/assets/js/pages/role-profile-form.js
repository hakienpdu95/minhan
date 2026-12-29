import { initAllTomSelects } from '@shared/tom-select-factory.js';

document.addEventListener('DOMContentLoaded', () => {
    const roleProfileForm = document.querySelector('[data-role-profile-form]');
    if (roleProfileForm) {
        initFormValidation('[data-role-profile-form]');
        initAllTomSelects(roleProfileForm);
    }
});

document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-competency-form]');
    if (!form) return;
    initAllTomSelects(form);

    const minEl    = form.querySelector('#min_level');
    const targetEl = form.querySelector('#target_level');
    const errorEl  = form.querySelector('#competency-level-error');

    function isValid() {
        return Number(targetEl.value) >= Number(minEl.value);
    }

    function toggleError(show) {
        errorEl.classList.toggle('hidden', !show);
        targetEl.classList.toggle('input-error', show);
    }

    form.addEventListener('submit', (e) => {
        if (!minEl.value || !targetEl.value) return;
        if (!isValid()) {
            e.preventDefault();
            toggleError(true);
        }
    });

    [minEl, targetEl].forEach(el => el.addEventListener('input', () => {
        if (minEl.value && targetEl.value) toggleError(!isValid());
    }));
});
