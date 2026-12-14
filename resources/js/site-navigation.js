export function initializeNavigation(document) {
    const header = document.querySelector('[data-site-header]');
    if (!header) return;

    const button = header.querySelector('[data-menu-toggle]');
    const navigation = header.querySelector('#site-navigation');

    function setOpen(open) {
        navigation.classList.toggle('hidden', !open);
        navigation.classList.toggle('flex', open);
        button.setAttribute('aria-expanded', String(open));
        button.setAttribute('aria-label', open ? 'Chiudi menu' : 'Apri menu');
    }

    setOpen(false);
    button.classList.remove('hidden');

    button.addEventListener('click', () => setOpen(button.getAttribute('aria-expanded') !== 'true'));
    navigation.addEventListener('click', (event) => {
        if (event.target.closest('a')) setOpen(false);
    });
    header.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') {
            setOpen(false);
            button.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (!header.contains(event.target)) setOpen(false);
    });
}
