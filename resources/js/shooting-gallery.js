export function initializeShootingGallery(document) {
    document.querySelectorAll('[data-shooting-photo]').forEach((image) => {
        const updateOrientation = () => {
            image.parentElement.toggleAttribute('data-landscape', image.naturalWidth > image.naturalHeight);
        };

        image.addEventListener('load', updateOrientation);

        if (image.complete && image.naturalWidth > 0) {
            updateOrientation();
        }
    });
}
