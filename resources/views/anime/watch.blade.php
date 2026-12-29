<x-manga-layout
    :title="$anime['title'] . ' Episode ' . $episodeNumber . ' — BiblioAnime'"
    :description="$anime['description'] ?? ''"
    :ogImage="$anime['bannerUrl'] ?: ($anime['coverUrl'] ?? null)">
    <div class="space-y-4">

        {{-- Breadcrumb --}}
        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-[#84948a]">
            <a href="{{ route('anime.index') }}" class="hover:text-[#0f766e]">Anime</a>
            <span class="text-sm" data-lucide="chevron-right" aria-hidden="true"></span>
            <a href="{{ route('anime.show', ['id' => $anime['id']]) }}" class="hover:text-[#0f766e]">{{ $anime['title'] }}</a>
            <span class="text-sm" data-lucide="chevron-right" aria-hidden="true"></span>
            <span id="breadcrumbEpLabel" class="text-[#172a37]">Episode {{ $episodeNumber }}</span>
        </div>

        <div id="watchGrid" class="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">
            {{-- ===== PLAYER COLUMN ===== --}}
            <div class="min-w-0 space-y-4">
                <div id="playerWrap" class="relative -mx-4 overflow-hidden rounded-none bg-black shadow-[0_20px_50px_-24px_rgba(0,0,0,0.65)] select-none group sm:mx-0 sm:rounded-[1.75rem]">
                    <svg width="0" height="0" class="pointer-events-none absolute" aria-hidden="true" focusable="false">
                        <defs>
                            <filter id="animeSharpenSoft" filterUnits="objectBoundingBox" x="0%" y="0%" width="100%" height="100%" color-interpolation-filters="sRGB">
                                <feGaussianBlur in="SourceGraphic" stdDeviation="1.1" edgeMode="duplicate" result="blur" />
                                <feComposite in="SourceGraphic" in2="blur" operator="arithmetic" k1="0" k2="1.85" k3="-0.85" k4="0" result="usm" />
                                <feComponentTransfer in="usm"><feFuncA type="discrete" tableValues="1" /></feComponentTransfer>
                            </filter>
                            <filter id="animeSharpenCrisp" filterUnits="objectBoundingBox" x="0%" y="0%" width="100%" height="100%" color-interpolation-filters="sRGB">
                                <feGaussianBlur in="SourceGraphic" stdDeviation="1.6" edgeMode="duplicate" result="blur" />
                                <feComposite in="SourceGraphic" in2="blur" operator="arithmetic" k1="0" k2="2.65" k3="-1.65" k4="0" result="usm" />
                                <feComponentTransfer in="usm"><feFuncA type="discrete" tableValues="1" /></feComponentTransfer>
                            </filter>
                            <filter id="animeSharpenVivid" filterUnits="objectBoundingBox" x="0%" y="0%" width="100%" height="100%" color-interpolation-filters="sRGB">
                                <feGaussianBlur in="SourceGraphic" stdDeviation="1.8" edgeMode="duplicate" result="blur" />
                                <feComposite in="SourceGraphic" in2="blur" operator="arithmetic" k1="0" k2="3.2" k3="-2.2" k4="0" result="usm" />
                                <feComponentTransfer in="usm"><feFuncA type="discrete" tableValues="1" /></feComponentTransfer>
                            </filter>
                        </defs>
                    </svg>
                    <video id="player" class="aspect-video w-full bg-black block" crossorigin="anonymous" playsinline
                           poster="{{ $anime['bannerUrl'] ?: $anime['coverUrl'] }}"></video>
                    <canvas id="anime4kCanvas" aria-hidden="true"
                            class="pointer-events-none absolute inset-0 z-[1] hidden h-full w-full object-contain bg-black"></canvas>

                    {{-- Custom HTML Subtitle Overlay (crisp anime typography, zero browser black box) --}}
                    <div id="subOverlay" class="sub-overlay sub-style-clean sub-size-md" aria-live="polite" aria-atomic="true"></div>

                    {{-- Click / Double-tap / Gesture hit layer --}}
                    <div id="playerHitLayer" class="absolute inset-0 z-10 cursor-pointer"></div>

                    {{-- YouTube-style Left / Right double-tap & seek ripple zones --}}
                    <div id="seekRippleLeft" class="seek-ripple seek-ripple-left pointer-events-none absolute inset-y-0 left-0 z-20 flex w-[42%] flex-col items-center justify-center gap-1 text-white opacity-0 transition-opacity duration-200">
                        <span class="text-[32px] sm:text-[38px] leading-none" data-lucide="rewind"></span>
                        <span id="seekRippleLeftText" class="text-xs sm:text-sm font-extrabold tracking-tight tabular-nums">-5s</span>
                    </div>
                    <div id="seekRippleRight" class="seek-ripple seek-ripple-right pointer-events-none absolute inset-y-0 right-0 z-20 flex w-[42%] flex-col items-center justify-center gap-1 text-white opacity-0 transition-opacity duration-200">
                        <span class="text-[32px] sm:text-[38px] leading-none" data-lucide="fast-forward"></span>
                        <span id="seekRippleRightText" class="text-xs sm:text-sm font-extrabold tracking-tight tabular-nums">+5s</span>
                    </div>

                    {{-- Fullscreen swipe-down-to-exit hint pill --}}
                    <div id="fsPullHint" class="pointer-events-none absolute top-4 left-1/2 z-30 flex -translate-x-1/2 items-center gap-1.5 rounded-full border border-white/12 bg-[#0e1012]/90 px-3.5 py-1.5 text-xs font-semibold text-white/95 opacity-0 backdrop-blur-md transition-opacity duration-150">
                        <span class="text-sm leading-none" data-lucide="chevron-down" aria-hidden="true"></span>
                        <span id="fsPullHintText">Swipe down to exit</span>
                    </div>

                    {{-- Hold-to-2x speed pill (touch long-press) --}}
                    <div id="holdSpeedPill" class="pointer-events-none absolute top-4 left-1/2 z-30 flex -translate-x-1/2 -translate-y-1 items-center gap-1.5 rounded-full border border-white/15 bg-[#0e1012]/90 px-3.5 py-1.5 text-xs font-bold text-white opacity-0 shadow-lg backdrop-blur-md transition-[opacity,transform] duration-150 tabular-nums">
                        <span>2x</span>
                        <span class="text-sm leading-none text-[#2dd4bf]" data-lucide="fast-forward" aria-hidden="true"></span>
                    </div>

                    {{-- Fullscreen screen-lock unlock pill (touch fullscreen only) --}}
                    <button type="button" id="playerUnlockPill"
                            class="hidden absolute top-5 left-1/2 z-[32] -translate-x-1/2 items-center gap-2 rounded-full border border-white/20 bg-[#0e1012]/92 px-4 py-2 text-xs font-semibold text-white shadow-xl backdrop-blur-md transition-[opacity,transform] duration-150 active:scale-95"
                            aria-label="Unlock screen controls">
                        <span class="text-sm leading-none text-[#2dd4bf]" data-lucide="lock-open" aria-hidden="true"></span>
                        <span>Tap to unlock</span>
                    </button>

                    {{-- Center momentary action feedback (pure large icon, no dark box) --}}
                    <div id="playerFeedback" class="pointer-events-none absolute inset-0 z-20 flex items-center justify-center opacity-0 scale-90 transition-[transform,opacity] duration-200">
                        <div class="flex flex-col items-center justify-center gap-1 text-white" style="filter: drop-shadow(0 4px 16px rgba(0, 0, 0, 0.65));">
                            <span id="playerFeedbackIcon" class="text-[64px] sm:text-[78px] leading-none" data-lucide="play" aria-hidden="true"></span>
                            <span id="playerFeedbackText" class="hidden text-base sm:text-lg font-extrabold tracking-tight tabular-nums"></span>
                        </div>
                    </div>

                    {{-- Mid-playback buffering spinner --}}
                    <div id="playerBuffering" class="pointer-events-none absolute inset-0 z-20 hidden items-center justify-center">
                        <div class="h-11 w-11 animate-spin rounded-full border-[3px] border-white/20 border-t-[#2dd4bf]"></div>
                    </div>

                    {{-- Initial stream loader --}}
                    <div id="playerLoading" class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-black/65 text-white backdrop-blur-[2px] z-40">
                        <div class="relative h-14 w-14 overflow-hidden rounded-2xl">
                            <img src="{{ asset('images/loading/loading-1.webp') }}" alt="" width="56" height="56" fetchpriority="high" class="loader-img loader-img-1">
                            <img src="{{ asset('images/loading/loading-2.webp') }}" alt="" width="56" height="56" fetchpriority="high" class="loader-img loader-img-2">
                        </div>
                        <p id="playerLoadingText" class="text-sm font-semibold">Loading Episode {{ $episodeNumber }}…</p>
                        <p class="text-xs text-white/60">Direct source, no ads</p>
                    </div>

                    {{-- Stream error overlay --}}
                    <div id="playerError" class="absolute inset-0 hidden flex-col items-center justify-center gap-3 bg-black/85 p-6 text-center text-white z-40">
                        <span class="text-4xl text-[#f97316]" data-lucide="alert-circle" aria-hidden="true"></span>
                        <p id="playerErrorText" class="max-w-md text-sm font-medium">Stream is not available for this episode.</p>
                        <button type="button" id="retryBtn" class="rounded-full bg-[#f97316] px-5 py-2 text-xs font-bold text-white transition-colors hover:bg-[#ea580c]">Try Again</button>
                        <button type="button" id="embedBtn" class="rounded-full border border-white/25 bg-white/10 px-5 py-2 text-xs font-bold text-white transition-colors hover:bg-white/20">Try Backup Server</button>
                        <a id="backToAnimeBtn" href="{{ route('anime.show', ['id' => $anime['id']]) }}"
                           class="hidden rounded-full bg-[#0f766e] px-5 py-2 text-xs font-bold text-white transition-colors hover:bg-[#115e59]">
                            Back to anime details
                        </a>
                    </div>

                    {{-- Skip OP / ED & Next Episode overlays --}}
                    <div id="skipBtns" class="absolute bottom-20 right-4 z-30 flex flex-col items-end gap-2 transition-[bottom,opacity,transform] duration-200">
                        <button type="button" id="skipIntroBtn" class="hidden inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-[#0e1012]/90 px-4 py-2 text-xs font-semibold text-white shadow-lg backdrop-blur-md transition-[background-color,transform] hover:bg-[#0f766e] active:scale-95">
                            <span>Skip Opening</span>
                            <span class="text-sm leading-none" data-lucide="skip-forward" aria-hidden="true"></span>
                        </button>
                        <button type="button" id="skipOutroBtn" class="hidden inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-[#0e1012]/90 px-4 py-2 text-xs font-semibold text-white shadow-lg backdrop-blur-md transition-[background-color,transform] hover:bg-[#0f766e] active:scale-95">
                            <span>Skip Outro</span>
                            <span class="text-sm leading-none" data-lucide="skip-forward" aria-hidden="true"></span>
                        </button>
                    </div>

                    {{-- Auto-Skip Undo Toast --}}
                    <div id="autoSkipToast" role="status" aria-live="polite"
                         class="hidden absolute bottom-20 right-4 z-30 items-center gap-2.5 rounded-full border border-white/15 bg-[#0e1012]/92 py-1.5 pl-3.5 pr-2 text-xs font-medium text-white shadow-xl backdrop-blur-md transition-[bottom,opacity,transform] duration-200">
                        <span id="autoSkipToastText">Skipped Opening</span>
                        <button type="button" id="autoSkipUndoBtn"
                                class="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-semibold text-[#2dd4bf] transition-colors hover:bg-white/25">
                            <span class="text-xs leading-none" data-lucide="undo-2" aria-hidden="true"></span>
                            <span>Undo</span>
                        </button>
                    </div>

                    <a id="nextEpOverlay" href="#" class="absolute bottom-20 left-4 hidden items-center gap-2 rounded-full bg-[#f97316] px-4 py-2 text-xs font-bold text-white shadow-lg transition-[bottom,background-color] hover:bg-[#ea580c] z-30">
                        Next Episode <span class="text-base" data-lucide="skip-forward" aria-hidden="true"></span>
                    </a>

                    {{-- Up Next 5-second countdown overlay --}}
                    <div id="upNextOverlay" class="pointer-events-auto absolute inset-0 z-[35] hidden items-center justify-center bg-black/80 p-3 sm:p-5 backdrop-blur-sm">
                        <div class="w-full max-w-xs sm:max-w-sm rounded-2xl border border-white/12 bg-[#141618]/95 p-4 sm:p-5 text-white shadow-2xl">
                            <div class="flex items-center justify-between gap-2 text-xs font-medium text-white/65">
                                <span>Up next</span>
                                <span id="upNextCountdownText" class="font-mono text-[#2dd4bf] tabular-nums">Playing in 5s</span>
                            </div>
                            <p id="upNextEpLabel" class="mt-2 font-display text-lg font-bold leading-snug text-white tabular-nums">Episode {{ $episodeNumber + 1 }}</p>
                            <p id="upNextEpTitle" class="mt-0.5 hidden truncate text-xs text-white/70"></p>
                            <div class="mt-3.5 h-1.5 w-full overflow-hidden rounded-full bg-white/15">
                                <div id="upNextBar" class="h-full rounded-full bg-[#14b8a6] transition-[width] duration-1000 ease-linear" style="width: 100%"></div>
                            </div>
                            <div class="mt-4 flex items-center gap-2.5">
                                <a id="upNextPlayBtn" href="#" class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-full bg-[#0f766e] px-4 py-2 text-xs font-bold text-white transition-colors hover:bg-[#115e59]">
                                    <span class="text-sm" data-lucide="play" aria-hidden="true"></span>
                                    Play now
                                </a>
                                <button type="button" id="upNextCancelBtn" class="rounded-full border border-white/20 bg-white/10 px-4 py-2 text-xs font-semibold text-white/90 transition-colors hover:bg-white/20">
                                    Cancel
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Custom Cinema HUD (Top title scrim + Center mobile controls + Bottom interactive controls) --}}
                    <div id="playerHud" class="player-hud pointer-events-none absolute inset-0 z-[25] flex flex-col justify-between transition-opacity duration-200">
                        {{-- Top scrim (title + episode badge + quick Next Ep & mobile Screen Lock) --}}
                        <div class="player-hud-top bg-gradient-to-b from-black/75 via-black/25 to-transparent px-3 pt-2.5 pb-4 sm:px-4 sm:pt-3 sm:pb-7">
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-bold text-white/95 sm:text-sm drop-shadow">{{ $anime['title'] }}</p>
                                    <p id="hudEpLabel" class="text-[11px] font-semibold text-white/65 tabular-nums">Episode {{ $episodeNumber }}</p>
                                </div>
                                <div class="pointer-events-auto flex flex-shrink-0 items-center gap-1.5">
                                    <button type="button" id="ctlLockBtn" class="ctl-btn ctl-lock-only bg-black/35 backdrop-blur-md" aria-label="Lock screen controls" title="Lock screen">
                                        <span class="text-[17px] leading-none" data-lucide="lock" aria-hidden="true"></span>
                                    </button>
                                    <button type="button" id="hudNextEpBtn" class="hidden flex-shrink-0 items-center gap-1 rounded-full bg-white/15 px-3 py-1.5 text-[11px] font-bold text-white backdrop-blur-md transition-[background-color,transform] hover:bg-white/25 active:scale-95" aria-label="Next episode" title="Next Episode (Shift+N)">
                                        <span id="hudNextEpText">Next Ep</span>
                                        <span class="text-[15px] leading-none" data-lucide="skip-forward" aria-hidden="true"></span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- YouTube-style Mobile Center Transport Controls (clean icons, no dark circle bg) --}}
                        <div id="ytCenterControls" class="yt-center-controls pointer-events-none absolute left-1/2 top-1/2 z-10 -translate-x-1/2 -translate-y-1/2 items-center justify-center gap-7 sm:gap-10">
                            <button type="button" id="ctlMobileBack5Btn" class="yt-center-btn pointer-events-auto flex h-11 w-11 sm:h-12 sm:w-12 items-center justify-center rounded-full text-white transition-transform active:scale-90" aria-label="Rewind 5 seconds">
                                <span class="text-[24px] sm:text-[28px] leading-none" data-lucide="rotate-ccw" aria-hidden="true"></span>
                            </button>
                            <button type="button" id="ctlMobilePlayBtn" class="yt-center-btn pointer-events-auto flex h-12 w-12 sm:h-14 sm:w-14 items-center justify-center rounded-full text-white transition-transform active:scale-90" aria-label="Play or pause">
                                <span id="ctlMobilePlayIcon" class="text-[36px] sm:text-[42px] leading-none" data-lucide="play" aria-hidden="true"></span>
                            </button>
                            <button type="button" id="ctlMobileFwd5Btn" class="yt-center-btn pointer-events-auto flex h-11 w-11 sm:h-12 sm:w-12 items-center justify-center rounded-full text-white transition-transform active:scale-90" aria-label="Forward 5 seconds">
                                <span class="text-[24px] sm:text-[28px] leading-none" data-lucide="rotate-cw" aria-hidden="true"></span>
                            </button>
                        </div>

                        {{-- Bottom scrim + Scrubber + Controls --}}
                        <div class="player-hud-bottom pointer-events-auto bg-gradient-to-t from-black/90 via-black/55 to-transparent px-2.5 pt-4 pb-1.5 sm:px-4 sm:pt-8 sm:pb-3">
                            {{-- Interactive Scrubber --}}
                            <div id="scrubberWrap" class="group/scrub relative flex h-5 cursor-pointer items-center touch-none focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]/80 rounded" role="slider" aria-label="Seek timeline" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-valuetext="0:00 of 0:00" tabindex="0">
                                <div id="scrubberTooltip" class="pointer-events-none absolute -top-9 hidden -translate-x-1/2 whitespace-nowrap rounded-lg border border-white/12 bg-[#0e1012]/95 px-2.5 py-1 text-[11px] font-semibold text-white tabular-nums shadow-lg">0:00</div>
                                <div class="relative h-1 w-full rounded-full bg-white/25 transition-[height] duration-150 group-hover/scrub:h-1.5">
                                    <div id="scrubBuffered" class="absolute inset-y-0 left-0 rounded-full bg-white/35" style="width: 0%"></div>
                                    <div id="scrubIntroMark" class="absolute inset-y-0 hidden rounded-full bg-[#f97316]/90" title="Opening"></div>
                                    <div id="scrubOutroMark" class="absolute inset-y-0 hidden rounded-full bg-[#f97316]/90" title="Ending"></div>
                                    <div id="scrubPlayed" class="absolute inset-y-0 left-0 rounded-full bg-[#14b8a6]" style="width: 0%"></div>
                                    <div id="scrubThumb" class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 scale-0 rounded-full bg-white ring-2 ring-[#0f766e] shadow-md transition-transform duration-150 group-hover/scrub:scale-100" style="left: 0%"></div>
                                </div>
                            </div>

                            {{-- Control Row --}}
                            <div class="mt-0.5 sm:mt-1 flex flex-nowrap items-center justify-between gap-1.5 sm:gap-2 text-white">
                                {{-- Left cluster --}}
                                <div class="flex items-center gap-1 sm:gap-1.5">
                                    <button type="button" id="ctlPlayBtn" class="ctl-btn ctl-desktop-only" aria-label="Play or pause" title="Play / Pause (Space)">
                                        <span id="ctlPlayIcon" class="text-[24px] leading-none" data-lucide="play" aria-hidden="true"></span>
                                    </button>
                                    <button type="button" id="ctlNextEpBtn" class="ctl-btn ctl-desktop-only hidden" aria-label="Next episode" title="Next Episode (Shift+N)">
                                        <span class="text-[20px] leading-none" data-lucide="skip-forward" aria-hidden="true"></span>
                                    </button>
                                    <button type="button" id="ctlBack10Btn" class="ctl-btn ctl-desktop-only" aria-label="Rewind 10 seconds" title="Rewind 10s (J)">
                                        <span class="text-[20px] leading-none" data-lucide="rotate-ccw" aria-hidden="true"></span>
                                    </button>
                                    <button type="button" id="ctlFwd10Btn" class="ctl-btn ctl-desktop-only" aria-label="Forward 10 seconds" title="Forward 10s (L)">
                                        <span class="text-[20px] leading-none" data-lucide="rotate-cw" aria-hidden="true"></span>
                                    </button>

                                    {{-- Volume cluster --}}
                                    <div class="group/vol flex items-center">
                                        <button type="button" id="ctlMuteBtn" class="ctl-btn" aria-label="Mute or unmute" title="Mute (M)">
                                            <span id="ctlVolIcon" class="text-[21px] leading-none" data-lucide="volume-2" aria-hidden="true"></span>
                                        </button>
                                        <div class="hidden w-0 overflow-hidden transition-[width] duration-200 group-hover/vol:w-20 group-focus-within/vol:w-20 sm:flex items-center">
                                            <input type="range" id="ctlVolSlider" min="0" max="1" step="0.02" value="1" aria-label="Volume"
                                                   class="ctl-vol-slider mx-1.5 w-16 cursor-pointer accent-[#14b8a6]">
                                        </div>
                                    </div>

                                    {{-- Time display --}}
                                    <div class="ml-1 flex items-center gap-1 text-[11px] font-semibold tabular-nums text-white/90 sm:text-xs">
                                        <span id="ctlCurTime">0:00</span>
                                        <span class="text-white/40">/</span>
                                        <span id="ctlDurTime" class="text-white/65">0:00</span>
                                    </div>
                                </div>

                                {{-- Right cluster --}}
                                <div class="flex items-center gap-1 sm:gap-1.5">
                                    {{-- Playback speed (desktop quick button; also inside Settings gear for mobile/fullscreen) --}}
                                    <div class="relative ctl-desktop-only">
                                        <button type="button" id="ctlSpeedBtn" class="ctl-btn px-2 text-[11px] font-bold tabular-nums" aria-label="Playback speed" aria-haspopup="true" aria-expanded="false" title="Playback speed (< / >)">
                                            <span id="ctlSpeedLabel">1x</span>
                                        </button>
                                        <div id="ctlSpeedMenu" class="ctl-speed-menu absolute bottom-full right-0 mb-2.5 hidden w-24 rounded-2xl p-1.5">
                                            @foreach(['0.5', '0.75', '1', '1.25', '1.5', '2'] as $spd)
                                                <button type="button" class="ctl-speed-opt flex w-full items-center justify-center rounded-xl px-2.5 py-1.5 text-xs font-semibold text-white/90 transition-colors hover:bg-white/15 {{ $spd === '1' ? 'is-active' : '' }}" data-speed="{{ $spd }}">
                                                    <span>{{ $spd }}x</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>

                                    {{-- Quick CC toggle --}}
                                    <button type="button" id="ctlCcBtn" class="ctl-btn" aria-label="Toggle subtitles" title="Subtitles (C)">
                                        <span class="text-[21px] leading-none" data-lucide="captions" aria-hidden="true"></span>
                                    </button>

                                    {{-- In-Player Quick Settings Gear (works seamlessly in Fullscreen & Mobile) --}}
                                    <div class="relative">
                                        <button type="button" id="ctlSettingsBtn" class="ctl-btn" aria-label="Player settings" aria-haspopup="true" aria-expanded="false" title="Settings">
                                            <span class="text-[20px] leading-none" data-lucide="settings" aria-hidden="true"></span>
                                        </button>
                                        <div id="ctlSettingsMenu" class="ctl-settings-menu absolute bottom-full right-0 mb-2.5 hidden w-64 max-w-[calc(100vw-1.5rem)] rounded-2xl p-1.5 text-white">
                                            {{-- Main View --}}
                                            <div id="hudSettingsMain" class="space-y-0.5">
                                                <button type="button" id="hudSetModeRow" class="hud-set-row hidden" data-subview="mode">
                                                    <span class="text-xs font-medium text-white/80">Mode</span>
                                                    <span class="flex items-center gap-1 text-xs font-semibold text-white">
                                                        <span id="hudSetModeVal" class="max-w-[120px] truncate">Standard</span>
                                                        <span class="text-sm text-white/50" data-lucide="chevron-right" aria-hidden="true"></span>
                                                    </span>
                                                </button>
                                                <button type="button" id="hudSetQualityRow" class="hud-set-row" data-subview="quality">
                                                    <span class="text-xs font-medium text-white/80">Quality</span>
                                                    <span class="flex items-center gap-1 text-xs font-semibold text-white tabular-nums">
                                                        <span id="hudSetQualityVal" class="max-w-[120px] truncate">Auto</span>
                                                        <span class="text-sm text-white/50" data-lucide="chevron-right" aria-hidden="true"></span>
                                                    </span>
                                                </button>
                                                <button type="button" id="hudSetSharpRow" class="hud-set-row" data-subview="sharpness">
                                                    <span class="text-xs font-medium text-white/80">Sharpness</span>
                                                    <span class="flex items-center gap-1 text-xs font-semibold text-white">
                                                        <span id="hudSetSharpVal" class="max-w-[120px] truncate">Off</span>
                                                        <span class="text-sm text-white/50" data-lucide="chevron-right" aria-hidden="true"></span>
                                                    </span>
                                                </button>
                                                <button type="button" id="hudSetSubRow" class="hud-set-row" data-subview="subtitles">
                                                    <span class="text-xs font-medium text-white/80">Subtitles</span>
                                                    <span class="flex items-center gap-1 text-xs font-semibold text-white">
                                                        <span id="hudSetSubVal" class="max-w-[120px] truncate">Off</span>
                                                        <span class="text-sm text-white/50" data-lucide="chevron-right" aria-hidden="true"></span>
                                                    </span>
                                                </button>
                                                <button type="button" id="hudSetSubStyleRow" class="hud-set-row" data-subview="substyle">
                                                    <span class="text-xs font-medium text-white/80">Subtitle style</span>
                                                    <span class="flex items-center gap-1 text-xs font-semibold text-white">
                                                        <span id="hudSetSubStyleVal" class="max-w-[120px] truncate">Clean · M</span>
                                                        <span class="text-sm text-white/50" data-lucide="chevron-right" aria-hidden="true"></span>
                                                    </span>
                                                </button>
                                                <button type="button" id="hudSetSpeedRow" class="hud-set-row" data-subview="speed">
                                                    <span class="text-xs font-medium text-white/80">Speed</span>
                                                    <span class="flex items-center gap-1 text-xs font-semibold text-white tabular-nums">
                                                        <span id="hudSetSpeedVal">1x</span>
                                                        <span class="text-sm text-white/50" data-lucide="chevron-right" aria-hidden="true"></span>
                                                    </span>
                                                </button>
                                                <div class="my-1.5 border-t border-white/10"></div>
                                                <button type="button" id="hudToggleAutoNext" role="switch" aria-checked="true" class="hud-set-row">
                                                    <span class="text-xs font-medium text-white/80">Auto-next episode</span>
                                                    <span class="hud-switch is-on" aria-hidden="true"><span class="hud-switch-knob"></span></span>
                                                </button>
                                                <button type="button" id="hudToggleAutoSkip" role="switch" aria-checked="false" class="hud-set-row">
                                                    <span class="text-xs font-medium text-white/80">Auto-skip OP/ED</span>
                                                    <span class="hud-switch" aria-hidden="true"><span class="hud-switch-knob"></span></span>
                                                </button>
                                            </div>
                                            {{-- Sub View --}}
                                            <div id="hudSettingsSub" class="hidden">
                                                <button type="button" id="hudSettingsBackBtn" class="mb-1 flex w-full items-center gap-1.5 rounded-xl border-b border-white/10 px-2 py-1.5 text-xs font-semibold text-white/90 transition-colors hover:bg-white/10">
                                                    <span class="text-sm text-white/60" data-lucide="chevron-left" aria-hidden="true"></span>
                                                    <span id="hudSettingsSubTitle">Back</span>
                                                </button>
                                                <div id="hudSettingsSubList" class="max-h-56 space-y-0.5 overflow-y-auto pr-0.5"></div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Picture-in-Picture --}}
                                    <button type="button" id="ctlPipBtn" class="ctl-btn ctl-desktop-only" aria-label="Picture in Picture" title="Picture in Picture">
                                        <span class="text-[20px] leading-none" data-lucide="picture-in-picture-2" aria-hidden="true"></span>
                                    </button>

                                    {{-- Theater Mode --}}
                                    <button type="button" id="ctlTheaterBtn" class="ctl-btn ctl-theater-only" aria-label="Toggle theater mode" aria-pressed="false" title="Theater mode (T)">
                                        <span class="text-[20px] leading-none" data-lucide="rectangle-horizontal" aria-hidden="true"></span>
                                    </button>

                                    {{-- Fullscreen --}}
                                    <button type="button" id="ctlFsBtn" class="ctl-btn" aria-label="Toggle fullscreen" title="Fullscreen (F)">
                                        <span id="ctlFsIcon" class="text-[22px] leading-none" data-lucide="maximize" aria-hidden="true"></span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Episode navigation: dedicated row under the player --}}
                <div class="flex items-center justify-between gap-3">
                    <a id="prevEpBtn" href="#" class="hidden items-center gap-1.5 rounded-full border border-[#dcd2bd] bg-white px-4 py-2 text-xs font-bold text-[#172a37] shadow-sm transition hover:border-[#0f766e]/60 hover:text-[#0f766e]">
                        <span class="text-base" data-lucide="skip-back"></span> Previous Episode
                    </a>
                    <a id="nextEpBtn" href="#" class="hidden items-center gap-1.5 rounded-full bg-[#0f766e] px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59]">
                        Next Episode <span class="text-base" data-lucide="skip-forward"></span>
                    </a>
                </div>

                <p id="audioNotice" class="hidden rounded-2xl border border-[#f5c99b] bg-[#fff7ed] px-4 py-2 text-xs font-semibold text-[#9a3412]">
                    The dub for this episode is not available yet — playing the sub version.
                </p>

                <p id="modeNotice" class="hidden rounded-2xl border border-[#f5c99b] bg-[#fff7ed] px-4 py-2 text-xs font-semibold text-[#9a3412]">
                    Burned-in subtitles are not available for this episode — playing the standard stream instead.
                </p>

                <div id="embedWarning" class="hidden items-start gap-3 rounded-2xl border border-[#f59e0b]/45 bg-[#fffbeb] px-4 py-3 text-xs text-[#92400e] shadow-sm">
                    <span class="mt-0.5 flex-shrink-0 text-[19px] text-[#d97706]" data-lucide="alert-triangle"></span>
                    <div class="min-w-0 flex-1 leading-relaxed">
                        <p class="font-bold text-[#78350f]">Backup Embed Server Active (May Contain Pop-ups / Redirects)</p>
                        <p class="mt-0.5 text-[#92400e]">
                            This episode uses a third-party player that may open ad tabs or redirect when clicked. Using an <strong>AdBlocker</strong> or <strong>Brave Browser</strong> is recommended.
                        </p>
                    </div>
                    <button type="button" id="dismissEmbedWarning" class="flex-shrink-0 rounded-lg p-1 text-[#b45309] transition hover:bg-[#fde68a]/60" aria-label="Dismiss warning">
                        <span class="text-base" data-lucide="x"></span>
                    </button>
                </div>

                {{-- Player Controls: Compact Live-Status Strip + Slide-Up Bottom Sheet on Mobile, Inline Toolbar on Desktop --}}
                <div x-data="{
                        sheetOpen: false,
                        tab: 'stream',
                        audioLabel: 'Sub',
                        modeLabel: 'Standard',
                        isBurnedInMode: false,
                        qualityLabel: 'Auto',
                        subLabel: 'Off',
                        syncLabels() {
                            const dubBtn = document.getElementById('audioDubBtn');
                            this.audioLabel = dubBtn && dubBtn.classList.contains('bg-[#0f766e]') ? 'Dub' : 'Sub';
                            const m = document.getElementById('modeBtnLabel');
                            if (m && m.textContent) {
                                this.modeLabel = m.textContent.trim();
                                this.isBurnedInMode = this.modeLabel.toLowerCase() !== 'standard';
                            }
                            const q = document.getElementById('qualityBtnLabel');
                            if (q && q.textContent) this.qualityLabel = q.textContent.trim();
                            const s = document.getElementById('subtitleBtnLabel');
                            if (s && s.textContent) this.subLabel = s.textContent.trim();
                        },
                        init() {
                            this.$nextTick(() => this.syncLabels());
                            const obs = new MutationObserver(() => this.syncLabels());
                            ['audioSubBtn', 'audioDubBtn', 'modeBtnLabel', 'qualityBtnLabel', 'subtitleBtnLabel'].forEach((id) => {
                                const el = document.getElementById(id);
                                if (el) obs.observe(el, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['class'] });
                            });
                            if (typeof this.$cleanup === 'function') this.$cleanup(() => obs.disconnect());
                        }
                    }"
                    @keydown.escape.window="sheetOpen = false">

                    {{-- Mobile Compact Live-Status Dock (clean 1-row summary + instant sheet trigger) --}}
                    <div class="flex items-center justify-between gap-2 rounded-2xl border border-[#e0d9c8] bg-white px-3 py-2 shadow-sm sm:hidden">
                        <button type="button" @click="tab = 'stream'; sheetOpen = true"
                                class="flex min-w-0 flex-1 items-center gap-1.5 overflow-hidden text-left">
                            <span class="inline-flex flex-shrink-0 items-center rounded-full bg-[#0f766e] px-2.5 py-1 text-[11px] font-bold text-white"
                                  x-text="audioLabel">Sub</span>
                            <span x-show="isBurnedInMode" x-cloak
                                  class="inline-flex flex-shrink-0 items-center rounded-full bg-[#0f766e]/12 px-2.5 py-1 text-[11px] font-semibold text-[#0f766e]"
                                  x-text="modeLabel"></span>
                            <span class="inline-flex flex-shrink-0 items-center rounded-full bg-[#f6f1e8] px-2.5 py-1 text-[11px] font-bold text-[#172a37] tabular-nums"
                                  x-text="qualityLabel">Auto</span>
                            <span x-show="!isBurnedInMode"
                                  class="inline-flex min-w-0 items-center gap-1 truncate rounded-full bg-[#f6f1e8] px-2.5 py-1 text-[11px] font-semibold text-[#4c5b54]">
                                <span class="text-[13px] flex-shrink-0 text-[#0f766e]" data-lucide="captions" aria-hidden="true"></span>
                                <span class="truncate" x-text="subLabel">Off</span>
                            </span>
                        </button>
                        <button type="button" @click="sheetOpen = true"
                                class="inline-flex flex-shrink-0 items-center gap-1.5 rounded-full border border-[#dcd2bd] bg-[#fbf9f4] px-3 py-1.5 text-[11px] font-bold text-[#172a37] transition-transform active:scale-95"
                                aria-label="Open playback and subtitle settings">
                            <span class="text-[14px] text-[#0f766e]" data-lucide="sliders-horizontal" aria-hidden="true"></span>
                            <span>Tune</span>
                        </button>
                    </div>

                    {{-- Mobile Bottom Sheet Backdrop --}}
                    <div x-show="sheetOpen" x-cloak
                         @click="sheetOpen = false"
                         x-transition:enter="transition-opacity ease-out duration-200"
                         x-transition:enter-start="opacity-0"
                         x-transition:enter-end="opacity-100"
                         x-transition:leave="transition-opacity ease-in duration-150"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         class="fixed inset-0 z-[65] bg-black/60 backdrop-blur-[2px] sm:hidden"></div>

                    {{-- Unified Controls Container: Slide-Up Bottom Sheet on Mobile (<sm), Inline Toolbar on Desktop (sm+) --}}
                    <div id="playerSettingsPanel"
                         :class="sheetOpen ? 'max-sm:flex' : 'max-sm:hidden'"
                         class="max-sm:fixed max-sm:inset-x-0 max-sm:bottom-0 max-sm:z-[70] max-sm:flex-col max-sm:items-stretch max-sm:gap-3 max-sm:rounded-t-3xl max-sm:rounded-b-none max-sm:border-t max-sm:p-5 max-sm:pb-[calc(1.25rem+env(safe-area-inset-bottom))] max-sm:shadow-2xl sm:flex sm:flex-wrap sm:items-center sm:gap-x-3 sm:gap-y-2 sm:rounded-2xl sm:border sm:px-3.5 sm:py-2 sm:shadow-sm border-[#e0d9c8] bg-white">

                        {{-- Mobile Sheet Header + Segmented Tabs --}}
                        <div class="sm:hidden space-y-3 pb-1">
                            <div class="mx-auto h-1 w-10 rounded-full bg-[#dcd2bd] dark:bg-[#393940]"></div>
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-bold text-[#172a37]">Playback &amp; Subtitles</p>
                                <button type="button" @click="sheetOpen = false"
                                        class="grid h-8 w-8 place-items-center rounded-full bg-[#f6f1e8] text-[#4c5b54] transition-transform active:scale-95"
                                        aria-label="Close settings">
                                    <span class="text-base" data-lucide="x" aria-hidden="true"></span>
                                </button>
                            </div>
                            <div class="grid grid-cols-2 gap-1 rounded-xl bg-[#f6f1e8] p-1">
                                <button type="button" @click="tab = 'stream'"
                                        class="rounded-lg py-1.5 text-xs font-semibold transition-colors"
                                        :class="tab === 'stream' ? 'bg-white text-[#0f766e] shadow-sm dark:bg-[#27272b] dark:text-[#2dd4bf]' : 'text-[#6f7e75]'">
                                    Stream
                                </button>
                                <button type="button" @click="tab = 'subtitles'"
                                        class="rounded-lg py-1.5 text-xs font-semibold transition-colors"
                                        :class="tab === 'subtitles' ? 'bg-white text-[#0f766e] shadow-sm dark:bg-[#27272b] dark:text-[#2dd4bf]' : 'text-[#6f7e75]'">
                                    Subtitles
                                </button>
                            </div>
                        </div>

                        <div id="audioWrap"
                             :class="tab === 'stream' ? 'max-sm:flex' : 'max-sm:hidden'"
                             class="flex items-center justify-between gap-2 max-sm:rounded-xl max-sm:bg-[#fbf9f4] max-sm:px-3.5 max-sm:py-2.5 sm:justify-start sm:gap-2">
                            <span class="text-xs font-medium text-[#6f7e75]">Audio</span>
                            <div id="audioToggle" class="flex items-center gap-0.5 rounded-full border border-[#dcd2bd] bg-[#fbf9f4] p-0.5">
                                <button type="button" id="audioSubBtn" data-audio="sub"
                                        class="rounded-full px-3 py-1 sm:px-2.5 sm:py-0.5 text-xs sm:text-[11px] font-semibold transition-colors bg-[#0f766e] text-white shadow-sm">Sub</button>
                                <button type="button" id="audioDubBtn" data-audio="dub"
                                        class="rounded-full px-3 py-1 sm:px-2.5 sm:py-0.5 text-xs sm:text-[11px] font-semibold text-[#4c5b54] transition-colors hover:text-[#0f766e] disabled:cursor-not-allowed disabled:opacity-40">Dub</button>
                            </div>
                        </div>

                        <span class="hidden h-4 w-px bg-[#e0d9c8] sm:block"></span>

                        {{-- Mode selector: hidden until async probe confirms at least one Burned-in
                             copy exists for this title + episode (no disappointing dead options). --}}
                        @if(count($modes ?? []) > 1)
                            <div id="modeWrap"
                                 :class="tab === 'stream' ? '' : 'max-sm:!hidden'"
                                 class="hidden items-center justify-between gap-2 max-sm:rounded-xl max-sm:bg-[#fbf9f4] max-sm:px-3.5 max-sm:py-2.5 sm:justify-start sm:gap-2">
                                <span class="text-xs font-medium text-[#6f7e75]">Mode</span>
                                <div class="relative">
                                    <button type="button" id="modeBtn" class="pill-btn" aria-haspopup="listbox" aria-expanded="false" title="Standard uses soft-sub tracks. Burned-in plays a video with subtitles inside the frames."><span id="modeBtnLabel">Standard</span><span class="text-[14px] opacity-60" data-lucide="chevron-down" aria-hidden="true"></span></button>
                                    <div id="modeMenu" class="pill-menu pill-menu-right hidden" role="listbox">
                                        <button type="button" class="pill-option is-active" data-value="">Standard</button>
                                    </div>
                                </div>
                            </div>

                            <span id="modeDivider" class="hidden h-4 w-px bg-[#e0d9c8]"></span>
                        @endif

                        <div :class="tab === 'stream' ? 'max-sm:flex' : 'max-sm:hidden'"
                             class="flex items-center justify-between gap-2 max-sm:rounded-xl max-sm:bg-[#fbf9f4] max-sm:px-3.5 max-sm:py-2.5 sm:justify-start sm:gap-2">
                            <span class="text-xs font-medium text-[#6f7e75]">Quality</span>
                            <div class="relative">
                                <button type="button" id="qualityBtn" class="pill-btn tabular-nums" aria-haspopup="listbox" aria-expanded="false"><span id="qualityBtnLabel">Auto</span><span class="text-[14px] opacity-60" data-lucide="chevron-down" aria-hidden="true"></span></button>
                                <div id="qualityMenu" class="pill-menu pill-menu-right hidden" role="listbox">
                                    <button type="button" class="pill-option is-active" data-value="-1">Auto</button>
                                </div>
                            </div>
                        </div>

                        <div id="sharpWrap"
                             :class="tab === 'stream' ? 'max-sm:flex' : 'max-sm:hidden'"
                             class="flex items-center justify-between gap-2 max-sm:rounded-xl max-sm:bg-[#fbf9f4] max-sm:px-3.5 max-sm:py-2.5 sm:justify-start sm:gap-2">
                            <span class="text-xs font-medium text-[#6f7e75]">Sharpness</span>
                            <div class="relative">
                                <button type="button" id="sharpBtn" class="pill-btn" aria-haspopup="listbox" aria-expanded="false" title="Real-time anime line sharpening and clarity">
                                    <span id="sharpBtnLabel">Off</span>
                                    <span class="text-[14px] opacity-60" data-lucide="chevron-down" aria-hidden="true"></span>
                                </button>
                                <div id="sharpMenu" class="pill-menu pill-menu-right hidden" role="listbox">
                                    <button type="button" class="pill-option is-active" data-value="off">Off</button>
                                    <button type="button" class="pill-option" data-value="a4k-fast">Anime4K · Fast</button>
                                    <button type="button" class="pill-option" data-value="a4k-hq">Anime4K · HQ</button>
                                    <button type="button" class="pill-option" data-value="crisp">Crisp</button>
                                    <button type="button" class="pill-option" data-value="soft">Soft</button>
                                    <div class="my-1.5 border-t border-[#efe7d6]"></div>
                                    <button type="button" id="sharpFsToggleBtn" role="switch" aria-checked="false"
                                            class="flex w-full items-center justify-between gap-3 rounded-[10px] px-3 py-2 text-left text-xs font-medium text-[#4c5b54] transition-colors hover:bg-[#f6f1e8] hover:text-[#172a37]">
                                        <span>Fullscreen only</span>
                                        <span class="sharp-fs-switch" aria-hidden="true"><span class="sharp-fs-knob"></span></span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div :class="tab === 'subtitles' ? 'max-sm:flex' : 'max-sm:hidden'"
                             class="flex items-center justify-between gap-2 max-sm:rounded-xl max-sm:bg-[#fbf9f4] max-sm:px-3.5 max-sm:py-2.5 sm:justify-start sm:gap-2">
                            <span class="text-xs font-medium text-[#6f7e75]">Subtitles</span>
                            <div class="relative">
                                <button type="button" id="subtitleBtn" class="pill-btn" aria-haspopup="listbox" aria-expanded="false"><span id="subtitleBtnLabel">Off</span><span class="text-[14px] opacity-60" data-lucide="chevron-down" aria-hidden="true"></span></button>
                                <div id="subtitleMenu" class="pill-menu pill-menu-right hidden" role="listbox">
                                    <button type="button" class="pill-option is-active" data-value="-1">Off</button>
                                </div>
                            </div>
                        </div>

                        <p id="subBurnedInNote"
                           :class="tab === 'subtitles' ? '' : 'max-sm:!hidden'"
                           class="hidden rounded-xl bg-[#fbf9f4] px-3 py-2 text-xs font-medium text-[#6f7e75] sm:bg-transparent sm:px-0 sm:py-0">
                            Subtitles are burned into this video.
                        </p>

                        <div id="subStyleWrap"
                             :class="tab === 'subtitles' ? 'max-sm:flex' : 'max-sm:hidden'"
                             class="flex items-center justify-between gap-2 max-sm:rounded-xl max-sm:bg-[#fbf9f4] max-sm:px-3.5 max-sm:py-2.5 sm:justify-start sm:gap-2">
                            <span class="text-xs font-medium text-[#6f7e75]">Style</span>
                            <div class="relative">
                                <button type="button" id="subStyleBtn" class="pill-btn" aria-haspopup="listbox" aria-expanded="false" title="Customize subtitle appearance"><span id="subStyleBtnLabel">Clean</span><span class="text-[14px] opacity-60" data-lucide="chevron-down" aria-hidden="true"></span></button>
                                <div id="subStyleMenu" class="pill-menu pill-menu-right hidden" role="listbox">
                                    <button type="button" class="pill-option is-active" data-value="clean">Anime Clean</button>
                                    <button type="button" class="pill-option" data-value="yellow">Classic Yellow</button>
                                    <button type="button" class="pill-option" data-value="box">Soft Cinema Box</button>
                                    <div class="my-1.5 border-t border-[#efe7d6]"></div>
                                    <div class="flex items-center justify-between gap-1 px-2 py-1">
                                        <span class="text-xs font-medium text-[#6f7e75]">Size</span>
                                        <div class="flex items-center gap-1">
                                            <button type="button" class="sub-size-btn rounded-lg px-2 py-0.5 text-[11px] font-semibold transition-colors text-[#4c5b54] hover:bg-[#f6f1e8] hover:text-[#172a37]" data-size="sm">S</button>
                                            <button type="button" class="sub-size-btn rounded-lg px-2 py-0.5 text-[11px] font-semibold transition-colors bg-[#0f766e] text-white hover:bg-[#115e59]" data-size="md">M</button>
                                            <button type="button" class="sub-size-btn rounded-lg px-2 py-0.5 text-[11px] font-semibold transition-colors text-[#4c5b54] hover:bg-[#f6f1e8] hover:text-[#172a37]" data-size="lg">L</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <span id="subSyncDivider" class="hidden h-4 w-px bg-[#e0d9c8] sm:block"></span>

                        <div id="subSyncWrap"
                             :class="tab === 'subtitles' ? 'max-sm:flex' : 'max-sm:hidden'"
                             class="flex items-center justify-between gap-2 max-sm:rounded-xl max-sm:bg-[#fbf9f4] max-sm:px-3.5 max-sm:py-2.5 sm:justify-start sm:gap-2" title="Subtitle sync: − shows earlier, + shows later. Tap value to reset.">
                            <span class="text-xs font-medium text-[#6f7e75]">Sync</span>
                            <div class="inline-flex items-center rounded-full border border-[#dcd2bd] bg-[#fbf9f4] p-0.5">
                                <button type="button" id="subMinus"
                                        class="rounded-full px-2.5 py-1 sm:px-2 sm:py-0.5 text-xs sm:text-[11px] font-semibold text-[#172a37] tabular-nums transition-colors hover:bg-white hover:text-[#0f766e]"
                                        title="Show subtitles 0.5s earlier — hold Shift for 0.1s">&minus;0.5s</button>
                                <button type="button" id="subOffsetLabel"
                                        class="min-w-[38px] sm:min-w-[34px] rounded-full px-1.5 py-1 sm:py-0.5 text-center text-xs sm:text-[11px] font-semibold text-[#0f766e] tabular-nums transition-colors hover:bg-[#0f766e]/10"
                                        title="Subtitle offset — tap to reset to 0s">0s</button>
                                <button type="button" id="subPlus"
                                        class="rounded-full px-2.5 py-1 sm:px-2 sm:py-0.5 text-xs sm:text-[11px] font-semibold text-[#172a37] tabular-nums transition-colors hover:bg-white hover:text-[#0f766e]"
                                        title="Show subtitles 0.5s later — hold Shift for 0.1s">+0.5s</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-[#e0d9c8] bg-white p-4 sm:p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h1 class="text-lg sm:text-xl font-bold text-[#172a37] text-balance">{{ $anime['title'] }}</h1>
                                <span id="infoEpBadge" class="rounded-full bg-[#0f766e]/10 px-2.5 py-0.5 text-xs font-semibold text-[#0f766e] tabular-nums">Episode {{ $episodeNumber }}</span>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs font-medium text-[#6f7e75]">
                                <span class="rounded-md bg-[#f6f1e8] px-2 py-0.5">{{ $anime['format'] }}</span>
                                <span class="rounded-md bg-[#f6f1e8] px-2 py-0.5">{{ $anime['status'] }}</span>
                                @if($anime['year'])<span class="rounded-md bg-[#f6f1e8] px-2 py-0.5 tabular-nums">{{ $anime['year'] }}</span>@endif
                                @if($anime['score'])<span class="rounded-md bg-[#fef3c7] px-2 py-0.5 text-[#92400e] tabular-nums">Score {{ $anime['score'] }}/10</span>@endif
                            </div>
                        </div>
                        <div class="flex flex-shrink-0 items-center gap-1.5">
                            <button type="button" id="watchFavBtn" aria-pressed="false"
                                    class="inline-flex items-center gap-1.5 rounded-full border border-[#dcd2bd] bg-[#fbf9f4] px-3 py-1.5 text-xs font-semibold text-[#4c5b54] transition-colors hover:border-[#0f766e]/50 hover:text-[#0f766e] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0f766e]/50">
                                <span id="watchFavIcon" class="text-sm leading-none" data-lucide="heart" aria-hidden="true"></span>
                                <span id="watchFavLabel">Favorite</span>
                            </button>
                            <button type="button" id="shortcutsBtn"
                                    class="hidden sm:inline-flex h-8 w-8 items-center justify-center rounded-full border border-[#dcd2bd] bg-[#fbf9f4] text-[#4c5b54] transition-colors hover:border-[#0f766e]/50 hover:text-[#0f766e] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0f766e]/50"
                                    aria-label="Keyboard shortcuts" title="Keyboard shortcuts (?)">
                                <span class="text-sm leading-none" data-lucide="keyboard" aria-hidden="true"></span>
                            </button>
                        </div>
                    </div>
                    <div class="mt-3">
                        <p id="synopsisText" class="text-sm leading-relaxed text-[#4c5b54] line-clamp-3">{{ $anime['description'] }}</p>
                        <button type="button" id="synopsisToggleBtn" class="mt-1.5 hidden text-xs font-semibold text-[#0f766e] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0f766e]/50 rounded">Read more</button>
                    </div>
                </div>

                {{-- Per-Episode Discussion (updates automatically on Next Episode) --}}
                <x-comments-section media-type="anime" :media-id="$anime['id']" :media-title="$anime['title']" :episode-key="'ep-' . $episodeNumber" title="Episode Discussion" />
            </div>

            {{-- ===== RIGHT COLUMN: episodes + recommendations ===== --}}
            <div id="watchSidebar" class="space-y-5 lg:sticky lg:top-[76px] lg:max-h-[calc(100dvh-5.75rem)] lg:overflow-y-auto lg:pr-1 lg:no-scrollbar">
            <aside id="epListAside" class="h-fit overflow-hidden rounded-2xl border border-[#e0d9c8] bg-white shadow-sm"
                   x-data="{ epOpen: false }">
                <div id="epListCardInner" class="flex flex-col">
                    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-[#e0d9c8] px-4 py-3">
                        <button type="button" @click="epOpen = !epOpen"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left lg:cursor-default">
                            <span class="font-display text-sm font-bold text-[#172a37]">Episode List</span>
                            <span id="epCountBadge" class="hidden rounded-full bg-[#f6f1e8] px-2 py-0.5 text-[11px] font-semibold text-[#6f7e75] tabular-nums"></span>
                            <span class="ml-auto text-base text-[#84948a] transition-transform lg:hidden" data-lucide="chevron-down" aria-hidden="true"
                                  :class="epOpen ? 'rotate-180' : ''"></span>
                        </button>
                        <div id="epViewToggle" class="hidden items-center gap-0.5 rounded-lg border border-[#dcd2bd] bg-[#fbf9f4] p-0.5" role="group" aria-label="Episode layout">
                            <button type="button" id="epViewListBtn" aria-label="List view" aria-pressed="true" title="List view"
                                    class="grid h-6 w-6 place-items-center rounded-md text-[#4c5b54] transition-colors">
                                <span class="text-xs leading-none" data-lucide="list" aria-hidden="true"></span>
                            </button>
                            <button type="button" id="epViewGridBtn" aria-label="Grid view" aria-pressed="false" title="Compact number grid"
                                    class="grid h-6 w-6 place-items-center rounded-md text-[#4c5b54] transition-colors">
                                <span class="text-xs leading-none" data-lucide="layout-grid" aria-hidden="true"></span>
                            </button>
                        </div>
                    </div>
                    <div id="epListBody" class="p-3" :class="epOpen ? 'block' : 'hidden lg:block'">
                        <div id="epSearchWrap" class="relative mb-2.5 hidden shrink-0">
                            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-[#84948a]" data-lucide="search" aria-hidden="true"></span>
                            <input type="text" id="epSearchInput" placeholder="Filter episode…" autocomplete="off" aria-label="Filter episodes"
                                   class="w-full rounded-xl border border-[#dcd2bd] bg-[#fbf9f4] py-1.5 pl-8 pr-8 text-xs font-medium text-[#172a37] placeholder-[#84948a] transition-colors focus:border-[#0f766e] focus:bg-white focus:outline-none">
                            <button type="button" id="epSearchClear" class="hidden absolute right-2 top-1/2 -translate-y-1/2 rounded-full p-0.5 text-[#84948a] hover:text-[#172a37]" aria-label="Clear filter">
                                <span class="text-sm" data-lucide="x" aria-hidden="true"></span>
                            </button>
                        </div>
                        <div id="epRangeWrap" class="mb-2.5 hidden shrink-0 gap-1 overflow-x-auto pb-1 no-scrollbar" role="tablist" aria-label="Episode range"></div>
                        <div id="epList" class="custom-scroll max-h-[560px] space-y-1.5 overflow-y-auto pr-1">
                            <div class="space-y-1.5">
                                @for($i = 0; $i < 8; $i++)
                                    <div class="h-10 animate-pulse rounded-xl bg-[#f1ebd8]"></div>
                                @endfor
                            </div>
                        </div>
                        <p id="epSearchEmpty" class="hidden py-6 text-center text-xs font-medium text-[#84948a]">No matching episodes.</p>
                    </div>
                </div>
            </aside>

            <aside class="rounded-2xl border border-[#e0d9c8] bg-white p-4 shadow-sm h-fit">
                <h2 class="mb-1 font-display text-sm font-bold text-[#172a37]">You Might Like</h2>
                <p class="mb-3 text-[11px] font-medium text-[#84948a]">Based on genres similar to what you are watching</p>
                <div id="recoList" class="space-y-2.5">
                    @for($i = 0; $i < 4; $i++)
                        <div class="flex gap-3">
                            <div class="aspect-video w-28 flex-shrink-0 animate-pulse rounded-xl bg-[#f1ebd8]"></div>
                            <div class="flex-1 space-y-1.5 py-0.5">
                                <div class="h-3 w-4/5 animate-pulse rounded bg-[#f1ebd8]"></div>
                                <div class="h-3 w-2/5 animate-pulse rounded bg-[#f1ebd8]"></div>
                            </div>
                        </div>
                    @endfor
                </div>
            </aside>
            </div>
        </div>
    </div>

    {{-- Keyboard Shortcuts Modal (toggled via ? key or Shortcuts button) --}}
    <div id="shortcutsModal" class="fixed inset-0 z-[90] hidden items-center justify-center bg-black/60 p-4 backdrop-blur-[2px]"
         role="dialog" aria-modal="true" aria-labelledby="shortcutsModalTitle">
        <div id="shortcutsModalPanel" class="w-full max-w-md rounded-2xl border border-[#e0d9c8] bg-white p-5 shadow-2xl">
            <div class="flex items-center justify-between gap-3 border-b border-[#e0d9c8] pb-3">
                <h2 id="shortcutsModalTitle" class="font-display text-base font-bold text-[#172a37]">Keyboard Shortcuts</h2>
                <button type="button" id="shortcutsCloseBtn" class="grid h-8 w-8 place-items-center rounded-full bg-[#f6f1e8] text-[#4c5b54] transition-colors hover:text-[#172a37]" aria-label="Close shortcuts">
                    <span class="text-base" data-lucide="x" aria-hidden="true"></span>
                </button>
            </div>
            <div class="mt-4 grid grid-cols-1 gap-x-6 gap-y-2.5 text-xs sm:grid-cols-2">
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Play / Pause</span><span class="flex gap-1"><kbd class="bc-kbd">Space</kbd><kbd class="bc-kbd">K</kbd></span></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Seek &plusmn;5s</span><span class="flex gap-1"><kbd class="bc-kbd">&larr;</kbd><kbd class="bc-kbd">&rarr;</kbd></span></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Seek &plusmn;10s</span><span class="flex gap-1"><kbd class="bc-kbd">J</kbd><kbd class="bc-kbd">L</kbd></span></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Volume</span><span class="flex gap-1"><kbd class="bc-kbd">&uarr;</kbd><kbd class="bc-kbd">&darr;</kbd></span></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Mute</span><kbd class="bc-kbd">M</kbd></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Subtitles</span><kbd class="bc-kbd">C</kbd></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Theater mode</span><kbd class="bc-kbd">T</kbd></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Fullscreen</span><kbd class="bc-kbd">F</kbd></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Next episode</span><span class="flex gap-1"><kbd class="bc-kbd">Shift</kbd><kbd class="bc-kbd">N</kbd></span></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Prev episode</span><span class="flex gap-1"><kbd class="bc-kbd">Shift</kbd><kbd class="bc-kbd">P</kbd></span></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Speed</span><span class="flex gap-1"><kbd class="bc-kbd">&lt;</kbd><kbd class="bc-kbd">&gt;</kbd></span></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[#4c5b54]">Jump to 0–90%</span><kbd class="bc-kbd">0–9</kbd></div>
            </div>
        </div>
    </div>

    <style>
        /* Real-time GPU anime line sharpening (video only, never affects HTML subtitles) */
        #player.video-sharp-soft { filter: url(#animeSharpenSoft) contrast(1.03) saturate(1.05); }
        #player.video-sharp-crisp { filter: url(#animeSharpenCrisp) contrast(1.06) saturate(1.08); }
        #player.video-sharp-vivid { filter: url(#animeSharpenVivid) contrast(1.08) saturate(1.12); }
        #player.video-sharp-soft-lite { filter: contrast(1.06) saturate(1.07); }
        #player.video-sharp-crisp-lite { filter: contrast(1.12) saturate(1.12) brightness(1.01); }
        #player.video-sharp-vivid-lite { filter: contrast(1.18) saturate(1.18) brightness(1.02); }

        /* WebGL Anime4K canvas overlay: keeps <video> decoding at full framerate while rendering upscaled frames */
        #playerWrap.a4k-active #player { opacity: 0; }
        #playerWrap.a4k-active #anime4kCanvas { display: block; }
        #playerWrap.is-embed #anime4kCanvas { display: none !important; }
        #playerWrap:fullscreen #anime4kCanvas,
        #playerWrap:-webkit-full-screen #anime4kCanvas {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        #playerWrap.fs-pulling #anime4kCanvas { will-change: transform; }
        #playerWrap.fs-pull-spring #anime4kCanvas {
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1), border-radius 0.24s ease;
        }

        .sharp-fs-switch {
            position: relative;
            display: inline-flex;
            width: 30px;
            height: 16px;
            flex-shrink: 0;
            align-items: center;
            border-radius: 9999px;
            background: #dcd2bd;
            transition: background-color 0.16s;
        }
        .sharp-fs-switch.is-on { background: #0f766e; }
        .sharp-fs-knob {
            position: absolute;
            left: 2px;
            width: 12px;
            height: 12px;
            border-radius: 9999px;
            background: #ffffff;
            transition: transform 0.16s;
        }
        .sharp-fs-switch.is-on .sharp-fs-knob { transform: translateX(14px); }

        /* Zero browser focus border on player / video / iframe */
        #player,
        #player:focus,
        #player:focus-visible,
        #playerWrap:focus,
        #playerWrap:focus-visible,
        #embedFrame:focus,
        #embedFrame:focus-visible {
            outline: none !important;
            box-shadow: none !important;
        }

        /* Custom HUD icon buttons */
        .ctl-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 34px;
            min-width: 34px;
            border-radius: 9999px;
            color: rgba(255, 255, 255, 0.92);
            transition: background-color 0.15s, color 0.15s, transform 0.12s;
            cursor: pointer;
            touch-action: manipulation;
        }
        .ctl-btn.hidden { display: none !important; }
        .ctl-btn:hover { background-color: rgba(255, 255, 255, 0.14); color: #ffffff; }
        .ctl-btn:active { transform: scale(0.92); }
        .ctl-btn:focus { outline: none; }
        .ctl-btn:focus-visible { outline: 2px solid rgba(45, 212, 191, 0.75); outline-offset: 2px; }
        .ctl-btn.is-on { color: #2dd4bf; }

        /* High-contrast dark cinema popovers (Speed & In-Player Quick Settings) */
        .ctl-speed-menu,
        .ctl-settings-menu {
            background: rgba(14, 16, 18, 0.92);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: 0 16px 40px -10px rgba(0, 0, 0, 0.65);
            overscroll-behavior: contain;
        }
        .ctl-speed-opt.is-active,
        .hud-sub-opt.is-active {
            background-color: #0f766e;
            color: #ffffff;
        }
        .hud-set-row {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            border-radius: 10px;
            padding: 8px 10px;
            text-align: left;
            cursor: pointer;
            transition: background-color 0.14s;
        }
        .hud-set-row.hidden { display: none !important; }
        .hud-set-row:hover { background-color: rgba(255, 255, 255, 0.1); }
        .hud-set-row:disabled { opacity: 0.45; cursor: not-allowed; }
        .hud-sub-opt {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            border-radius: 10px;
            padding: 7px 10px;
            font-size: 12px;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.85);
            text-align: left;
            cursor: pointer;
            transition: background-color 0.14s, color 0.14s;
        }
        .hud-sub-opt:hover { background-color: rgba(255, 255, 255, 0.12); color: #ffffff; }
        .hud-switch {
            position: relative;
            display: inline-flex;
            width: 32px;
            height: 18px;
            flex-shrink: 0;
            align-items: center;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.22);
            transition: background-color 0.16s;
        }
        .hud-switch.is-on { background: #14b8a6; }
        .hud-switch-knob {
            position: absolute;
            left: 2px;
            width: 14px;
            height: 14px;
            border-radius: 9999px;
            background: #ffffff;
            transition: transform 0.16s;
        }
        .hud-switch.is-on .hud-switch-knob { transform: translateX(14px); }

        /* Screen lock button only in coarse-pointer fullscreen */
        .ctl-lock-only { display: none; }
        @media (pointer: coarse) {
            #playerWrap:fullscreen .ctl-lock-only,
            #playerWrap:-webkit-full-screen .ctl-lock-only { display: inline-flex; }
        }
        #playerWrap.is-locked #playerHud,
        #playerWrap.is-locked #skipBtns,
        #playerWrap.is-locked #nextEpOverlay { opacity: 0 !important; pointer-events: none !important; }
        #playerWrap.is-locked #playerHud * { pointer-events: none !important; }
        #playerWrap.hide-ui #autoSkipToast { bottom: 24px; }

        /* Volume range input styling */
        .ctl-vol-slider {
            height: 4px;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.28);
        }

        /* ===== Custom HTML Subtitle Overlay (Netflix / Crunchyroll grade) ===== */
        .sub-overlay {
            position: absolute;
            inset: 0;
            z-index: 15;
            pointer-events: none;
            overflow: hidden;
            contain: layout style paint;
        }
        .sub-overlay:empty { display: none; }

        .sub-default-stack {
            position: absolute;
            left: 5%;
            right: 5%;
            bottom: 76px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            text-align: center;
            transition: bottom 0.22s ease;
        }
        #playerWrap.hide-ui .sub-default-stack {
            bottom: 24px;
        }
        #playerWrap:fullscreen .sub-default-stack {
            bottom: 92px;
        }
        #playerWrap:fullscreen.hide-ui .sub-default-stack {
            bottom: 36px;
        }

        .sub-pos-group {
            position: absolute;
            display: flex;
            flex-direction: column;
            gap: 3px;
            pointer-events: none;
        }
        .sub-pos-group .sub-line {
            max-width: 100%;
        }

        .sub-line {
            display: inline-block;
            max-width: 92%;
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
            font-weight: 700;
            line-height: 1.38;
            letter-spacing: 0.01em;
            white-space: pre-wrap;
            word-break: break-word;
            -webkit-font-smoothing: antialiased;
        }

        /* Preset 1: Anime Clean (sharp multi-layer outline, zero black box) */
        .sub-overlay.sub-style-clean .sub-line {
            color: #ffffff;
            background: transparent;
            padding: 1px 6px;
            text-shadow:
                0 0 2px #000000,
                1.5px 0 0 #000000,
                -1.5px 0 0 #000000,
                0 1.5px 0 #000000,
                0 -1.5px 0 #000000,
                1.2px 1.2px 0 #000000,
                -1.2px -1.2px 0 #000000,
                1.2px -1.2px 0 #000000,
                -1.2px 1.2px 0 #000000,
                0 3px 8px rgba(0, 0, 0, 0.92);
        }

        /* Preset 2: Classic Yellow */
        .sub-overlay.sub-style-yellow .sub-line {
            color: #fde047;
            background: transparent;
            padding: 1px 6px;
            text-shadow:
                0 0 2px #000000,
                1.5px 0 0 #000000,
                -1.5px 0 0 #000000,
                0 1.5px 0 #000000,
                0 -1.5px 0 #000000,
                1.2px 1.2px 0 #000000,
                -1.2px -1.2px 0 #000000,
                1.2px -1.2px 0 #000000,
                -1.2px 1.2px 0 #000000,
                0 3px 8px rgba(0, 0, 0, 0.92);
        }

        /* Preset 3: Soft Cinema Box */
        .sub-overlay.sub-style-box .sub-line {
            color: #ffffff;
            background: rgba(10, 14, 18, 0.74);
            backdrop-filter: blur(4px);
            border-radius: 10px;
            padding: 4px 13px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.45);
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.75);
        }

        /* Responsive Subtitle Sizes */
        .sub-overlay.sub-size-sm .sub-line { font-size: clamp(0.85rem, 1.55vw, 1.15rem); }
        .sub-overlay.sub-size-md .sub-line { font-size: clamp(1rem, 2vw, 1.45rem); }
        .sub-overlay.sub-size-lg .sub-line { font-size: clamp(1.18rem, 2.45vw, 1.8rem); }
        #playerWrap:fullscreen .sub-overlay.sub-size-sm .sub-line { font-size: clamp(1.2rem, 2.1vw, 1.85rem); }
        #playerWrap:fullscreen .sub-overlay.sub-size-md .sub-line { font-size: clamp(1.5rem, 2.7vw, 2.4rem); }
        #playerWrap:fullscreen .sub-overlay.sub-size-lg .sub-line { font-size: clamp(1.85rem, 3.3vw, 2.95rem); }

        #playerWrap:fullscreen,
        #playerWrap:-webkit-full-screen {
            border-radius: 0;
            width: 100vw;
            height: 100dvh;
            max-height: none;
            background: #000000;
        }
        #playerWrap:fullscreen video,
        #playerWrap:-webkit-full-screen video {
            width: 100%;
            height: 100%;
            max-height: none;
            aspect-ratio: auto;
            object-fit: contain;
        }
        #playerWrap:fullscreen .player-hud-top,
        #playerWrap:-webkit-full-screen .player-hud-top {
            padding-left: max(1rem, env(safe-area-inset-left));
            padding-right: max(1rem, env(safe-area-inset-right));
            padding-top: max(0.75rem, env(safe-area-inset-top));
        }
        #playerWrap:fullscreen .player-hud-bottom,
        #playerWrap:-webkit-full-screen .player-hud-bottom {
            padding-left: max(1rem, env(safe-area-inset-left));
            padding-right: max(1rem, env(safe-area-inset-right));
            padding-bottom: max(0.75rem, env(safe-area-inset-bottom));
        }

        /* YouTube-style left/right seek ripple arcs */
        .seek-ripple-left {
            background: radial-gradient(circle at 0% 50%, rgba(255, 255, 255, 0.22) 0%, rgba(255, 255, 255, 0.08) 58%, transparent 72%);
            border-radius: 0 50% 50% 0;
        }
        .seek-ripple-right {
            background: radial-gradient(circle at 100% 50%, rgba(255, 255, 255, 0.22) 0%, rgba(255, 255, 255, 0.08) 58%, transparent 72%);
            border-radius: 50% 0 0 50%;
        }
        .seek-ripple.is-visible { opacity: 1; }

        /* Show YouTube-style center transport controls on touch / small screens */
        .yt-center-controls { display: none; }
        .yt-center-btn { filter: drop-shadow(0 2px 10px rgba(0, 0, 0, 0.72)); touch-action: manipulation; }
        @media (pointer: coarse), (max-width: 639px) {
            .yt-center-controls { display: flex; }
            .ctl-desktop-only { display: none !important; }
        }
        @media (max-width: 1023px) {
            .ctl-theater-only { display: none !important; }
        }

        /* Touch-friendly scrubber thumb, mobile subtitle & GPU compositor optimizations */
        @media (pointer: coarse) {
            #scrubThumb { transform: translate(-50%, -50%) scale(1) !important; }
            #scrubberWrap { height: 24px; }
            .sub-overlay.sub-style-clean .sub-line,
            .sub-overlay.sub-style-yellow .sub-line {
                text-shadow:
                    1.25px 0 0 #000000,
                    -1.25px 0 0 #000000,
                    0 1.25px 0 #000000,
                    0 -1.25px 0 #000000,
                    0 2px 5px rgba(0, 0, 0, 0.9);
            }
            .sub-overlay.sub-style-box .sub-line {
                background: rgba(10, 14, 18, 0.86);
                -webkit-backdrop-filter: none;
                backdrop-filter: none;
            }
            #fsPullHint,
            #holdSpeedPill,
            #playerUnlockPill,
            #skipIntroBtn,
            #skipOutroBtn,
            #hudNextEpBtn {
                -webkit-backdrop-filter: none !important;
                backdrop-filter: none !important;
                background-color: rgba(14, 16, 18, 0.92) !important;
            }
        }
        @media (max-width: 1023px) {
            .ambient-bg-glow { display: none !important; }
        }
        @media (max-width: 639px) {
            .ctl-btn { height: 32px; min-width: 32px; }
        }

        /* Fullscreen swipe-down-to-exit visual feedback */
        #playerWrap.fs-pulling #player,
        #playerWrap.fs-pulling #subOverlay {
            will-change: transform;
        }
        #playerWrap.fs-pulling #playerHud {
            opacity: 0 !important;
            transition: opacity 0.12s ease;
        }
        #playerWrap.fs-pull-spring #player,
        #playerWrap.fs-pull-spring #subOverlay {
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1), border-radius 0.24s ease;
        }

        /* HUD auto-hide when playing & idle */
        #playerWrap.hide-ui { cursor: none; }
        #playerWrap.hide-ui #playerHitLayer { cursor: none; }
        #playerWrap.hide-ui #playerHud { opacity: 0; pointer-events: none; }
        #playerWrap.hide-ui #playerHud * { pointer-events: none; }
        #playerWrap.hide-ui #skipBtns,
        #playerWrap.hide-ui #nextEpOverlay { bottom: 24px; }

        /* Embed mode: hide custom HUD & subtitle overlay so iframe is 100% unobstructed */
        #playerWrap.is-embed #playerHud,
        #playerWrap.is-embed #playerHitLayer,
        #playerWrap.is-embed #subOverlay,
        #playerWrap.is-embed #playerBuffering { display: none !important; }

        /* Custom two-image crossfade loader (watch page only) */
        .loader-img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0; animation: loaderCross 3.2s ease-in-out infinite; }
        .loader-img-2 { animation-delay: -1.6s; }
        @keyframes loaderCross { 0% { opacity: 0.55; } 35% { opacity: 0.55; } 50% { opacity: 0; } 85% { opacity: 0; } 100% { opacity: 0.55; } }
        @media (prefers-reduced-motion: reduce) {
            .loader-img { animation: none; }
            .loader-img-1 { opacity: 0.55; }
            .loader-img-2 { opacity: 0; }
            #playerHud,
            #playerFeedback,
            .seek-ripple,
            .sub-default-stack,
            #holdSpeedPill,
            #autoSkipToast,
            #skipBtns { transition: none !important; }
        }

        /* Custom pill dropdowns (button + own menu panel, no native select) */
        #playerSettingsPanel,
        #epList { overscroll-behavior: contain; }
        .pill-btn { display: inline-flex; align-items: center; justify-content: center; gap: 4px; min-width: 68px; border-radius: 9999px; border: 1px solid #dcd2bd; background-color: #fbf9f4; padding: 4px 10px 4px 12px; font-size: 11px; font-weight: 600; color: #172a37; cursor: pointer; touch-action: manipulation; transition: border-color 0.18s, box-shadow 0.18s, background-color 0.18s; }
        .pill-btn:hover { border-color: rgba(15, 118, 110, 0.55); background-color: #ffffff; }
        .pill-btn:focus { outline: none; }
        .pill-btn:focus-visible { border-color: #0f766e; box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.18); background-color: #ffffff; }
        .pill-btn:disabled { opacity: 0.55; cursor: not-allowed; }
        .pill-menu { position: absolute; left: 0; top: calc(100% + 8px); z-index: 40; min-width: 180px; max-width: calc(100vw - 2rem); max-height: 264px; overflow-y: auto; overscroll-behavior: contain; border-radius: 14px; border: 1px solid #e0d9c8; background-color: #ffffff; padding: 6px; box-shadow: 0 18px 36px -14px rgba(23, 42, 55, 0.35); }
        .pill-option { display: flex; align-items: center; justify-content: space-between; gap: 8px; width: 100%; border-radius: 10px; padding: 8px 12px; font-size: 12px; font-weight: 500; color: #4c5b54; text-align: left; cursor: pointer; transition: background-color 0.14s, color 0.14s; }
        .pill-option:hover { background-color: #f6f1e8; color: #172a37; }
        .pill-option.is-active { background-color: #0f766e; color: #ffffff; font-weight: 600; }
        .pill-option.is-active::after {
            content: '';
            display: inline-block;
            width: 14px;
            height: 14px;
            background-color: currentColor;
            -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 6 9 17l-5-5'/%3E%3C/svg%3E") no-repeat center / contain;
            mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 6 9 17l-5-5'/%3E%3C/svg%3E") no-repeat center / contain;
        }
        @media (max-width: 639px) {
            .pill-menu-right { left: auto; right: 0; top: auto; bottom: calc(100% + 8px); z-index: 80; }
        }

        /* Theater mode (desktop wide player, sidebar moves cleanly underneath) */
        @media (min-width: 1024px) {
            #watchGrid.is-theater {
                grid-template-columns: minmax(0, 1fr);
            }
            #watchGrid.is-theater #player {
                max-height: 78vh;
            }
            #watchGrid.is-theater #playerWrap:fullscreen #player {
                width: 100%;
                height: 100%;
                max-height: none;
                aspect-ratio: auto;
                object-fit: contain;
            }
            #watchGrid.is-theater #playerWrap:-webkit-full-screen #player {
                width: 100%;
                height: 100%;
                max-height: none;
                aspect-ratio: auto;
                object-fit: contain;
            }
            #watchGrid.is-theater #watchSidebar {
                position: static;
                max-height: none;
                overflow: visible;
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 1.25rem;
                align-items: stretch;
            }
            #watchGrid.is-theater #watchSidebar > aside {
                margin-top: 0;
                height: auto;
            }
            #watchGrid.is-theater #epListAside {
                position: relative;
                min-height: 420px;
            }
            #watchGrid.is-theater #epListCardInner {
                position: absolute;
                inset: 0;
                display: flex;
                flex-direction: column;
            }
            #watchGrid.is-theater #epListBody {
                display: flex !important;
                flex-direction: column;
                flex: 1 1 0%;
                min-height: 0;
            }
            #watchGrid.is-theater #epList {
                flex: 1 1 0%;
                min-height: 0;
                max-height: none;
            }
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/hls.js@1.5.13/dist/hls.min.js"></script>
    <script>
    (function () {
        const ANIME = {
            id: @json($anime['id']),
            title: @json($anime['title']),
            coverUrl: @json($anime['coverUrl']),
            bannerUrl: @json($anime['bannerUrl']),
            status: @json($anime['status'] ?? 'Ongoing'),
            format: @json($anime['format'] ?? 'TV'),
            // AniList stores the runtime in minutes. Embed players do not
            // expose their timeline, so this is the duration used for the
            // saved progress of embed-only sources.
            durationSec: {{ max(0, (int) ($anime['duration'] ?? 0)) * 60 }},
        };
        let EPISODE_ID = @json($episodeId);
        let EPISODE_NUMBER = {{ (int) $episodeNumber }};
        const STREAM_BASE_URL = @json(route('anime.stream.json', ['id' => $anime['id']]));
        const EPISODES_URL = @json($episodesUrl);
        const SKIP_TIMES_URL = @json(route('anime.skip-times.json', ['id' => $anime['id']]));
        const MODES_URL = @json(route('anime.modes.json', ['id' => $anime['id']]));
        let URL_T = {{ (int) request()->query('t', 0) }};
        const HISTORY_KEY = 'biblioanime_history';
        // Subtitle sync is remembered per anime: every episode of a series
        // usually comes from the same release, so it carries the same
        // constant delay.
        const SUB_OFFSET_PREFIX = 'biblioanime_sub_offset_';

        const video = document.getElementById('player');
        const loadingEl = document.getElementById('playerLoading');
        const errorEl = document.getElementById('playerError');
        const errorText = document.getElementById('playerErrorText');
        const skipIntroBtn = document.getElementById('skipIntroBtn');
        const skipOutroBtn = document.getElementById('skipOutroBtn');
        const nextOverlay = document.getElementById('nextEpOverlay');
        // Quality preference stores target resolution height (e.g. 1080, 720)
        // or -1 for Auto, rather than raw hls.levels array index which varies
        // between providers.
        let qualityPref = -1;
        let hudSettingsReady = false;
        let modeDropdown = null;
        let autoNextEnabled = true;
        let autoSkipEnabled = false;
        const SHARP_LABELS = { off: 'Off', soft: 'Soft', crisp: 'Crisp', 'a4k-fast': 'Anime4K', 'a4k-hq': 'Anime4K HQ' };
        let sharpPref = 'off';
        let sharpFsOnly = false;
        let sharpDropdownRef = null;
        let playMode = 'hls';
        let anime4kEngine = null;
        let anime4kLoading = false;
        let anime4kCorsBlocked = false;
        const anime4kCanvasEl = document.getElementById('anime4kCanvas');
        const isSafariOnly = /AppleWebKit/i.test(navigator.userAgent || '') && !/Chrome|Chromium|Edg|OPR|CriOS|FxiOS/i.test(navigator.userAgent || '');
        const isMobileDevice = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches)
            || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '');
        var lastSubRenderKey = '';
        var hasPlaybackStarted = false;
        try {
            const rawQ = parseInt(localStorage.getItem('biblioanime_quality_h') || '-1', 10);
            if (!isNaN(rawQ) && (rawQ === -1 || rawQ >= 144)) qualityPref = rawQ;
        } catch (e) {}
        let audioValue = @js($audio) === 'dub' ? 'dub' : 'sub';
        let dubAvailable = @js($dubAvailable);
        let MODE_IDS = @json(array_column($modes ?? [], 'id'));
        // Burned-in mode: '' = the standard soft-sub chain, otherwise the id
        // of a hardsub library ("animeheaven" / "id"). Only honour an explicit
        // URL ?server=... or a saved choice for THIS specific anime — never
        // carry a global burned-in choice blindly onto an anime that may not
        // have burned-in sources at all.
        let hardsubServer = '';
        try {
            const normalizeMode = function (m) {
                if ((m === 'samehadaku' || m === 'nimegami') && MODE_IDS.indexOf('id') !== -1) return 'id';
                return m;
            };
            const qs = new URLSearchParams(location.search);
            const hasRequestedMode = qs.has('server');
            const requestedMode = normalizeMode(qs.get('server') || '');
            const histEntry = (JSON.parse(localStorage.getItem(HISTORY_KEY) || '[]') || []).find(function (h) {
                return h && String(h.id) === String(ANIME.id);
            });
            const hasHistoryMode = !!(histEntry && typeof histEntry.server === 'string' && histEntry.server !== '');
            const historyMode = normalizeMode(hasHistoryMode ? histEntry.server : '');

            if (hasRequestedMode && MODE_IDS.indexOf(requestedMode) !== -1) {
                hardsubServer = requestedMode;
            } else if (hasHistoryMode && MODE_IDS.indexOf(historyMode) !== -1) {
                hardsubServer = historyMode;
            }
        } catch (e) { hardsubServer = ''; }
        // Burned-in libraries are subtitled only: never carry the mode into a
        // dub request.
        if (audioValue === 'dub') hardsubServer = '';

        // Custom pill dropdowns: button + menu panel (no native <select>).
        function setupDropdown(btnId, menuId, labelId, onPick) {
            const btn = document.getElementById(btnId);
            const menu = document.getElementById(menuId);
            const label = document.getElementById(labelId);
            function setExpanded(open) {
                if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            function setActive(value) {
                menu.querySelectorAll('.pill-option').forEach(function (opt) {
                    const active = opt.dataset.value === String(value);
                    opt.classList.toggle('is-active', active);
                    if (active && label) label.textContent = opt.textContent;
                });
                if (typeof syncHudSettingsSummary === 'function') syncHudSettingsSummary();
            }
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                document.querySelectorAll('.pill-menu').forEach(function (m) {
                    if (m !== menu) m.classList.add('hidden');
                });
                document.querySelectorAll('.pill-btn[aria-expanded="true"]').forEach(function (b) {
                    if (b !== btn) b.setAttribute('aria-expanded', 'false');
                });
                const opening = menu.classList.contains('hidden');
                menu.classList.toggle('hidden');
                setExpanded(opening);
                if (opening) {
                    menu.style.left = '0';
                    menu.style.right = 'auto';
                    const rect = menu.getBoundingClientRect();
                    if (rect.right > window.innerWidth - 12) {
                        menu.style.left = 'auto';
                        menu.style.right = '0';
                        const rect2 = menu.getBoundingClientRect();
                        if (rect2.left < 12) {
                            menu.style.right = 'auto';
                            menu.style.left = (12 - rect2.left) + 'px';
                        }
                    }
                }
            });
            document.addEventListener('click', function (e) {
                if (!menu.classList.contains('hidden') && !menu.contains(e.target)) {
                    menu.classList.add('hidden');
                    setExpanded(false);
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    menu.classList.add('hidden');
                    setExpanded(false);
                }
            });
            menu.addEventListener('click', function (e) {
                const opt = e.target.closest('.pill-option');
                if (!opt) return;
                setActive(opt.dataset.value);
                menu.classList.add('hidden');
                setExpanded(false);
                onPick(opt.dataset.value);
            });
            return { setActive: setActive, menu: menu, btn: btn, triggerPick: onPick };
        }

        // Audio (sub/dub) replaces the old server picker: the resolver always
        // chooses the source automatically, the user only picks the track.
        const AUDIO_ON = ['bg-[#0f766e]', 'text-white', 'shadow-sm'];
        const AUDIO_OFF = ['text-[#4c5b54]', 'hover:text-[#0f766e]'];

        function paintAudioButtons() {
            const subBtn = document.getElementById('audioSubBtn');
            const dubBtn = document.getElementById('audioDubBtn');
            if (!subBtn || !dubBtn) return;
            const active = audioValue === 'dub' ? dubBtn : subBtn;
            const idle = audioValue === 'dub' ? subBtn : dubBtn;
            active.classList.remove.apply(active.classList, AUDIO_OFF);
            active.classList.add.apply(active.classList, AUDIO_ON);
            idle.classList.remove.apply(idle.classList, AUDIO_ON);
            idle.classList.add.apply(idle.classList, AUDIO_OFF);
            dubBtn.disabled = !dubAvailable && audioValue !== 'dub';
            dubBtn.title = dubBtn.disabled ? 'Dub is not available for this title' : '';
            // Burned-in copies only exist for the subtitled release.
            const modeBtn = document.getElementById('modeBtn');
            if (modeBtn) {
                const burnedInDisabled = audioValue === 'dub';
                modeBtn.disabled = burnedInDisabled;
                modeBtn.title = burnedInDisabled
                    ? 'Burned-in copies are subtitled only'
                    : 'Standard uses the soft-sub tracks. Burned-in plays a copy with the subtitles already inside the video.';
            }
        }

        function pickAudio(next) {
            if (next === audioValue) return;
            if (next === 'dub' && !dubAvailable) return;
            audioValue = next;
            if (next === 'dub' && hardsubServer) setHardsubServer('');
            try { localStorage.setItem('biblioanime_audio', next); } catch (e) {}
            paintAudioButtons();
            goToAudio();
        }

        // Switching audio means switching episode ids (providers expose
        // separate sub/dub entries), so keep the episode number AND current
        // playback timestamp when reloading with the matching id.
        async function goToAudio() {
            const initialSec = Math.max(watchedSeconds(), (!resumeApplied && URL_T > 0) ? URL_T : 0);
            saveProgress(false);
            try {
                const res = await fetch(EPISODES_URL + '?audio=' + encodeURIComponent(audioValue));
                const data = await res.json();
                const eps = data.episodes || [];
                const match = eps.find(function (ep) { return Number(ep.number) === Number(EPISODE_NUMBER); });
                if (!match) {
                    showError((audioValue === 'dub' ? 'Dub' : 'Sub') + ' is not available for this episode.');
                    audioValue = audioValue === 'dub' ? 'sub' : 'dub';
                    paintAudioButtons();
                    return;
                }
                const liveSec = Math.max(initialSec, watchedSeconds());
                const tParam = liveSec > 0 ? '&t=' + liveSec : '';
                location.href = '/anime/' + ANIME.id + '/watch?ep=' + encodeURIComponent(match.id) + '&n=' + match.number + '&audio=' + audioValue + tParam;
            } catch (e) {
                showError('Failed to load the ' + (audioValue === 'dub' ? 'Dub' : 'Sub') + '.');
            }
        }

        const audioSubBtn = document.getElementById('audioSubBtn');
        const audioDubBtn = document.getElementById('audioDubBtn');
        if (audioSubBtn) audioSubBtn.addEventListener('click', function () { pickAudio('sub'); });
        if (audioDubBtn) audioDubBtn.addEventListener('click', function () { pickAudio('dub'); });
        paintAudioButtons();
        let mp4Qualities = [];
        let activeMp4Idx = 0;
        let activeMp4FallbackUrl = null;
        let mp4FallbackUsed = false;
        let pendingMp4Switch = null;

        function rebuildMp4QualityMenu(activeIndex) {
            const qLabelEl = document.getElementById('qualityBtnLabel');
            if (mp4Qualities.length > 1) {
                const menu = qualityDropdown.menu;
                menu.innerHTML = '';
                mp4Qualities.forEach(function (q, idx) {
                    const opt = document.createElement('button');
                    opt.type = 'button';
                    opt.className = 'pill-option';
                    opt.dataset.value = String(idx);
                    opt.textContent = q.quality && q.quality.toLowerCase() !== 'auto' ? q.quality : ('Source ' + (idx + 1));
                    menu.appendChild(opt);
                });
                qualityDropdown.btn.disabled = false;
                qualityDropdown.btn.title = '';
                const safeIdx = Math.max(0, Math.min(activeIndex, mp4Qualities.length - 1));
                activeMp4Idx = safeIdx;
                qualityDropdown.setActive(safeIdx);
            } else {
                qualityDropdown.menu.innerHTML = '';
                qualityDropdown.btn.disabled = true;
                qualityDropdown.btn.title = 'This source is a single file';
                activeMp4Idx = 0;
                const only = mp4Qualities[0];
                if (qLabelEl) {
                    qLabelEl.textContent = (only && only.quality && String(only.quality).toLowerCase() !== 'auto')
                        ? String(only.quality)
                        : 'Source';
                }
            }
        }

        function rollbackMp4QualitySwitch(reasonText) {
            if (!pendingMp4Switch) return false;
            const sw = pendingMp4Switch;
            pendingMp4Switch = null;
            mp4Failed = false;

            const failedQualityLabel = (mp4Qualities[sw.targetIdx] && mp4Qualities[sw.targetIdx].quality) || 'Selected quality';
            // Remove the broken quality option so the user cannot hit it again.
            mp4Qualities = mp4Qualities.filter(function (_, i) { return i !== sw.targetIdx; });
            const newPrevIdx = mp4Qualities.findIndex(function (q) { return q && q.url === sw.prevUrl; });
            const restoredIdx = newPrevIdx >= 0 ? newPrevIdx : 0;
            const restored = mp4Qualities[restoredIdx];
            rebuildMp4QualityMenu(restoredIdx);

            if (!restored || !restored.url) {
                return false;
            }

            const noticeEl = document.getElementById('modeNotice');
            if (noticeEl) {
                noticeEl.textContent = reasonText || (failedQualityLabel + ' is unavailable on this server — switched back to ' + (restored.quality || 'previous quality') + '.');
                noticeEl.classList.remove('hidden');
                setTimeout(function () {
                    if (noticeEl.textContent && noticeEl.textContent.indexOf('switched back to') !== -1) {
                        noticeEl.classList.add('hidden');
                    }
                }, 5000);
            }

            video.src = restored.url;
            video.addEventListener('loadedmetadata', function () {
                if (sw.resumeTime > 0 && video.duration && isFinite(video.duration)) {
                    try { video.currentTime = Math.min(sw.resumeTime, Math.max(0, video.duration - 0.5)); } catch (e) {}
                }
                loadingEl.style.display = 'none';
                if (sw.shouldPlay) video.play().catch(function () {});
            }, { once: true });
            video.load();
            return true;
        }

        const qualityDropdown = setupDropdown('qualityBtn', 'qualityMenu', 'qualityBtnLabel', function (v) {
            if (playMode === 'mp4') {
                const idx = parseInt(v, 10);
                const chosen = (!isNaN(idx) && mp4Qualities[idx]) ? mp4Qualities[idx] : null;
                if (!chosen || !chosen.url || video.src === chosen.url) return;
                const prevUrl = video.currentSrc || video.src || (mp4Qualities[activeMp4Idx] && mp4Qualities[activeMp4Idx].url) || '';
                const resumeTime = (video.currentTime && isFinite(video.currentTime)) ? video.currentTime : 0;
                const shouldPlay = !video.paused && !video.ended;
                pendingMp4Switch = {
                    prevIdx: activeMp4Idx,
                    prevUrl: prevUrl,
                    targetIdx: idx,
                    fallbackUrl: chosen.fallbackUrl || null,
                    resumeTime: resumeTime,
                    shouldPlay: shouldPlay,
                };
                activeMp4FallbackUrl = chosen.fallbackUrl || null;
                mp4FallbackUsed = false;
                mp4Failed = false;
                loadingEl.style.display = 'flex';
                if (isCorsSafeMp4Url(chosen.url)) {
                    video.setAttribute('crossorigin', 'anonymous');
                } else {
                    video.removeAttribute('crossorigin');
                }
                video.src = chosen.url;
                video.addEventListener('loadedmetadata', function () {
                    if (video.duration && isFinite(video.duration) && video.duration <= 15) {
                        // Handled by global loadedmetadata decoy rollback below.
                        return;
                    }
                    if (pendingMp4Switch && pendingMp4Switch.targetIdx === idx) {
                        activeMp4Idx = idx;
                        pendingMp4Switch = null;
                    }
                    if (resumeTime > 0 && video.duration && isFinite(video.duration)) {
                        try { video.currentTime = Math.min(resumeTime, Math.max(0, video.duration - 0.5)); } catch (e) {}
                    }
                    loadingEl.style.display = 'none';
                    if (shouldPlay) video.play().catch(function () {});
                }, { once: true });
                video.load();
                return;
            }
            const lvlIdx = parseInt(v, 10);
            if (isNaN(lvlIdx) || lvlIdx < 0) {
                qualityPref = -1;
                try { localStorage.setItem('biblioanime_quality_h', '-1'); } catch (e) {}
                if (hls) hls.currentLevel = -1;
            } else {
                const pickedHeight = (hls && hls.levels && hls.levels[lvlIdx] && hls.levels[lvlIdx].height) ? hls.levels[lvlIdx].height : -1;
                qualityPref = pickedHeight;
                try { localStorage.setItem('biblioanime_quality_h', String(pickedHeight)); } catch (e) {}
                if (hls) hls.currentLevel = lvlIdx;
            }
        });
        const subtitleDropdown = setupDropdown('subtitleBtn', 'subtitleMenu', 'subtitleBtnLabel', function (v) {
            applySubtitle(parseInt(v, 10));
        });

        // Real-time anime upscaler: lazy WebGL Anime4K + SVG Unsharp Mask fallback
        function sharpDisplayText() {
            const base = SHARP_LABELS[sharpPref] || 'Off';
            return (sharpPref !== 'off' && sharpFsOnly) ? (base + ' · FS') : base;
        }

        function setSvgSharpClass(mode) {
            if (!video) return;
            video.classList.remove(
                'video-sharp-soft', 'video-sharp-crisp', 'video-sharp-vivid',
                'video-sharp-soft-lite', 'video-sharp-crisp-lite', 'video-sharp-vivid-lite'
            );
            if (mode === 'soft' || mode === 'crisp' || mode === 'vivid') {
                video.classList.add('video-sharp-' + mode + ((isSafariOnly || isMobileDevice) ? '-lite' : ''));
            }
        }

        function setAnime4kActiveClass(active) {
            const wrap = document.getElementById('playerWrap');
            if (wrap) wrap.classList.toggle('a4k-active', !!active);
        }

        function stopAnime4k() {
            if (anime4kEngine) {
                try { anime4kEngine.stop(); } catch (e) {}
            }
            setAnime4kActiveClass(false);
        }

        function applyVideoSharpness() {
            if (!video) return;
            const inFs = !!(document.fullscreenElement || document.webkitFullscreenElement);
            const inPip = !!document.pictureInPictureElement;
            const effective = (playMode !== 'embed' && !inPip && sharpPref !== 'off' && (!sharpFsOnly || inFs)) ? sharpPref : 'off';

            if (effective === 'a4k-fast' || effective === 'a4k-hq') {
                const a4kMode = effective === 'a4k-hq' ? 'hq' : 'fast';
                const fallbackSvg = effective === 'a4k-hq' ? 'vivid' : 'crisp';

                if (anime4kCorsBlocked || !anime4kCanvasEl || typeof window.loadAnime4K !== 'function') {
                    stopAnime4k();
                    setSvgSharpClass(fallbackSvg);
                } else {
                    setSvgSharpClass('off');
                    const bootEngine = function (EngineClass) {
                        // Re-verify preference didn't change while lazy chunk loaded
                        const curInFs = !!(document.fullscreenElement || document.webkitFullscreenElement);
                        const stillA4k = playMode !== 'embed' && !document.pictureInPictureElement
                            && (sharpPref === 'a4k-fast' || sharpPref === 'a4k-hq')
                            && (!sharpFsOnly || curInFs);
                        if (!stillA4k) {
                            stopAnime4k();
                            return;
                        }
                        const targetPreset = sharpPref === 'a4k-hq' ? 'hq' : 'fast';
                        if (!anime4kEngine) {
                            anime4kEngine = new EngineClass(video, anime4kCanvasEl, {
                                onActiveChange: function (active) {
                                    setAnime4kActiveClass(active);
                                },
                                onFallback: function (reason) {
                                    if (reason === 'cors') anime4kCorsBlocked = true;
                                    setAnime4kActiveClass(false);
                                    if (reason === 'perf') {
                                        setSvgSharpClass('soft');
                                        if (typeof showHudFeedback === 'function') {
                                            showHudFeedback('zap', 'Smooth mode enabled');
                                        }
                                    } else if (sharpPref === 'a4k-fast' || sharpPref === 'a4k-hq') {
                                        setSvgSharpClass(sharpPref === 'a4k-hq' ? 'vivid' : 'crisp');
                                    }
                                },
                            });
                        }
                        anime4kEngine.start(targetPreset);
                    };

                    if (anime4kEngine) {
                        anime4kEngine.start(a4kMode);
                    } else if (!anime4kLoading) {
                        anime4kLoading = true;
                        window.loadAnime4K().then(function (mod) {
                            anime4kLoading = false;
                            if (mod && typeof mod.Anime4KEngine === 'function') {
                                bootEngine(mod.Anime4KEngine);
                            } else {
                                setSvgSharpClass(fallbackSvg);
                            }
                        }).catch(function () {
                            anime4kLoading = false;
                            setSvgSharpClass(fallbackSvg);
                        });
                    }
                }
            } else {
                stopAnime4k();
                setSvgSharpClass(effective);
            }

            const lbl = document.getElementById('sharpBtnLabel');
            if (lbl) lbl.textContent = sharpDisplayText();
            const fsBtn = document.getElementById('sharpFsToggleBtn');
            if (fsBtn) {
                fsBtn.setAttribute('aria-checked', sharpFsOnly ? 'true' : 'false');
                const sw = fsBtn.querySelector('.sharp-fs-switch');
                if (sw) sw.classList.toggle('is-on', sharpFsOnly);
            }
            if (typeof syncHudSettingsSummary === 'function') syncHudSettingsSummary();
        }

        function setSharpPref(next, announce) {
            if (next === 'vivid') next = 'a4k-fast';
            if (next !== 'off' && next !== 'soft' && next !== 'crisp' && next !== 'a4k-fast' && next !== 'a4k-hq') return;
            sharpPref = next;
            try { localStorage.setItem('biblioanime_sharp', sharpPref); } catch (e) {}
            if (sharpDropdownRef) sharpDropdownRef.setActive(sharpPref);
            applyVideoSharpness();
            if (announce && typeof showHudFeedback === 'function') {
                showHudFeedback('sliders-horizontal', 'Sharpness: ' + sharpDisplayText());
            }
        }

        function setSharpFsOnly(on) {
            sharpFsOnly = !!on;
            try { localStorage.setItem('biblioanime_sharp_fs', sharpFsOnly ? '1' : '0'); } catch (e) {}
            applyVideoSharpness();
        }

        (function () {
            try {
                let sp = localStorage.getItem('biblioanime_sharp');
                if (sp === 'vivid') sp = 'a4k-fast';
                if (sp === 'off' || sp === 'soft' || sp === 'crisp' || sp === 'a4k-fast' || sp === 'a4k-hq') sharpPref = sp;
                if (localStorage.getItem('biblioanime_sharp_fs') === '1') sharpFsOnly = true;
            } catch (e) {}

            if (document.getElementById('sharpBtn')) {
                sharpDropdownRef = setupDropdown('sharpBtn', 'sharpMenu', 'sharpBtnLabel', function (v) {
                    setSharpPref(v, false);
                });
                sharpDropdownRef.setActive(sharpPref);
            }
            const sharpFsBtn = document.getElementById('sharpFsToggleBtn');
            if (sharpFsBtn) {
                sharpFsBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    setSharpFsOnly(!sharpFsOnly);
                });
            }
            applyVideoSharpness();
        })();

        // Subtitle visual style & size preferences (persisted in localStorage)
        const SUB_STYLE_LABELS = { clean: 'Clean', yellow: 'Yellow', box: 'Box' };
        let subStylePref = 'clean';
        let subSizePref = 'md';
        let subStyleDropdownRef = null;
        let isHardSubActive = false;

        function paintSubAppearance() {
            const subOverlayEl = document.getElementById('subOverlay');
            [video, subOverlayEl].forEach(function (target) {
                if (!target) return;
                target.classList.remove('sub-style-clean', 'sub-style-yellow', 'sub-style-box', 'sub-size-sm', 'sub-size-md', 'sub-size-lg');
                target.classList.add('sub-style-' + subStylePref, 'sub-size-' + subSizePref);
            });
            const lbl = document.getElementById('subStyleBtnLabel');
            if (lbl) lbl.textContent = SUB_STYLE_LABELS[subStylePref] || 'Clean';
            document.querySelectorAll('#subStyleMenu .sub-size-btn').forEach(function (btn) {
                const active = btn.dataset.size === subSizePref;
                btn.classList.toggle('bg-[#0f766e]', active);
                btn.classList.toggle('text-white', active);
                btn.classList.toggle('hover:bg-[#115e59]', active);
                btn.classList.toggle('text-[#4c5b54]', !active);
                btn.classList.toggle('hover:bg-[#f6f1e8]', !active);
                btn.classList.toggle('hover:text-[#172a37]', !active);
            });
            if (typeof syncHudSettingsSummary === 'function') syncHudSettingsSummary();
        }

        function setSubStylePref(next) {
            if (next !== 'clean' && next !== 'yellow' && next !== 'box') return;
            subStylePref = next;
            try { localStorage.setItem('biblioanime_sub_style', subStylePref); } catch (e) {}
            if (subStyleDropdownRef) subStyleDropdownRef.setActive(subStylePref);
            paintSubAppearance();
        }

        function setSubSizePref(next) {
            if (next !== 'sm' && next !== 'md' && next !== 'lg') return;
            subSizePref = next;
            try { localStorage.setItem('biblioanime_sub_size', subSizePref); } catch (e) {}
            paintSubAppearance();
        }

        (function () {
            try {
                const s = localStorage.getItem('biblioanime_sub_style');
                if (s === 'clean' || s === 'yellow' || s === 'box') subStylePref = s;
                const sz = localStorage.getItem('biblioanime_sub_size');
                if (sz === 'sm' || sz === 'md' || sz === 'lg') subSizePref = sz;
            } catch (e) {}

            subStyleDropdownRef = setupDropdown('subStyleBtn', 'subStyleMenu', 'subStyleBtnLabel', function (v) {
                setSubStylePref(v);
            });
            subStyleDropdownRef.setActive(subStylePref);

            document.querySelectorAll('#subStyleMenu .sub-size-btn').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    setSubSizePref(btn.dataset.size);
                });
            });

            paintSubAppearance();
        })();

        // Hide Style & Timing Sync controls when a Burned-in video is playing so
        // viewers never see inactive controls that have no effect on the video.
        function setBurnedInUiState(isHardSub, lang) {
            isHardSubActive = !!isHardSub;
            const styleWrap = document.getElementById('subStyleWrap');
            const syncWrap = document.getElementById('subSyncWrap');
            const syncDivider = document.getElementById('subSyncDivider');
            const burnedNote = document.getElementById('subBurnedInNote');

            if (styleWrap) styleWrap.classList.toggle('!hidden', isHardSubActive);
            if (syncWrap) syncWrap.classList.toggle('!hidden', isHardSubActive);
            if (syncDivider) syncDivider.classList.toggle('!hidden', isHardSubActive);
            if (burnedNote) {
                burnedNote.classList.toggle('hidden', !isHardSubActive);
                if (isHardSubActive) {
                    burnedNote.textContent = (lang === 'id' ? 'Indonesian' : (lang === 'en' ? 'English' : 'Hard'))
                        + ' subtitles are burned into this video.';
                }
            }

            if (isHardSubActive) {
                subtitleDropdown.btn.disabled = true;
                subtitleDropdown.btn.title = 'Subtitles are built into this video';
                const subLabel = document.getElementById('subtitleBtnLabel');
                if (subLabel) subLabel.textContent = burnedInLabel(lang);
            } else {
                subtitleDropdown.btn.disabled = false;
                subtitleDropdown.btn.title = '';
            }
            if (typeof syncHudSettingsSummary === 'function') syncHudSettingsSummary();
        }

        // "Mode" swaps between the soft-sub chain and a burned-in copy.
        // The choice lives in the URL and in localStorage so episode links,
        // refreshes and later visits keep it.
        function rememberModeInUrl() {
            try {
                const url = new URL(location.href);
                if (hardsubServer) url.searchParams.set('server', hardsubServer);
                else url.searchParams.delete('server');
                history.replaceState(null, '', url);
            } catch (e) {}
        }

        function setHardsubServer(value) {
            hardsubServer = MODE_IDS.indexOf(value) !== -1 ? value : '';
            if (typeof invalidatePrefetch === 'function') invalidatePrefetch();
            if (modeDropdown) modeDropdown.setActive(hardsubServer);
            try { localStorage.setItem('biblioanime_mode', hardsubServer); } catch (e) {}
            rememberModeInUrl();
            refreshEpisodeLinks();
            if (typeof saveProgress === 'function') saveProgress(false);
        }

        function showModeNotice(lang, debug) {
            const el = document.getElementById('modeNotice');
            if (!el) return;
            const name = lang === 'id' ? 'Indonesian' : 'English';
            let text = 'Burned-in ' + name
                + ' subtitles are not available for this episode — playing the standard stream instead.';
            if (debug && typeof debug === 'object') {
                const parts = Object.entries(debug).map(function (kv) { return kv[0] + ':' + kv[1]; });
                if (parts.length) {
                    text += ' (' + parts.join(', ') + ')';
                    try { console.warn('[BiblioAnime] hardsub fallback:', debug); } catch (e) {}
                }
            }
            el.textContent = text;
            el.classList.remove('hidden');
        }

        function hideModeNotice() {
            const el = document.getElementById('modeNotice');
            if (el) el.classList.add('hidden');
        }

        function burnedInLabel(lang) {
            if (lang === 'id') return 'Burned-in · ID';
            if (lang === 'en') return 'Burned-in · EN';
            return 'Burned-in';
        }

        if (document.getElementById('modeBtn')) {
            modeDropdown = setupDropdown('modeBtn', 'modeMenu', 'modeBtnLabel', function (v) {
                const next = MODE_IDS.indexOf(v) !== -1 ? v : '';
                if (next === hardsubServer) return;
                setHardsubServer(next);
                hideModeNotice();
                if (playMode === 'mp4' || playMode === 'embed') {
                    try { video.pause(); } catch (e) {}
                }
                loadStream();
            });
            modeDropdown.setActive(hardsubServer);
            if (hardsubServer) rememberModeInUrl();
        }

        let failedModesForEp = {};
        let modesFetchSeq = 0;
        let modesLoadedForEp = null;

        function removeFailedModeOption(failedLang) {
            const failedId = failedLang === 'id' ? 'id' : (failedLang === 'en' ? 'animeheaven' : hardsubServer);
            if (failedId) {
                failedModesForEp[failedId] = true;
                MODE_IDS = MODE_IDS.filter(function (id) { return id !== failedId; });
                if (modeDropdown && modeDropdown.menu) {
                    const opt = modeDropdown.menu.querySelector('.pill-option[data-value="' + failedId + '"]');
                    if (opt) opt.remove();
                }
            }
            if (hardsubServer && MODE_IDS.indexOf(hardsubServer) === -1) {
                hardsubServer = '';
                if (modeDropdown) modeDropdown.setActive('');
                rememberModeInUrl();
                refreshEpisodeLinks();
                if (typeof saveProgress === 'function') saveProgress(false);
            }
            const remaining = modeDropdown && modeDropdown.menu ? modeDropdown.menu.querySelectorAll('.pill-option').length : MODE_IDS.length;
            if (remaining <= 1) {
                const modeWrap = document.getElementById('modeWrap');
                const modeDivider = document.getElementById('modeDivider');
                if (modeWrap) {
                    modeWrap.classList.add('hidden');
                    modeWrap.classList.remove('flex');
                }
                if (modeDivider) {
                    modeDivider.classList.add('hidden');
                    modeDivider.classList.remove('sm:block');
                }
            }
            if (typeof syncHudSettingsSummary === 'function') syncHudSettingsSummary();
        }

        // Probe which Burned-in modes actually exist for this anime + episode.
        // Keeps the Mode pill hidden when only Standard exists, so viewers are
        // never shown dead Burned-in options that disappoint when clicked.
        async function loadAvailableModes(force) {
            const modeWrap = document.getElementById('modeWrap');
            const modeDivider = document.getElementById('modeDivider');
            if (!modeWrap || !modeDropdown || audioValue === 'dub') return;
            const targetEp = EPISODE_NUMBER;
            if (!force && modesLoadedForEp === targetEp) return;
            const reqSeq = ++modesFetchSeq;
            modesLoadedForEp = targetEp;
            try {
                const res = await fetch(MODES_URL + '?n=' + encodeURIComponent(targetEp) + '&v=5');
                if (!res.ok) {
                    if (modesLoadedForEp === targetEp) modesLoadedForEp = null;
                    return;
                }
                if (reqSeq !== modesFetchSeq || targetEp !== EPISODE_NUMBER) return;
                const data = await res.json();
                if (reqSeq !== modesFetchSeq || targetEp !== EPISODE_NUMBER) return;
                const rawModes = Array.isArray(data.modes) ? data.modes : [];
                const modes = rawModes.filter(function (m) {
                    const id = (m && m.id) || '';
                    return !id || !failedModesForEp[id];
                });
                if (modes.length <= 1) {
                    MODE_IDS = [''];
                    if (hardsubServer) {
                        hardsubServer = '';
                        modeDropdown.setActive('');
                        rememberModeInUrl();
                        refreshEpisodeLinks();
                    }
                    modeWrap.classList.add('hidden');
                    modeWrap.classList.remove('flex');
                    if (modeDivider) {
                        modeDivider.classList.add('hidden');
                        modeDivider.classList.remove('sm:block');
                    }
                    if (typeof syncHudSettingsSummary === 'function') syncHudSettingsSummary();
                    return;
                }
                MODE_IDS = modes.map(function (m) { return m.id || ''; });
                const menu = modeDropdown.menu;
                menu.innerHTML = '';
                modes.forEach(function (m) {
                    const opt = document.createElement('button');
                    opt.type = 'button';
                    opt.className = 'pill-option';
                    opt.dataset.value = m.id || '';
                    opt.textContent = m.label || 'Standard';
                    menu.appendChild(opt);
                });
                if (MODE_IDS.indexOf(hardsubServer) === -1) {
                    hardsubServer = '';
                    rememberModeInUrl();
                    refreshEpisodeLinks();
                }
                modeDropdown.setActive(hardsubServer);
                modeWrap.classList.remove('hidden');
                modeWrap.classList.add('flex');
                if (modeDivider) {
                    modeDivider.classList.add('sm:block');
                }
                if (typeof syncHudSettingsSummary === 'function') syncHudSettingsSummary();
            } catch (e) {
                if (modesLoadedForEp === targetEp) modesLoadedForEp = null;
            }
        }

        function streamUrlFor(epId, epNumber) {
            let url = STREAM_BASE_URL
                + '?ep=' + encodeURIComponent(epId)
                + '&n=' + encodeURIComponent(epNumber)
                + '&v=2'
                + (ANIME.title ? '&title=' + encodeURIComponent(ANIME.title) : '');
            if (hardsubServer) {
                url += '&server=' + encodeURIComponent(hardsubServer);
            }
            return url;
        }

        function streamUrl() {
            return streamUrlFor(EPISODE_ID, EPISODE_NUMBER);
        }

        function watchHref(epId, number, audio) {
            return '/anime/' + ANIME.id + '/watch?ep=' + encodeURIComponent(epId)
                + '&n=' + number + '&audio=' + encodeURIComponent(audio)
                + (hardsubServer ? '&server=' + encodeURIComponent(hardsubServer) : '');
        }

        // The episode list is built once; keep its links in sync with the
        // current version so switching to a burned-in copy sticks.
        function refreshEpisodeLinks() {
            document.querySelectorAll('[data-ep-id]').forEach(function (a) {
                const audio = a.dataset.epAudio || audioValue;
                a.href = watchHref(a.dataset.epId, a.dataset.epN, audio);
            });
            // Auto-next reads this once when the list loads; keep it in sync
            // with the current mode too.
            const nextBtn = document.getElementById('nextEpBtn');
            if (nextBtn && !nextBtn.classList.contains('hidden')) nextEpisodeUrl = nextBtn.href;
        }

        let hls = null;
        let intro = null;
        let outro = null;
        let skipTimesLoaded = false;
        let nextEpisodeUrl = null;
        let autoNextDone = false;
        let subOffset = readSubOffset();
        let lastSavedAt = 0;
        let resumeApplied = false;
        let resumeOverride = 0;
        // 'hls' (our own player, real timeline) or 'embed' (third-party
        // iframe, timeline not readable from JS). For embeds the elapsed
        // watch time is counted locally so history still gets seconds,
        // minutes and hours instead of being skipped entirely.
        let embedWatchSeconds = 0;
        let embedClock = null;
        // Guards the MP4 error fallback so one dead file never reloads twice.
        let mp4Failed = false;

        function readHistory() {
            try { return JSON.parse(localStorage.getItem(HISTORY_KEY) || '[]'); } catch (e) { return []; }
        }

        function watchedSeconds() {
            return playMode === 'embed'
                ? Math.floor(embedWatchSeconds || 0)
                : Math.floor(video.currentTime || 0);
        }

        function watchedDuration() {
            if (playMode !== 'embed' && video.duration && !isNaN(video.duration) && video.duration > 0) {
                return Math.floor(video.duration);
            }
            return Math.floor(ANIME.durationSec || 0);
        }

        var lastSyncedAnimeKey = '';
        var lastSyncedAnimePos = -1;

        function saveProgress(finished, opts) {
            const duration = watchedDuration();
            let position = finished ? duration : watchedSeconds();
            if (!position && !duration) {
                // Nothing meaningful yet, but still record the episode so
                // "last watched" appears the moment the page opens.
                position = 0;
            }

            const previous = readHistory().find(h => h && String(h.id) === String(ANIME.id));
            const isInit = !!(opts && opts.onInit);
            const isPause = !!(opts && opts.onPause);
            const isSwitch = !!(opts && opts.onSwitch);
            const isKeepalive = !!(opts && opts.keepalive);

            // Never overwrite updatedAt on initial open of the same episode before playback
            // starts: otherwise a stale device tab would beat a newer cloud timestamp from
            // another device when hydrateAccount() merges.
            if (isInit && !finished && previous
                && String(previous.episodeId) === String(EPISODE_ID)
                && URL_T <= 0) {
                const initPos = Math.max(0, Math.floor(Number(previous.positionSec) || 0));
                lastSyncedAnimeKey = EPISODE_ID + ':0:' + (hardsubServer || '') + ':' + (audioValue || 'sub');
                lastSyncedAnimePos = initPos;
                return;
            }

            // Never let an early page-load save rewind a real position:
            // storedResume() reads this same entry right before playback.
            if (!finished && previous && String(previous.episodeId) === String(EPISODE_ID)
                && Number(previous.positionSec) > position + 5
                && Number(previous.durationSec) > 0
                && Number(previous.positionSec) < Number(previous.durationSec) - 30) {
                position = Number(previous.positionSec);
            }

            const pos = Math.max(0, Math.floor(position));
            const entry = {
                id: String(ANIME.id),
                title: ANIME.title,
                coverUrl: ANIME.coverUrl,
                bannerUrl: ANIME.bannerUrl,
                episodeId: EPISODE_ID,
                episodeNumber: EPISODE_NUMBER,
                positionSec: pos,
                durationSec: Math.max(0, duration),
                server: hardsubServer || '',
                audio: audioValue || 'sub',
                finished: !!finished,
                updatedAt: Date.now(),
                watchedAt: new Date().toISOString(),
            };
            let list = readHistory().filter(h => h && String(h.id) !== String(ANIME.id));
            list.unshift(entry);
            list = list.slice(0, 30);
            try { localStorage.setItem(HISTORY_KEY, JSON.stringify(list)); } catch (e) {}
            const nowMs = Date.now();
            if (finished || (duration > 60 && position / duration >= 0.85)) {
                markEpisodeWatched(EPISODE_NUMBER);
            }

            const syncKey = EPISODE_ID + ':' + (finished ? '1' : '0') + ':' + (hardsubServer || '') + ':' + (audioValue || 'sub');
            const keyChanged = syncKey !== lastSyncedAnimeKey;
            const posDelta = lastSyncedAnimePos < 0 ? pos : Math.abs(pos - lastSyncedAnimePos);

            let shouldEmit = false;
            let detail = { kind: 'anime_history', mode: 'merge' };

            if (finished) {
                shouldEmit = true;
                detail.immediate = true;
            } else if (isKeepalive) {
                if (keyChanged || posDelta >= 3 || (hasPlaybackStarted && pos > 0 && lastSyncedAnimePos < 0)) {
                    shouldEmit = true;
                    detail.keepalive = true;
                }
            } else if (isSwitch) {
                shouldEmit = true;
                detail.fast = true;
            } else if (isInit) {
                if (!previous || String(previous.episodeId) !== String(EPISODE_ID)) {
                    shouldEmit = true;
                    detail.fast = true;
                } else {
                    lastSyncedAnimeKey = syncKey;
                    lastSyncedAnimePos = pos;
                    window._biblioLastAnimeSyncEmit = nowMs;
                }
            } else if (isPause) {
                if (keyChanged || posDelta >= 5) {
                    shouldEmit = true;
                    detail.fast = true;
                }
            } else if ((!window._biblioLastAnimeSyncEmit || (nowMs - window._biblioLastAnimeSyncEmit) >= 45000)
                && (keyChanged || posDelta >= 15)) {
                shouldEmit = true;
            }

            if (shouldEmit) {
                window._biblioLastAnimeSyncEmit = nowMs;
                lastSyncedAnimeKey = syncKey;
                lastSyncedAnimePos = pos;
                window.dispatchEvent(new CustomEvent('biblio:library-changed', { detail }));
            }
        }

        // Embed pages never fire timeupdate on our <video>, so count the
        // seconds ourselves while the tab is actually visible. Persisting
        // every few seconds keeps the entry current even if the tab is
        // closed without a final event.
        function startEmbedClock() {
            stopEmbedClock();
            embedWatchSeconds = 0;
            embedClock = setInterval(function () {
                if (document.hidden) return;
                embedWatchSeconds++;
                if (embedWatchSeconds >= 5) hasPlaybackStarted = true;
                if (embedWatchSeconds % 5 === 0) saveProgress(false);
            }, 1000);
        }

        function stopEmbedClock() {
            if (embedClock) {
                clearInterval(embedClock);
                embedClock = null;
            }
        }

        function storedResume() {
            if (resumeOverride > 0) return resumeOverride;
            if (URL_T > 0) return URL_T;
            const entry = readHistory().find(h => h && String(h.id) === String(ANIME.id) && String(h.episodeId) === String(EPISODE_ID));
            if (entry && entry.positionSec > 10 && entry.durationSec && entry.positionSec < entry.durationSec - 30) {
                return Math.max(0, entry.positionSec - 5);
            }
            return 0;
        }

        function showError(msg) {
            loadingEl.style.display = 'none';
            errorText.textContent = msg || 'Stream is not available for this episode. Try another server.';
            errorEl.style.display = 'flex';
            const retry = document.getElementById('retryBtn');
            const backup = document.getElementById('embedBtn');
            const back = document.getElementById('backToAnimeBtn');
            if (retry) retry.classList.remove('hidden');
            if (backup) backup.classList.remove('hidden');
            if (back) back.classList.add('hidden');
        }

        // Terminal state: the backend confirmed NO provider carries this
        // title. Offering "try another server" here would just loop forever,
        // so send the visitor back to the detail page instead.
        function showUnavailable(msg) {
            loadingEl.style.display = 'none';
            errorText.textContent = msg || 'This title has no video source on any provider.';
            errorEl.style.display = 'flex';
            const retry = document.getElementById('retryBtn');
            const backup = document.getElementById('embedBtn');
            const back = document.getElementById('backToAnimeBtn');
            if (retry) retry.classList.add('hidden');
            if (backup) backup.classList.add('hidden');
            if (back) back.classList.remove('hidden');
        }

        function hideOverlays() {
            errorEl.style.display = 'none';
            loadingEl.style.display = 'flex';
        }

        function langCode(sub, idx) {
            const raw = (sub.lang || '').toLowerCase();
            if (raw.indexOf('indo') === 0 || raw === 'id' || raw === 'id-auto') return 'id';
            if (raw.indexOf('eng') === 0 || raw === 'en') return 'en';
            return raw.slice(0, 2) || ('s' + idx);
        }

        // Some providers mistag almost every subtitle as srclang "en" while
        // the human label still says what it really is ("Arabic", "Chinese",
        // "Thai", "Indonesian", ...). The label is far more trustworthy than
        // the srclang attribute, so the label is the ONLY source we trust
        // whenever it contains text. An unrecognised label is treated as
        // "unknown" instead of falling back to the provider tag, because that
        // tag is exactly what made a Chinese track look like English.
        function languageFromLabel(label) {
            const l = String(label || '').trim().toLowerCase();
            if (!l) return null;
            if (/^english\b|^eng$|^en$/.test(l)) return 'en';
            if (/^indonesian\b|^bahasa\s+indonesia\b|^indonesia\b|^indo$|^ind$|^id$/.test(l)) return 'id';
            if (/^arabic\b|^ara$|^ar$/.test(l)) return 'ar';
            if (/^chinese\b|^mandarin\b|^cantonese\b|^zho$|^chi$|^zh$/.test(l)) return 'zh';
            if (/^japanese\b|^jpn$|^jp$|^ja$/.test(l)) return 'ja';
            if (/^korean\b|^kor$|^ko$/.test(l)) return 'ko';
            if (/^thai\b|^tha$|^th$/.test(l)) return 'th';
            if (/^french\b|^fra$|^fre$|^fr$/.test(l)) return 'fr';
            if (/^german\b|^deu$|^ger$|^de$/.test(l)) return 'de';
            if (/^italian\b|^ita$|^it$/.test(l)) return 'it';
            if (/^portuguese\b|^por$|^pt$/.test(l)) return 'pt';
            if (/^russian\b|^rus$|^ru$/.test(l)) return 'ru';
            if (/^spanish\b|^spa$|^es$/.test(l)) return 'es';
            if (/^vietnamese\b|^vie$|^vi$/.test(l)) return 'vi';
            if (/^bengali\b|^ben$|^bn$/.test(l)) return 'bn';
            if (/^persian\b|^farsi\b|^fas$|^fa$/.test(l)) return 'fa';
            if (/^turkish\b|^tur$|^tr$/.test(l)) return 'tr';
            if (/^polish\b|^pol$|^pl$/.test(l)) return 'pl';
            if (/^dutch\b|^nld$|^dut$|^nl$/.test(l)) return 'nl';
            if (/^ukrainian\b|^ukr$|^uk$/.test(l)) return 'uk';
            if (/^romanian\b|^ron$|^rum$|^ro$/.test(l)) return 'ro';
            if (/^hungarian\b|^hun$|^hu$/.test(l)) return 'hu';
            if (/^czech\b|^ces$|^cze$|^cs$/.test(l)) return 'cs';
            if (/^greek\b|^ell$|^gre$|^el$/.test(l)) return 'el';
            if (/^hebrew\b|^heb$|^he$/.test(l)) return 'he';
            if (/^swedish\b|^swe$|^sv$/.test(l)) return 'sv';
            if (/^danish\b|^dan$|^da$/.test(l)) return 'da';
            if (/^finnish\b|^fin$|^fi$/.test(l)) return 'fi';
            if (/^norwegian\b|^nor$|^no$/.test(l)) return 'no';
            if (/^malay\b|^msa$|^may$|^ms$/.test(l)) return 'ms';
            if (/^filipino\b|^tagalog\b|^fil$|^tl$/.test(l)) return 'tl';
            if (/^hindi\b|^hin$|^hi$/.test(l)) return 'hi';
            if (/^tamil\b|^tam$|^ta$/.test(l)) return 'ta';
            if (/^telugu\b|^tel$|^te$/.test(l)) return 'te';
            if (/^urdu\b|^urd$|^ur$/.test(l)) return 'ur';
            return null;
        }

        function subtitleLanguage(sub, idx) {
            const label = String(sub.label || '').trim();
            // A label is present: trust it (or mark unknown). NEVER fall
            // back to the provider's srclang here, because providers lie
            // about it (Chinese/Arabic tracks tagged "en").
            if (label) return languageFromLabel(label) || 'unknown';
            return langCode(sub, idx);
        }

        let currentSubtitles = [];
        let currentSubIdx = -1;

        function isForcedOrSignsLabel(label) {
            return /\b(forced|signs?\s*(?:&|and|\/)?\s*songs?|songs?\s*(?:&|and|\/)?\s*signs?|signs?\s*only|lyrics?|karaoke)\b/i.test(String(label || ''));
        }

        function subtitlePriorityScore(sub, idx, wantedLang) {
            const lang = subtitleLanguage(sub, idx);
            if (lang !== wantedLang) return -1;
            const label = String((sub && sub.label) || '');
            if (isForcedOrSignsLabel(label)) return 10;
            if (/\bauto\b/i.test(label)) return 60;
            if (/\b(sdh|cc|closed\s*captions?|hearing\s*impaired)\b/i.test(label)) return 80;
            return 100;
        }

        // Pick the best full-dialogue subtitle track by default, never landing
        // on "English (Forced)" or "Signs & Songs" when a full dialogue track
        // (or English Auto) is available. Also respects explicit CC Off choice.
        function preferredSubtitleIndex(subtitles) {
            try {
                if (localStorage.getItem('biblioanime_cc') === 'off') return -1;
            } catch (e) {}

            let prefLang = 'en';
            try {
                const savedLang = localStorage.getItem('biblioanime_sub_lang');
                if (savedLang && savedLang !== 'unknown') prefLang = savedLang;
            } catch (e) {}

            const pickBestFor = function (lang) {
                let bestIdx = -1;
                let bestScore = -1;
                subtitles.forEach(function (sub, i) {
                    const s = subtitlePriorityScore(sub, i, lang);
                    if (s > bestScore) {
                        bestScore = s;
                        bestIdx = i;
                    }
                });
                // Never auto-select a Forced/Signs-only track (score <= 10)
                // when it contains no real dialogue.
                return bestScore > 10 ? bestIdx : -1;
            };

            let picked = pickBestFor(prefLang);
            if (picked === -1 && prefLang !== 'en') {
                picked = pickBestFor('en');
            }
            return picked;
        }

        const subOverlay = document.getElementById('subOverlay');

        const ASS_DRAWING_LINE_RE = /^\s*m\s+-?\d+(?:\.\d+)?(?:\s+-?\d+(?:\.\d+)?)+(?:\s+[mnlbspc](?:\s+-?\d+(?:\.\d+)?)*)*\s*$/i;

        function cleanCueText(raw) {
            const normalized = String(raw || '')
                // Strip ASS/SSA override tags & translator comments like {gattai sakusen}, {titled?}, {\an8}
                .replace(/\{[^}\r\n]*\}/g, '')
                // Convert literal ASS line-breaks and hard spaces
                .replace(/\\[Nn]/g, '\n')
                .replace(/\\h/g, ' ');

            const keptLines = normalized
                .split(/\r?\n/)
                .map(line => line.replace(/[ \t]{2,}/g, ' ').trim())
                .filter(line => line !== '' && !ASS_DRAWING_LINE_RE.test(line));

            return keptLines.join('\n');
        }

        function sanitizeCueText(raw) {
            const escaped = String(raw || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
            // Preserve safe inline emphasis tags commonly used in anime subtitles (thoughts, signs, lyrics)
            return escaped
                .replace(/&lt;(\/?)(i|b|u)&gt;/gi, '<$1$2>')
                .replace(/\r?\n/g, '<br>');
        }

        function isSpriteCueText(raw) {
            const s = String(raw || '').trim();
            return /#xywh=\d+,\d+,\d+,\d+/i.test(s) || /thumbnails\/sprite/i.test(s);
        }

        function buildSubtitleSpans(entries) {
            if (!entries || entries.length === 0) return [];

            // Collapse ASS per-character karaoke bursts (e.g. '-', 't', 'a', 't', 'a', ...)
            // into a single clean horizontal line instead of stacking vertically across the screen.
            if (entries.length >= 4) {
                const tinyCount = entries.filter(e => e.plain.length <= 2).length;
                if (tinyCount / entries.length >= 0.7) {
                    const merged = entries.map(e => e.cleaned).join('').replace(/\s{2,}/g, ' ').trim();
                    if (!merged) return [];
                    const span = document.createElement('span');
                    span.className = 'sub-line';
                    span.innerHTML = sanitizeCueText(merged);
                    return [span];
                }
            }

            return entries.slice(0, 6).map(e => {
                const span = document.createElement('span');
                span.className = 'sub-line';
                span.innerHTML = sanitizeCueText(e.cleaned);
                return span;
            });
        }

        function getCuePlacement(cue) {
            if (!cue) return null;
            const rawLine = cue.line;
            const rawPos = cue.position;
            const align = String(cue.align || 'center').toLowerCase();
            const posAlign = String(cue.positionAlign || 'auto').toLowerCase();
            const lineAlign = String(cue.lineAlign || 'start').toLowerCase();
            const snap = cue.snapToLines !== false;
            const size = typeof cue.size === 'number' && !isNaN(cue.size) ? cue.size : 100;

            const isDefaultAlign = (align === 'center' || align === 'middle');
            const isDefaultPos = (rawPos === 'auto' || rawPos === undefined || rawPos === null || rawPos === 50);
            const isDefaultLine = (
                rawLine === 'auto' ||
                rawLine === undefined ||
                rawLine === null ||
                (snap && rawLine === -1) ||
                (!snap && typeof rawLine === 'number' && rawLine >= 82)
            );

            // Standard bottom-center dialogue stays in the HUD-aware default stack
            if (isDefaultLine && isDefaultPos && isDefaultAlign) {
                return null;
            }

            let topPct = 86;
            let translateY = '-100%';
            if (typeof rawLine === 'number' && !isNaN(rawLine)) {
                if (!snap) {
                    topPct = Math.max(4, Math.min(92, rawLine));
                    if (lineAlign === 'center') translateY = '-50%';
                    else if (lineAlign === 'end') translateY = '-100%';
                    else translateY = topPct >= 80 ? '-100%' : '0%';
                } else if (rawLine >= 0) {
                    topPct = Math.max(4, Math.min(88, 4 + rawLine * 5.2));
                    translateY = lineAlign === 'center' ? '-50%' : (lineAlign === 'end' ? '-100%' : '0%');
                } else {
                    topPct = Math.max(8, Math.min(90, 92 + (rawLine + 1) * 5.2));
                    translateY = '-100%';
                }
            }

            let textAlign = 'center';
            let alignItems = 'center';
            if (align === 'start' || align === 'left') {
                textAlign = 'left';
                alignItems = 'flex-start';
            } else if (align === 'end' || align === 'right') {
                textAlign = 'right';
                alignItems = 'flex-end';
            }

            let leftPct = 50;
            if (typeof rawPos === 'number' && !isNaN(rawPos)) {
                leftPct = Math.max(4, Math.min(96, rawPos));
            } else if (textAlign === 'left') {
                leftPct = 5;
            } else if (textAlign === 'right') {
                leftPct = 95;
            }

            let translateX = '-50%';
            if (posAlign === 'line-left' || (posAlign === 'auto' && textAlign === 'left')) {
                translateX = '0%';
            } else if (posAlign === 'line-right' || (posAlign === 'auto' && textAlign === 'right')) {
                translateX = '-100%';
            }

            const maxWidthPct = (size > 0 && size < 100) ? Math.max(20, Math.min(92, size)) : 90;

            return {
                topPct: Math.round(topPct * 10) / 10,
                leftPct: Math.round(leftPct * 10) / 10,
                translateX,
                translateY,
                textAlign,
                alignItems,
                maxWidthPct,
            };
        }

        function renderActiveSubtitles() {
            if (!subOverlay) return;
            const clearSubOverlay = function () {
                if (lastSubRenderKey !== '') {
                    subOverlay.innerHTML = '';
                    lastSubRenderKey = '';
                }
            };
            if (playMode !== 'hls' || currentSubIdx < 0) {
                clearSubOverlay();
                return;
            }
            const tracks = video.querySelectorAll('track');
            const activeEl = tracks[currentSubIdx];
            const activeTrack = activeEl && activeEl.track;
            if (!activeTrack || activeTrack.mode === 'disabled') {
                clearSubOverlay();
                return;
            }
            const activeCues = activeTrack.activeCues;
            if (!activeCues || activeCues.length === 0) {
                clearSubOverlay();
                return;
            }

            const defaultEntries = [];
            const posGroups = new Map();
            const seenDefault = new Set();

            for (let i = 0; i < activeCues.length; i++) {
                const cue = activeCues[i];
                const rawText = cue && cue.text;
                if (!rawText || !String(rawText).trim() || isSpriteCueText(rawText)) continue;

                const cleaned = cleanCueText(rawText);
                if (!cleaned) continue;
                const plain = cleaned.replace(/<\/?(?:i|b|u)>/gi, '').trim();
                if (!plain) continue;

                const entry = { cleaned, plain };
                const p = getCuePlacement(cue);
                if (!p) {
                    // Deduplicate identical dialogue/sign cues (common when ASS outline/shadow layers convert to VTT)
                    if (plain.length > 2 && seenDefault.has(plain)) continue;
                    seenDefault.add(plain);
                    defaultEntries.push(entry);
                } else {
                    const key = p.topPct + '|' + p.leftPct + '|' + p.translateX + '|' + p.translateY + '|' + p.textAlign;
                    let group = posGroups.get(key);
                    if (!group) {
                        group = { placement: p, entries: [], seen: new Set() };
                        posGroups.set(key, group);
                    }
                    if (plain.length > 2 && group.seen.has(plain)) continue;
                    group.seen.add(plain);
                    group.entries.push(entry);
                }
            }

            let sig = defaultEntries.map(e => e.cleaned).join('\x1f');
            if (posGroups.size > 0) {
                const parts = [];
                posGroups.forEach((group, key) => {
                    parts.push(key + '=' + group.entries.map(e => e.cleaned).join('\x1f'));
                });
                sig += '\x1e' + parts.join('\x1d');
            }
            if (sig === lastSubRenderKey) return;
            lastSubRenderKey = sig;

            if (!sig) {
                subOverlay.innerHTML = '';
                return;
            }

            const frag = document.createDocumentFragment();
            const defaultSpans = buildSubtitleSpans(defaultEntries);
            if (defaultSpans.length > 0) {
                const stack = document.createElement('div');
                stack.className = 'sub-default-stack';
                defaultSpans.forEach(el => stack.appendChild(el));
                frag.appendChild(stack);
            }
            posGroups.forEach(group => {
                const spans = buildSubtitleSpans(group.entries);
                if (spans.length === 0) return;
                const p = group.placement;
                const el = document.createElement('div');
                el.className = 'sub-pos-group';
                el.style.top = p.topPct + '%';
                el.style.left = p.leftPct + '%';
                el.style.transform = 'translate(' + p.translateX + ', ' + p.translateY + ')';
                el.style.textAlign = p.textAlign;
                el.style.alignItems = p.alignItems;
                el.style.maxWidth = p.maxWidthPct + '%';
                spans.forEach(sp => el.appendChild(sp));
                frag.appendChild(el);
            });

            subOverlay.innerHTML = '';
            subOverlay.appendChild(frag);
        }

        function syncCcButtonState() {
            const ccBtn = document.getElementById('ctlCcBtn');
            if (!ccBtn) return;
            const hasTracks = currentSubtitles && currentSubtitles.length > 0;
            ccBtn.classList.toggle('is-on', hasTracks && currentSubIdx >= 0);
            ccBtn.style.opacity = hasTracks ? '' : '0.45';
            ccBtn.disabled = !hasTracks;
        }

        function buildSubtitleOptions(subtitles) {
            subtitles = (subtitles || []).filter(sub => {
                const lbl = String((sub && sub.label) || '').toLowerCase();
                const lng = String((sub && sub.lang) || '').toLowerCase();
                return !lbl.includes('thumbnail') && !lbl.includes('sprite') && !lbl.includes('storyboard')
                    && !lng.includes('thumbnail') && !lng.includes('sprite');
            });
            video.querySelectorAll('track').forEach(t => t.remove());
            if (subOverlay) subOverlay.innerHTML = '';
            lastSubRenderKey = '';
            const menu = subtitleDropdown.menu;
            menu.innerHTML = '';
            const offBtn = document.createElement('button');
            offBtn.type = 'button';
            offBtn.className = 'pill-option';
            offBtn.dataset.value = '-1';
            offBtn.textContent = 'Off';
            menu.appendChild(offBtn);
            subtitles.forEach((sub, i) => {
                const track = document.createElement('track');
                track.kind = 'subtitles';
                track.label = sub.label;
                track.srclang = subtitleLanguage(sub, i);
                track.src = sub.url;
                track.addEventListener('load', function () {
                    applySubOffset();
                    renderActiveSubtitles();
                });
                video.appendChild(track);
                if (track.track) {
                    track.track.addEventListener('cuechange', renderActiveSubtitles);
                }
                const opt = document.createElement('button');
                opt.type = 'button';
                opt.className = 'pill-option';
                opt.dataset.value = String(i);
                opt.textContent = sub.label;
                menu.appendChild(opt);
            });
            const def = preferredSubtitleIndex(subtitles);
            currentSubtitles = subtitles;
            currentSubIdx = def;
            subtitleDropdown.setActive(def);
            applySubtitle(def, false);
        }

        function applySubtitle(idx, persist) {
            if (persist === undefined) persist = true;
            currentSubIdx = idx;
            video.querySelectorAll('track').forEach((el, i) => {
                // Use 'hidden' (not 'showing') so the browser loads & tracks activeCues
                // while our custom HTML #subOverlay renders crisp anime typography.
                el.track.mode = (i === idx) ? 'hidden' : 'disabled';
            });
            applySubOffset();
            renderActiveSubtitles();
            syncCcButtonState();
            if (!persist) return;
            if (idx >= 0 && currentSubtitles[idx]) {
                localStorage.setItem('biblioanime_sub_lang', subtitleLanguage(currentSubtitles[idx], idx));
                localStorage.setItem('biblioanime_cc', 'on');
            } else if (idx === -1) {
                localStorage.setItem('biblioanime_cc', 'off');
            }
        }

        function toggleCC() {
            const tracks = video.querySelectorAll('track');
            if (!tracks.length) return;
            if (currentSubIdx >= 0) {
                subtitleDropdown.setActive(-1);
                applySubtitle(-1);
                showHudFeedback('captions-off', 'Subtitles Off');
                return;
            }
            const target = preferredSubtitleIndex(currentSubtitles);
            if (target === -1) {
                subtitleDropdown.setActive(-1);
                applySubtitle(-1);
                return;
            }
            subtitleDropdown.setActive(target);
            applySubtitle(target);
            showHudFeedback('captions', (currentSubtitles[target] && currentSubtitles[target].label) || 'Subtitles On');
        }

        // ===== Subtitle sync =====
        // Cue timestamps are shifted from a cached base (never from the
        // already-shifted value), so repeated taps cannot drift and the
        // result stays precise. Every track is shifted, not just the visible
        // one, and the choice is remembered per anime so the next episode of
        // the same release starts in sync too.
        function readSubOffset() {
            try {
                const raw = parseFloat(localStorage.getItem(SUB_OFFSET_PREFIX + ANIME.id) || '0');
                return isFinite(raw) ? Math.round(raw * 10) / 10 : 0;
            } catch (e) {
                return 0;
            }
        }

        function paintSubOffset() {
            const label = document.getElementById('subOffsetLabel');
            if (!label) return;
            const magnitude = Math.abs(subOffset).toFixed(1).replace(/\.0$/, '');
            label.textContent = (subOffset > 0 ? '+' : subOffset < 0 ? '\u2212' : '') + magnitude + 's';
            label.classList.toggle('text-[#f97316]', subOffset !== 0);
            label.classList.toggle('text-[#0f766e]', subOffset === 0);
            label.classList.toggle('bg-[#f97316]/10', subOffset !== 0);
            label.title = subOffset === 0
                ? 'Subtitles are on their original timing. Tap to reset.'
                : 'Offset ' + label.textContent + '. Tap to reset to 0s.';
        }

        function cueBase(cue) {
            if (cue.__bibStart === undefined) {
                cue.__bibStart = cue.startTime;
                cue.__bibEnd = cue.endTime;
            }
            return [cue.__bibStart, cue.__bibEnd];
        }

        function applySubOffset() {
            const tracks = video.textTracks;
            if (!tracks) return;
            for (let i = 0; i < tracks.length; i++) {
                const cues = tracks[i].cues;
                if (!cues) continue;
                for (let j = 0; j < cues.length; j++) {
                    const base = cueBase(cues[j]);
                    const start = Math.max(0, base[0] + subOffset);
                    const end = Math.max(start + 0.02, base[1] + subOffset);
                    try {
                        // Grow the end first when shifting later, the start
                        // first when shifting earlier: the cue never becomes
                        // invalid (end < start) mid-update.
                        if (subOffset >= 0) {
                            cues[j].endTime = end;
                            cues[j].startTime = start;
                        } else {
                            cues[j].startTime = start;
                            cues[j].endTime = end;
                        }
                    } catch (e) {}
                }
            }
        }

        function setSubOffset(value) {
            subOffset = Math.round(Math.max(-30, Math.min(30, value)) * 10) / 10;
            try {
                if (subOffset === 0) localStorage.removeItem(SUB_OFFSET_PREFIX + ANIME.id);
                else localStorage.setItem(SUB_OFFSET_PREFIX + ANIME.id, String(subOffset));
            } catch (e) {}
            paintSubOffset();
            applySubOffset();
            renderActiveSubtitles();
        }

        function nudgeSubtitles(delta) {
            setSubOffset(subOffset + delta);
        }

        paintSubOffset();
        document.getElementById('subMinus').addEventListener('click', function (e) { nudgeSubtitles(e.shiftKey ? -0.1 : -0.5); });
        document.getElementById('subPlus').addEventListener('click', function (e) { nudgeSubtitles(e.shiftKey ? 0.1 : 0.5); });
        document.getElementById('subOffsetLabel').addEventListener('click', function () { setSubOffset(0); });

        // Automatic source failover: the backend walks every provider for us
        // (and the same episode in the chosen audio), so the player no longer
        // exposes a server picker. A failed manifest gets one cheap retry in
        // case a flaky provider is behind the first response.
        let fatalRecoveries = 0;
        let streamLoadSeq = 0;
        let streamAbortController = null;
        let prefetchedStream = null;
        let manifestWatchdogTimer = null;

        function clearManifestWatchdog() {
            if (manifestWatchdogTimer) {
                clearTimeout(manifestWatchdogTimer);
                manifestWatchdogTimer = null;
            }
        }

        function invalidatePrefetch() {
            if (prefetchedStream && prefetchedStream.controller) {
                try { prefetchedStream.controller.abort(); } catch (e) {}
            }
            if (prefetchedStream && prefetchedStream.timer) {
                clearTimeout(prefetchedStream.timer);
            }
            prefetchedStream = null;
        }

        function fetchJsonWithTimeout(url, externalSignal, timeoutMs) {
            const controller = typeof AbortController === 'function' ? new AbortController() : null;
            let timedOut = false;
            let onExternalAbort = null;
            const timer = controller ? setTimeout(function () {
                timedOut = true;
                try { controller.abort(); } catch (e) {}
            }, timeoutMs || 25000) : null;

            if (controller && externalSignal) {
                if (externalSignal.aborted) {
                    if (timer) clearTimeout(timer);
                    try { controller.abort(); } catch (e) {}
                } else {
                    onExternalAbort = function () {
                        try { controller.abort(); } catch (e) {}
                    };
                    externalSignal.addEventListener('abort', onExternalAbort, { once: true });
                }
            }

            return fetch(url, {
                signal: controller ? controller.signal : undefined,
            }).then(function (res) {
                if (timer) clearTimeout(timer);
                if (externalSignal && onExternalAbort) {
                    externalSignal.removeEventListener('abort', onExternalAbort);
                }
                return res.json().catch(function () { return null; });
            }).catch(function (err) {
                if (timer) clearTimeout(timer);
                if (externalSignal && onExternalAbort) {
                    externalSignal.removeEventListener('abort', onExternalAbort);
                }
                if (timedOut) {
                    const timeoutErr = new Error('Stream request timed out');
                    timeoutErr.name = 'TimeoutError';
                    throw timeoutErr;
                }
                throw err;
            });
        }

        function prefetchNextEpisodeStream() {
            if (!nextEpisodeMeta || !nextEpisodeMeta.id || !nextEpisodeMeta.number) return;
            const url = streamUrlFor(nextEpisodeMeta.id, nextEpisodeMeta.number);
            if (prefetchedStream && prefetchedStream.url === url) return;
            invalidatePrefetch();
            const controller = typeof AbortController === 'function' ? new AbortController() : null;
            const entry = {
                url: url,
                controller: controller,
                timer: null,
                done: false,
                data: null,
                promise: null,
            };
            if (controller) {
                entry.timer = setTimeout(function () {
                    try { controller.abort(); } catch (e) {}
                }, 25000);
            }
            entry.promise = fetch(url, {
                signal: controller ? controller.signal : undefined,
            })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (json) {
                    if (entry.timer) { clearTimeout(entry.timer); entry.timer = null; }
                    entry.done = true;
                    entry.data = (json && json.source) ? json : null;
                    return entry.data;
                })
                .catch(function () {
                    if (entry.timer) { clearTimeout(entry.timer); entry.timer = null; }
                    entry.done = true;
                    entry.data = null;
                    return null;
                });
            prefetchedStream = entry;
        }

        async function loadStream(preservePosition) {
            if (preservePosition === undefined) preservePosition = true;
            const seq = ++streamLoadSeq;
            clearManifestWatchdog();
            if (streamAbortController) {
                try { streamAbortController.abort(); } catch (e) {}
            }
            streamAbortController = typeof AbortController === 'function' ? new AbortController() : null;
            hideOverlays();
            hideModeNotice();
            const loadingTextEl = document.getElementById('playerLoadingText');
            if (loadingTextEl) {
                const modeSuffix = hardsubServer ? (' · ' + burnedInLabel(hardsubServer === 'id' ? 'id' : 'en')) : '';
                loadingTextEl.textContent = 'Loading Episode ' + EPISODE_NUMBER + modeSuffix + '…';
            }
            const oldFrame = document.getElementById('embedFrame');
            if (oldFrame) oldFrame.remove();
            if (preservePosition && video.currentTime > 5) resumeOverride = Math.floor(video.currentTime);
            resumeApplied = false;
            const targetUrl = streamUrl();
            let data = null;
            if (prefetchedStream && prefetchedStream.url === targetUrl) {
                const entry = prefetchedStream;
                prefetchedStream = null;
                if (entry.done) {
                    if (entry.data && entry.data.source) {
                        data = entry.data;
                    }
                } else {
                    try {
                        // Never let a slow/stalled prefetch hang the episode switch indefinitely.
                        const raceTimeout = new Promise(function (resolve) {
                            setTimeout(function () { resolve('__PREFETCH_TIMEOUT__'); }, 15000);
                        });
                        const cached = await Promise.race([entry.promise, raceTimeout]);
                        if (seq !== streamLoadSeq) return;
                        if (cached === '__PREFETCH_TIMEOUT__') {
                            if (entry.controller) {
                                try { entry.controller.abort(); } catch (e) {}
                            }
                        } else if (cached && cached.source) {
                            data = cached;
                        }
                    } catch (e) {}
                }
            }
            if (!data) {
                try {
                    data = await fetchJsonWithTimeout(
                        targetUrl,
                        streamAbortController ? streamAbortController.signal : null,
                        25000
                    );
                    if (seq !== streamLoadSeq) return;
                } catch (e) {
                    if ((e && e.name === 'AbortError') || seq !== streamLoadSeq) return;
                    if (e && e.name === 'TimeoutError') {
                        // If a burned-in mode timed out (slow scrapers), fall back to
                        // Standard immediately instead of leaving the viewer stuck.
                        if (hardsubServer) {
                            const failedLang = hardsubServer === 'id' ? 'id' : 'en';
                            setHardsubServer('');
                            showModeNotice(failedLang);
                            loadStream(preservePosition);
                            return;
                        }
                        // One automatic retry on timeout before showing the error overlay
                        try {
                            data = await fetchJsonWithTimeout(
                                targetUrl,
                                streamAbortController ? streamAbortController.signal : null,
                                25000
                            );
                            if (seq !== streamLoadSeq) return;
                        } catch (retryErr) {
                            if ((retryErr && retryErr.name === 'AbortError') || seq !== streamLoadSeq) return;
                            showError('Stream took too long to respond. Tap Try Again.');
                            return;
                        }
                    } else {
                        showError('Could not reach the streaming service. Check your connection and try again.');
                        return;
                    }
                }
            }
            if (!data || !data.source) {
                // Never dead-end on "unavailable" while a burned-in mode is active:
                // drop back to Standard and retry once before giving up.
                if (hardsubServer) {
                    const failedLang = hardsubServer === 'id' ? 'id' : 'en';
                    setHardsubServer('');
                    showModeNotice(failedLang);
                    loadStream(preservePosition);
                    return;
                }
                if (data && data.unavailable) {
                    showUnavailable(data.error || 'This title has no video source on any provider.');
                } else {
                    showError((data && data.error) || 'All servers were tried automatically, but none could play this episode. Please try again later.');
                }
                return;
            }
            intro = data.intro || intro;
            outro = data.outro || outro;
            const notice = document.getElementById('audioNotice');
            if (notice) notice.classList.toggle('hidden', data.audioFallback !== 'sub');
            // The requested burned-in language was not found for this episode:
            // say so, remove the unavailable mode option from the dropdown, and
            // reset back to Standard without reloading.
            if (data.hardsubFallback) {
                showModeNotice(data.hardsubFallback, data.hardsubDebug);
                removeFailedModeOption(data.hardsubFallback);
            }
            if (data.source.type === 'embed') {
                buildSubtitleOptions([]);
                setBurnedInUiState(!!data.hardSub, data.hardSubLang);
                playEmbed(data.source.url);
                loadingEl.style.display = 'none';
                loadAvailableModes();
                return;
            }
            // Hard-subtitled sources ship progressive MP4(s) with the text already
            // in the frames: no manifest, no tracks, no offset.
            if (data.source.type === 'mp4') {
                buildSubtitleOptions([]);
                attachFile(data.source.url, data.hardSubLang, data.qualities || [], data.source.quality || 'auto', data.source.fallbackUrl || null);
                setBurnedInUiState(true, data.hardSubLang);
                loadingEl.style.display = 'none';
                loadSkipTimes();
                loadAvailableModes();
                return;
            }
            buildSubtitleOptions(data.hardSub ? [] : (data.subtitles || []));
            attachSource(data.source.url, seq);
            setBurnedInUiState(!!data.hardSub, data.hardSubLang);
            loadSkipTimes();
            loadAvailableModes();
        }

        // Opening/ending markers come from AniSkip (via our own endpoint) and
        // are fetched separately so a slow third party never delays playback.
        async function loadSkipTimes() {
            if (skipTimesLoaded) return;
            skipTimesLoaded = true;
            const targetEp = EPISODE_NUMBER;
            try {
                const res = await fetch(SKIP_TIMES_URL + '?n=' + encodeURIComponent(targetEp));
                if (!res.ok) {
                    if (targetEp === EPISODE_NUMBER) skipTimesLoaded = false;
                    return;
                }
                if (targetEp !== EPISODE_NUMBER) return;
                const data = await res.json();
                if (targetEp !== EPISODE_NUMBER) return;
                intro = data.intro || intro;
                outro = data.outro || outro;
                paintTimelineMarkers();
                updateSkipButtons();
            } catch (e) {
                if (targetEp === EPISODE_NUMBER) skipTimesLoaded = false;
            }
        }

        function buildQualityOptions() {
            if (!hls || !hls.levels || !hls.levels.length) return;
            const levels = hls.levels.map((lv, idx) => ({ idx, height: lv.height || 0 })).sort((a, b) => b.height - a.height);
            const menu = qualityDropdown.menu;
            menu.innerHTML = '';
            const autoBtn = document.createElement('button');
            autoBtn.type = 'button';
            autoBtn.className = 'pill-option';
            autoBtn.dataset.value = '-1';
            autoBtn.textContent = 'Auto';
            menu.appendChild(autoBtn);
            levels.forEach(function (lv) {
                const opt = document.createElement('button');
                opt.type = 'button';
                opt.className = 'pill-option';
                opt.dataset.value = String(lv.idx);
                opt.textContent = lv.height ? lv.height + 'p' : 'Level ' + (lv.idx + 1);
                menu.appendChild(opt);
            });
            qualityDropdown.btn.disabled = false;
            let matchedIdx = -1;
            if (qualityPref >= 144) {
                const exact = levels.find(function (lv) { return lv.height === qualityPref; });
                if (exact) {
                    matchedIdx = exact.idx;
                }
            }
            if (matchedIdx >= 0) {
                hls.currentLevel = matchedIdx;
                qualityDropdown.setActive(matchedIdx);
            } else {
                hls.currentLevel = -1;
                qualityDropdown.setActive(-1);
            }
        }

        function attachSource(src, expectedSeq) {
            clearManifestWatchdog();
            if (hls) { try { hls.destroy(); } catch (e) {} hls = null; }
            playMode = 'hls';
            const wrapEl = document.getElementById('playerWrap');
            if (wrapEl) wrapEl.classList.remove('is-embed');
            setEmbedWarning(false);
            stopEmbedClock();
            const oldFrame = document.getElementById('embedFrame');
            if (oldFrame) oldFrame.remove();
            // HLS segments are fetched by hls.js through XHR and our own proxy,
            // so the element keeps the anonymous CORS mode it was built with.
            video.setAttribute('crossorigin', 'anonymous');
            anime4kCorsBlocked = false;
            if (anime4kEngine) anime4kEngine.resetCorsState();
            applyVideoSharpness();
            mp4Failed = false;
            video.style.visibility = '';
            // A previous hard-subtitled file may have disabled these.
            subtitleDropdown.btn.disabled = false;
            subtitleDropdown.btn.title = '';
            qualityDropdown.btn.disabled = false;
            qualityDropdown.btn.title = '';
            if (window.Hls && Hls.isSupported()) {
                const initialStart = !resumeApplied ? storedResume() : 0;
                const hlsInstance = new Hls({
                    // Mobile-aware buffer & ABR sizing: prevents memory pressure GC stalls
                    // and 1080p startup rebuffering on phones while staying snappy on desktop.
                    maxBufferLength: isMobileDevice ? 18 : 30,
                    maxMaxBufferLength: isMobileDevice ? 30 : 60,
                    maxBufferSize: (isMobileDevice ? 28 : 60) * 1024 * 1024,
                    backBufferLength: isMobileDevice ? 25 : 90,
                    maxBufferHole: 1.0,
                    nudgeOffset: 0.2,
                    nudgeMaxRetry: 8,
                    maxFragLookUpTolerance: 0.25,
                    abrEwmaDefaultEstimate: isMobileDevice ? 1800000 : 5000000,
                    enableWorker: true,
                    lowLatencyMode: false,
                    startLevel: -1,
                    startPosition: initialStart > 0 ? initialStart : -1,
                    capLevelToPlayerSize: false,
                    manifestLoadingMaxRetry: 4,
                    manifestLoadingRetryDelay: 1000,
                    levelLoadingMaxRetry: 4,
                    levelLoadingRetryDelay: 1000,
                    fragLoadingMaxRetry: 5,
                    fragLoadingRetryDelay: 1000,
                    fragLoadingTimeOut: 25000,
                    // Bypass any stale 24h browser/CDN cache entries from before the
                    // .txt MPEG-TS segment proxy fix while keeping URLs cacheable.
                    xhrSetup: function (xhr, url) {
                        if (typeof url === 'string' && url.indexOf('/anime/proxy/segment?') !== -1 && url.indexOf('&v=') === -1) {
                            xhr.open('GET', url + '&v=2', true);
                        }
                    },
                });
                hls = hlsInstance;
                // Never let HLS show subtitles baked into the stream: some
                // providers embed an Arabic track and hls.js would render it
                // on top of our own English <track> selection.
                hlsInstance.subtitleDisplay = false;
                hlsInstance.subtitleTrack = -1;
                // Attach media first, then loadSource on MEDIA_ATTACHED so reusing
                // the same <video> element across seamless episode switches never stalls.
                hlsInstance.on(Hls.Events.MEDIA_ATTACHED, function () {
                    if (hls !== hlsInstance) return;
                    hlsInstance.loadSource(src);
                });
                hlsInstance.attachMedia(video);
                hlsInstance.on(Hls.Events.SUBTITLE_TRACKS_UPDATED, function () {
                    if (hls !== hlsInstance) return;
                    hlsInstance.subtitleTrack = -1;
                });
                hlsInstance.on(Hls.Events.MANIFEST_PARSED, function () {
                    if (hls !== hlsInstance) return;
                    clearManifestWatchdog();
                    hlsInstance.subtitleTrack = -1;
                    loadingEl.style.display = 'none';
                    buildQualityOptions();
                    video.play().catch(function () {});
                });
                // Guard against a stalled HLS manifest attach when reusing <video>
                const activeSeq = expectedSeq || streamLoadSeq;
                manifestWatchdogTimer = setTimeout(function () {
                    if (activeSeq !== streamLoadSeq || hls !== hlsInstance) return;
                    if (loadingEl && loadingEl.style.display !== 'none') {
                        if (fatalRecoveries < 2) {
                            fatalRecoveries++;
                            try { hlsInstance.startLoad(); } catch (e) {}
                            manifestWatchdogTimer = setTimeout(function () {
                                if (activeSeq !== streamLoadSeq || hls !== hlsInstance) return;
                                if (loadingEl && loadingEl.style.display !== 'none') {
                                    loadStream(false);
                                }
                            }, 8000);
                        }
                    }
                }, 12000);
                hlsInstance.on(Hls.Events.LEVEL_SWITCHED, function (ev, data) {
                    if (!hls || hls !== hlsInstance || !hls.levels || qualityPref !== -1) return;
                    const lv = hls.levels[data && typeof data.level === 'number' ? data.level : -1];
                    const lbl = document.getElementById('qualityBtnLabel');
                    if (lbl && lv && lv.height) {
                        lbl.textContent = 'Auto (' + lv.height + 'p)';
                    }
                });
                // Reset recovery counter once segments flow normally so an early
                // hiccup never prevents recovery later in a 24-minute episode.
                hlsInstance.on(Hls.Events.FRAG_LOADED, function () {
                    if (hls !== hlsInstance) return;
                    clearManifestWatchdog();
                    fatalRecoveries = 0;
                    nudgePastStartGap();
                });
                hlsInstance.on(Hls.Events.ERROR, function (ev, data) {
                    if (!data || hls !== hlsInstance) return;
                    // Recover non-fatal buffer stalls or broken manual quality levels
                    if (!data.fatal) {
                        if (data.details === Hls.ErrorDetails.BUFFER_STALLED_ERROR || data.details === Hls.ErrorDetails.BUFFER_SEEK_OVER_HOLE) {
                            nudgePastBufferHole();
                        } else if (
                            hls && hls.currentLevel !== -1
                            && (data.details === Hls.ErrorDetails.LEVEL_LOAD_ERROR
                                || data.details === Hls.ErrorDetails.LEVEL_LOAD_TIMEOUT
                                || data.details === Hls.ErrorDetails.FRAG_LOAD_ERROR)
                        ) {
                            qualityPref = -1;
                            hls.currentLevel = -1;
                            qualityDropdown.setActive(-1);
                        }
                        return;
                    }
                    if (window.console) console.warn('[BiblioAnime HLS]', data.type, data.details, data.response && data.response.code);
                    if (data.type === Hls.ErrorTypes.NETWORK_ERROR && hls && hls.currentLevel !== -1) {
                        qualityPref = -1;
                        hls.currentLevel = -1;
                        qualityDropdown.setActive(-1);
                    }
                    if (data.type === Hls.ErrorTypes.NETWORK_ERROR && fatalRecoveries < 3) {
                        fatalRecoveries++;
                        setTimeout(function () {
                            try { if (hls === hlsInstance) hls.startLoad(); } catch (e) {}
                        }, 800 * fatalRecoveries);
                        return;
                    }
                    if (data.type === Hls.ErrorTypes.MEDIA_ERROR && fatalRecoveries < 2) {
                        fatalRecoveries++;
                        const wasPlaying = !video.paused && !video.ended;
                        try { hls.recoverMediaError(); } catch (e) {}
                        if (wasPlaying) {
                            setTimeout(function () { video.play().catch(function () {}); }, 250);
                        }
                        return;
                    }
                    if (fatalRecoveries < 4) {
                        fatalRecoveries = 4;
                        loadStream();
                        return;
                    }
                    clearManifestWatchdog();
                    showError('The stream was interrupted. Tap Try Again to reconnect.');
                });
            } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                qualityDropdown.btn.disabled = true;
                qualityDropdown.btn.title = 'Quality is managed automatically by the browser';
                video.src = src;
                video.load();
                // Hide any embedded native HLS textTracks so Safari/iOS does not
                // render duplicate captions on top of our custom subOverlay.
                video.addEventListener('loadedmetadata', function () {
                    try {
                        for (let i = 0; i < video.textTracks.length; i++) {
                            if (video.textTracks[i].mode === 'showing') {
                                video.textTracks[i].mode = 'disabled';
                            }
                        }
                    } catch (e) {}
                    video.play().catch(function () {});
                }, { once: true });
                video.play().catch(function () {});
            } else {
                showError('This browser does not support HLS playback.');
                return;
            }
        }

        function isCorsSafeMp4Url(src) {
            return typeof src === 'string' && (
                src.startsWith('/')
                || src.startsWith(location.origin + '/')
                || src.indexOf('/file?t=') !== -1
                || /^https?:\/\/([^/]+\.)?pixeldrain\.com\//i.test(src)
            );
        }

        // Progressive MP4 with burned-in subtitles (AnimeHeaven, Nimegami, Animasu, Kuramanime, Samehadaku).
        // Played by the native element: hls.js only understands playlists.
        function attachFile(src, lang, qualities, activeQuality, fallbackUrl) {
            if (hls) { try { hls.destroy(); } catch (e) {} hls = null; }
            playMode = 'mp4';
            const wrapEl = document.getElementById('playerWrap');
            if (wrapEl) wrapEl.classList.remove('is-embed');
            stopEmbedClock();
            const oldFrame = document.getElementById('embedFrame');
            if (oldFrame) oldFrame.remove();
            // Same-origin proxied MP4s, our CORS-enabled media-proxy worker, and
            // Pixeldrain (which sends Access-Control-Allow-Origin: *) support WebGL
            // Anime4K with crossorigin="anonymous"; other direct MP4 CDNs omit
            // crossorigin and gracefully fall back to SVG.
            if (isCorsSafeMp4Url(src)) {
                video.setAttribute('crossorigin', 'anonymous');
            } else {
                video.removeAttribute('crossorigin');
            }
            anime4kCorsBlocked = false;
            if (anime4kEngine) anime4kEngine.resetCorsState();
            applyVideoSharpness();
            mp4Failed = false;
            mp4FallbackUsed = false;
            pendingMp4Switch = null;
            video.style.visibility = '';
            mp4Qualities = Array.isArray(qualities) ? qualities.filter(q => q && q.url) : [];
            let initialIdx = 0;
            mp4Qualities.forEach(function (q, idx) {
                if (q.url === src || (activeQuality && String(q.quality).toLowerCase() === String(activeQuality).toLowerCase())) {
                    initialIdx = idx;
                }
            });
            activeMp4FallbackUrl = fallbackUrl || (mp4Qualities[initialIdx] && mp4Qualities[initialIdx].fallbackUrl) || null;
            rebuildMp4QualityMenu(initialIdx);
            subtitleDropdown.btn.disabled = true;
            subtitleDropdown.btn.title = 'Subtitles are built into this video';
            const subLabel = document.getElementById('subtitleBtnLabel');
            if (subLabel) subLabel.textContent = burnedInLabel(lang);
            video.src = src;
            video.load();
            video.play().catch(function () {});
        }

        // A burned-in file that the browser refuses (ISP block on Pixeldrain,
        // worker 502, hotlink block) first retries once via our same-origin
        // /anime/proxy/file fallbackUrl before rolling back quality or failing.
        video.addEventListener('error', function () {
            if (playMode !== 'mp4' || mp4Failed) return;
            if (!video.error || video.error.code === 1) return;
            const currentSrc = video.currentSrc || video.src || '';
            const fallbackUrl = (pendingMp4Switch && pendingMp4Switch.fallbackUrl)
                || (mp4Qualities[activeMp4Idx] && mp4Qualities[activeMp4Idx].fallbackUrl)
                || activeMp4FallbackUrl;
            if (!mp4FallbackUsed && fallbackUrl && fallbackUrl !== currentSrc) {
                mp4FallbackUsed = true;
                const resumeAt = (video.currentTime && isFinite(video.currentTime)) ? video.currentTime : 0;
                video.setAttribute('crossorigin', 'anonymous');
                video.src = fallbackUrl;
                if (resumeAt > 0) {
                    video.addEventListener('loadedmetadata', function () {
                        if (video.duration && isFinite(video.duration)) {
                            try { video.currentTime = Math.min(resumeAt, Math.max(0, video.duration - 0.5)); } catch (e) {}
                        }
                    }, { once: true });
                }
                video.load();
                video.play().catch(function () {});
                return;
            }
            if (pendingMp4Switch && rollbackMp4QualitySwitch()) {
                return;
            }
            mp4Failed = true;
            showError('This episode\'s video could not be loaded. Please try again later.');
        });

        video.addEventListener('loadedmetadata', function () {
            // Reject anti-hotlink decoy clips (e.g. AnimeHeaven's 3-second logo video)
            if (playMode === 'mp4' && video.duration && isFinite(video.duration) && video.duration <= 15) {
                if (pendingMp4Switch && rollbackMp4QualitySwitch()) {
                    return;
                }
                mp4Failed = true;
                try { video.pause(); } catch (e) {}
                video.removeAttribute('src');
                video.load();
                showError('This server returned a blocked/placeholder clip. Please try another server or mode.');
                return;
            }
            // Show actual detected video height when single-file MP4 had generic "Source"/"auto" label
            if (playMode === 'mp4' && video.videoHeight > 0 && mp4Qualities.length <= 1) {
                const qLabelEl = document.getElementById('qualityBtnLabel');
                if (qLabelEl && (qLabelEl.textContent === 'Source' || qLabelEl.textContent === 'Auto')) {
                    qLabelEl.textContent = video.videoHeight + 'p';
                }
            }
            // Re-assert the chosen subtitle track: browsers may reset a
            // freshly added track to hidden/disabled while its VTT loads,
            // which is why CC vanished after a refresh even though the
            // settings label still showed the right language.
            if (currentSubIdx >= 0) applySubtitle(currentSubIdx, false);
            loadingEl.style.display = 'none';
            if (!resumeApplied) {
                const target = storedResume();
                if (target > 0 && video.duration && isFinite(video.duration)) {
                    const clamped = Math.min(target, Math.max(0, video.duration - 2));
                    if (clamped > 0 && Math.abs((video.currentTime || 0) - clamped) > 2) {
                        video.currentTime = clamped;
                    }
                }
                resumeApplied = true;
            }
        });

        // Attaching a new HLS source resets text track modes in Chrome, so
        // re-assert the selection once playback actually starts as well.
        video.addEventListener('play', function () {
            if (currentSubIdx >= 0) applySubtitle(currentSubIdx, false);
        });
        video.addEventListener('canplay', function () {
            if (currentSubIdx >= 0) applySubtitle(currentSubIdx, false);
            // Clear the static banner poster once real video frames are ready so
            // mid-playback media recovery never flashes the blurry banner back.
            if (video.hasAttribute('poster')) video.removeAttribute('poster');
        });
        // Auto-next & Auto-skip OP/ED preferences (persisted in localStorage)
        try {
            if (localStorage.getItem('biblioanime_autonext') === '0') autoNextEnabled = false;
            if (localStorage.getItem('biblioanime_autoskip') === '1') autoSkipEnabled = true;
        } catch (e) {}

        let autoSkippedIntro = false;
        let autoSkippedOutro = false;
        let autoSkipUndoInfo = null;
        let autoSkipToastTimer = null;
        const autoSkipToast = document.getElementById('autoSkipToast');
        const autoSkipToastText = document.getElementById('autoSkipToastText');
        const autoSkipUndoBtn = document.getElementById('autoSkipUndoBtn');

        function hideAutoSkipToast() {
            clearTimeout(autoSkipToastTimer);
            autoSkipToastTimer = null;
            if (autoSkipToast) {
                autoSkipToast.classList.add('hidden');
                autoSkipToast.classList.remove('inline-flex');
            }
        }

        function showAutoSkipToast(kind, fromSec) {
            if (!autoSkipToast || !autoSkipToastText) return;
            autoSkipUndoInfo = { kind: kind, fromSec: fromSec };
            autoSkipToastText.textContent = kind === 'intro' ? 'Skipped Opening' : 'Skipped Ending';
            autoSkipToast.classList.remove('hidden');
            autoSkipToast.classList.add('inline-flex');
            clearTimeout(autoSkipToastTimer);
            autoSkipToastTimer = setTimeout(hideAutoSkipToast, 4000);
        }

        if (autoSkipUndoBtn) {
            autoSkipUndoBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                if (!autoSkipUndoInfo) return;
                const info = autoSkipUndoInfo;
                autoSkipUndoInfo = null;
                hideAutoSkipToast();
                if (info.kind === 'intro') autoSkippedIntro = true;
                if (info.kind === 'outro') autoSkippedOutro = true;
                if (video && isFinite(info.fromSec)) {
                    video.currentTime = Math.max(0, info.fromSec);
                }
            });
        }

        function updateSkipButtons() {
            const t = video.currentTime || 0;
            const inWindow = function (slot) { return !!slot && t >= slot.start && t < slot.end; };
            const inIntro = inWindow(intro);
            const inOutro = inWindow(outro);

            if (autoSkipEnabled && playMode !== 'embed' && !video.paused && !isScrubbing) {
                if (inIntro && !autoSkippedIntro) {
                    autoSkippedIntro = true;
                    const dur = video.duration;
                    const fromSec = t;
                    video.currentTime = (dur && isFinite(dur) && dur > 0) ? Math.min(intro.end, Math.max(0, dur - 0.5)) : intro.end;
                    skipIntroBtn.classList.add('hidden');
                    showAutoSkipToast('intro', fromSec);
                    return;
                }
                if (inOutro && !autoSkippedOutro) {
                    autoSkippedOutro = true;
                    const dur = video.duration;
                    const fromSec = t;
                    video.currentTime = (dur && isFinite(dur) && dur > 0) ? Math.min(outro.end, Math.max(0, dur - 0.5)) : outro.end;
                    skipOutroBtn.classList.add('hidden');
                    showAutoSkipToast('outro', fromSec);
                    return;
                }
            }

            skipIntroBtn.classList.toggle('hidden', !inIntro);
            skipOutroBtn.classList.toggle('hidden', !inOutro);
        }

        // Up Next 5-second countdown overlay (replaces abrupt instant jump)
        const upNextOverlay = document.getElementById('upNextOverlay');
        const upNextCountdownText = document.getElementById('upNextCountdownText');
        const upNextEpLabel = document.getElementById('upNextEpLabel');
        const upNextEpTitle = document.getElementById('upNextEpTitle');
        const upNextBar = document.getElementById('upNextBar');
        const upNextPlayBtn = document.getElementById('upNextPlayBtn');
        const upNextCancelBtn = document.getElementById('upNextCancelBtn');
        const ctlNextEpBtn = document.getElementById('ctlNextEpBtn');
        const hudNextEpBtn = document.getElementById('hudNextEpBtn');
        const hudNextEpText = document.getElementById('hudNextEpText');
        const playerLoadingText = document.getElementById('playerLoadingText');
        let allEpisodes = [];
        let prevEpisodeMeta = null;
        let nextEpisodeMeta = null;
        let upNextTimer = null;
        let upNextCancelled = false;

        function cancelUpNextCountdown() {
            if (upNextTimer) {
                clearInterval(upNextTimer);
                upNextTimer = null;
            }
            if (upNextOverlay) {
                upNextOverlay.classList.add('hidden');
                upNextOverlay.classList.remove('flex');
            }
        }

        function goNextEpisode(fromEnded) {
            if (nextEpisodeMeta && nextEpisodeMeta.id) {
                switchEpisode(nextEpisodeMeta, { fromEnded: !!fromEnded });
                return;
            }
            if (nextEpisodeUrl) {
                window.location.href = nextEpisodeUrl;
            }
        }

        function goPrevEpisode() {
            if (prevEpisodeMeta && prevEpisodeMeta.id) {
                switchEpisode(prevEpisodeMeta);
            }
        }

        // Seamless in-place episode switch: keeps the <video> element and
        // #playerWrap mounted so fullscreen (and mobile landscape orientation)
        // stays active across episodes on both laptop and mobile.
        function switchEpisode(ep, opts) {
            if (!ep || !ep.id) return;
            opts = opts || {};
            const targetId = String(ep.id);
            const targetNumber = Number(ep.number);
            if (!targetNumber || (targetId === String(EPISODE_ID) && targetNumber === Number(EPISODE_NUMBER))) {
                return;
            }

            // Persist current episode progress before moving on.
            saveProgress(!!opts.fromEnded);
            cancelUpNextCountdown();
            hideOverlays();

            // Reset per-episode playback state while keeping fullscreen alive.
            autoNextDone = false;
            upNextCancelled = false;
            autoSkippedIntro = false;
            autoSkippedOutro = false;
            autoSkipUndoInfo = null;
            hideAutoSkipToast();
            skipTimesLoaded = false;
            intro = null;
            outro = null;
            resumeOverride = 0;
            URL_T = 0;
            resumeApplied = false;
            fatalRecoveries = 0;
            mp4Failed = false;
            mp4FallbackUsed = false;
            activeMp4FallbackUrl = null;
            failedModesForEp = {};
            modesLoadedForEp = null;

            clearManifestWatchdog();
            if (hls) {
                try { hls.destroy(); } catch (e) {}
                hls = null;
            }
            stopEmbedClock();
            try { video.pause(); } catch (e) {}
            try {
                video.querySelectorAll('track').forEach(function (t) { t.remove(); });
                video.removeAttribute('src');
                video.load();
            } catch (e) {}
            if (typeof playerBuffering !== 'undefined' && playerBuffering) {
                playerBuffering.classList.add('hidden');
                playerBuffering.classList.remove('flex');
            }
            currentSubtitles = [];
            currentSubIdx = -1;

            // Clear subtitles, timeline markers, and skip/next overlays.
            const subEl = document.getElementById('subOverlay');
            if (subEl) subEl.innerHTML = '';
            lastSubRenderKey = '';
            setBurnedInUiState(false, null);
            hideModeNotice();
            skipIntroBtn.classList.add('hidden');
            skipOutroBtn.classList.add('hidden');
            nextOverlay.classList.add('hidden');
            nextOverlay.classList.remove('flex');
            const introMark = document.getElementById('scrubIntroMark');
            const outroMark = document.getElementById('scrubOutroMark');
            if (introMark) introMark.classList.add('hidden');
            if (outroMark) outroMark.classList.add('hidden');
            const playedBar = document.getElementById('scrubPlayed');
            const bufBar = document.getElementById('scrubBuffered');
            const thumb = document.getElementById('scrubThumb');
            const curT = document.getElementById('ctlCurTime');
            const durT = document.getElementById('ctlDurTime');
            if (playedBar) playedBar.style.width = '0%';
            if (bufBar) bufBar.style.width = '0%';
            if (thumb) thumb.style.left = '0%';
            if (curT) curT.textContent = '0:00';
            if (durT) durT.textContent = '0:00';

            // Update active episode identity + browser URL.
            EPISODE_ID = targetId;
            EPISODE_NUMBER = targetNumber;
            const nextUrl = watchHref(EPISODE_ID, EPISODE_NUMBER, audioValue);
            if (!opts.fromPopState && window.history && history.pushState) {
                try {
                    history.pushState({ epId: EPISODE_ID, epNumber: EPISODE_NUMBER, audio: audioValue }, '', nextUrl);
                } catch (e) {}
            }

            // Update page & HUD labels.
            const epText = 'Episode ' + EPISODE_NUMBER;
            document.title = ANIME.title + ' ' + epText + ' — BiblioAnime';
            const breadcrumbEp = document.getElementById('breadcrumbEpLabel');
            const hudEp = document.getElementById('hudEpLabel');
            const infoBadge = document.getElementById('infoEpBadge');
            if (breadcrumbEp) breadcrumbEp.textContent = epText;
            if (hudEp) hudEp.textContent = epText;
            if (infoBadge) infoBadge.textContent = epText;
            if (playerLoadingText) {
                const modeSuffix = hardsubServer ? (' · ' + burnedInLabel(hardsubServer === 'id' ? 'id' : 'en')) : '';
                playerLoadingText.textContent = 'Loading ' + epText + modeSuffix + '…';
            }
            window.dispatchEvent(new CustomEvent('biblio-episode-changed', {
                detail: { mediaType: 'anime', episodeKey: 'ep-' + EPISODE_NUMBER }
            }));

            updateEpisodeNavigation();
            hasPlaybackStarted = true;
            saveProgress(false, { onSwitch: true });
            loadAvailableModes(true);
            loadStream(false);
        }

        function updateEpisodeNavigation() {
            if (typeof syncEpisodeListActiveState === 'function') {
                syncEpisodeListActiveState();
            }

            const idx = allEpisodes.findIndex(function (e) { return Number(e.number) === Number(EPISODE_NUMBER); });
            const prev = idx > 0 ? allEpisodes[idx - 1] : null;
            const next = idx >= 0 && idx < allEpisodes.length - 1 ? allEpisodes[idx + 1] : null;

            prevEpisodeMeta = prev ? { id: prev.id, number: prev.number, title: prev.title || '' } : null;
            nextEpisodeMeta = next ? { id: next.id, number: next.number, title: next.title || '' } : null;

            const prevBtn = document.getElementById('prevEpBtn');
            const nextBtn = document.getElementById('nextEpBtn');
            if (prevBtn) {
                if (prev) {
                    prevBtn.dataset.epId = prev.id;
                    prevBtn.dataset.epN = prev.number;
                    prevBtn.dataset.epAudio = audioValue;
                    prevBtn.href = watchHref(prev.id, prev.number, audioValue);
                    prevBtn.classList.remove('hidden');
                    prevBtn.classList.add('inline-flex');
                } else {
                    prevBtn.classList.add('hidden');
                    prevBtn.classList.remove('inline-flex');
                }
            }
            if (nextBtn) {
                if (next) {
                    nextBtn.dataset.epId = next.id;
                    nextBtn.dataset.epN = next.number;
                    nextBtn.dataset.epAudio = audioValue;
                    nextBtn.href = watchHref(next.id, next.number, audioValue);
                    nextBtn.classList.remove('hidden');
                    nextBtn.classList.add('inline-flex');
                    nextEpisodeUrl = nextBtn.href;
                } else {
                    nextBtn.classList.add('hidden');
                    nextBtn.classList.remove('inline-flex');
                    nextEpisodeUrl = null;
                }
            }

            if (ctlNextEpBtn) {
                ctlNextEpBtn.classList.toggle('hidden', !next);
                if (next) ctlNextEpBtn.title = 'Next: Episode ' + next.number + ' (Shift+N)';
            }
            if (hudNextEpBtn) {
                hudNextEpBtn.classList.toggle('hidden', !next);
                hudNextEpBtn.classList.toggle('inline-flex', !!next);
                if (next && hudNextEpText) {
                    hudNextEpText.textContent = 'Ep ' + next.number;
                }
            }
        }

        function startUpNextCountdown() {
            if (!autoNextEnabled || autoNextDone || upNextCancelled || !nextEpisodeUrl || !upNextOverlay) return;
            autoNextDone = true;
            saveProgress(true);
            prefetchNextEpisodeStream();

            let remaining = 5;
            if (upNextPlayBtn) upNextPlayBtn.href = nextEpisodeUrl;
            if (upNextEpLabel) {
                upNextEpLabel.textContent = nextEpisodeMeta && nextEpisodeMeta.number
                    ? 'Episode ' + nextEpisodeMeta.number
                    : 'Episode ' + (EPISODE_NUMBER + 1);
            }
            if (upNextEpTitle) {
                const t = nextEpisodeMeta && nextEpisodeMeta.title ? nextEpisodeMeta.title : '';
                upNextEpTitle.textContent = t;
                upNextEpTitle.classList.toggle('hidden', !t);
            }
            if (upNextCountdownText) upNextCountdownText.textContent = 'Playing in ' + remaining + 's';
            if (upNextBar) {
                upNextBar.style.transition = 'none';
                upNextBar.style.width = '100%';
                void upNextBar.offsetWidth;
                upNextBar.style.transition = 'width 1s linear';
            }

            upNextOverlay.classList.remove('hidden');
            upNextOverlay.classList.add('flex');

            requestAnimationFrame(function () {
                if (upNextBar) upNextBar.style.width = '80%';
            });

            upNextTimer = setInterval(function () {
                remaining -= 1;
                if (remaining <= 0) {
                    clearInterval(upNextTimer);
                    upNextTimer = null;
                    goNextEpisode(true);
                    return;
                }
                if (upNextCountdownText) upNextCountdownText.textContent = 'Playing in ' + remaining + 's';
                if (upNextBar) upNextBar.style.width = Math.max(0, ((remaining - 1) / 5) * 100) + '%';
            }, 1000);
        }

        if (upNextPlayBtn) {
            upNextPlayBtn.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
                e.preventDefault();
                goNextEpisode(true);
            });
        }
        if (nextOverlay) {
            nextOverlay.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
                e.preventDefault();
                goNextEpisode(false);
            });
        }
        if (ctlNextEpBtn) {
            ctlNextEpBtn.addEventListener('click', function () { goNextEpisode(false); });
        }
        if (hudNextEpBtn) {
            hudNextEpBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                goNextEpisode(false);
            });
        }
        const prevEpBtnEl = document.getElementById('prevEpBtn');
        const nextEpBtnEl = document.getElementById('nextEpBtn');
        if (prevEpBtnEl) {
            prevEpBtnEl.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
                if (!prevEpisodeMeta) return;
                e.preventDefault();
                goPrevEpisode();
            });
        }
        if (nextEpBtnEl) {
            nextEpBtnEl.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
                if (!nextEpisodeMeta) return;
                e.preventDefault();
                goNextEpisode(false);
            });
        }
        window.addEventListener('popstate', function () {
            try {
                const params = new URLSearchParams(window.location.search);
                const epId = params.get('ep');
                const epN = parseInt(params.get('n') || '0', 10);
                if (epId && epN > 0 && (epId !== EPISODE_ID || epN !== EPISODE_NUMBER)) {
                    const found = allEpisodes.find(function (e) { return Number(e.number) === epN; });
                    switchEpisode(found || { id: epId, number: epN, title: '' }, { fromPopState: true });
                }
            } catch (err) {}
        });

        if (upNextCancelBtn) {
            upNextCancelBtn.addEventListener('click', function () {
                upNextCancelled = true;
                cancelUpNextCountdown();
            });
        }

        video.addEventListener('timeupdate', function () {
            const t = video.currentTime || 0;
            if (t > 1) hasPlaybackStarted = true;
            const now = Date.now();
            if (now - lastSavedAt >= 5000) {
                lastSavedAt = now;
                saveProgress(false);
            }
            updateSkipButtons();
            // Warm up next episode's stream.json 90s before the end (or during outro)
            // so clicking Next Episode or Up Next Play Now switches instantly.
            if (video.duration && isFinite(video.duration) && video.duration > 60) {
                const remaining = video.duration - t;
                if (remaining <= 90 || (outro && t >= outro.start)) {
                    prefetchNextEpisodeStream();
                }
            }
            if (video.duration && t > video.duration - 15) {
                if (nextEpisodeUrl) {
                    nextOverlay.href = nextEpisodeUrl;
                    nextOverlay.classList.remove('hidden');
                    nextOverlay.classList.add('flex');
                }
            } else {
                nextOverlay.classList.add('hidden');
                nextOverlay.classList.remove('flex');
            }
        });
        video.addEventListener('play', function () {
            if (upNextTimer) {
                upNextCancelled = false;
                autoNextDone = false;
                cancelUpNextCountdown();
            }
        });
        video.addEventListener('pause', () => saveProgress(false, { onPause: true }));
        video.addEventListener('seeked', function () {
            updateSkipButtons();
            renderActiveSubtitles();
            if (upNextTimer && video.duration && video.currentTime < video.duration - 2) {
                autoNextDone = false;
                cancelUpNextCountdown();
            }
        });
        video.addEventListener('ended', function () {
            saveProgress(true);
            startUpNextCountdown();
        });
        document.addEventListener('visibilitychange', function () { if (document.hidden) saveProgress(false, { keepalive: true }); });
        window.addEventListener('pagehide', () => saveProgress(false, { keepalive: true }));
        skipIntroBtn.addEventListener('click', function () {
            if (!intro) return;
            const dur = video.duration;
            video.currentTime = (dur && isFinite(dur) && dur > 0) ? Math.min(intro.end, Math.max(0, dur - 0.5)) : intro.end;
        });
        skipOutroBtn.addEventListener('click', function () {
            if (!outro) return;
            const dur = video.duration;
            video.currentTime = (dur && isFinite(dur) && dur > 0) ? Math.min(outro.end, Math.max(0, dur - 0.5)) : outro.end;
        });

        document.getElementById('retryBtn').addEventListener('click', function () { loadStream(true); });

        const embedWarningEl = document.getElementById('embedWarning');
        const dismissEmbedWarningBtn = document.getElementById('dismissEmbedWarning');
        if (dismissEmbedWarningBtn && embedWarningEl) {
            dismissEmbedWarningBtn.addEventListener('click', function () {
                embedWarningEl.classList.add('hidden');
                embedWarningEl.classList.remove('flex');
            });
        }

        function setEmbedWarning(show) {
            if (!embedWarningEl) return;
            embedWarningEl.classList.toggle('hidden', !show);
            embedWarningEl.classList.toggle('flex', !!show);
        }

        // Embed player: fallback for titles that only expose hosted embed pages.
        function playEmbed(src) {
            errorEl.style.display = 'none';
            loadingEl.style.display = 'none';
            const wrap = document.getElementById('playerWrap');
            if (!wrap) return;
            let frame = document.getElementById('embedFrame');
            if (!frame) {
                frame = document.createElement('iframe');
                frame.id = 'embedFrame';
                frame.className = 'absolute inset-0 z-30 h-full w-full border-0 bg-black';
                frame.setAttribute('allowfullscreen', 'true');
                frame.setAttribute('allow', 'autoplay; fullscreen; encrypted-media; picture-in-picture');
                frame.setAttribute('referrerpolicy', 'origin');
                wrap.appendChild(frame);
            }
            frame.src = src || ('https://player.vidplus.to/embed/anime/' + encodeURIComponent(ANIME.id) + '/' + EPISODE_NUMBER + '?dub=false');
            try { video.pause(); } catch (e) {}
            video.style.visibility = 'hidden';
            playMode = 'embed';
            applyVideoSharpness();
            wrap.classList.add('is-embed');
            setEmbedWarning(true);
            startEmbedClock();
            saveProgress(false);
        }
        document.getElementById('embedBtn').addEventListener('click', function () { playEmbed(); });

        // Episode list sidebar: watched badges, list/grid toggle, 100-ep ranges & auto-scroll
        const WATCHED_KEY = 'biblioanime_watched_' + ANIME.id;
        const EP_VIEW_KEY = 'biblioanime_ep_view';
        const EP_RANGE_SIZE = 100;
        let epViewMode = 'list';
        let epActiveRangeIdx = 0;

        function readWatchedSet() {
            try {
                const raw = JSON.parse(localStorage.getItem(WATCHED_KEY) || '[]');
                if (Array.isArray(raw)) return new Set(raw.map(Number).filter(function (n) { return n > 0; }));
            } catch (e) {}
            return new Set();
        }

        function markEpisodeWatched(epNum) {
            const n = Number(epNum);
            if (!n || n < 1) return;
            const set = readWatchedSet();
            if (set.has(n)) return;
            set.add(n);
            const arr = Array.from(set).slice(-2000);
            try { localStorage.setItem(WATCHED_KEY, JSON.stringify(arr)); } catch (e) {}
            if (allEpisodes.length && typeof renderEpisodeList === 'function') {
                renderEpisodeList(false);
            }
        }

        function paintEpViewToggle() {
            const listBtn = document.getElementById('epViewListBtn');
            const gridBtn = document.getElementById('epViewGridBtn');
            if (!listBtn || !gridBtn) return;
            const isGrid = epViewMode === 'grid';
            listBtn.setAttribute('aria-pressed', isGrid ? 'false' : 'true');
            gridBtn.setAttribute('aria-pressed', isGrid ? 'true' : 'false');
            listBtn.classList.toggle('bg-[#0f766e]', !isGrid);
            listBtn.classList.toggle('text-white', !isGrid);
            listBtn.classList.toggle('text-[#4c5b54]', isGrid);
            gridBtn.classList.toggle('bg-[#0f766e]', isGrid);
            gridBtn.classList.toggle('text-white', isGrid);
            gridBtn.classList.toggle('text-[#4c5b54]', !isGrid);
        }

        function scrollActiveEpisodeIntoList() {
            const listEl = document.getElementById('epList');
            if (!listEl) return;
            const activeEl = listEl.querySelector('a[data-ep-n="' + EPISODE_NUMBER + '"]');
            if (!activeEl) return;
            // Compute local container scrollTop directly so window never jumps.
            const listRect = listEl.getBoundingClientRect();
            const itemRect = activeEl.getBoundingClientRect();
            const targetTop = listEl.scrollTop + (itemRect.top - listRect.top) - (listEl.clientHeight / 2) + (activeEl.offsetHeight / 2);
            listEl.scrollTop = Math.max(0, targetTop);
        }

        function renderEpisodeRanges() {
            const rangeWrap = document.getElementById('epRangeWrap');
            if (!rangeWrap) return;
            if (allEpisodes.length <= EP_RANGE_SIZE) {
                rangeWrap.classList.add('hidden');
                rangeWrap.classList.remove('flex');
                rangeWrap.innerHTML = '';
                return;
            }
            const totalChunks = Math.ceil(allEpisodes.length / EP_RANGE_SIZE);
            if (epActiveRangeIdx >= totalChunks) epActiveRangeIdx = 0;
            rangeWrap.innerHTML = '';
            rangeWrap.classList.remove('hidden');
            rangeWrap.classList.add('flex');
            for (let i = 0; i < totalChunks; i++) {
                const startEp = allEpisodes[i * EP_RANGE_SIZE];
                const endEp = allEpisodes[Math.min(allEpisodes.length - 1, (i + 1) * EP_RANGE_SIZE - 1)];
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.setAttribute('role', 'tab');
                const active = i === epActiveRangeIdx;
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
                btn.className = 'ep-range-pill flex-shrink-0 rounded-lg border px-2.5 py-1 text-[11px] font-semibold tabular-nums transition-colors '
                    + (active
                        ? 'border-[#0f766e] bg-[#0f766e] text-white'
                        : 'border-[#dcd2bd] bg-[#fbf9f4] text-[#4c5b54] hover:border-[#0f766e]/50 hover:text-[#0f766e]');
                btn.textContent = (startEp ? startEp.number : (i * EP_RANGE_SIZE + 1)) + '–' + (endEp ? endEp.number : ((i + 1) * EP_RANGE_SIZE));
                btn.addEventListener('click', function () {
                    epActiveRangeIdx = i;
                    renderEpisodeRanges();
                    renderEpisodeList(false);
                });
                rangeWrap.appendChild(btn);
            }
        }

        function renderEpisodeList(shouldAutoScroll) {
            const listEl = document.getElementById('epList');
            const epSearchInput = document.getElementById('epSearchInput');
            const epSearchEmpty = document.getElementById('epSearchEmpty');
            if (!listEl || !allEpisodes.length) return;

            const q = epSearchInput ? epSearchInput.value.trim().toLowerCase() : '';
            const watched = readWatchedSet();

            let slice = allEpisodes;
            if (q !== '') {
                slice = allEpisodes.filter(function (ep) {
                    const hay = ('episode ' + ep.number + ' ep ' + ep.number + ' ' + (ep.title || '')).toLowerCase();
                    return hay.includes(q);
                });
            } else if (allEpisodes.length > EP_RANGE_SIZE) {
                const start = epActiveRangeIdx * EP_RANGE_SIZE;
                slice = allEpisodes.slice(start, start + EP_RANGE_SIZE);
            }

            listEl.innerHTML = '';
            if (epViewMode === 'grid') {
                listEl.className = 'custom-scroll grid max-h-[560px] grid-cols-5 gap-1.5 overflow-y-auto pr-1';
            } else {
                listEl.className = 'custom-scroll max-h-[560px] space-y-1.5 overflow-y-auto pr-1';
            }

            slice.forEach(function (ep) {
                const isActive = Number(ep.number) === Number(EPISODE_NUMBER);
                const isWatched = !isActive && watched.has(Number(ep.number));
                const a = document.createElement('a');
                a.dataset.epId = ep.id;
                a.dataset.epN = ep.number;
                a.dataset.epAudio = audioValue;
                a.href = watchHref(ep.id, ep.number, audioValue);
                if (isActive) a.setAttribute('aria-current', 'page');

                if (epViewMode === 'grid') {
                    a.title = 'Episode ' + ep.number + (ep.title ? ' — ' + ep.title : '') + (isWatched ? ' (Watched)' : '');
                    a.className = 'ep-grid-tile relative flex h-10 items-center justify-center rounded-xl text-xs font-semibold tabular-nums transition-colors '
                        + (isActive
                            ? 'bg-[#0f766e] text-white font-bold shadow-sm'
                            : (isWatched
                                ? 'ep-item-watched bg-[#f1ebd8] text-[#6f7e75] hover:bg-[#e6dfcd] hover:text-[#172a37]'
                                : 'bg-[#fbf9f4] text-[#172a37] border border-[#e0d9c8] hover:border-[#0f766e]/55 hover:text-[#0f766e]'));
                    const numText = document.createElement('span');
                    numText.textContent = String(ep.number);
                    a.appendChild(numText);
                    if (isWatched) {
                        const dot = document.createElement('span');
                        dot.className = 'absolute top-1 right-1 h-1.5 w-1.5 rounded-full bg-[#0f766e]/70';
                        dot.setAttribute('aria-hidden', 'true');
                        a.appendChild(dot);
                    }
                } else {
                    a.className = 'flex items-center gap-3 rounded-xl px-3 py-2 text-sm transition-colors '
                        + (isActive
                            ? 'bg-[#0f766e] font-bold text-white'
                            : (isWatched
                                ? 'ep-item-watched font-medium text-[#6f7e75] hover:bg-[#f6f1e8] hover:text-[#172a37]'
                                : 'font-semibold text-[#4c5b54] hover:bg-[#f6f1e8] hover:text-[#172a37]'));

                    const badge = document.createElement('span');
                    badge.className = 'flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg text-xs font-bold tabular-nums '
                        + (isActive
                            ? 'bg-white/20 text-white'
                            : (isWatched
                                ? 'bg-[#0f766e]/12 text-[#0f766e]'
                                : 'bg-[#f6f1e8] text-[#172a37]'));
                    if (isActive) {
                        const playIcon = document.createElement('span');
                        playIcon.className = 'text-xs leading-none';
                        playIcon.setAttribute('data-lucide', 'play');
                        playIcon.setAttribute('aria-hidden', 'true');
                        badge.appendChild(playIcon);
                    } else if (isWatched) {
                        const checkIcon = document.createElement('span');
                        checkIcon.className = 'text-xs leading-none';
                        checkIcon.setAttribute('data-lucide', 'check');
                        checkIcon.setAttribute('aria-hidden', 'true');
                        badge.appendChild(checkIcon);
                    } else {
                        badge.textContent = String(ep.number);
                    }

                    const textWrap = document.createElement('span');
                    textWrap.className = 'min-w-0 flex-1';
                    const epNumSpan = document.createElement('span');
                    epNumSpan.className = 'block tabular-nums';
                    epNumSpan.textContent = 'Episode ' + ep.number;
                    textWrap.appendChild(epNumSpan);
                    if (ep.title) {
                        const titleSpan = document.createElement('span');
                        titleSpan.className = 'block truncate text-[11px] font-medium opacity-70';
                        titleSpan.textContent = ep.title;
                        textWrap.appendChild(titleSpan);
                    }

                    a.appendChild(badge);
                    a.appendChild(textWrap);
                }

                a.addEventListener('click', function (ev) {
                    if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey || ev.button !== 0) return;
                    ev.preventDefault();
                    switchEpisode(ep);
                });
                listEl.appendChild(a);
            });

            if (epSearchEmpty) epSearchEmpty.classList.toggle('hidden', slice.length > 0);
            if (typeof window.renderLucideIcons === 'function') window.renderLucideIcons(listEl);
            if (shouldAutoScroll) {
                requestAnimationFrame(scrollActiveEpisodeIntoList);
            }
        }

        function syncEpisodeListActiveState() {
            if (!allEpisodes.length) return;
            const idx = allEpisodes.findIndex(function (e) { return Number(e.number) === Number(EPISODE_NUMBER); });
            if (idx >= 0 && allEpisodes.length > EP_RANGE_SIZE) {
                const targetChunk = Math.floor(idx / EP_RANGE_SIZE);
                if (targetChunk !== epActiveRangeIdx) {
                    epActiveRangeIdx = targetChunk;
                    renderEpisodeRanges();
                }
            }
            renderEpisodeList(true);
        }

        (async function () {
            const listEl = document.getElementById('epList');
            try {
                const res = await fetch(EPISODES_URL + '?audio=' + encodeURIComponent(audioValue));
                const data = await res.json();
                const eps = data.episodes || [];
                allEpisodes = eps;
                if (data.audioAvailable && typeof data.audioAvailable.dub === 'boolean') {
                    dubAvailable = data.audioAvailable.dub;
                }
                paintAudioButtons();
                if (!eps.length) {
                    listEl.innerHTML = '<p class="py-6 text-center text-xs font-medium text-[#84948a]">No episodes available yet.</p>';
                    return;
                }

                const epCountBadge = document.getElementById('epCountBadge');
                if (epCountBadge) {
                    epCountBadge.textContent = String(eps.length);
                    epCountBadge.classList.remove('hidden');
                }

                // Default to compact Grid for series > 24 eps unless user saved a preference.
                let savedView = null;
                try { savedView = localStorage.getItem(EP_VIEW_KEY); } catch (e) {}
                if (savedView === 'grid' || savedView === 'list') {
                    epViewMode = savedView;
                } else {
                    epViewMode = eps.length > 24 ? 'grid' : 'list';
                }

                const epViewToggle = document.getElementById('epViewToggle');
                const epViewListBtn = document.getElementById('epViewListBtn');
                const epViewGridBtn = document.getElementById('epViewGridBtn');
                if (epViewToggle && eps.length > 1) {
                    epViewToggle.classList.remove('hidden');
                    epViewToggle.classList.add('inline-flex');
                    paintEpViewToggle();
                    if (epViewListBtn) {
                        epViewListBtn.addEventListener('click', function () {
                            epViewMode = 'list';
                            try { localStorage.setItem(EP_VIEW_KEY, 'list'); } catch (e) {}
                            paintEpViewToggle();
                            renderEpisodeList(true);
                        });
                    }
                    if (epViewGridBtn) {
                        epViewGridBtn.addEventListener('click', function () {
                            epViewMode = 'grid';
                            try { localStorage.setItem(EP_VIEW_KEY, 'grid'); } catch (e) {}
                            paintEpViewToggle();
                            renderEpisodeList(true);
                        });
                    }
                }

                // Select initial range chunk containing the current episode.
                const curIdx = eps.findIndex(function (e) { return Number(e.number) === Number(EPISODE_NUMBER); });
                epActiveRangeIdx = curIdx >= 0 ? Math.floor(curIdx / EP_RANGE_SIZE) : 0;
                renderEpisodeRanges();

                // Enable live episode search filter when there are multiple episodes
                const epSearchWrap = document.getElementById('epSearchWrap');
                const epSearchInput = document.getElementById('epSearchInput');
                const epSearchClear = document.getElementById('epSearchClear');
                if (epSearchWrap && epSearchInput && eps.length > 6) {
                    epSearchWrap.classList.remove('hidden');
                    const onFilter = function () {
                        if (epSearchClear) epSearchClear.classList.toggle('hidden', epSearchInput.value.trim() === '');
                        renderEpisodeList(false);
                    };
                    epSearchInput.addEventListener('input', onFilter);
                    if (epSearchClear) {
                        epSearchClear.addEventListener('click', function () {
                            epSearchInput.value = '';
                            onFilter();
                            epSearchInput.focus();
                        });
                    }
                }

                updateEpisodeNavigation();
            } catch (e) {
                listEl.innerHTML = '<p class="py-6 text-center text-xs font-medium text-[#84948a]">Failed to load the episode list.</p>';
            }
        })();

        // ===== Custom Cinema Video Player Controls Engine =====
        const playerWrap = document.getElementById('playerWrap');
        const playerHitLayer = document.getElementById('playerHitLayer');
        const playerHud = document.getElementById('playerHud');
        const playerBuffering = document.getElementById('playerBuffering');
        const feedbackWrap = document.getElementById('playerFeedback');
        const feedbackIcon = document.getElementById('playerFeedbackIcon');
        const feedbackText = document.getElementById('playerFeedbackText');
        const scrubberWrap = document.getElementById('scrubberWrap');
        const scrubberTooltip = document.getElementById('scrubberTooltip');
        const scrubBuffered = document.getElementById('scrubBuffered');
        const scrubPlayed = document.getElementById('scrubPlayed');
        const scrubThumb = document.getElementById('scrubThumb');
        const scrubIntroMark = document.getElementById('scrubIntroMark');
        const scrubOutroMark = document.getElementById('scrubOutroMark');
        const ctlPlayBtn = document.getElementById('ctlPlayBtn');
        const ctlPlayIcon = document.getElementById('ctlPlayIcon');
        const ctlMobilePlayBtn = document.getElementById('ctlMobilePlayBtn');
        const ctlMobilePlayIcon = document.getElementById('ctlMobilePlayIcon');
        const ctlMobileBack5Btn = document.getElementById('ctlMobileBack5Btn');
        const ctlMobileFwd5Btn = document.getElementById('ctlMobileFwd5Btn');
        const seekRippleLeft = document.getElementById('seekRippleLeft');
        const seekRippleLeftText = document.getElementById('seekRippleLeftText');
        const seekRippleRight = document.getElementById('seekRippleRight');
        const seekRippleRightText = document.getElementById('seekRippleRightText');
        const fsPullHint = document.getElementById('fsPullHint');
        const fsPullHintText = document.getElementById('fsPullHintText');
        const subOverlayElRef = document.getElementById('subOverlay');
        const ctlBack10Btn = document.getElementById('ctlBack10Btn');
        const ctlFwd10Btn = document.getElementById('ctlFwd10Btn');
        const ctlMuteBtn = document.getElementById('ctlMuteBtn');
        const ctlVolIcon = document.getElementById('ctlVolIcon');
        const ctlVolSlider = document.getElementById('ctlVolSlider');
        const ctlCurTime = document.getElementById('ctlCurTime');
        const ctlDurTime = document.getElementById('ctlDurTime');
        const ctlSpeedBtn = document.getElementById('ctlSpeedBtn');
        const ctlSpeedLabel = document.getElementById('ctlSpeedLabel');
        const ctlSpeedMenu = document.getElementById('ctlSpeedMenu');
        const ctlSettingsBtn = document.getElementById('ctlSettingsBtn');
        const ctlSettingsMenu = document.getElementById('ctlSettingsMenu');
        const ctlLockBtn = document.getElementById('ctlLockBtn');
        const playerUnlockPill = document.getElementById('playerUnlockPill');
        const holdSpeedPill = document.getElementById('holdSpeedPill');
        const ctlCcBtn = document.getElementById('ctlCcBtn');
        const ctlPipBtn = document.getElementById('ctlPipBtn');
        const ctlFsBtn = document.getElementById('ctlFsBtn');
        const ctlFsIcon = document.getElementById('ctlFsIcon');

        let feedbackTimer = null;
        let idleTimer = null;
        let isScrubbing = false;
        let isScreenLocked = false;
        let unlockPillTimer = null;
        let seekRippleTimer = null;
        let seekRippleSide = null;
        let seekRippleAcc = 0;

        function isAnyHudMenuOpen() {
            const speedOpen = ctlSpeedMenu && !ctlSpeedMenu.classList.contains('hidden');
            const settingsOpen = ctlSettingsMenu && !ctlSettingsMenu.classList.contains('hidden');
            return !!(speedOpen || settingsOpen);
        }

        // Nudge past small initial PTS gaps (e.g. first HLS segment starts at 0.2s–1.5s)
        function nudgePastStartGap() {
            if (!video || playMode === 'embed' || !video.buffered || video.buffered.length === 0) return;
            const firstStart = video.buffered.start(0);
            if (video.currentTime < firstStart - 0.05 && firstStart > 0 && firstStart < 3.5) {
                video.currentTime = firstStart + 0.04;
            }
        }

        // Nudge past small internal buffer holes when hls.js reports bufferStalledError
        function nudgePastBufferHole() {
            if (!video || playMode === 'embed' || !video.buffered || video.buffered.length === 0) return;
            const cur = video.currentTime;
            for (let i = 0; i < video.buffered.length; i++) {
                const start = video.buffered.start(i);
                const end = video.buffered.end(i);
                if (cur >= start && cur <= end) return; // already inside buffered range
                if (start > cur && start - cur < 3.5) {
                    video.currentTime = start + 0.05;
                    if (!video.paused) video.play().catch(function () {});
                    return;
                }
            }
        }

        function showSeekRipple(delta) {
            const side = delta < 0 ? 'left' : 'right';
            if (seekRippleSide === side && seekRippleTimer) {
                seekRippleAcc += delta;
            } else {
                seekRippleSide = side;
                seekRippleAcc = delta;
            }
            if (seekRippleLeft) seekRippleLeft.classList.toggle('is-visible', side === 'left');
            if (seekRippleRight) seekRippleRight.classList.toggle('is-visible', side === 'right');
            if (side === 'left' && seekRippleLeftText) {
                seekRippleLeftText.textContent = seekRippleAcc + 's';
            }
            if (side === 'right' && seekRippleRightText) {
                seekRippleRightText.textContent = '+' + seekRippleAcc + 's';
            }
            clearTimeout(seekRippleTimer);
            seekRippleTimer = setTimeout(function () {
                if (seekRippleLeft) seekRippleLeft.classList.remove('is-visible');
                if (seekRippleRight) seekRippleRight.classList.remove('is-visible');
                seekRippleSide = null;
                seekRippleAcc = 0;
                seekRippleTimer = null;
            }, 750);
        }

        function fmtClock(sec) {
            if (!isFinite(sec) || sec < 0) sec = 0;
            sec = Math.floor(sec);
            const h = Math.floor(sec / 3600);
            const m = Math.floor((sec % 3600) / 60);
            const s = sec % 60;
            const ss = String(s).padStart(2, '0');
            return h > 0 ? h + ':' + String(m).padStart(2, '0') + ':' + ss : m + ':' + ss;
        }

        function setIcon(el, name) {
            if (!el || !name) return;
            if (typeof window.setLucideIcon === 'function') {
                window.setLucideIcon(el, name);
            } else {
                el.setAttribute('data-lucide', name);
            }
        }

        function showHudFeedback(icon, text) {
            if (!feedbackWrap || !feedbackIcon) return;
            setIcon(feedbackIcon, icon);
            if (feedbackText) {
                if (text) {
                    feedbackText.textContent = text;
                    feedbackText.classList.remove('hidden');
                } else {
                    feedbackText.classList.add('hidden');
                }
            }
            feedbackWrap.style.opacity = '1';
            feedbackWrap.style.transform = 'scale(1)';
            clearTimeout(feedbackTimer);
            feedbackTimer = setTimeout(function () {
                feedbackWrap.style.opacity = '0';
                feedbackWrap.style.transform = 'scale(0.9)';
            }, 600);
        }

        function paintTimelineMarkers() {
            const dur = video.duration;
            if (!dur || !isFinite(dur) || dur <= 0) return;
            const paintSlot = function (el, slot) {
                if (!el) return;
                if (slot && slot.end > slot.start) {
                    const start = Math.max(0, Math.min(dur, slot.start));
                    const end = Math.max(0, Math.min(dur, slot.end));
                    if (end > start) {
                        el.style.left = ((start / dur) * 100) + '%';
                        el.style.width = (((end - start) / dur) * 100) + '%';
                        el.classList.remove('hidden');
                        return;
                    }
                }
                el.classList.add('hidden');
            };
            paintSlot(scrubIntroMark, intro);
            paintSlot(scrubOutroMark, outro);
        }

        let lastTimelineCur = '';
        let lastTimelineDur = '';
        let lastTimelinePct = -1;
        let lastTimelineBuf = -1;

        function paintTimeline(force) {
            if (!force && !isScrubbing && playerWrap && playerWrap.classList.contains('hide-ui')) {
                return;
            }
            const dur = video.duration;
            const cur = video.currentTime || 0;
            const curText = fmtClock(cur);
            const durText = fmtClock(dur || 0);
            if (ctlCurTime && curText !== lastTimelineCur) {
                ctlCurTime.textContent = curText;
                lastTimelineCur = curText;
            }
            if (ctlDurTime && durText !== lastTimelineDur) {
                ctlDurTime.textContent = durText;
                lastTimelineDur = durText;
            }
            if (!isScrubbing && dur && isFinite(dur) && dur > 0) {
                const pct = Math.round(Math.max(0, Math.min(100, (cur / dur) * 100)) * 10) / 10;
                if (pct !== lastTimelinePct) {
                    lastTimelinePct = pct;
                    if (scrubPlayed) scrubPlayed.style.width = pct + '%';
                    if (scrubThumb) scrubThumb.style.left = pct + '%';
                    if (scrubberWrap) {
                        scrubberWrap.setAttribute('aria-valuenow', String(Math.round(pct)));
                        scrubberWrap.setAttribute('aria-valuetext', curText + ' of ' + durText);
                    }
                }
            }
            if (scrubBuffered && dur && isFinite(dur) && dur > 0 && video.buffered && video.buffered.length > 0) {
                let end = 0;
                for (let i = 0; i < video.buffered.length; i++) {
                    if (video.buffered.start(i) <= cur + 1 && video.buffered.end(i) > end) {
                        end = video.buffered.end(i);
                    }
                }
                const bufPct = Math.round(Math.min(100, (end / dur) * 100) * 10) / 10;
                if (bufPct !== lastTimelineBuf) {
                    lastTimelineBuf = bufPct;
                    scrubBuffered.style.width = bufPct + '%';
                }
            }
        }

        function paintPlayIcon() {
            const iconName = (video.paused || video.ended) ? 'play' : 'pause';
            if (ctlPlayIcon) setIcon(ctlPlayIcon, iconName);
            if (ctlMobilePlayIcon) setIcon(ctlMobilePlayIcon, iconName);
        }

        function paintVolume() {
            const muted = video.muted || video.volume === 0;
            if (ctlVolIcon) {
                setIcon(ctlVolIcon, muted ? 'volume-x' : (video.volume < 0.5 ? 'volume-1' : 'volume-2'));
            }
            if (ctlVolSlider) {
                ctlVolSlider.value = muted ? '0' : String(video.volume);
            }
        }

        function togglePlay(withFeedback) {
            if (playMode === 'embed') return;
            if (video.paused || video.ended) {
                video.play().catch(function () {});
                if (withFeedback) showHudFeedback('play', '');
            } else {
                video.pause();
                if (withFeedback) showHudFeedback('pause', '');
            }
        }

        function seekBy(delta) {
            if (playMode === 'embed' || !video.duration || isNaN(video.duration)) return;
            let minTime = 0;
            if (video.buffered && video.buffered.length > 0) {
                const firstStart = video.buffered.start(0);
                if (firstStart > 0 && firstStart < 3.0) {
                    minTime = firstStart + 0.02;
                }
            }
            video.currentTime = Math.min(Math.max(minTime, video.currentTime + delta), Math.max(minTime, video.duration - 0.5));
            paintTimeline();
            showSeekRipple(delta);
        }

        function lockLandscapeIfMobile() {
            const isMobileLike = window.matchMedia('(pointer: coarse)').matches || Math.min(window.screen.width, window.screen.height) <= 900;
            if (!isMobileLike) return;
            try {
                if (screen.orientation && typeof screen.orientation.lock === 'function') {
                    screen.orientation.lock('landscape').catch(function () {});
                }
            } catch (e) {}
        }

        function unlockOrientationSafe() {
            try {
                if (screen.orientation && typeof screen.orientation.unlock === 'function') {
                    screen.orientation.unlock();
                }
            } catch (e) {}
        }

        function toggleFullscreen() {
            if (!playerWrap) return;
            const fs = document.fullscreenElement || document.webkitFullscreenElement;
            if (fs) {
                unlockOrientationSafe();
                (document.exitFullscreen || document.webkitExitFullscreen || function () {}).call(document);
            } else if (playerWrap.requestFullscreen) {
                playerWrap.requestFullscreen().then(function () {
                    lockLandscapeIfMobile();
                }).catch(function () {
                    if (video && video.webkitEnterFullscreen) {
                        video.webkitEnterFullscreen();
                    }
                });
            } else if (playerWrap.webkitRequestFullscreen) {
                playerWrap.webkitRequestFullscreen();
                lockLandscapeIfMobile();
            } else if (video.webkitEnterFullscreen) {
                video.webkitEnterFullscreen();
            }
        }

        function paintFsIcon() {
            if (!ctlFsIcon) return;
            const fs = document.fullscreenElement || document.webkitFullscreenElement;
            setIcon(ctlFsIcon, fs ? 'minimize' : 'maximize');
        }

        // HUD Auto-hide (works in both normal & fullscreen playback)
        function showHud() {
            if (!playerWrap) return;
            const wasHidden = playerWrap.classList.contains('hide-ui');
            playerWrap.classList.remove('hide-ui');
            if (wasHidden) paintTimeline(true);
            clearTimeout(idleTimer);
            idleTimer = null;
        }

        function armIdleHide() {
            showHud();
            if (playMode === 'embed' || isScreenLocked) return;
            const isTouch = window.matchMedia('(pointer: coarse)').matches;
            const delayMs = isTouch ? 3500 : 2600;
            if (!video.paused && !isScrubbing && !isAnyHudMenuOpen()) {
                idleTimer = setTimeout(function () {
                    if (!video.paused && !isScrubbing && !isAnyHudMenuOpen()) {
                        playerWrap.classList.add('hide-ui');
                    }
                }, delayMs);
            }
        }

        // Restore saved volume & speed
        try {
            const savedVol = parseFloat(localStorage.getItem('biblioanime_vol'));
            if (isFinite(savedVol) && savedVol >= 0 && savedVol <= 1) video.volume = savedVol;
            if (localStorage.getItem('biblioanime_muted') === '1') video.muted = true;
            const savedSpd = parseFloat(localStorage.getItem('biblioanime_speed'));
            if (isFinite(savedSpd) && savedSpd >= 0.5 && savedSpd <= 2) {
                video.playbackRate = savedSpd;
                if (ctlSpeedLabel) ctlSpeedLabel.textContent = savedSpd + 'x';
                document.querySelectorAll('.ctl-speed-opt').forEach(function (b) {
                    b.classList.toggle('is-active', parseFloat(b.dataset.speed) === savedSpd);
                });
            }
        } catch (e) {}
        paintVolume();
        paintPlayIcon();

        // Wire buttons
        if (ctlPlayBtn) ctlPlayBtn.addEventListener('click', function () { togglePlay(false); armIdleHide(); });
        if (ctlMobilePlayBtn) ctlMobilePlayBtn.addEventListener('click', function (e) { e.stopPropagation(); togglePlay(false); armIdleHide(); });
        if (ctlMobileBack5Btn) ctlMobileBack5Btn.addEventListener('click', function (e) { e.stopPropagation(); seekBy(-5); armIdleHide(); });
        if (ctlMobileFwd5Btn) ctlMobileFwd5Btn.addEventListener('click', function (e) { e.stopPropagation(); seekBy(5); armIdleHide(); });
        if (ctlBack10Btn) ctlBack10Btn.addEventListener('click', function () { seekBy(-10); armIdleHide(); });
        if (ctlFwd10Btn) ctlFwd10Btn.addEventListener('click', function () { seekBy(10); armIdleHide(); });
        if (ctlCcBtn) ctlCcBtn.addEventListener('click', function () { toggleCC(); armIdleHide(); });
        if (ctlFsBtn) ctlFsBtn.addEventListener('click', function () { toggleFullscreen(); });

        if (ctlMuteBtn) {
            ctlMuteBtn.addEventListener('click', function () {
                video.muted = !video.muted;
                if (!video.muted && video.volume === 0) video.volume = 0.7;
                try { localStorage.setItem('biblioanime_muted', video.muted ? '1' : '0'); } catch (e) {}
                paintVolume();
                armIdleHide();
            });
        }
        if (ctlVolSlider) {
            ctlVolSlider.addEventListener('input', function () {
                const v = parseFloat(ctlVolSlider.value);
                if (!isFinite(v)) return;
                video.volume = Math.max(0, Math.min(1, v));
                video.muted = video.volume === 0;
                try {
                    localStorage.setItem('biblioanime_vol', String(video.volume));
                    localStorage.setItem('biblioanime_muted', video.muted ? '1' : '0');
                } catch (e) {}
                paintVolume();
            });
        }

        // Playback speed menu & shared setter (keeps desktop quick pill + HUD Settings in sync)
        function setPlaybackSpeed(spd, announce) {
            if (!isFinite(spd) || spd < 0.5 || spd > 2) return;
            video.playbackRate = spd;
            if (ctlSpeedLabel) ctlSpeedLabel.textContent = spd + 'x';
            if (ctlSpeedMenu) {
                ctlSpeedMenu.querySelectorAll('.ctl-speed-opt').forEach(function (b) {
                    b.classList.toggle('is-active', Math.abs(parseFloat(b.dataset.speed) - spd) < 0.01);
                });
            }
            try { localStorage.setItem('biblioanime_speed', String(spd)); } catch (err) {}
            if (typeof syncHudSettingsSummary === 'function') syncHudSettingsSummary();
            if (announce) showHudFeedback('gauge', spd + 'x');
        }

        if (ctlSpeedBtn && ctlSpeedMenu) {
            ctlSpeedBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                if (ctlSettingsMenu && !ctlSettingsMenu.classList.contains('hidden')) {
                    ctlSettingsMenu.classList.add('hidden');
                    if (ctlSettingsBtn) ctlSettingsBtn.setAttribute('aria-expanded', 'false');
                }
                const opening = ctlSpeedMenu.classList.contains('hidden');
                ctlSpeedMenu.classList.toggle('hidden');
                ctlSpeedBtn.setAttribute('aria-expanded', opening ? 'true' : 'false');
                showHud();
            });
            ctlSpeedMenu.addEventListener('click', function (e) {
                const opt = e.target.closest('.ctl-speed-opt');
                if (!opt) return;
                const spd = parseFloat(opt.dataset.speed);
                if (!isFinite(spd)) return;
                setPlaybackSpeed(spd, true);
                ctlSpeedMenu.classList.add('hidden');
                ctlSpeedBtn.setAttribute('aria-expanded', 'false');
                armIdleHide();
            });
            document.addEventListener('click', function (e) {
                if (!ctlSpeedMenu.classList.contains('hidden') && !ctlSpeedMenu.contains(e.target) && e.target !== ctlSpeedBtn) {
                    ctlSpeedMenu.classList.add('hidden');
                    ctlSpeedBtn.setAttribute('aria-expanded', 'false');
                }
            });
        }

        // ===== In-Player Quick Settings Popover (works in Normal & Fullscreen) =====
        const hudSettingsMain = document.getElementById('hudSettingsMain');
        const hudSettingsSub = document.getElementById('hudSettingsSub');
        const hudSettingsBackBtn = document.getElementById('hudSettingsBackBtn');
        const hudSettingsSubTitle = document.getElementById('hudSettingsSubTitle');
        const hudSettingsSubList = document.getElementById('hudSettingsSubList');
        const hudToggleAutoNext = document.getElementById('hudToggleAutoNext');
        const hudToggleAutoSkip = document.getElementById('hudToggleAutoSkip');

        function paintHudSwitch(btn, on) {
            if (!btn) return;
            btn.setAttribute('aria-checked', on ? 'true' : 'false');
            const track = btn.querySelector('.hud-switch');
            if (track) track.classList.toggle('is-on', !!on);
        }

        function syncHudSettingsSummary() {
            if (!hudSettingsReady) return;
            const modeRow = document.getElementById('hudSetModeRow');
            const modeVal = document.getElementById('hudSetModeVal');
            const qualVal = document.getElementById('hudSetQualityVal');
            const sharpVal = document.getElementById('hudSetSharpVal');
            const subRow = document.getElementById('hudSetSubRow');
            const subVal = document.getElementById('hudSetSubVal');
            const styleRow = document.getElementById('hudSetSubStyleRow');
            const styleVal = document.getElementById('hudSetSubStyleVal');
            const speedVal = document.getElementById('hudSetSpeedVal');

            const hasModes = MODE_IDS.length > 1 && audioValue !== 'dub' && modeDropdown && modeDropdown.menu && modeDropdown.menu.querySelectorAll('.pill-option').length > 1;
            if (modeRow) modeRow.classList.toggle('hidden', !hasModes);
            const mLbl = document.getElementById('modeBtnLabel');
            if (modeVal && mLbl) modeVal.textContent = mLbl.textContent.trim() || 'Standard';

            const qLbl = document.getElementById('qualityBtnLabel');
            if (qualVal && qLbl) qualVal.textContent = qLbl.textContent.trim() || 'Auto';

            if (sharpVal) sharpVal.textContent = sharpDisplayText();

            const sLbl = document.getElementById('subtitleBtnLabel');
            if (subVal && sLbl) subVal.textContent = sLbl.textContent.trim() || 'Off';
            if (subRow) subRow.disabled = !!(subtitleDropdown && subtitleDropdown.btn && subtitleDropdown.btn.disabled);

            if (styleRow) styleRow.classList.toggle('hidden', !!isHardSubActive);
            if (styleVal) styleVal.textContent = (SUB_STYLE_LABELS[subStylePref] || 'Clean') + ' · ' + subSizePref.toUpperCase();

            if (speedVal) speedVal.textContent = (video.playbackRate || 1) + 'x';
            paintHudSwitch(hudToggleAutoNext, autoNextEnabled);
            paintHudSwitch(hudToggleAutoSkip, autoSkipEnabled);
        }

        function closeHudSettings() {
            if (!ctlSettingsMenu) return;
            ctlSettingsMenu.classList.add('hidden');
            if (ctlSettingsBtn) ctlSettingsBtn.setAttribute('aria-expanded', 'false');
            if (hudSettingsMain) hudSettingsMain.classList.remove('hidden');
            if (hudSettingsSub) hudSettingsSub.classList.add('hidden');
        }

        function openHudSettingsSub(view) {
            if (!hudSettingsMain || !hudSettingsSub || !hudSettingsSubList || !hudSettingsSubTitle) return;
            hudSettingsSubList.innerHTML = '';

            const addOption = function (label, isActive, onSelect) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'hud-sub-opt' + (isActive ? ' is-active' : '');
                const txt = document.createElement('span');
                txt.className = 'truncate';
                txt.textContent = label;
                btn.appendChild(txt);
                if (isActive) {
                    const chk = document.createElement('span');
                    chk.className = 'text-xs flex-shrink-0';
                    chk.setAttribute('data-lucide', 'check');
                    chk.setAttribute('aria-hidden', 'true');
                    btn.appendChild(chk);
                }
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    onSelect();
                    syncHudSettingsSummary();
                    closeHudSettings();
                    armIdleHide();
                });
                hudSettingsSubList.appendChild(btn);
            };

            if (view === 'mode' && modeDropdown && modeDropdown.menu) {
                hudSettingsSubTitle.textContent = 'Mode';
                modeDropdown.menu.querySelectorAll('.pill-option').forEach(function (opt) {
                    const val = opt.dataset.value || '';
                    addOption(opt.textContent.trim(), opt.classList.contains('is-active'), function () {
                        modeDropdown.setActive(val);
                        modeDropdown.triggerPick(val);
                    });
                });
            } else if (view === 'quality' && qualityDropdown && qualityDropdown.menu) {
                hudSettingsSubTitle.textContent = 'Quality';
                const opts = qualityDropdown.menu.querySelectorAll('.pill-option');
                if (!opts.length) {
                    const msg = document.createElement('p');
                    msg.className = 'px-2.5 py-2 text-xs text-white/60';
                    msg.textContent = 'Single source quality';
                    hudSettingsSubList.appendChild(msg);
                } else {
                    opts.forEach(function (opt) {
                        const val = opt.dataset.value || '';
                        addOption(opt.textContent.trim(), opt.classList.contains('is-active'), function () {
                            qualityDropdown.setActive(val);
                            qualityDropdown.triggerPick(val);
                        });
                    });
                }
            } else if (view === 'sharpness') {
                hudSettingsSubTitle.textContent = 'Sharpness';
                [
                    { val: 'off', label: 'Off — Original' },
                    { val: 'a4k-fast', label: 'Anime4K · Fast (Mobile & Laptop)' },
                    { val: 'a4k-hq', label: 'Anime4K · HQ (Best lines)' },
                    { val: 'crisp', label: 'Crisp — Light filter' },
                    { val: 'soft', label: 'Soft — Subtle filter' },
                ].forEach(function (preset) {
                    addOption(preset.label, sharpPref === preset.val, function () {
                        setSharpPref(preset.val, true);
                    });
                });
                const divider = document.createElement('div');
                divider.className = 'my-1.5 border-t border-white/10';
                hudSettingsSubList.appendChild(divider);
                const fsRow = document.createElement('button');
                fsRow.type = 'button';
                fsRow.id = 'hudSharpFsToggle';
                fsRow.setAttribute('role', 'switch');
                fsRow.setAttribute('aria-checked', sharpFsOnly ? 'true' : 'false');
                fsRow.className = 'hud-set-row';
                const fsLbl = document.createElement('span');
                fsLbl.className = 'text-xs font-medium text-white/80';
                fsLbl.textContent = 'Fullscreen only';
                const fsSwitch = document.createElement('span');
                fsSwitch.className = 'hud-switch' + (sharpFsOnly ? ' is-on' : '');
                fsSwitch.setAttribute('aria-hidden', 'true');
                const fsKnob = document.createElement('span');
                fsKnob.className = 'hud-switch-knob';
                fsSwitch.appendChild(fsKnob);
                fsRow.appendChild(fsLbl);
                fsRow.appendChild(fsSwitch);
                fsRow.addEventListener('click', function (e) {
                    e.stopPropagation();
                    setSharpFsOnly(!sharpFsOnly);
                    openHudSettingsSub('sharpness');
                });
                hudSettingsSubList.appendChild(fsRow);
            } else if (view === 'subtitles' && subtitleDropdown && subtitleDropdown.menu) {
                hudSettingsSubTitle.textContent = 'Subtitles';
                subtitleDropdown.menu.querySelectorAll('.pill-option').forEach(function (opt) {
                    const val = opt.dataset.value || '-1';
                    addOption(opt.textContent.trim(), opt.classList.contains('is-active'), function () {
                        subtitleDropdown.setActive(val);
                        subtitleDropdown.triggerPick(val);
                    });
                });
            } else if (view === 'speed') {
                hudSettingsSubTitle.textContent = 'Playback speed';
                [0.5, 0.75, 1, 1.25, 1.5, 2].forEach(function (spd) {
                    const active = Math.abs((video.playbackRate || 1) - spd) < 0.01;
                    addOption(spd + 'x', active, function () {
                        setPlaybackSpeed(spd, true);
                    });
                });
            } else if (view === 'substyle') {
                hudSettingsSubTitle.textContent = 'Subtitle style';
                [
                    { val: 'clean', label: 'Anime Clean' },
                    { val: 'yellow', label: 'Classic Yellow' },
                    { val: 'box', label: 'Soft Cinema Box' },
                ].forEach(function (st) {
                    addOption(st.label, subStylePref === st.val, function () {
                        setSubStylePref(st.val);
                    });
                });
                const divider = document.createElement('div');
                divider.className = 'my-1.5 border-t border-white/10';
                hudSettingsSubList.appendChild(divider);
                const sizeRow = document.createElement('div');
                sizeRow.className = 'flex items-center justify-between gap-2 px-2.5 py-1.5';
                const sizeLbl = document.createElement('span');
                sizeLbl.className = 'text-xs font-medium text-white/70';
                sizeLbl.textContent = 'Size';
                const sizeBtns = document.createElement('div');
                sizeBtns.className = 'flex items-center gap-1';
                ['sm', 'md', 'lg'].forEach(function (sz) {
                    const sb = document.createElement('button');
                    sb.type = 'button';
                    sb.className = 'rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors '
                        + (subSizePref === sz ? 'bg-[#0f766e] text-white' : 'bg-white/10 text-white/80 hover:bg-white/20');
                    sb.textContent = sz.toUpperCase();
                    sb.addEventListener('click', function (e) {
                        e.stopPropagation();
                        setSubSizePref(sz);
                        openHudSettingsSub('substyle');
                    });
                    sizeBtns.appendChild(sb);
                });
                sizeRow.appendChild(sizeLbl);
                sizeRow.appendChild(sizeBtns);
                hudSettingsSubList.appendChild(sizeRow);
            }

            hudSettingsMain.classList.add('hidden');
            hudSettingsSub.classList.remove('hidden');
            if (typeof window.renderLucideIcons === 'function') window.renderLucideIcons(hudSettingsSubList);
        }

        if (ctlSettingsBtn && ctlSettingsMenu) {
            ctlSettingsBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                if (ctlSpeedMenu && !ctlSpeedMenu.classList.contains('hidden')) {
                    ctlSpeedMenu.classList.add('hidden');
                    if (ctlSpeedBtn) ctlSpeedBtn.setAttribute('aria-expanded', 'false');
                }
                const opening = ctlSettingsMenu.classList.contains('hidden');
                if (opening) {
                    syncHudSettingsSummary();
                    if (hudSettingsMain) hudSettingsMain.classList.remove('hidden');
                    if (hudSettingsSub) hudSettingsSub.classList.add('hidden');
                    ctlSettingsMenu.classList.remove('hidden');
                    ctlSettingsBtn.setAttribute('aria-expanded', 'true');
                    showHud();
                } else {
                    closeHudSettings();
                    armIdleHide();
                }
            });

            ctlSettingsMenu.addEventListener('click', function (e) {
                e.stopPropagation();
                const row = e.target.closest('button[data-subview]');
                if (row && !row.disabled) {
                    openHudSettingsSub(row.dataset.subview);
                }
            });

            if (hudSettingsBackBtn) {
                hudSettingsBackBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (hudSettingsSub) hudSettingsSub.classList.add('hidden');
                    if (hudSettingsMain) hudSettingsMain.classList.remove('hidden');
                });
            }

            if (hudToggleAutoNext) {
                hudToggleAutoNext.addEventListener('click', function (e) {
                    e.stopPropagation();
                    autoNextEnabled = !autoNextEnabled;
                    try { localStorage.setItem('biblioanime_autonext', autoNextEnabled ? '1' : '0'); } catch (err) {}
                    paintHudSwitch(hudToggleAutoNext, autoNextEnabled);
                });
            }

            if (hudToggleAutoSkip) {
                hudToggleAutoSkip.addEventListener('click', function (e) {
                    e.stopPropagation();
                    autoSkipEnabled = !autoSkipEnabled;
                    try { localStorage.setItem('biblioanime_autoskip', autoSkipEnabled ? '1' : '0'); } catch (err) {}
                    paintHudSwitch(hudToggleAutoSkip, autoSkipEnabled);
                });
            }

            document.addEventListener('click', function (e) {
                if (!ctlSettingsMenu.classList.contains('hidden') && !ctlSettingsMenu.contains(e.target) && !ctlSettingsBtn.contains(e.target)) {
                    closeHudSettings();
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !ctlSettingsMenu.classList.contains('hidden')) {
                    closeHudSettings();
                }
            });

            hudSettingsReady = true;
            syncHudSettingsSummary();
        }

        // ===== Mobile Fullscreen Screen Lock =====
        function setScreenLock(locked) {
            isScreenLocked = !!locked;
            if (playerWrap) playerWrap.classList.toggle('is-locked', isScreenLocked);
            clearTimeout(unlockPillTimer);
            unlockPillTimer = null;
            if (playerUnlockPill) {
                if (isScreenLocked) {
                    playerUnlockPill.classList.remove('hidden');
                    playerUnlockPill.classList.add('inline-flex');
                    unlockPillTimer = setTimeout(function () {
                        playerUnlockPill.classList.add('hidden');
                        playerUnlockPill.classList.remove('inline-flex');
                    }, 2200);
                } else {
                    playerUnlockPill.classList.add('hidden');
                    playerUnlockPill.classList.remove('inline-flex');
                }
            }
            if (!isScreenLocked) armIdleHide();
        }

        if (ctlLockBtn) {
            ctlLockBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                closeHudSettings();
                setScreenLock(true);
            });
        }
        if (playerUnlockPill) {
            playerUnlockPill.addEventListener('click', function (e) {
                e.stopPropagation();
                setScreenLock(false);
            });
        }

        // Picture-in-Picture
        if (ctlPipBtn) {
            if (!document.pictureInPictureEnabled) {
                ctlPipBtn.style.display = 'none';
            } else {
                ctlPipBtn.addEventListener('click', function () {
                    if (document.pictureInPictureElement) {
                        document.exitPictureInPicture().catch(function () {});
                    } else if (video.requestPictureInPicture) {
                        video.requestPictureInPicture().catch(function () {});
                    }
                });
            }
        }

        // Scrubber interaction (smart OP/ED hover tooltip + pointer drag + keyboard slider)
        if (scrubberWrap) {
            function scrubFraction(clientX) {
                const rect = scrubberWrap.getBoundingClientRect();
                if (!rect.width) return 0;
                return Math.max(0, Math.min(1, (clientX - rect.left) / rect.width));
            }
            function previewScrub(clientX) {
                const dur = video.duration;
                if (!dur || !isFinite(dur) || dur <= 0) return;
                const frac = scrubFraction(clientX);
                const tSec = frac * dur;
                if (scrubberTooltip) {
                    let chapterTag = '';
                    if (intro && tSec >= intro.start && tSec <= intro.end) chapterTag = 'Opening';
                    else if (outro && tSec >= outro.start && tSec <= outro.end) chapterTag = 'Ending';
                    scrubberTooltip.textContent = chapterTag ? (fmtClock(tSec) + ' · ' + chapterTag) : fmtClock(tSec);
                    scrubberTooltip.style.left = Math.max(8, Math.min(92, frac * 100)) + '%';
                    scrubberTooltip.classList.remove('hidden');
                }
                if (isScrubbing) {
                    if (scrubPlayed) scrubPlayed.style.width = (frac * 100) + '%';
                    if (scrubThumb) scrubThumb.style.left = (frac * 100) + '%';
                    if (ctlCurTime) ctlCurTime.textContent = fmtClock(tSec);
                }
            }
            scrubberWrap.addEventListener('pointermove', function (e) { previewScrub(e.clientX); });
            scrubberWrap.addEventListener('pointerleave', function () {
                if (!isScrubbing && scrubberTooltip) scrubberTooltip.classList.add('hidden');
            });
            scrubberWrap.addEventListener('pointerdown', function (e) {
                if (isScreenLocked || !video.duration || !isFinite(video.duration)) return;
                isScrubbing = true;
                scrubberWrap.setPointerCapture(e.pointerId);
                previewScrub(e.clientX);
                showHud();
            });
            scrubberWrap.addEventListener('pointerup', function (e) {
                if (!isScrubbing) return;
                isScrubbing = false;
                const dur = video.duration;
                if (dur && isFinite(dur) && dur > 0) {
                    video.currentTime = scrubFraction(e.clientX) * dur;
                }
                if (scrubberTooltip) scrubberTooltip.classList.add('hidden');
                paintTimeline();
                armIdleHide();
            });
            scrubberWrap.addEventListener('pointercancel', function () {
                isScrubbing = false;
                if (scrubberTooltip) scrubberTooltip.classList.add('hidden');
            });
            scrubberWrap.addEventListener('keydown', function (e) {
                if (playMode === 'embed' || !video.duration || !isFinite(video.duration)) return;
                if (e.key === 'ArrowRight') { e.preventDefault(); e.stopPropagation(); seekBy(5); armIdleHide(); }
                else if (e.key === 'ArrowLeft') { e.preventDefault(); e.stopPropagation(); seekBy(-5); armIdleHide(); }
                else if (e.key === 'Home') { e.preventDefault(); e.stopPropagation(); video.currentTime = 0; paintTimeline(); armIdleHide(); }
                else if (e.key === 'End') { e.preventDefault(); e.stopPropagation(); video.currentTime = Math.max(0, video.duration - 0.5); paintTimeline(); armIdleHide(); }
            });
        }

        // Click / Double-click (Desktop) + Touch tap / Double-tap ±5s / Fullscreen swipe-down-to-exit (Mobile)
        let lastTouchTime = 0;

        function resetFsPullVisual(spring) {
            if (!playerWrap) return;
            playerWrap.classList.remove('fs-pulling');
            if (spring) playerWrap.classList.add('fs-pull-spring');
            else playerWrap.classList.remove('fs-pull-spring');
            if (video) {
                video.style.transform = '';
                video.style.borderRadius = '';
            }
            if (anime4kCanvasEl) {
                anime4kCanvasEl.style.transform = '';
                anime4kCanvasEl.style.borderRadius = '';
            }
            if (subOverlayElRef) {
                subOverlayElRef.style.transform = '';
            }
            if (fsPullHint) fsPullHint.style.opacity = '0';
            if (spring) {
                setTimeout(function () {
                    if (playerWrap) playerWrap.classList.remove('fs-pull-spring');
                }, 260);
            }
        }

        if (playerHitLayer) {
            let lastTapTime = 0;
            let lastTapSide = null;
            let singleTapTimer = null;
            let touchStartX = 0;
            let touchStartY = 0;
            let touchStartAt = 0;
            let touchMoved = false;
            let wasHudHiddenAtStart = false;
            let isPullingFs = false;
            let pullDy = 0;
            let hold2xTimer = null;
            let isHolding2x = false;
            let preHoldSpeed = 1;

            function endHold2x() {
                clearTimeout(hold2xTimer);
                hold2xTimer = null;
                if (!isHolding2x) return false;
                isHolding2x = false;
                video.playbackRate = preHoldSpeed;
                if (holdSpeedPill) {
                    holdSpeedPill.style.opacity = '0';
                    holdSpeedPill.style.transform = 'translate(-50%, -4px)';
                }
                return true;
            }

            playerHitLayer.addEventListener('click', function (e) {
                if (playMode === 'embed' || isScreenLocked) return;
                // Ignore synthetic click events fired right after touch on mobile
                if (Date.now() - lastTouchTime < 750) return;
                if (e.pointerType === 'touch') return;
                clearTimeout(singleTapTimer);
                singleTapTimer = setTimeout(function () {
                    togglePlay(true);
                    armIdleHide();
                }, 180);
            });

            playerHitLayer.addEventListener('dblclick', function (e) {
                if (playMode === 'embed' || isScreenLocked) return;
                if (Date.now() - lastTouchTime < 750) return;
                clearTimeout(singleTapTimer);
                toggleFullscreen();
            });

            playerHitLayer.addEventListener('touchstart', function (e) {
                if (playMode === 'embed') return;
                if (!e.touches || e.touches.length !== 1) return;
                lastTouchTime = Date.now();
                const t = e.touches[0];
                touchStartX = t.clientX;
                touchStartY = t.clientY;
                touchStartAt = lastTouchTime;
                touchMoved = false;
                isPullingFs = false;
                pullDy = 0;
                wasHudHiddenAtStart = playerWrap ? playerWrap.classList.contains('hide-ui') : false;

                clearTimeout(hold2xTimer);
                if (!isScreenLocked && !video.paused && !video.ended) {
                    hold2xTimer = setTimeout(function () {
                        if (touchMoved || isPullingFs || isScreenLocked || video.paused) return;
                        clearTimeout(singleTapTimer);
                        preHoldSpeed = video.playbackRate || 1;
                        if (preHoldSpeed < 2) video.playbackRate = 2;
                        isHolding2x = true;
                        if (holdSpeedPill) {
                            holdSpeedPill.style.opacity = '1';
                            holdSpeedPill.style.transform = 'translate(-50%, 0)';
                        }
                    }, 400);
                }
            }, { passive: true });

            playerHitLayer.addEventListener('touchmove', function (e) {
                if (playMode === 'embed' || isScreenLocked) return;
                if (!e.touches || e.touches.length !== 1) return;
                const t = e.touches[0];
                const dx = t.clientX - touchStartX;
                const dy = t.clientY - touchStartY;
                if (Math.abs(dx) > 10 || Math.abs(dy) > 10) {
                    touchMoved = true;
                    clearTimeout(hold2xTimer);
                    hold2xTimer = null;
                }
                if (isHolding2x) return;
                const inFs = !!(document.fullscreenElement || document.webkitFullscreenElement);
                if (!inFs) return;

                // YouTube-style swipe-down-to-exit fullscreen
                if (!isPullingFs && dy > 16 && dy > Math.abs(dx) * 1.25) {
                    isPullingFs = true;
                    clearTimeout(singleTapTimer);
                    if (playerWrap) {
                        playerWrap.classList.remove('fs-pull-spring');
                        playerWrap.classList.add('fs-pulling');
                    }
                }
                if (isPullingFs) {
                    e.preventDefault();
                    pullDy = Math.max(0, dy);
                    const translateY = Math.min(220, pullDy * 0.58);
                    const scale = Math.max(0.76, 1 - pullDy / 850);
                    const radius = Math.min(24, pullDy * 0.14);
                    const tf = 'translate3d(0,' + translateY.toFixed(1) + 'px,0) scale(' + scale.toFixed(3) + ')';
                    if (video) {
                        video.style.transform = tf;
                        video.style.borderRadius = radius.toFixed(1) + 'px';
                    }
                    if (anime4kCanvasEl) {
                        anime4kCanvasEl.style.transform = tf;
                        anime4kCanvasEl.style.borderRadius = radius.toFixed(1) + 'px';
                    }
                    if (subOverlayElRef) {
                        subOverlayElRef.style.transform = tf;
                    }
                    if (fsPullHint && fsPullHintText) {
                        fsPullHint.style.opacity = String(Math.min(1, pullDy / 55));
                        fsPullHintText.textContent = pullDy >= 90 ? 'Release to exit fullscreen' : 'Swipe down to exit';
                    }
                }
            }, { passive: false });

            playerHitLayer.addEventListener('touchend', function (e) {
                if (playMode === 'embed') return;
                const now = Date.now();
                lastTouchTime = now;

                if (endHold2x()) {
                    if (e.cancelable) e.preventDefault();
                    return;
                }

                // When screen is locked in fullscreen, only reveal the unlock pill briefly
                if (isScreenLocked) {
                    if (playerUnlockPill) {
                        playerUnlockPill.classList.remove('hidden');
                        playerUnlockPill.classList.add('inline-flex');
                        clearTimeout(unlockPillTimer);
                        unlockPillTimer = setTimeout(function () {
                            playerUnlockPill.classList.add('hidden');
                            playerUnlockPill.classList.remove('inline-flex');
                        }, 2500);
                    }
                    return;
                }

                // Finish swipe-down-to-exit fullscreen gesture
                if (isPullingFs) {
                    const elapsed = Math.max(1, now - touchStartAt);
                    const velocity = pullDy / elapsed;
                    const shouldExit = pullDy >= 90 || (pullDy >= 45 && velocity > 0.55);
                    isPullingFs = false;
                    pullDy = 0;
                    if (shouldExit) {
                        resetFsPullVisual(false);
                        toggleFullscreen();
                    } else {
                        resetFsPullVisual(true);
                    }
                    return;
                }

                // Ignore accidental drags/scrolls
                if (touchMoved) return;

                const touch = e.changedTouches && e.changedTouches[0];
                if (!touch) return;
                const rect = playerHitLayer.getBoundingClientRect();
                const relX = (touch.clientX - rect.left) / Math.max(1, rect.width);
                const side = relX < 0.38 ? 'left' : (relX > 0.62 ? 'right' : 'center');

                // Prevent browser synthetic click/dblclick zoom on rapid taps
                if (e.cancelable) e.preventDefault();

                if (now - lastTapTime < 280 && lastTapSide === side) {
                    // Double-tap (or rapid consecutive taps on the same side for cumulative ±5s)
                    clearTimeout(singleTapTimer);
                    lastTapTime = side === 'center' ? 0 : now;
                    if (side === 'left') {
                        seekBy(-5);
                    } else if (side === 'right') {
                        seekBy(5);
                    } else {
                        togglePlay(true);
                        armIdleHide();
                    }
                    return;
                }

                lastTapTime = now;
                lastTapSide = side;
                clearTimeout(singleTapTimer);
                singleTapTimer = setTimeout(function () {
                    lastTapTime = 0;
                    lastTapSide = null;
                    if (wasHudHiddenAtStart) {
                        armIdleHide();
                    } else if (!video.paused) {
                        playerWrap.classList.add('hide-ui');
                    } else {
                        showHud();
                    }
                }, 240);
            }, { passive: false });

            playerHitLayer.addEventListener('touchcancel', function () {
                endHold2x();
                if (isPullingFs) {
                    isPullingFs = false;
                    pullDy = 0;
                    resetFsPullVisual(true);
                }
            }, { passive: true });
        }

        // Video media events -> keep HUD & buffering spinner in sync
        video.addEventListener('play', function () { paintPlayIcon(); armIdleHide(); });
        video.addEventListener('pause', function () { paintPlayIcon(); showHud(); });
        video.addEventListener('ended', function () { paintPlayIcon(); showHud(); });
        video.addEventListener('timeupdate', function () { paintTimeline(); renderActiveSubtitles(); });
        video.addEventListener('progress', paintTimeline);
        video.addEventListener('loadedmetadata', function () {
            try {
                const savedSpd = parseFloat(localStorage.getItem('biblioanime_speed') || '1');
                if (savedSpd && isFinite(savedSpd) && savedSpd > 0 && Math.abs(video.playbackRate - savedSpd) > 0.01) {
                    video.playbackRate = savedSpd;
                }
            } catch (e) {}
            paintTimeline(); paintTimelineMarkers(); nudgePastStartGap();
        });
        video.addEventListener('loadeddata', function () {
            nudgePastStartGap();
            if (anime4kEngine && anime4kEngine.running) anime4kEngine.renderSingleFrame();
        });
        video.addEventListener('seeked', function () {
            nudgePastStartGap();
            if (anime4kEngine && anime4kEngine.running) anime4kEngine.renderSingleFrame();
        });
        video.addEventListener('enterpictureinpicture', applyVideoSharpness);
        video.addEventListener('leavepictureinpicture', applyVideoSharpness);
        window.addEventListener('resize', function () {
            if (anime4kEngine && anime4kEngine.running) anime4kEngine.renderSingleFrame();
        });
        video.addEventListener('durationchange', function () { paintTimeline(); paintTimelineMarkers(); });
        video.addEventListener('volumechange', paintVolume);
        video.addEventListener('waiting', function () {
            nudgePastStartGap();
            if (playerBuffering && playMode !== 'embed') { playerBuffering.classList.remove('hidden'); playerBuffering.classList.add('flex'); }
        });
        video.addEventListener('playing', function () { hasPlaybackStarted = true; if (playerBuffering) { playerBuffering.classList.add('hidden'); playerBuffering.classList.remove('flex'); } });
        video.addEventListener('canplay', function () { if (playerBuffering) { playerBuffering.classList.add('hidden'); playerBuffering.classList.remove('flex'); } });

        if (playerWrap) {
            playerWrap.addEventListener('mousemove', function () {
                // Ignore synthetic mousemove triggered right after touch taps on mobile
                if (Date.now() - lastTouchTime < 750) return;
                armIdleHide();
            });
            playerWrap.addEventListener('mouseleave', function () {
                if (Date.now() - lastTouchTime < 750) return;
                if (!video.paused && !isScrubbing && !isAnyHudMenuOpen()) {
                    playerWrap.classList.add('hide-ui');
                }
            });
        }
        function handleFsChange() {
            const fs = document.fullscreenElement || document.webkitFullscreenElement;
            resetFsPullVisual(false);
            if (!fs) {
                unlockOrientationSafe();
                if (isScreenLocked) setScreenLock(false);
            }
            applyVideoSharpness();
            paintFsIcon();
            armIdleHide();
        }
        document.addEventListener('fullscreenchange', handleFsChange);
        document.addEventListener('webkitfullscreenchange', handleFsChange);

        // Unified keyboard shortcuts (Space/K, Left/Right, J/L, Up/Down, M, C, F)
        document.addEventListener('keydown', function (e) {
            if (playMode === 'embed') return;
            const target = e.target;
            const tag = (target && target.tagName) || '';
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
            if (target && target.closest && target.closest('[contenteditable="true"]')) return;

            const key = e.key;
            if (e.code === 'Space' || key === 'k' || key === 'K') {
                if (e.repeat) return;
                if (e.code === 'Space' && target && target.closest && target.closest('button, a')) return;
                e.preventDefault();
                togglePlay(true);
                armIdleHide();
                return;
            }
            if (key === 'ArrowRight') { e.preventDefault(); seekBy(5); armIdleHide(); return; }
            if (key === 'ArrowLeft') { e.preventDefault(); seekBy(-5); armIdleHide(); return; }
            if (key === 'l' || key === 'L') { e.preventDefault(); seekBy(10); armIdleHide(); return; }
            if (key === 'j' || key === 'J') { e.preventDefault(); seekBy(-10); armIdleHide(); return; }
            if (key === 'ArrowUp' || key === 'ArrowDown') {
                e.preventDefault();
                const step = key === 'ArrowUp' ? 0.1 : -0.1;
                video.muted = false;
                video.volume = Math.max(0, Math.min(1, Math.round((video.volume + step) * 10) / 10));
                try { localStorage.setItem('biblioanime_vol', String(video.volume)); localStorage.setItem('biblioanime_muted', '0'); } catch (err) {}
                paintVolume();
                showHudFeedback(video.volume === 0 ? 'volume-x' : 'volume-2', Math.round(video.volume * 100) + '%');
                armIdleHide();
                return;
            }
            if (key === 'm' || key === 'M') {
                e.preventDefault();
                video.muted = !video.muted;
                try { localStorage.setItem('biblioanime_muted', video.muted ? '1' : '0'); } catch (err) {}
                paintVolume();
                showHudFeedback(video.muted ? 'volume-x' : 'volume-2', video.muted ? 'Muted' : Math.round(video.volume * 100) + '%');
                armIdleHide();
                return;
            }
            if (key === 'c' || key === 'C') { e.preventDefault(); toggleCC(); armIdleHide(); return; }
            if (key === 't' || key === 'T') { e.preventDefault(); toggleTheaterMode(); armIdleHide(); return; }
            if (key === 'f' || key === 'F') { e.preventDefault(); toggleFullscreen(); return; }
            if (e.shiftKey && (key === 'N' || key === 'n')) {
                if (nextEpisodeMeta) {
                    e.preventDefault();
                    goNextEpisode(false);
                }
                return;
            }
            if (e.shiftKey && (key === 'P' || key === 'p')) {
                if (prevEpisodeMeta) {
                    e.preventDefault();
                    goPrevEpisode();
                }
                return;
            }
            // YouTube-style 0-9 percentage seek
            if (key >= '0' && key <= '9' && !e.ctrlKey && !e.metaKey && !e.altKey) {
                if (video.duration && isFinite(video.duration)) {
                    e.preventDefault();
                    const pct = parseInt(key, 10) / 10;
                    video.currentTime = pct * video.duration;
                    paintTimeline();
                    showHudFeedback('play', Math.round(pct * 100) + '%');
                    armIdleHide();
                }
                return;
            }
            // YouTube-style < / > playback speed step
            if (key === '>' || key === '<') {
                e.preventDefault();
                const steps = [0.5, 0.75, 1, 1.25, 1.5, 2];
                const curIdx = steps.findIndex(function (s) { return Math.abs(s - video.playbackRate) < 0.05; });
                const baseIdx = curIdx === -1 ? 2 : curIdx;
                const nextIdx = Math.max(0, Math.min(steps.length - 1, baseIdx + (key === '>' ? 1 : -1)));
                setPlaybackSpeed(steps[nextIdx], true);
                armIdleHide();
                return;
            }
            // Keyboard shortcuts cheat sheet (?)
            if (key === '?') {
                e.preventDefault();
                toggleShortcutsModal();
            }
        });

        // ===== Keyboard Shortcuts Modal =====
        const shortcutsModal = document.getElementById('shortcutsModal');
        const shortcutsBtn = document.getElementById('shortcutsBtn');
        const shortcutsCloseBtn = document.getElementById('shortcutsCloseBtn');

        function toggleShortcutsModal(forceOpen) {
            if (!shortcutsModal) return;
            const open = forceOpen !== undefined ? !!forceOpen : shortcutsModal.classList.contains('hidden');
            shortcutsModal.classList.toggle('hidden', !open);
            shortcutsModal.classList.toggle('flex', open);
        }
        if (shortcutsBtn) shortcutsBtn.addEventListener('click', function () { toggleShortcutsModal(true); });
        if (shortcutsCloseBtn) shortcutsCloseBtn.addEventListener('click', function () { toggleShortcutsModal(false); });
        if (shortcutsModal) {
            shortcutsModal.addEventListener('click', function (e) {
                if (e.target === shortcutsModal) toggleShortcutsModal(false);
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !shortcutsModal.classList.contains('hidden')) {
                    toggleShortcutsModal(false);
                }
            });
        }

        // ===== Quick Favorite Button (2-way synced with shell.js & Cloud Sync) =====
        const FAVS_KEY = 'biblioanime_favs';
        const watchFavBtn = document.getElementById('watchFavBtn');
        const watchFavLabel = document.getElementById('watchFavLabel');

        function readAnimeFavs() {
            try {
                const list = JSON.parse(localStorage.getItem(FAVS_KEY) || '[]');
                return Array.isArray(list) ? list : [];
            } catch (e) { return []; }
        }

        function paintFavoriteBtn() {
            if (!watchFavBtn) return;
            const faved = readAnimeFavs().some(function (f) { return f && String(f.id) === String(ANIME.id); });
            watchFavBtn.setAttribute('aria-pressed', faved ? 'true' : 'false');
            watchFavBtn.classList.toggle('is-faved', faved);
            watchFavBtn.classList.toggle('border-[#0f766e]', faved);
            watchFavBtn.classList.toggle('bg-[#0f766e]', faved);
            watchFavBtn.classList.toggle('text-white', faved);
            watchFavBtn.classList.toggle('hover:bg-[#115e59]', faved);
            watchFavBtn.classList.toggle('hover:border-[#115e59]', faved);
            watchFavBtn.classList.toggle('hover:text-white', faved);
            watchFavBtn.classList.toggle('border-[#dcd2bd]', !faved);
            watchFavBtn.classList.toggle('bg-[#fbf9f4]', !faved);
            watchFavBtn.classList.toggle('text-[#4c5b54]', !faved);
            watchFavBtn.classList.toggle('hover:border-[#0f766e]/50', !faved);
            watchFavBtn.classList.toggle('hover:text-[#0f766e]', !faved);
            if (watchFavLabel) watchFavLabel.textContent = faved ? 'Favorited' : 'Favorite';
        }

        if (watchFavBtn) {
            watchFavBtn.addEventListener('click', function () {
                const list = readAnimeFavs();
                const exists = list.some(function (f) { return f && String(f.id) === String(ANIME.id); });
                let nextList;
                if (exists) {
                    nextList = list.filter(function (f) { return f && String(f.id) !== String(ANIME.id); });
                } else {
                    nextList = [{
                        id: ANIME.id,
                        title: ANIME.title,
                        coverUrl: ANIME.coverUrl || '',
                        status: ANIME.status || 'Ongoing',
                        format: ANIME.format || 'TV',
                    }].concat(list).slice(0, 200);
                }
                try { localStorage.setItem(FAVS_KEY, JSON.stringify(nextList)); } catch (e) {}
                paintFavoriteBtn();
                window.dispatchEvent(new CustomEvent('biblio:library-changed', {
                    detail: { kind: 'anime_favorites', mode: exists ? 'replace' : 'merge', immediate: true }
                }));
            });
            window.addEventListener('biblio:library-synced', paintFavoriteBtn);
            window.addEventListener('biblio:library-changed', paintFavoriteBtn);
            paintFavoriteBtn();
        }

        // If cloud hydration arrives with a newer timestamp for this exact episode
        // before playback advances, seek cleanly to the synced cross-device position.
        window.addEventListener('biblio:library-synced', function () {
            if (URL_T <= 0 && playMode !== 'embed' && video && (video.currentTime || 0) < 5
                && video.duration && isFinite(video.duration) && video.duration > 60) {
                const cloudEntry = readHistory().find(function (h) {
                    return h && String(h.id) === String(ANIME.id) && String(h.episodeId) === String(EPISODE_ID);
                });
                const cloudPos = Number(cloudEntry && cloudEntry.positionSec || 0);
                if (cloudPos > 10 && cloudPos < video.duration - 30) {
                    const target = Math.max(0, cloudPos - 5);
                    if (Math.abs((video.currentTime || 0) - target) > 5) {
                        video.currentTime = target;
                        lastSyncedAnimePos = Math.floor(cloudPos);
                    }
                }
            }
        });

        // ===== Expandable Synopsis =====
        const synopsisText = document.getElementById('synopsisText');
        const synopsisToggleBtn = document.getElementById('synopsisToggleBtn');
        if (synopsisText && synopsisToggleBtn) {
            requestAnimationFrame(function () {
                if (synopsisText.scrollHeight > synopsisText.clientHeight + 2) {
                    synopsisToggleBtn.classList.remove('hidden');
                }
            });
            synopsisToggleBtn.addEventListener('click', function () {
                const clamped = synopsisText.classList.toggle('line-clamp-3');
                synopsisToggleBtn.textContent = clamped ? 'Read more' : 'Show less';
            });
        }

        // Theater Mode toggle (persisted in localStorage)
        const watchGrid = document.getElementById('watchGrid');
        const ctlTheaterBtn = document.getElementById('ctlTheaterBtn');
        function applyTheaterMode(on, announce) {
            if (!watchGrid) return;
            watchGrid.classList.toggle('is-theater', !!on);
            if (ctlTheaterBtn) {
                ctlTheaterBtn.classList.toggle('is-on', !!on);
                ctlTheaterBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            }
            try { localStorage.setItem('biblioanime_theater', on ? '1' : '0'); } catch (err) {}
            if (announce) {
                showHudFeedback('rectangle-horizontal', on ? 'Theater' : 'Default');
            }
        }
        function toggleTheaterMode() {
            if (!watchGrid) return;
            applyTheaterMode(!watchGrid.classList.contains('is-theater'), true);
        }
        if (ctlTheaterBtn) {
            ctlTheaterBtn.addEventListener('click', toggleTheaterMode);
        }
        try {
            if (localStorage.getItem('biblioanime_theater') === '1') {
                applyTheaterMode(true, false);
            }
        } catch (err) {}

        // Recommendations: fetched lazily AFTER the stream starts loading so
        // it never competes with the video for bandwidth or server time.
        setTimeout(async function () {
            const recoEl = document.getElementById('recoList');
            if (!recoEl) return;
            try {
                const res = await fetch('/anime/' + ANIME.id + '/recommendations.json');
                const data = await res.json();
                const items = data.recommendations || [];
                if (!items.length) {
                    recoEl.innerHTML = '<p class="py-4 text-center text-xs font-medium text-[#84948a]">No recommendations yet.</p>';
                    return;
                }
                recoEl.innerHTML = '';
                items.forEach(function (item) {
                    const a = document.createElement('a');
                    a.href = '/anime/' + item.id;
                    a.className = 'group flex gap-3 rounded-2xl p-1.5 transition hover:bg-[#f6f1e8]';
                    const img = document.createElement('img');
                    img.src = item.bannerUrl || item.coverUrl || '';
                    img.alt = item.title;
                    img.loading = 'lazy';
                    img.decoding = 'async';
                    img.className = 'aspect-video w-28 flex-shrink-0 rounded-xl object-cover bg-[#172a37]';
                    const meta = [];
                    if (item.score) meta.push('★ ' + item.score);
                    if (item.year) meta.push(item.year);
                    if (item.episodes) meta.push(item.episodes + ' Episode');
                    const body = document.createElement('div');
                    body.className = 'min-w-0 flex-1 py-0.5';
                    const title = document.createElement('p');
                    title.className = 'truncate text-[13px] font-bold text-[#172a37] transition-colors group-hover:text-[#0f766e]';
                    title.textContent = item.title;
                    const sub = document.createElement('p');
                    sub.className = 'mt-0.5 text-[11px] font-semibold text-[#84948a]';
                    sub.textContent = meta.join(' · ');
                    body.appendChild(title);
                    body.appendChild(sub);
                    if (item.genres && item.genres.length) {
                        const g = document.createElement('p');
                        g.className = 'mt-0.5 truncate text-[11px] font-medium text-[#0f766e]';
                        g.textContent = item.genres.join(' · ');
                        body.appendChild(g);
                    }
                    a.appendChild(img);
                    a.appendChild(body);
                    recoEl.appendChild(a);
                });
            } catch (e) {
                recoEl.innerHTML = '<p class="py-4 text-center text-xs font-medium text-[#84948a]">Recommendations are unavailable right now.</p>';
            }
        }, 1200);

        // Record the episode immediately so "Continue Watching" is populated
        // even if the viewer leaves before the first timeupdate, then keep
        // refreshing it every few seconds only while actively watching.
        saveProgress(false, { onInit: true });
        setInterval(() => {
            if (document.hidden) return;
            if (playMode !== 'embed' && video.paused) return;
            saveProgress(false);
        }, 5000);

        loadAvailableModes();
        loadStream();
    })();
    </script>
</x-manga-layout>
