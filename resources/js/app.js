import './bootstrap';
import productGallery from './product-gallery';
import './measurement-form';
import './print-result';
import './hero-carousel';
import './storefront-navbar';
import './checkout';
import './payment-snap';
import './cart-drawer';
import './product-options';
import './region-select';
import Alpine from 'alpinejs';
import fileUpload from './file-upload';

Alpine.data('fileUpload', fileUpload);
Alpine.data('productGallery', productGallery);
Alpine.start();
