export function initializePhotoGalleries(document) {
    document.querySelectorAll('[data-photo-gallery]').forEach(initializeGallery);
}

function initializeGallery(gallery) {
    const items = Array.from(gallery.querySelectorAll('[data-gallery-item]'));
    if (!items.length) return;

    const dialog = gallery.querySelector('[data-gallery-dialog]');
    const image = dialog.querySelector('[data-gallery-image]');
    const counter = dialog.querySelector('[data-gallery-counter]');
    const close = dialog.querySelector('[data-gallery-close]');
    let current = 0;

    function show(index) {
        current = (index + items.length) % items.length;
        image.src = items[current].href;
        image.alt = `Fotografia ${current + 1} di ${items.length}`;
        counter.textContent = `${current + 1} / ${items.length}`;
    }

    items.forEach((item, index) => {
        item.addEventListener('click', (event) => {
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            show(index);
            dialog.showModal();
            close.focus();
        });
    });

    dialog.querySelector('[data-gallery-previous]').addEventListener('click', () => show(current - 1));
    dialog.querySelector('[data-gallery-next]').addEventListener('click', () => show(current + 1));
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            dialog.close();
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            show(current + (event.key === 'ArrowLeft' ? -1 : 1));
        }
    });
}
