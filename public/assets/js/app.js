(() => {
    const toggle = document.querySelector('[data-nav-toggle]');
    const menu = document.querySelector('[data-nav-menu]');
    if (toggle && menu) {
        toggle.addEventListener('click', () => {
            menu.classList.toggle('open');
        });
    }

    document.querySelectorAll('[data-confirm]').forEach((node) => {
        node.addEventListener('click', (event) => {
            const message = node.getAttribute('data-confirm') || 'Confirmar accion?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-money-input]').forEach((node) => {
        node.addEventListener('blur', () => {
            const normalized = String(node.value).replace(',', '.');
            const value = Number.parseFloat(normalized);
            if (!Number.isNaN(value)) {
                node.value = value.toFixed(2);
            }
        });
    });
})();
