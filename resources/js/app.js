import Alpine from 'alpinejs';
import { biblioShell } from './shell';
import { liveSearch } from './live-search';

Alpine.data('biblioShell', biblioShell);
Alpine.data('liveSearch', liveSearch);

window.Alpine = Alpine;

Alpine.start();
