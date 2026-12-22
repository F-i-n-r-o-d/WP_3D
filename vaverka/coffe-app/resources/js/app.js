//
const itemContainer = document.querySelector('#order-items');
const itemTemplate = document.querySelector('#item-template');
const addItemButton = document.querySelector('#add-item');

if (itemContainer && itemTemplate && addItemButton) {
    const refreshRows = () => {
        const rows = [...itemContainer.querySelectorAll('.item-row')];

        rows.forEach((row, index) => {
            row.querySelector('.item-number').textContent = String(index + 1);
            row.querySelector('[name$="[product_id]"]').name = `items[${index}][product_id]`;
            row.querySelector('[name$="[quantity]"]').name = `items[${index}][quantity]`;
            row.querySelector('.remove-item').setAttribute('aria-label', `Remove drink ${index + 1}`);
            row.querySelector('.remove-item').disabled = rows.length === 1;
        });

        addItemButton.disabled = rows.length >= 20;
    };

    addItemButton.addEventListener('click', () => {
        const row = itemTemplate.content.cloneNode(true);
        const index = itemContainer.querySelectorAll('.item-row').length;

        row.querySelector('[data-field="product_id"]').name = `items[${index}][product_id]`;
        row.querySelector('[data-field="quantity"]').name = `items[${index}][quantity]`;
        itemContainer.append(row);
        refreshRows();
        itemContainer.querySelectorAll('.item-row')[index].querySelector('select').focus();
    });

    itemContainer.addEventListener('click', (event) => {
        if (event.target.matches('.remove-item') && itemContainer.querySelectorAll('.item-row').length > 1) {
            event.target.closest('.item-row').remove();
            refreshRows();
        }
    });

    refreshRows();
}
