// /embed/* widgets: only Alpine + the shared MapLibre map (resources/js/site/map.js)
import Alpine from 'alpinejs';
import arMap from './site/map';

Alpine.data('arMap', arMap);
window.Alpine = Alpine;
Alpine.start();
