(() => {
    const branch = document.getElementById('field-company_branch');
    const customBranch = document.getElementById('employee-custom-branch');
    const branchName = document.getElementById('field-custom-branch');

    if (branch && customBranch && branchName) {
        branch.addEventListener('change', () => {
            const addingBranch = branch.value === '__custom__';
            customBranch.hidden = !addingBranch;
            branchName.disabled = !addingBranch;
            branchName.required = addingBranch;
            if (addingBranch) branchName.focus();
        });
    }

    const photo = document.getElementById('employee-photo');
    const preview = document.getElementById('employee-photo-preview');

    if (photo && preview) {
        const savedPhotoUrl = preview.getAttribute('src');
        let previewUrl;
        photo.addEventListener('change', () => {
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            const file = photo.files[0];
            previewUrl = file && ['image/jpeg', 'image/png', 'image/webp'].includes(file.type)
                ? URL.createObjectURL(file) : null;
            const visiblePhotoUrl = previewUrl || savedPhotoUrl;
            if (visiblePhotoUrl) preview.src = visiblePhotoUrl;
            else preview.removeAttribute('src');
            preview.hidden = !visiblePhotoUrl;
            preview.parentElement.classList.toggle('has-photo', Boolean(visiblePhotoUrl));
        });
    }

    document.querySelectorAll('.employee-intake-password-toggle').forEach(toggle => {
        const password = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!password) return;

        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            const visible = password.type === 'password';
            password.type = visible ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(visible));
        });
    });

    const employeeEdit = document.querySelector('.employee-edit');
    employeeEdit?.addEventListener('invalid', event => {
        const section = event.target.closest('.employee-edit-section');
        if (section) section.open = true;
    }, true);

    function revealSelectedRecord(list) {
        const selected = list?.querySelector('[aria-current="true"]');
        if (!selected) return;
        const listBounds = list.getBoundingClientRect();
        const recordBounds = selected.getBoundingClientRect();
        if (recordBounds.top < listBounds.top) list.scrollTop -= listBounds.top - recordBounds.top;
        else if (recordBounds.bottom > listBounds.bottom) list.scrollTop += recordBounds.bottom - listBounds.bottom;
    }

    if (employeeEdit) {
        const requests = new WeakMap();
        employeeEdit.addEventListener('toggle', event => {
            const section = event.target;
            if (section.open && section.matches('details.employee-edit-section')) {
                revealSelectedRecord(section.querySelector('.employee-profile-record-list'));
            }
        }, true);
        employeeEdit.querySelectorAll('.employee-profile-record-list').forEach(revealSelectedRecord);
        employeeEdit.addEventListener('click', async event => {
            const link = event.target.closest('a[data-profile-select]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
            const workspace = link.closest('.employee-profile-workspace');
            if (!workspace) return;
            event.preventDefault();
            if (link.getAttribute('aria-current') === 'true' && !requests.has(workspace)) return;

            requests.get(workspace)?.abort();
            const request = new AbortController();
            requests.set(workspace, request);
            workspace.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(link.href, {signal: request.signal});
                if (!response.ok || response.redirected) throw new Error('Profile workspace unavailable');
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const replacement = page.getElementById(workspace.id);
                if (!replacement) throw new Error('Profile workspace missing');
                if (request.signal.aborted) return;

                const previousScroll = workspace.querySelector('.employee-profile-record-list')?.scrollTop ?? 0;
                workspace.replaceWith(replacement);
                initializeSalary(replacement);
                const list = replacement.querySelector('.employee-profile-record-list');
                if (list) list.scrollTop = previousScroll;
                revealSelectedRecord(list);
                const focusTarget = link.dataset.profileSelect === 'new'
                    ? replacement.querySelector('.employee-profile-record-form .form-field :is(input,select,textarea)')
                    : list?.querySelector('[aria-current="true"]');
                focusTarget?.focus({preventScroll: link.dataset.profileSelect !== 'new'});
            } catch (error) {
                if (error.name !== 'AbortError') window.location.assign(link.href);
            } finally {
                if (requests.get(workspace) === request) {
                    requests.delete(workspace);
                    workspace.removeAttribute('aria-busy');
                }
            }
        });
    }

    function initializeSalary(root) {
        const totalSalary = root.querySelector('[data-salary-total]');
        if (!totalSalary || totalSalary.matches(':disabled')) return;
        const salaryForm = totalSalary.form;
        const components = ['basic_salary', 'housing_allowance', 'other_allowances', 'transport_allowance', 'fixed_bonus']
            .map(name => salaryForm.elements.namedItem(`fields[${name}]`));
        const deductions = salaryForm.elements.namedItem('fields[monthly_deductions]');
        const toCents = input => Math.round((Number(input?.value) || 0) * 100);
        const updateTotal = () => {
            const income = components.reduce((sum, input) => sum + toCents(input), 0);
            totalSalary.value = ((income - toCents(deductions)) / 100).toFixed(2);
        };
        [...components, deductions].forEach(input => input?.addEventListener('input', updateTotal));
        salaryForm.addEventListener('reset', () => setTimeout(updateTotal, 0));
        updateTotal();
    }
    if (employeeEdit) initializeSalary(employeeEdit);
})();
