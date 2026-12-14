import assert from 'node:assert/strict';
import { test } from 'node:test';
import { homeImageCropper } from '../../resources/js/home-image-cropper.js';

test('a portrait preview starts with a centered horizontal crop and keeps it within the image', () => {
    const cropper = homeImageCropper({}, 'hero');
    cropper.url = 'preview';
    cropper.$refs = { preview: { naturalWidth: 400, naturalHeight: 800 } };
    cropper.initialize();

    assert.deepEqual(cropper.crop, { x: 0, y: 300, width: 400, height: 200 });
    cropper.zoom = 2;
    cropper.resize();
    assert.deepEqual(cropper.crop, { x: 100, y: 350, width: 200, height: 100 });
    cropper.moveTo(500, -100);
    assert.deepEqual(cropper.crop, { x: 200, y: 0, width: 200, height: 100 });
});

test('the about photo starts with a centered vertical crop and supports zoom', () => {
    const cropper = homeImageCropper({}, 'about');
    cropper.url = 'preview';
    cropper.$refs = { preview: { naturalWidth: 400, naturalHeight: 800 } };
    cropper.initialize();

    assert.deepEqual(cropper.crop, { x: 0, y: 100, width: 400, height: 600 });
    cropper.zoom = 2;
    cropper.resize();
    assert.deepEqual(cropper.crop, { x: 100, y: 250, width: 200, height: 300 });
});

test('dragging and keyboard movement select image coordinates and submit them', () => {
    let saved;
    const cropper = homeImageCropper({ save: (...args) => { saved = args; } }, 'secondary');
    cropper.url = 'preview';
    cropper.$refs = {
        preview: { naturalWidth: 400, naturalHeight: 800 },
        frame: { getBoundingClientRect: () => ({ width: 200, height: 400 }) },
    };
    cropper.initialize();
    cropper.uploadComplete = true;
    cropper.dragStart = { x: 0, y: 0, cropX: 0, cropY: 300 };
    cropper.drag({ clientX: 0, clientY: 25 });
    cropper.moveWithKeyboard({ key: 'ArrowDown', shiftKey: true, preventDefault() {} });
    cropper.save();

    assert.deepEqual(saved, ['secondary', { x: 0, y: 360, width: 400, height: 200 }]);
});

test('saving state is active only during the save request, including failures', async () => {
    let reject;
    const request = new Promise((resolve, rejectRequest) => { reject = rejectRequest; });
    const cropper = homeImageCropper({ save: () => request }, 'hero');
    cropper.crop = { x: 0, y: 0, width: 200, height: 100 };
    cropper.uploadComplete = true;
    assert.equal(cropper.saving, false);

    const saving = cropper.save();
    assert.equal(cropper.saving, true);
    reject(new Error('save failed'));
    await assert.rejects(saving, /save failed/);
    assert.equal(cropper.saving, false);
});

test('logo crop starts at full size and supports independent width and height', () => {
    const cropper = homeImageCropper({}, 'logo');
    cropper.url = 'preview';
    cropper.$refs = { preview: { naturalWidth: 400, naturalHeight: 200 } };
    cropper.initialize();

    assert.deepEqual(cropper.crop, { x: 0, y: 0, width: 400, height: 200 });
    cropper.logoWidth = 50;
    cropper.logoHeight = 75;
    cropper.resize();
    assert.deepEqual(cropper.crop, { x: 100, y: 25, width: 200, height: 150 });
    cropper.moveTo(500, 500);
    assert.deepEqual(cropper.crop, { x: 200, y: 50, width: 200, height: 150 });
});
