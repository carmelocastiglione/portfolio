import test from 'node:test';
import assert from 'node:assert/strict';
import { initializePhotoGalleries } from '../../resources/js/photo-gallery.js';

class Element {
    constructor() {
        this.listeners = {};
    }

    addEventListener(type, handler) {
        this.listeners[type] = handler;
    }

    dispatch(type, options = {}) {
        const event = { button: 0, ...options, preventDefault() { this.prevented = true; } };
        this.listeners[type](event);
        return event;
    }
}

function galleryFixture(count, initialize = true) {
    const items = Array.from({ length: count }, (_, index) => Object.assign(new Element(), { href: `/photo/${index + 1}` }));
    const image = {};
    const counter = {};
    const close = Object.assign(new Element(), { focus() { this.focused = true; } });
    const previous = new Element();
    const next = new Element();
    const dialog = Object.assign(new Element(), {
        showModal() { this.open = true; },
        close() { this.open = false; },
        querySelector(selector) {
            return {
                '[data-gallery-image]': image,
                '[data-gallery-counter]': counter,
                '[data-gallery-close]': close,
                '[data-gallery-previous]': previous,
                '[data-gallery-next]': next,
            }[selector];
        },
    });
    const gallery = {
        querySelectorAll: () => items,
        querySelector: () => dialog,
    };
    if (initialize) initializePhotoGalleries({ querySelectorAll: () => [gallery] });
    return { items, image, counter, close, previous, next, dialog, gallery };
}

test('gallery opens the chosen photo and wraps in both directions', () => {
    const { items, image, counter, close, previous, next, dialog } = galleryFixture(3);

    assert.equal(items[1].dispatch('click').prevented, true);
    assert.equal(dialog.open, true);
    assert.equal(close.focused, true);
    assert.equal(image.src, '/photo/2');
    assert.equal(counter.textContent, '2 / 3');
    next.dispatch('click');
    next.dispatch('click');
    assert.equal(image.src, '/photo/1');
    previous.dispatch('click');
    assert.equal(image.src, '/photo/3');
    dialog.dispatch('keydown', { key: 'ArrowRight' });
    assert.equal(image.src, '/photo/1');
    dialog.dispatch('keydown', { key: 'ArrowLeft' });
    assert.equal(image.src, '/photo/3');
    dialog.dispatch('keydown', { key: 'Escape' });
    assert.equal(dialog.open, false);
    items[0].dispatch('click');
    close.dispatch('click');
    assert.equal(dialog.open, false);
});

test('one photo stays selected and modified clicks retain normal link behavior', () => {
    const { items, image, next, dialog } = galleryFixture(1);
    assert.equal(items[0].dispatch('click', { ctrlKey: true }).prevented, undefined);
    assert.equal(dialog.open, undefined);
    items[0].dispatch('click');
    next.dispatch('click');
    assert.equal(image.src, '/photo/1');
});

test('galleries operate independently and empty galleries do not interfere', () => {
    const first = galleryFixture(2, false);
    const second = galleryFixture(2, false);
    const empty = galleryFixture(0, false);

    initializePhotoGalleries({ querySelectorAll: () => [first.gallery, empty.gallery, second.gallery] });
    first.items[0].dispatch('click');
    first.next.dispatch('click');
    second.items[0].dispatch('click');

    assert.equal(first.image.src, '/photo/2');
    assert.equal(second.image.src, '/photo/1');
    second.next.dispatch('click');
    assert.equal(second.image.src, '/photo/2');
    assert.equal(first.counter.textContent, '2 / 2');
});
