import {
    createElement,
    AlertCircle,
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    ArrowUpDown,
    Award,
    BookOpen,
    Bookmark,
    BookmarkCheck,
    BookmarkPlus,
    Calendar,
    Camera,
    Captions,
    CaptionsOff,
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    CirclePlay,
    Clock,
    Cloud,
    CloudOff,
    Compass,
    CornerDownRight,
    Download,
    ExternalLink,
    Eye,
    EyeOff,
    FastForward,
    Flame,
    Gauge,
    Globe,
    Hand,
    Heart,
    History,
    Home,
    Image,
    ImageOff,
    Info,
    Keyboard,
    Languages,
    LayoutGrid,
    List,
    ListVideo,
    Lock,
    LockOpen,
    LogIn,
    LogOut,
    Maximize,
    MessageSquare,
    Minimize,
    Monitor,
    MonitorOff,
    Moon,
    Pause,
    PictureInPicture2,
    Play,
    RectangleHorizontal,
    RefreshCw,
    Rewind,
    RotateCcw,
    RotateCw,
    ScrollText,
    Search,
    SearchX,
    Send,
    Settings,
    ShieldCheck,
    SkipBack,
    SkipForward,
    SlidersHorizontal,
    Star,
    Sun,
    Tag,
    Trash2,
    Tv,
    Undo2,
    Upload,
    User,
    UserPlus,
    Volume1,
    Volume2,
    VolumeX,
    X,
} from 'lucide';

const ICONS = {
    'alert-circle': AlertCircle,
    'alert-triangle': AlertTriangle,
    'arrow-left': ArrowLeft,
    'arrow-right': ArrowRight,
    'arrow-up': ArrowUp,
    'arrow-up-down': ArrowUpDown,
    award: Award,
    'book-open': BookOpen,
    bookmark: Bookmark,
    'bookmark-check': BookmarkCheck,
    'bookmark-plus': BookmarkPlus,
    calendar: Calendar,
    camera: Camera,
    captions: Captions,
    'captions-off': CaptionsOff,
    check: Check,
    'chevron-down': ChevronDown,
    'chevron-left': ChevronLeft,
    'chevron-right': ChevronRight,
    'circle-play': CirclePlay,
    clock: Clock,
    cloud: Cloud,
    'cloud-off': CloudOff,
    compass: Compass,
    'corner-down-right': CornerDownRight,
    download: Download,
    'external-link': ExternalLink,
    eye: Eye,
    'eye-off': EyeOff,
    'fast-forward': FastForward,
    flame: Flame,
    gauge: Gauge,
    globe: Globe,
    hand: Hand,
    heart: Heart,
    history: History,
    home: Home,
    image: Image,
    'image-off': ImageOff,
    info: Info,
    keyboard: Keyboard,
    languages: Languages,
    'layout-grid': LayoutGrid,
    list: List,
    'list-video': ListVideo,
    lock: Lock,
    'lock-open': LockOpen,
    'log-in': LogIn,
    'log-out': LogOut,
    maximize: Maximize,
    'message-square': MessageSquare,
    minimize: Minimize,
    monitor: Monitor,
    'monitor-off': MonitorOff,
    moon: Moon,
    pause: Pause,
    'picture-in-picture-2': PictureInPicture2,
    play: Play,
    'rectangle-horizontal': RectangleHorizontal,
    'refresh-cw': RefreshCw,
    rewind: Rewind,
    'rotate-ccw': RotateCcw,
    'rotate-cw': RotateCw,
    'scroll-text': ScrollText,
    search: Search,
    'search-x': SearchX,
    send: Send,
    settings: Settings,
    'shield-check': ShieldCheck,
    'skip-back': SkipBack,
    'skip-forward': SkipForward,
    'sliders-horizontal': SlidersHorizontal,
    star: Star,
    sun: Sun,
    tag: Tag,
    'trash-2': Trash2,
    tv: Tv,
    'undo-2': Undo2,
    upload: Upload,
    user: User,
    'user-plus': UserPlus,
    'volume-1': Volume1,
    'volume-2': Volume2,
    'volume-x': VolumeX,
    x: X,
};

export function renderIconEl(el) {
    if (!el || el.nodeType !== 1) return;
    const name = el.getAttribute('data-lucide');
    if (!name) return;
    if (el.dataset.lucideRendered === name && el.firstElementChild?.tagName?.toLowerCase() === 'svg') {
        return;
    }
    const iconNode = ICONS[name];
    if (!iconNode) return;

    const svg = createElement(iconNode, {
        class: 'lucide-svg',
        'stroke-width': el.getAttribute('data-stroke') || '2',
        'aria-hidden': 'true',
    });
    el.innerHTML = '';
    el.appendChild(svg);
    el.dataset.lucideRendered = name;
}

export function renderLucideIcons(root = document) {
    if (!root) return;
    if (root.nodeType === 1 && root.hasAttribute?.('data-lucide')) {
        renderIconEl(root);
    }
    root.querySelectorAll?.('[data-lucide]').forEach(renderIconEl);
}

export function setLucideIcon(el, name) {
    if (!el || !name) return;
    el.setAttribute('data-lucide', name);
    renderIconEl(el);
}

export function initLucideIcons() {
    renderLucideIcons(document);

    const observer = new MutationObserver((mutations) => {
        for (const m of mutations) {
            if (m.type === 'attributes' && m.attributeName === 'data-lucide') {
                renderIconEl(m.target);
            } else if (m.type === 'childList') {
                for (const node of m.addedNodes) {
                    if (node.nodeType === 1) {
                        renderLucideIcons(node);
                    }
                }
            }
        }
    });

    observer.observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['data-lucide'],
    });
}
