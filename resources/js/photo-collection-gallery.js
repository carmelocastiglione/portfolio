export function initializePhotoCollectionGallery(document) {
    document.querySelectorAll('[data-photo-collection-photo]').forEach((image) => {
        const updateOrientation = () => {
            image.parentElement.toggleAttribute('data-landscape', image.naturalWidth > image.naturalHeight);
        };

        image.addEventListener('load', updateOrientation);

        if (image.complete && image.naturalWidth > 0) {
            updateOrientation();
        }
    });
}
