(() => {
    const tabList = document.querySelector('[data-employee-detail-tabs]');
    if (!tabList) return;

    const tabs = [...tabList.querySelectorAll('a')];
    const panels = tabs.map(tab => document.getElementById(tab.hash.slice(1)));
    if (!tabs.length || panels.some(panel => !panel)) return;
    const defaultIndex = Math.max(panels.findIndex(panel => panel.id === 'employee-detail-panel-' + tabList.dataset.employeeDetailTabs), 0);

    tabList.setAttribute('role', 'tablist');
    tabs.forEach((tab, index) => {
        tab.removeAttribute('aria-current');
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panels[index].id);
        panels[index].setAttribute('role', 'tabpanel');
        panels[index].setAttribute('aria-labelledby', tab.id);
        panels[index].tabIndex = 0;
    });

    function activate(index, focus = false) {
        tabs.forEach((tab, position) => {
            const selected = position === index;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            panels[position].hidden = !selected;
        });
        if (focus) tabs[index].focus();
    }

    function activateByHash() {
        if (!window.location.hash) {
            activate(defaultIndex);
            return;
        }
        const target = document.getElementById(window.location.hash.slice(1));
        if (!target) return;
        const index = panels.findIndex(panel => panel.contains(target));
        if (index < 0) return;
        const needsReveal = panels[index].hidden;
        activate(index);
        if (needsReveal && target !== panels[index]) target.scrollIntoView({block: 'start'});
    }

    function select(index, focus = false) {
        activate(index, focus);
        window.history.replaceState(window.history.state, '', tabs[index].hash);
    }

    tabList.addEventListener('click', event => {
        const index = tabs.indexOf(event.target.closest('a'));
        if (index < 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        event.preventDefault();
        select(index);
    });

    tabList.addEventListener('keydown', event => {
        const index = tabs.indexOf(event.target);
        if (index < 0) return;
        const direction = getComputedStyle(tabList).direction === 'rtl' ? -1 : 1;
        const next = {
            ArrowLeft: (index - direction + tabs.length) % tabs.length,
            ArrowRight: (index + direction + tabs.length) % tabs.length,
            Home: 0,
            End: tabs.length - 1
        }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        select(next, true);
    });

    activate(defaultIndex);
    activateByHash();
    window.addEventListener('hashchange', activateByHash);

    let printState = [];
    window.addEventListener('beforeprint', () => {
        printState = panels.flatMap(panel => [...panel.querySelectorAll('details')].map(item => [item, item.open]));
        printState.forEach(([item]) => { item.open = true; });
    });
    window.addEventListener('afterprint', () => {
        printState.forEach(([item, open]) => { item.open = open; });
        printState = [];
    });
})();
