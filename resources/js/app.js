import Alpine from 'alpinejs';
import { biblioShell } from './shell';
import { liveSearch } from './live-search';
import { biblioComments } from './comments';
import { biblioProfileSettings } from './profile-settings';
import { initLucideIcons, renderLucideIcons, setLucideIcon } from './icons';
import { initSmartPrefetch } from './prefetch';

Alpine.data('biblioShell', biblioShell);
Alpine.data('liveSearch', liveSearch);
Alpine.data('biblioComments', biblioComments);
Alpine.data('biblioProfileSettings', biblioProfileSettings);

window.Alpine = Alpine;
window.renderLucideIcons = renderLucideIcons;
window.setLucideIcon = setLucideIcon;
window.loadAnime4K = () => import('./anime4k');

Alpine.start();

function bootUiHelpers() {
    initLucideIcons();
    initSmartPrefetch();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootUiHelpers, { once: true });
} else {
    bootUiHelpers();
}
