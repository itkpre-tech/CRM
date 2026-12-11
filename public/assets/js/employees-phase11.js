/* Optional enhancements; form and navigation remain usable without JS. */
(() => {
    'use strict';
    const department = document.getElementById('employee-department');
    department?.addEventListener('change', () => department.form?.requestSubmit());
    document.querySelectorAll('[data-leave-summary-employees], [data-report-employees]').forEach(employeeFilter => {
        const departmentFilter = employeeFilter.form.elements.department;
        const statusFilter = employeeFilter.form.elements.employment_status ?? employeeFilter.form.elements.employment;
        const directory = employeeFilter.form.querySelector('template[data-report-employee-options]');
        const [allEmployees, ...employees] = directory?.content.querySelectorAll('option') ?? employeeFilter.options;
        const updateEmployees = () => {
            const selectedEmployee = employeeFilter.value;
            const matches = employees.filter(option =>
                (!departmentFilter.value || option.dataset.department.toLowerCase() === departmentFilter.value.toLowerCase())
                && (!statusFilter || statusFilter.value === 'all' || option.dataset.employmentStatus === statusFilter.value)
            );
            for (const option of matches) {
                option.disabled = false;
                option.hidden = false;
            }
            employeeFilter.replaceChildren(allEmployees, ...matches);
            employeeFilter.value = matches.some(option => option.value === selectedEmployee) ? selectedEmployee : '';
        };
        departmentFilter.addEventListener('input', updateEmployees);
        departmentFilter.addEventListener('change', updateEmployees);
        statusFilter?.addEventListener('change', updateEmployees);
        updateEmployees();
    });
    document.querySelector('[data-print-report]')?.addEventListener('click', () => window.print());
    document.querySelectorAll('[data-employee-group-toggle]').forEach(toggle => {
        const rows = toggle.closest('.employee-group').querySelectorAll('.employee-row');
        toggle.addEventListener('click', () => {
            const expanded = toggle.getAttribute('aria-expanded') === 'false';
            toggle.setAttribute('aria-expanded', String(expanded));
            rows.forEach(row => { row.hidden = !expanded; });
        });
    });
    document.querySelectorAll('[data-employee-photo]').forEach(photo => {
        const fallback = () => { photo.hidden = true; };
        photo.addEventListener('error', fallback);
        if (photo.complete && !photo.naturalWidth) fallback();
    });
})();
