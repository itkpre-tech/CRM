(() => {
    const page = document.querySelector('#attendance-management');
    if (!page) return;

    page.querySelectorAll('[data-attendance-filter]').forEach(field => {
        field.addEventListener('change', () => field.form.requestSubmit());
    });

    const rows = Array.from(page.querySelectorAll('[data-attendance-employee]'));
    const all = page.querySelector('#attendance-select-all');
    const open = page.querySelector('#attendance-view-print');
    const dialog = page.querySelector('#attendance-print-dialog');
    const form = page.querySelector('#attendance-print-form');
    const submit = form.querySelector('[type="submit"]');
    const editDialog = page.querySelector('#attendance-edit-dialog');
    const editForm = editDialog?.querySelector('form');
    const editButtons = page.querySelectorAll('[data-attendance-edit]');

    const selected = () => rows.filter(row => row.checked);
    const syncSelection = () => {
        const count = selected().length;
        all.checked = count > 0 && count === rows.length;
        all.indeterminate = count > 0 && count < rows.length;
        open.disabled = submit.disabled = count === 0;
        editButtons.forEach(button => {
            button.disabled = button.dataset.attendanceEdit === 'single' ? count !== 1 : count < 2;
        });
        if (editForm) {
            editForm.querySelector('output').textContent = count;
            editForm.querySelector('[type="submit"]').disabled = editForm.elements.edit_mode.value === 'single' ? count !== 1 : count < 2;
        }
    };

    all.addEventListener('change', () => {
        rows.forEach(row => { row.checked = all.checked; });
        syncSelection();
    });
    rows.forEach(row => row.addEventListener('change', syncSelection));

    open.addEventListener('click', () => dialog.showModal());
    page.querySelector('#attendance-print-close').addEventListener('click', () => dialog.close());
    if (editDialog) {
        const punchOptions = editForm.querySelectorAll('[data-apply-punch]');
        punchOptions.forEach(option => {
            const time = editForm.elements[option.dataset.applyPunch];
            time.addEventListener('input', () => { option.checked = time.value !== ''; });
        });
        editForm.addEventListener('formdata', event => {
            punchOptions.forEach(option => {
                if (!option.checked) event.formData.delete(option.dataset.applyPunch);
            });
        });
        editButtons.forEach(button => {
            button.addEventListener('click', () => {
                editForm.reset();
                editForm.elements.date_from.dispatchEvent(new Event('change', { bubbles: true }));
                editForm.elements.edit_mode.value = button.dataset.attendanceEdit;
                editDialog.querySelector('h2').textContent = button.textContent.trim();
                syncSelection();
                editDialog.showModal();
            });
        });
        editDialog.querySelector('[data-close-attendance-edit]').addEventListener('click', () => editDialog.close());
    }

    [dialog, editDialog].filter(Boolean).forEach(popup => {
        const popupForm = popup.querySelector('form');
        const start = popupForm.elements.date_from;
        const end = popupForm.elements.date_to;
        const ranges = popupForm.querySelectorAll('[data-range-start]');
        const syncRanges = () => {
            ranges.forEach(button => {
                const isSelected = start.value === button.dataset.rangeStart && end.value === button.dataset.rangeEnd;
                button.setAttribute('aria-pressed', String(isSelected));
            });
        };
        ranges.forEach(button => {
            button.addEventListener('click', () => {
                start.value = button.dataset.rangeStart;
                end.value = button.dataset.rangeEnd;
                start.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
        popup.addEventListener('cancel', event => event.preventDefault());
        start.addEventListener('change', () => {
            end.min = start.value || start.min;
            if (end.value && end.value < end.min) end.value = end.min;
        });
        popupForm.addEventListener('submit', () => {
            popupForm.elements.selection.value = JSON.stringify(selected().map(row => row.value));
        });
        popupForm.addEventListener('change', syncRanges);
        end.min = start.value || start.min;
        syncRanges();
    });

    syncSelection();
    page.querySelector('dialog[data-reopen]')?.showModal();
    window.addEventListener('pageshow', syncSelection);
})();
