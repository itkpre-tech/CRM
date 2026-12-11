(() => {
    const arabic = document.documentElement.lang.startsWith('ar');
    const toDisplay = value => {
        const parts = value.match(/^(\d{4})-(\d{2})(?:-(\d{2}))?(?:T(.+))?$/);
        if (!parts) return '';
        const [, year, month, day, time] = parts;
        return (day ? `${day}-${month}-${year}` : `${month}-${year}`) + (time ? ` ${time}` : '');
    };

    function toNative(value, type) {
        const text = value.trim().replace(/[٠-٩۰-۹]/g, digit => String(digit.charCodeAt(0) & 15));
        if (type === 'month') {
            const month = text.match(/^(\d{1,2})-(\d{4})$/);
            return month ? `${month[2]}-${month[1].padStart(2, '0')}` : '';
        }

        const date = text.match(/^(\d{1,2})-(\d{1,2})-(\d{4})(?:\s+(\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?))?$/);
        if (!date || (type === 'datetime-local') !== Boolean(date[4])) return '';
        const [, day, month, year, time] = date;
        return `${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}` + (time ? `T${time}` : '');
    }

    const forms = new Map();
    for (const [index, source] of document.querySelectorAll('input:is([type="date"], [type="datetime-local"], [type="month"])').entries()) {
        if (source.type === 'text' || typeof source.showPicker !== 'function') continue;
        const wasFocused = document.activeElement === source;
        const labels = Array.from(source.labels);
        const wrapper = document.createElement('span');
        wrapper.className = 'crm-date-field';
        const display = document.createElement('input');
        display.type = 'text';
        display.className = source.className;
        display.id = `crm-date-display-${index}`;
        display.dir = 'ltr';
        display.autocomplete = 'off';
        display.placeholder = { date: 'DD-MM-YYYY', month: 'MM-YYYY', 'datetime-local': 'DD-MM-YYYY HH:MM' }[source.type];
        display.autofocus = source.autofocus;
        display.title = display.placeholder;
        for (const attribute of ['aria-label', 'aria-describedby', 'aria-labelledby']) {
            if (source.hasAttribute(attribute)) display.setAttribute(attribute, source.getAttribute(attribute));
        }
        for (const label of labels) label.htmlFor = display.id;
        if (!labels.length && !display.hasAttribute('aria-labelledby') && !display.hasAttribute('aria-label')) {
            display.setAttribute('aria-label', (source.name || display.placeholder).replaceAll('_', ' '));
        }

        const picker = document.createElement('button');
        picker.type = 'button';
        picker.className = 'crm-date-picker';
        picker.setAttribute('aria-label', arabic ? 'فتح التقويم' : 'Open calendar');
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('class', 'kp-ui-icon');
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'use');
        icon.setAttribute('href', '#kp-ico-calendar');
        svg.append(icon);
        picker.append(svg);

        source.before(wrapper);
        wrapper.append(display, source, picker);
        source.classList.add('crm-date-native');
        source.removeAttribute('autofocus');
        source.tabIndex = -1;
        source.setAttribute('aria-hidden', 'true');

        let lastValue;
        const validateDisplay = () => {
            const { rangeUnderflow, rangeOverflow, stepMismatch } = source.validity;
            let error = '';
            if (display.value.trim() && !source.value) {
                error = arabic ? `أدخل التاريخ بالتنسيق ${display.placeholder}.` : `Enter a date in ${display.placeholder} format.`;
            } else if (rangeUnderflow || rangeOverflow) {
                const limit = toDisplay(rangeUnderflow ? source.min : source.max);
                error = rangeUnderflow
                    ? (arabic ? `اختر تاريخًا في ${limit} أو بعده.` : `Choose a date on or after ${limit}.`)
                    : (arabic ? `اختر تاريخًا في ${limit} أو قبله.` : `Choose a date on or before ${limit}.`);
            } else if (stepMismatch) {
                error = source.validationMessage;
            }
            display.setCustomValidity(error);
        };

        const sync = (replaceText = false) => {
            display.required = source.required;
            display.disabled = source.disabled;
            display.readOnly = source.readOnly;
            picker.hidden = source.readOnly;
            picker.disabled = source.disabled;
            if (replaceText || lastValue !== source.value) display.value = toDisplay(source.value);
            lastValue = source.value;
            validateDisplay();
        };

        const updateNative = () => {
            source.value = toNative(display.value, source.type);
            lastValue = source.value;
            validateDisplay();
        };

        display.addEventListener('input', updateNative);
        display.addEventListener('change', () => {
            updateNative();
            if (!display.validity.valid) return;
            sync(true);
            source.dispatchEvent(new Event('change', { bubbles: true }));
        });
        source.addEventListener('input', () => sync(true));
        source.addEventListener('change', () => sync(true));
        source.addEventListener('invalid', event => {
            event.preventDefault();
            sync();
            display.reportValidity();
        });
        picker.addEventListener('click', () => source.showPicker());
        sync(true);
        if (wasFocused) display.focus();

        if (source.form) {
            if (!forms.has(source.form)) forms.set(source.form, []);
            forms.get(source.form).push(sync);
        }
    }

    for (const [form, fields] of forms) {
        form.addEventListener('change', () => fields.forEach(sync => sync()));
        form.addEventListener('reset', () => setTimeout(() => fields.forEach(sync => sync(true)), 0));
    }
    window.addEventListener('pageshow', () => forms.forEach(fields => fields.forEach(sync => sync())));
})();
