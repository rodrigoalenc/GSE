(() => {
    const form = document.querySelector('[data-stock-registration]');
    if (!form) return;

    const list = form.querySelector('[data-stock-products]');
    const template = form.querySelector('[data-stock-product-template]');
    const add = form.querySelector('[data-stock-add]');
    const limit = Number(form.dataset.stockRegistration);

    function updateRows() {
        const rows = [...list.children];
        rows.forEach((row, index) => {
            row.querySelector('[data-stock-product-label]').textContent = `Produto ${index + 1}`;
            row.querySelectorAll('[name]').forEach(field => {
                field.name = field.name.replace(/^produtos\[\d+\]/, `produtos[${index}]`);
            });
            const remove = row.querySelector('[data-stock-remove]');
            remove.hidden = rows.length === 1;
            remove.setAttribute('aria-label', `Remover produto ${index + 1}`);
        });
        add.disabled = rows.length >= limit;
    }

    add.addEventListener('click', () => {
        if (list.children.length >= limit) return;
        list.append(template.content.cloneNode(true));
        updateRows();
        list.lastElementChild.querySelector('input').focus();
    });

    list.addEventListener('click', event => {
        const remove = event.target.closest('[data-stock-remove]');
        if (!remove || list.children.length === 1) return;
        const row = remove.closest('[data-stock-product]');
        const next = row.nextElementSibling;
        row.remove();
        updateRows();
        (next?.querySelector('input') ?? add).focus();
    });

    updateRows();
    add.hidden = false;
})();
