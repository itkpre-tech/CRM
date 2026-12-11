(() => {
    const listing = document.querySelector('.employee-listing');
    if (!listing) return;

    const search = listing.querySelector('[data-listing-search]');
    const department = listing.querySelector('[data-listing-department]');
    const empty = listing.querySelector('[data-listing-empty]');
    const count = listing.querySelector('[data-listing-count]');
    const sortButtons = [...listing.querySelectorAll('[data-listing-sort]')];
    const columnKeys = sortButtons.map(button => button.dataset.listingSort);
    const collator = new Intl.Collator(document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' });
    const compare = collator.compare;
    const groups = [...listing.querySelectorAll('[data-listing-group]')].map(group => ({
        group,
        toggle: group.querySelector('[data-listing-group-toggle]'),
        people: [...group.querySelectorAll('[data-listing-employee]')].map(row => ({
            row,
            values: new Map([...row.cells].map((cell, index) => [columnKeys[index], cell.dataset.sortValue])),
            text: row.textContent.trim().replace(/\s+/g, ' ').toLocaleLowerCase(),
        })),
    }));
    let sortKey = 'staff-id';
    let direction = 1;

    function departmentPriority(key) {
        if (['management', 'executive management', 'management department'].includes(key)) return 0;
        if (['it', 'it department', 'information technology'].includes(key)) return 1;
        return key === '__unassigned' ? 3 : 2;
    }

    function sortRows() {
        for (const button of sortButtons) {
            const state = button.dataset.listingSort !== sortKey ? 'none' : direction === 1 ? 'ascending' : 'descending';
            button.closest('th').setAttribute('aria-sort', state);
        }
        const orderedGroups = [...groups];
        if (sortKey === 'department') {
            orderedGroups.sort((a, b) => {
                const first = a.group.dataset.listingGroup.toLocaleLowerCase();
                const second = b.group.dataset.listingGroup.toLocaleLowerCase();
                return departmentPriority(first) - departmentPriority(second) || direction * compare(first, second);
            });
        }
        const table = listing.querySelector('.employee-listing-table');
        for (const { group, people } of orderedGroups) {
            table.append(group);
            const orderedPeople = [...people].sort((a, b) => {
                const first = a.values.get(sortKey) ?? a.row.dataset.listingCode;
                const second = b.values.get(sortKey) ?? b.row.dataset.listingCode;
                if (first === '—' && second !== '—') return 1;
                if (second === '—' && first !== '—') return -1;
                return direction * compare(first, second) || compare(a.row.dataset.listingCode, b.row.dataset.listingCode);
            });
            for (const { row } of orderedPeople) {
                group.append(row);
            }
        }
    }

    function update() {
        const term = search.value.trim().toLocaleLowerCase();
        let shown = 0;
        for (const { group, toggle, people } of groups) {
            const departmentMatches = !department.value || group.dataset.listingGroup === department.value;
            let matches = 0;
            for (const { row, text } of people) {
                const visible = departmentMatches && text.includes(term);
                if (visible) matches++;
                row.hidden = !visible || toggle.getAttribute('aria-expanded') === 'false';
            }
            group.hidden = matches === 0;
            shown += matches;
        }
        count.value = shown;
        empty.hidden = shown > 0;
    }

    for (const { toggle } of groups) {
        toggle.addEventListener('click', () => {
            toggle.setAttribute('aria-expanded', String(toggle.getAttribute('aria-expanded') === 'false'));
            update();
        });
    }
    search.addEventListener('input', update);
    department.addEventListener('change', update);
    listing.querySelector('[data-listing-search-button]').addEventListener('click', () => {
        update();
        search.focus();
    });
    for (const button of sortButtons) {
        button.addEventListener('click', () => {
            direction = sortKey === button.dataset.listingSort ? -direction : 1;
            sortKey = button.dataset.listingSort;
            sortRows();
        });
    }
    listing.querySelector('[data-listing-reset]').addEventListener('click', () => {
        search.value = '';
        department.value = '';
        sortKey = 'staff-id';
        direction = 1;
        for (const { toggle } of groups) toggle.setAttribute('aria-expanded', 'true');
        sortRows();
        update();
    });
    sortRows();
})();
