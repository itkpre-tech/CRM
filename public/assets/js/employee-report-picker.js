document.querySelectorAll('dialog.employee-report-picker').forEach(dialog => {
    const departmentButtons = [...dialog.querySelectorAll('[data-department], [data-all-departments]')];
    const employees = new Map([...dialog.querySelectorAll('[data-employee-id]')].map(button => [
        button.dataset.employeeId, {
            button,
            row: button.closest('li'),
            name: button.querySelector('[data-person-name]').textContent,
            code: button.querySelector('[data-person-code]').textContent,
        },
    ]));
    const selection = dialog.querySelector('[name="selection"]');
    const form = selection.form;
    const selected = new Set(JSON.parse(selection.value).map(String));
    const search = dialog.querySelector('[data-employee-search]');
    const departmentSearch = dialog.querySelector('[data-department-search]');
    const departmentCount = dialog.querySelector('[data-department-count]');
    const departmentEmpty = dialog.querySelector('[data-department-empty]');
    const statusFilter = dialog.querySelector('[data-picker-status]');
    const columns = dialog.querySelector('.employee-report-picker-columns');
    const reportOptions = [...dialog.querySelectorAll('[data-report-option]')];
    const reportCount = dialog.querySelector('[data-report-count]');
    const selectReports = dialog.querySelector('[data-select-reports]');
    const selectedSearch = dialog.querySelector('[data-selected-search]');
    const selectedFilter = dialog.querySelector('[data-selected-filter]');
    const foundCount = dialog.querySelector('[data-found-count]');
    const selectedCount = dialog.querySelector('[data-selected-count]');
    const selectAll = dialog.querySelector('[data-select-all]');
    const clearAll = dialog.querySelector('[data-clear-all]');
    const selectedList = dialog.querySelector('[data-selected-list]');
    const selectedEmpty = dialog.querySelector('[data-selected-empty]');
    const selectedNoMatches = dialog.querySelector('[data-selected-no-matches]');
    const noMatches = dialog.querySelector('[data-employee-empty]');
    const submit = dialog.querySelector('[data-picker-submit]');
    let department = departmentButtons.find(button => button.getAttribute('aria-pressed') === 'true')?.dataset.department;
    let visibleIds = [];

    function matchesStatus(row) {
        return !statusFilter?.value || row.dataset.directoryStatus === statusFilter.value;
    }

    function filterDepartments() {
        const term = departmentSearch.value.trim().toLocaleLowerCase();
        const counts = new Map();
        let total = 0;
        for (const { row } of employees.values()) {
            if (!matchesStatus(row)) continue;
            const key = row.dataset.employeeDepartment;
            counts.set(key, (counts.get(key) ?? 0) + 1);
            total += 1;
        }
        let visible = 0;
        for (const button of departmentButtons) {
            const name = button.querySelector('[data-department-name]')?.textContent;
            const count = name ? (counts.get(button.dataset.department) ?? 0) : total;
            const matches = name ? count > 0 && name.toLocaleLowerCase().includes(term) : !term;
            button.closest('li').hidden = !matches;
            button.querySelector('.employee-report-department-count').textContent = count;
            if (matches && name) visible += 1;
        }
        departmentCount.value = term ? visible + ' / ' + counts.size : counts.size;
        departmentEmpty.hidden = visible > 0;
        if (statusFilter) columns.style.setProperty('--department-list-rows', Math.max(2, counts.size + 1));
    }

    function updateSubmit() {
        const selectedReports = reportOptions.filter(row => row.querySelector('input').checked).length;
        if (reportCount) reportCount.value = selectedReports;
        if (selectReports) {
            const visibleReports = reportOptions.filter(row => !row.hidden);
            const allSelected = visibleReports.length > 0 && visibleReports.every(row => row.querySelector('input').checked);
            selectReports.textContent = allSelected ? selectReports.dataset.deselectLabel : selectReports.dataset.selectLabel;
            selectReports.setAttribute('aria-pressed', String(allSelected));
        }
        submit.disabled = selected.size === 0 || (reportCount && selectedReports === 0);
    }

    function matchesSearch(employee, term) {
        return (employee.name + ' ' + employee.code).toLocaleLowerCase().includes(term);
    }

    function filterSelection() {
        const term = selectedSearch.value.trim().toLocaleLowerCase();
        let visible = 0;
        for (const button of selectedList.querySelectorAll('[data-remove-employee]')) {
            const employee = employees.get(button.dataset.removeEmployee);
            const matches = (!selectedFilter.value || employee.row.dataset.employeeDepartment === selectedFilter.value)
                && matchesSearch(employee, term);
            button.closest('li').hidden = !matches;
            if (matches) visible += 1;
        }
        selectedNoMatches.hidden = selected.size === 0 || visible > 0;
    }

    function updateSelectAll() {
        const allSelected = visibleIds.length > 0 && visibleIds.every(id => selected.has(id));
        selectAll.disabled = visibleIds.length === 0;
        selectAll.setAttribute('aria-pressed', String(allSelected));
        selectAll.textContent = allSelected ? selectAll.dataset.deselectLabel : selectAll.dataset.selectLabel;
    }

    function addSelection(id) {
        selected.add(id);
        employees.get(id).button.setAttribute('aria-pressed', 'true');
    }

    function removeSelection(id) {
        selected.delete(id);
        employees.get(id).button.setAttribute('aria-pressed', 'false');
    }

    function renderSelection() {
        const rows = [...selected].map(id => {
            const { button, name } = employees.get(id);
            const row = document.createElement('li');
            const remove = button.cloneNode(true);
            remove.removeAttribute('data-employee-id');
            remove.removeAttribute('aria-pressed');
            remove.dataset.removeEmployee = id;
            remove.setAttribute('aria-label', selectedList.dataset.removeLabel + ' ' + name);
            const cross = document.createElement('span');
            cross.className = 'employee-report-remove';
            cross.setAttribute('aria-hidden', 'true');
            cross.textContent = '×';
            remove.append(cross);
            row.append(remove);
            return row;
        });
        selectedEmpty.hidden = selected.size > 0;
        selectedList.replaceChildren(selectedEmpty, selectedNoMatches, ...rows);
        selectedCount.value = selected.size;
        selection.value = JSON.stringify([...selected]);
        clearAll.disabled = selected.size === 0;
        updateSubmit();
        updateSelectAll();
        filterSelection();
    }

    function filterEmployees() {
        const term = search.value.trim().toLocaleLowerCase();
        visibleIds = [];
        for (const [id, employee] of employees) {
            const matches = (department === undefined || employee.row.dataset.employeeDepartment === department)
                && matchesStatus(employee.row)
                && matchesSearch(employee, term);
            employee.row.hidden = !matches;
            if (matches) visibleIds.push(id);
        }
        foundCount.value = visibleIds.length;
        noMatches.hidden = visibleIds.length > 0;
        updateSelectAll();
    }

    document.querySelector('[command="show-modal"][commandfor="' + dialog.id + '"]')?.addEventListener('click', event => {
        event.preventDefault();
        dialog.showModal();
    });
    for (const button of dialog.querySelectorAll('[data-picker-exit]')) {
        button.addEventListener('click', event => {
            event.preventDefault();
            dialog.close();
        });
    }
    for (const button of departmentButtons) {
        button.addEventListener('click', () => {
            department = button.dataset.department;
            for (const option of departmentButtons) option.setAttribute('aria-pressed', String(option === button));
            filterEmployees();
        });
    }
    statusFilter?.addEventListener('change', () => {
        if (department !== undefined && ![...employees.values()].some(({ row }) => row.dataset.employeeDepartment === department && matchesStatus(row))) {
            departmentButtons[0].click();
        }
        filterDepartments();
        filterEmployees();
    });
    for (const [id, { button }] of employees) {
        button.addEventListener('click', () => {
            if (selected.has(id)) removeSelection(id);
            else addSelection(id);
            renderSelection();
        });
    }
    selectedList.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-employee]');
        if (!button) return;
        const next = button.closest('li').nextElementSibling?.querySelector('button')?.dataset.removeEmployee;
        removeSelection(button.dataset.removeEmployee);
        renderSelection();
        const visibleButtons = [...selectedList.querySelectorAll('li:not([hidden]) button')];
        const nextButton = visibleButtons.find(option => option.dataset.removeEmployee === next);
        (nextButton || visibleButtons[0] || selectedSearch).focus();
    });
    selectAll.addEventListener('click', () => {
        visibleIds.forEach(selectAll.getAttribute('aria-pressed') === 'true' ? removeSelection : addSelection);
        renderSelection();
    });
    clearAll.addEventListener('click', () => {
        selected.forEach(removeSelection);
        renderSelection();
        search.focus();
    });
    search.addEventListener('input', filterEmployees);
    departmentSearch.addEventListener('input', filterDepartments);
    selectedSearch.addEventListener('input', filterSelection);
    selectedFilter.addEventListener('change', filterSelection);
    if (!form.target) {
        form.addEventListener('submit', () => { submit.disabled = true; });
        window.addEventListener('pageshow', updateSubmit);
    }
    if (reportCount) {
        const reportSearch = dialog.querySelector('[data-report-search]');
        const reportEmpty = dialog.querySelector('[data-report-empty]');
        function filterReports() {
            const term = reportSearch.value.trim().toLocaleLowerCase();
            for (const row of reportOptions) row.hidden = !row.textContent.toLocaleLowerCase().includes(term);
            const hasMatches = reportOptions.some(row => !row.hidden);
            reportEmpty.hidden = hasMatches;
            selectReports.disabled = !hasMatches;
            updateSubmit();
        }
        reportSearch.addEventListener('input', filterReports);
        form.addEventListener('change', updateSubmit);
        selectReports.addEventListener('click', () => {
            const checked = selectReports.getAttribute('aria-pressed') !== 'true';
            for (const row of reportOptions) {
                if (!row.hidden) row.querySelector('input').checked = checked;
            }
            updateSubmit();
        });
        dialog.querySelector('[data-picker-reset]').addEventListener('click', () => {
            form.reset();
            selected.forEach(removeSelection);
            departmentButtons[0].click();
            statusFilter.value = 'active';
            statusFilter.dispatchEvent(new Event('change'));
            filterReports();
            renderSelection();
            search.focus();
        });
    }
    dialog.addEventListener('error', event => {
        if (event.target.matches?.('[data-employee-photo]')) event.target.hidden = true;
    }, true);
    filterEmployees();
    filterDepartments();
    renderSelection();
    if (dialog.hasAttribute('data-open-picker')) {
        dialog.showModal();
        dialog.querySelector('[data-picker-error]')?.focus();
    }
});
