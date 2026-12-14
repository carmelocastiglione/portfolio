import assert from 'node:assert/strict';
import { mock, test } from 'node:test';
import { photoUploadQueue } from '../../resources/js/photo-upload-queue.js';

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((onResolve, onReject) => {
        resolve = onResolve;
        reject = onReject;
    });

    return { promise, resolve, reject };
}

function errors() {
    let message = '';

    return {
        clear() { message = ''; },
        has() { return message !== ''; },
        first() { return message; },
        set(value) { message = value; },
    };
}

test('uploads and saves each queued file before starting the next one', async () => {
    const callbacks = [];
    const saved = [];
    const firstSave = deferred();
    const wire = {
        $errors: errors(),
        $upload(name, file, success, failure, progress) {
            callbacks.push({ name, file, success, failure, progress });
        },
        save() {
            saved.push(callbacks.length);
            return saved.length === 1 ? firstSave.promise : Promise.resolve();
        },
    };
    const queue = photoUploadQueue(wire);
    const processing = queue.enqueue([{ name: 'uno.jpg' }, { name: 'due.jpg' }]);

    assert.equal(callbacks.length, 1);
    callbacks[0].progress({ detail: { progress: 42 } });
    assert.equal(queue.items[0].progress, 42);
    assert.deepEqual(saved, []);

    callbacks[0].success();
    await new Promise(setImmediate);
    assert.deepEqual(saved, [1]);
    assert.equal(callbacks.length, 1);
    assert.equal(queue.items[0].status, 'processing');

    firstSave.resolve();
    await new Promise(setImmediate);
    assert.equal(callbacks.length, 2);
    callbacks[1].success();
    await processing;

    assert.deepEqual(saved, [1, 2]);
    assert.deepEqual(queue.items.map((item) => item.status), ['done', 'done']);
    assert.equal(queue.running, false);
});

test('reports a failed file and continues with files added while uploading', async () => {
    const log = mock.method(console, 'error', () => {});
    try {
        const callbacks = [];
        const validation = errors();
        const wire = {
            $errors: validation,
            $upload(name, file, success, failure) {
                callbacks.push({ success, failure });
            },
            save: async () => {},
        };
        const queue = photoUploadQueue(wire);
        const processing = queue.enqueue([{ name: 'non-valida.png' }]);
        queue.enqueue([{ name: 'valida.jpg' }]);

        validation.set('Sono ammessi solo file JPEG.');
        callbacks[0].failure();
        await new Promise(setImmediate);
        assert.equal(callbacks.length, 2);
        callbacks[1].success();
        await processing;

        assert.deepEqual(queue.items.map((item) => item.status), ['error', 'done']);
        assert.equal(queue.items[0].message, 'Sono ammessi solo file JPEG.');
        assert.equal(log.mock.callCount(), 1);
        assert.equal(queue.running, false);
    } finally {
        log.mock.restore();
    }
});

test('reports server validation errors instead of claiming success', async () => {
    const log = mock.method(console, 'error', () => {});
    try {
        const validation = errors();
        const wire = {
            $errors: validation,
            $upload(name, file, success) { success(); },
            async save() { validation.set('La risoluzione supera il limite.'); },
        };
        const queue = photoUploadQueue(wire);

        await queue.enqueue([{ name: 'grande.jpg' }]);

        assert.equal(queue.items[0].status, 'error');
        assert.equal(queue.items[0].message, 'La risoluzione supera il limite.');
    } finally {
        log.mock.restore();
    }
});

test('warns that a failed save may already have completed', async () => {
    const log = mock.method(console, 'error', () => {});
    try {
        const wire = {
            $errors: errors(),
            $upload(name, file, success) { success(); },
            async save() { throw new Error('Connessione interrotta.'); },
        };
        const queue = photoUploadQueue(wire);

        await queue.enqueue([{ name: 'foto.jpg' }]);

        assert.equal(queue.items[0].status, 'error');
        assert.match(queue.items[0].message, /già stata salvata/);
    } finally {
        log.mock.restore();
    }
});
