import { photoUploadQueue } from './photo-upload-queue.js';
import { homeImageCropper } from './home-image-cropper.js';
import { initializePhotoGalleries } from './photo-gallery.js';
import { initializePhotoCollectionGallery } from './photo-collection-gallery.js';
import { initializeNavigation } from './site-navigation.js';

window.photoUploadQueue = photoUploadQueue;
window.homeImageCropper = homeImageCropper;
initializePhotoGalleries(document);
initializePhotoCollectionGallery(document);
initializeNavigation(document);