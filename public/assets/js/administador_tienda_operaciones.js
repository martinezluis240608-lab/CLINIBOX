(() => {
    const today = new Intl.DateTimeFormat('es-GT', { dateStyle: 'medium', timeZone: 'America/Guatemala' });
    for (const date of document.querySelectorAll('[data-current-date]')) {
        date.textContent = today.format(new Date());
    }
    document.querySelector('[data-print-receipt]')?.addEventListener('click', () => window.print());

    const form = document.querySelector('[data-store-sale]');
    if (!form) return;
    const lines = form.querySelector('[data-sale-lines]');
    const template = form.querySelector('[data-sale-template]');
    const add = form.querySelector('[data-add-line]');
    add.addEventListener('click', () => {
        if (lines.children.length >= 30) return;
        const line = template.content.firstElementChild.cloneNode(true);
        const remove = line.querySelector('[data-remove-line]');
        remove.hidden = false;
        remove.addEventListener('click', () => {
            line.remove();
            add.disabled = false;
            add.focus();
        });
        lines.append(line);
        line.querySelector('select').focus();
        add.disabled = lines.children.length >= 30;
    });
})();