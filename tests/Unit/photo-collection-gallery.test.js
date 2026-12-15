import test from 'node:test';
import assert from 'node:assert/strict';
import { initializePhotoCollectionGallery } from '../../resources/js/photo-collection-gallery.js';

function imageFixture(width, height, complete) {
    const attributes = new Set();
    const listeners = {};
    const image = {
        naturalWidth: width,
        naturalHeight: height,
        complete,
        parentElement: {
            toggleAttribute(name, enabled) {
                if (enabled) attributes.add(name);
                else attributes.delete(name);
            },
        },
        addEventListener(type, handler) {
            listeners[type] = handler;
        },
    };

    return { image, attributes, listeners };
}

test('cached photos use two columns only when wider than they are tall', () => {
    const landscape = imageFixture(1500, 1000, true);
    const portrait = imageFixture(1000, 1500, true);
    const square = imageFixture(1000, 1000, true);

    initializePhotoCollectionGallery({ querySelectorAll: (selector) => {
        assert.equal(selector, '[data-photo-collection-photo]');
        return [landscape.image, portrait.image, square.image];
    } });

    assert.equal(landscape.attributes.has('data-landscape'), true);
    assert.equal(portrait.attributes.has('data-landscape'), false);
    assert.equal(square.attributes.has('data-landscape'), false);
});

test('orientation is updated when lazy-loaded photos finish loading', () => {
    const photo = imageFixture(0, 0, false);

    initializePhotoCollectionGallery({ querySelectorAll: () => [photo.image] });
    assert.equal(photo.attributes.has('data-landscape'), false);

    photo.image.naturalWidth = 1500;
    photo.image.naturalHeight = 1000;
    photo.listeners.load();
    assert.equal(photo.attributes.has('data-landscape'), true);

    photo.image.naturalWidth = 1000;
    photo.image.naturalHeight = 1500;
    photo.listeners.load();
    assert.equal(photo.attributes.has('data-landscape'), false);
});
