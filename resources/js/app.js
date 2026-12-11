import Alpine from 'alpinejs';
import { biblioShell } from './shell';
import { liveSearch } from './live-search';
import { biblioComments } from './comments';
import { biblioProfileSettings } from './profile-settings';
import { initLucideIcons, renderLucideIcons, setLucideIcon } from './icons';

Alpine.data('biblioShell', biblioShell);
Alpine.data('liveSearch', liveSearch);
Alpine.data('biblioComments', biblioComments);
Alpine.data('biblioProfileSettings', biblioProfileSettings);

window.Alpine = Alpine;
window.renderLucideIcons = renderLucideIcons;
window.setLucideIcon = setLucideIcon;

Alpine.start();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLucideIcons, { once: true });
} else {
    initLucideIcons();
}
