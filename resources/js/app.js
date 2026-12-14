import { photoUploadQueue } from './photo-upload-queue.js';
import { homeImageCropper } from './home-image-cropper.js';
import { initializePhotoGalleries } from './photo-gallery.js';
import { initializeShootingGallery } from './shooting-gallery.js';
import { initializeNavigation } from './site-navigation.js';

window.photoUploadQueue = photoUploadQueue;
window.homeImageCropper = homeImageCropper;
initializePhotoGalleries(document);
initializeShootingGallery(document);
initializeNavigation(document);