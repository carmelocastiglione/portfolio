import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeNavigation } from '../../resources/js/site-navigation.js';

class Element {
    constructor(classes = []) {
        this.classes = new Set(classes);
        this.attributes = {};
        this.listeners = {};
        this.classList = {
            remove: (name) => this.classes.delete(name),
            toggle: (name, enabled) => enabled ? this.classes.add(name) : this.classes.delete(name),
        };
    }

    addEventListener(type, handler) {
        this.listeners[type] = handler;
    }

    setAttribute(name, value) {
        this.attributes[name] = value;
    }

    getAttribute(name) {
        return this.attributes[name];
    }

    focus() {
        this.focused = true;
    }
}

function navigationFixture() {
    const button = new Element(['hidden']);
    const navigation = new Element(['flex']);
    const header = new Element();
    const document = new Element();
    header.querySelector = (selector) => selector === '[data-menu-toggle]' ? button : navigation;
    header.contains = (target) => target === button || target === navigation;
    document.querySelector = () => header;

    initializeNavigation(document);

    return { button, navigation, header, document };
}

test('mobile menu opens and closes with the toggle and Escape', () => {
    const { button, navigation, header } = navigationFixture();

    assert.equal(button.classes.has('hidden'), false);
    assert.equal(navigation.classes.has('hidden'), true);
    assert.equal(button.getAttribute('aria-expanded'), 'false');
    button.listeners.click();
    assert.equal(navigation.classes.has('flex'), true);
    assert.equal(navigation.classes.has('hidden'), false);
    assert.equal(button.getAttribute('aria-expanded'), 'true');
    assert.equal(button.getAttribute('aria-label'), 'Chiudi menu');
    header.listeners.keydown({ key: 'Escape' });
    assert.equal(navigation.classes.has('hidden'), true);
    assert.equal(button.getAttribute('aria-expanded'), 'false');
    assert.equal(button.getAttribute('aria-label'), 'Apri menu');
    assert.equal(button.focused, true);
});

test('mobile menu closes after following a link or clicking outside', () => {
    const { button, navigation, document } = navigationFixture();
    button.listeners.click();
    navigation.listeners.click({ target: { closest: () => true } });
    assert.equal(button.getAttribute('aria-expanded'), 'false');

    button.listeners.click();
    document.listeners.click({ target: {} });
    assert.equal(button.getAttribute('aria-expanded'), 'false');
    assert.equal(navigation.classes.has('hidden'), true);
});
