import Alpine from 'alpinejs';
import { biblioShell } from './shell';
import { liveSearch } from './live-search';
import { initLucideIcons, renderLucideIcons, setLucideIcon } from './icons';

Alpine.data('biblioShell', biblioShell);
Alpine.data('liveSearch', liveSearch);

window.Alpine = Alpine;
window.renderLucideIcons = renderLucideIcons;
window.setLucideIcon = setLucideIcon;

Alpine.start();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLucideIcons, { once: true });
} else {
    initLucideIcons();
}
