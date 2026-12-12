@props([
    'mediaType' => 'anime',
    'mediaId' => '',
    'mediaTitle' => '',
    'episodeKey' => '',
    'title' => 'Comments',
    'compact' => false,
    'deferLoad' => false,
])

<section
    x-data="biblioComments({
        mediaType: @js($mediaType),
        mediaId: @js((string) $mediaId),
        mediaTitle: @js((string) $mediaTitle),
        episodeKey: @js((string) $episodeKey),
        deferLoad: @js((bool) $deferLoad),
    })"
    @biblio-open-comments.window="if (comments.length === 0 && !loading) load(1, false)"
    class="{{ $compact ? 'flex h-full flex-col' : 'overflow-hidden rounded-2xl border border-[#e0d9c8] bg-white/85 shadow-sm dark:border-[#26323e] dark:bg-[#151c23]' }}"
>
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#e0d9c8] {{ $compact ? 'px-4 py-3' : 'px-4 py-3.5 sm:px-5' }} dark:border-[#26323e]">
        <div class="flex items-center gap-2">
            <span class="text-[18px] text-[#0f766e] dark:text-[#2dd4bf]" data-lucide="message-square"></span>
            <h2 class="font-display text-base font-bold text-[#172a37] dark:text-[#edf2f6] sm:text-lg">{{ $title }}</h2>
            <span class="rounded-full bg-[#0f766e]/10 px-2 py-0.5 font-mono text-[11px] font-bold tabular-nums text-[#0f766e] dark:bg-[#2dd4bf]/15 dark:text-[#2dd4bf]"
                  x-text="totalCount">0</span>
        </div>

        <div class="flex items-center gap-1 rounded-full border border-[#dcd2bd] bg-[#fbf9f4] p-0.5 dark:border-[#26323e] dark:bg-[#1c252e]">
            <button type="button" @click="setSort('newest')"
                    class="rounded-full px-2.5 py-1 text-[11px] font-bold transition"
                    :class="sort === 'newest' ? 'bg-[#0f766e] text-white shadow-sm' : 'text-[#5f6b63] hover:text-[#172a37] dark:text-[#7f91a0] dark:hover:text-white'">
                Newest
            </button>
            <button type="button" @click="setSort('top')"
                    class="rounded-full px-2.5 py-1 text-[11px] font-bold transition"
                    :class="sort === 'top' ? 'bg-[#0f766e] text-white shadow-sm' : 'text-[#5f6b63] hover:text-[#172a37] dark:text-[#7f91a0] dark:hover:text-white'">
                Top
            </button>
        </div>
    </div>

    <div class="{{ $compact ? 'flex-1 overflow-y-auto px-4 py-4 custom-scroll' : 'p-4 sm:p-5' }} space-y-5">
        {{-- Composer (logged-in vs guest) --}}
        <template x-if="authUser">
            <form @submit.prevent="submitMain()" class="space-y-3">
                {{-- Anti-bot honeypot --}}
                <input type="text" x-model="honeypot" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="hidden" />
                <div class="flex items-start gap-3">
                    <div class="grid h-9 w-9 aspect-square shrink-0 place-items-center overflow-hidden rounded-full bg-[#0f766e] text-xs font-extrabold text-white shadow-sm">
                        <template x-if="authUser.avatarUrl">
                            <img :src="authUser.avatarUrl" :alt="authUser.username" class="block h-full w-full object-cover" />
                        </template>
                        <template x-if="!authUser.avatarUrl">
                            <span x-text="authUser.initials"></span>
                        </template>
                    </div>

                    <div class="min-w-0 flex-1 space-y-2.5">
                        <textarea x-model="body"
                                  rows="2"
                                  maxlength="1000"
                                  placeholder="Share your thoughts, reaction, or drop a funny GIF..."
                                  class="w-full resize-y rounded-2xl border border-[#dcd2bd] bg-[#fbf9f4] px-3.5 py-2.5 text-xs font-medium leading-relaxed text-[#172a37] placeholder:text-[#84948a] transition focus:border-[#0f766e] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f766e]/15 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:placeholder:text-[#7f91a0] dark:focus:border-[#2dd4bf] dark:focus:bg-[#1c252e] sm:text-sm"></textarea>

                        {{-- Attached image / GIF preview --}}
                        <div x-show="mediaData" x-cloak class="relative inline-block overflow-hidden rounded-xl border border-[#dcd2bd] bg-[#f6f1e8] dark:border-[#334353] dark:bg-[#0f1419]">
                            <img :src="mediaData" alt="Attachment preview" class="max-h-48 max-w-full rounded-xl object-contain" />
                            <span x-show="mediaIsGif"
                                  class="absolute left-2 top-2 rounded-md bg-black/75 px-1.5 py-0.5 font-mono text-[10px] font-bold uppercase text-[#2dd4bf]">GIF</span>
                            <button type="button" @click="clearMedia(false)" aria-label="Remove attachment"
                                    class="absolute right-2 top-2 grid h-7 w-7 place-items-center rounded-full bg-black/75 text-white transition hover:bg-red-600">
                                <span class="text-[14px]" data-lucide="x"></span>
                            </button>
                        </div>

                        <p x-show="mediaError || submitError" x-cloak class="text-xs font-semibold text-red-500" x-text="mediaError || submitError"></p>

                        {{-- Composer toolbar --}}
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-xl border border-[#dcd2bd] bg-white px-2.5 text-[11px] font-bold text-[#37474f] transition hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#b5c3ce] dark:hover:border-[#2dd4bf] dark:hover:text-[#2dd4bf]"
                                       title="Attach image or short GIF (max 1.5 MB)">
                                    <span class="text-[15px]" data-lucide="image"></span>
                                    <span>Image / GIF</span>
                                    <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="onPickMedia($event, false)" />
                                </label>

                                <button type="button" @click="isSpoiler = !isSpoiler"
                                        class="inline-flex h-8 items-center gap-1.5 rounded-xl border px-2.5 text-[11px] font-bold transition"
                                        :class="isSpoiler
                                            ? 'border-[#ea580c] bg-[#ea580c]/15 text-[#c2410c] dark:border-[#fb923c] dark:text-[#fb923c]'
                                            : 'border-[#dcd2bd] bg-white text-[#5f6b63] hover:border-[#ea580c]/60 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#7f91a0]'">
                                    <span class="text-[14px]" data-lucide="eye-off"></span>
                                    <span>Spoiler</span>
                                </button>
                            </div>

                            <div class="flex items-center gap-2.5">
                                <span class="font-mono text-[10px] font-semibold tabular-nums text-[#84948a] dark:text-[#7f91a0]"
                                      x-text="body.length + '/1000'"></span>
                                <button type="submit"
                                        :disabled="submitting || cooldownLeft > 0 || (!body.trim() && !mediaData)"
                                        class="inline-flex h-8 items-center gap-1.5 rounded-xl bg-[#0f766e] px-3.5 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59] disabled:cursor-not-allowed disabled:opacity-50">
                                    <span class="text-[14px]" data-lucide="send"></span>
                                    <span x-text="submitting ? 'Posting...' : (cooldownLeft > 0 ? ('Wait ' + cooldownLeft + 's') : 'Post')">Post</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </template>

        <template x-if="authChecked && !authUser && !loading">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#e5dcc9] bg-[#fbf9f4] px-4 py-3 dark:border-[#26323e] dark:bg-[#1c252e]">
                <div class="min-w-0">
                    <p class="text-xs font-extrabold text-[#172a37] dark:text-[#edf2f6] sm:text-sm">Join the discussion</p>
                    <p class="mt-0.5 text-[11px] text-[#5f6b63] dark:text-[#7f91a0]">Sign in or create an account to post comments, images, and GIFs.</p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('login') }}"
                       class="inline-flex h-8 items-center rounded-xl border border-[#d6cbb4] bg-white px-3 text-xs font-bold text-[#172a37] transition hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#334353] dark:bg-[#151c23] dark:text-[#edf2f6] dark:hover:border-[#2dd4bf] dark:hover:text-[#2dd4bf]">
                        Login
                    </a>
                    <a href="{{ route('register') }}"
                       class="inline-flex h-8 items-center rounded-xl bg-[#0f766e] px-3 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59]">
                        Register
                    </a>
                </div>
            </div>
        </template>

        {{-- Loading skeletons --}}
        <div x-show="loading" x-cloak class="space-y-3">
            <template x-for="i in 3" :key="'c-sk-' + i">
                <div class="flex animate-pulse gap-3 rounded-2xl border border-[#efe8da] bg-[#fbf9f4] p-3.5 dark:border-[#26323e] dark:bg-[#1c252e]">
                    <div class="h-9 w-9 flex-shrink-0 rounded-full bg-[#e6dfcd] dark:bg-[#24303c]"></div>
                    <div class="flex-1 space-y-2">
                        <div class="h-3 w-28 rounded bg-[#e6dfcd] dark:bg-[#24303c]"></div>
                        <div class="h-3 w-4/5 rounded bg-[#ece6d7] dark:bg-[#24303c]"></div>
                    </div>
                </div>
            </template>
        </div>

        {{-- Error state --}}
        <div x-show="!loading && error" x-cloak class="rounded-2xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-center text-xs font-semibold text-red-500">
            <p x-text="error"></p>
            <button type="button" @click="load(1, false)" class="mt-2 underline">Try again</button>
        </div>

        {{-- Empty state --}}
        <div x-show="!loading && !error && comments.length === 0" x-cloak class="py-8 text-center">
            <span class="text-3xl text-[#c1cbbb] dark:text-[#334353]" data-lucide="message-square"></span>
            <p class="mt-2 text-sm font-bold text-[#4c5b54] dark:text-[#b5c3ce]">No comments yet</p>
            <p class="mt-0.5 text-xs text-[#84948a] dark:text-[#7f91a0]">Be the first to share a reaction or drop a GIF!</p>
        </div>

        {{-- Comment list --}}
        <div x-show="!loading && comments.length > 0" x-cloak class="space-y-4">
            <template x-for="comment in comments" :key="comment.id">
                <article class="rounded-2xl border border-[#efe8da] bg-[#fbf9f4]/75 p-3.5 dark:border-[#26323e] dark:bg-[#1c252e]/65 sm:p-4">
                    <div class="flex items-start gap-3">
                        {{-- Author avatar --}}
                        <div class="grid h-9 w-9 aspect-square shrink-0 place-items-center overflow-hidden rounded-full bg-[#0f766e] text-xs font-extrabold text-white shadow-sm">
                            <template x-if="comment.author && comment.author.avatarUrl">
                                <img :src="comment.author.avatarUrl" :alt="comment.author.username" class="block h-full w-full object-cover" />
                            </template>
                            <template x-if="!comment.author || !comment.author.avatarUrl">
                                <span x-text="comment.author ? comment.author.initials : 'U'"></span>
                            </template>
                        </div>

                        <div class="min-w-0 flex-1">
                            {{-- Meta row --}}
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                <span class="text-xs font-extrabold text-[#172a37] dark:text-[#edf2f6]" x-text="'@' + (comment.author?.username || 'user')"></span>
                                <span class="text-[11px] font-medium text-[#84948a] dark:text-[#7f91a0]" x-text="comment.createdAtHuman"></span>
                                <span x-show="comment.isSpoiler"
                                      class="rounded-md bg-[#ea580c]/12 px-1.5 py-0.5 text-[10px] font-bold uppercase text-[#c2410c] dark:text-[#fb923c]">Spoiler</span>
                            </div>

                            {{-- Content (blurred spoiler reveal on click) --}}
                            <div class="mt-1.5">
                                <div x-show="comment.body"
                                     @click="if (!isRevealed(comment)) revealSpoiler(comment.id)"
                                     class="relative inline-block max-w-full rounded-lg transition"
                                     :class="!isRevealed(comment) ? 'cursor-pointer select-none' : ''">
                                    <p class="whitespace-pre-line break-words text-xs leading-relaxed text-[#24323f] transition-all duration-300 dark:text-[#edf2f6] sm:text-sm"
                                       :class="!isRevealed(comment) ? 'blur-[6px] opacity-80' : 'blur-0 opacity-100'"
                                       x-text="comment.body"></p>
                                    <span x-show="!isRevealed(comment)"
                                          class="pointer-events-none absolute inset-0 flex items-center justify-center">
                                        <span class="rounded-full bg-[#172a37]/85 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-white shadow-sm backdrop-blur-sm">Spoiler</span>
                                    </span>
                                </div>

                                <div x-show="comment.mediaUrl" class="mt-2">
                                    <button type="button"
                                            @click="isRevealed(comment) ? (lightboxUrl = comment.mediaUrl) : revealSpoiler(comment.id)"
                                            class="group relative inline-block overflow-hidden rounded-xl border border-[#e0d9c8] bg-black/5 dark:border-[#334353] dark:bg-black/30">
                                        <img :src="comment.mediaUrl"
                                             alt="Comment attachment"
                                             loading="lazy"
                                             class="block max-h-64 max-w-full rounded-xl object-contain transition-all duration-300"
                                             :class="!isRevealed(comment) ? 'blur-2xl scale-110 brightness-75' : 'blur-0 scale-100 group-hover:opacity-95'" />
                                        <span x-show="!isRevealed(comment)"
                                              class="pointer-events-none absolute inset-0 flex items-center justify-center bg-black/25">
                                            <span class="rounded-full bg-black/75 px-3.5 py-1.5 text-[11px] font-extrabold uppercase tracking-widest text-white shadow-md backdrop-blur-md">Spoiler</span>
                                        </span>
                                        <span x-show="comment.isGif && isRevealed(comment)"
                                              class="absolute left-2 top-2 rounded-md bg-black/75 px-1.5 py-0.5 font-mono text-[10px] font-bold uppercase text-[#2dd4bf]">GIF</span>
                                    </button>
                                </div>
                            </div>

                            {{-- Actions row --}}
                            <div class="mt-2.5 flex flex-wrap items-center gap-3 text-[11px] font-bold text-[#6f7e75] dark:text-[#7f91a0]">
                                <button type="button" @click="toggleLike(comment)"
                                        class="inline-flex items-center gap-1 transition"
                                        :class="comment.likedByMe ? 'text-[#ea580c] dark:text-[#fb923c]' : 'hover:text-[#ea580c] dark:hover:text-[#fb923c]'">
                                    <span class="text-[14px]" data-lucide="heart"></span>
                                    <span class="tabular-nums" x-text="comment.likesCount || 0"></span>
                                </button>

                                <button type="button" x-show="authUser" @click="openReply(comment)"
                                        class="inline-flex items-center gap-1 transition hover:text-[#0f766e] dark:hover:text-[#2dd4bf]">
                                    <span class="text-[14px]" data-lucide="corner-down-right"></span>
                                    <span>Reply</span>
                                </button>

                                <button type="button" x-show="comment.isOwner" @click="requestDelete(comment)"
                                        class="ml-auto inline-flex items-center gap-1 transition"
                                        :class="confirmDeleteId === comment.id ? 'text-red-500' : 'hover:text-red-500'">
                                    <span class="text-[13px]" data-lucide="trash-2"></span>
                                    <span x-text="confirmDeleteId === comment.id ? 'Confirm delete?' : 'Delete'"></span>
                                </button>
                            </div>

                            {{-- Inline reply composer --}}
                            <div x-show="replyToId === comment.id" x-cloak class="mt-3 rounded-xl border border-[#e0d9c8] bg-white p-3 dark:border-[#334353] dark:bg-[#151c23]">
                                <p class="mb-2 text-[11px] font-semibold text-[#6f7e75] dark:text-[#7f91a0]">
                                    Replying to <span class="font-bold text-[#0f766e] dark:text-[#2dd4bf]" x-text="'@' + replyToUsername"></span>
                                </p>
                                <textarea x-model="replyBody"
                                          rows="2"
                                          maxlength="1000"
                                          placeholder="Write a reply..."
                                          class="w-full resize-none rounded-xl border border-[#dcd2bd] bg-[#fbf9f4] px-3 py-2 text-xs font-medium text-[#172a37] placeholder:text-[#84948a] focus:border-[#0f766e] focus:outline-none dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:placeholder:text-[#7f91a0]"></textarea>

                                <div x-show="replyMediaData" x-cloak class="relative mt-2 inline-block overflow-hidden rounded-lg border border-[#dcd2bd] dark:border-[#334353]">
                                    <img :src="replyMediaData" alt="Reply attachment" class="max-h-36 max-w-full rounded-lg object-contain" />
                                    <span x-show="replyMediaIsGif" class="absolute left-1.5 top-1.5 rounded bg-black/75 px-1 py-0.5 font-mono text-[9px] font-bold text-[#2dd4bf]">GIF</span>
                                    <button type="button" @click="clearMedia(true)" class="absolute right-1.5 top-1.5 grid h-6 w-6 place-items-center rounded-full bg-black/75 text-white hover:bg-red-600">
                                        <span class="text-[12px]" data-lucide="x"></span>
                                    </button>
                                </div>

                                <p x-show="replyMediaError" x-cloak class="mt-1.5 text-[11px] font-semibold text-red-500" x-text="replyMediaError"></p>

                                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <label class="inline-flex h-7 cursor-pointer items-center gap-1 rounded-lg border border-[#dcd2bd] bg-[#fbf9f4] px-2 text-[11px] font-bold text-[#4c5b54] hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#b5c3ce]">
                                            <span class="text-[13px]" data-lucide="image"></span>
                                            <span>Image / GIF</span>
                                            <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="onPickMedia($event, true)" />
                                        </label>
                                        <button type="button" @click="replySpoiler = !replySpoiler"
                                                class="inline-flex h-7 items-center gap-1 rounded-lg border px-2 text-[11px] font-bold"
                                                :class="replySpoiler ? 'border-[#ea580c] bg-[#ea580c]/15 text-[#c2410c] dark:text-[#fb923c]' : 'border-[#dcd2bd] text-[#5f6b63] dark:border-[#334353] dark:text-[#7f91a0]'">
                                            <span class="text-[13px]" data-lucide="eye-off"></span>
                                            <span>Spoiler</span>
                                        </button>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" @click="replyToId = null"
                                                class="h-7 rounded-lg px-2.5 text-[11px] font-bold text-[#6f7e75] hover:text-[#172a37] dark:text-[#7f91a0] dark:hover:text-white">
                                            Cancel
                                        </button>
                                        <button type="button"
                                                :disabled="replySubmitting || cooldownLeft > 0 || (!replyBody.trim() && !replyMediaData)"
                                                @click="submitReply(comment)"
                                                class="inline-flex h-7 items-center gap-1 rounded-lg bg-[#0f766e] px-3 text-[11px] font-bold text-white transition hover:bg-[#115e59] disabled:opacity-50">
                                            <span x-text="replySubmitting ? 'Sending...' : (cooldownLeft > 0 ? ('Wait ' + cooldownLeft + 's') : 'Reply')">Reply</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            {{-- Nested 1-level replies --}}
                            <div x-show="comment.replies && comment.replies.length > 0"
                                 class="mt-3 space-y-2.5 border-l-2 border-[#e0d9c8] pl-3 dark:border-[#26323e] sm:pl-4">
                                <template x-for="reply in comment.replies" :key="reply.id">
                                    <div class="flex items-start gap-2.5 pt-0.5">
                                        <div class="grid h-7 w-7 aspect-square shrink-0 place-items-center overflow-hidden rounded-full bg-[#0f766e] text-[10px] font-extrabold text-white">
                                            <template x-if="reply.author && reply.author.avatarUrl">
                                                <img :src="reply.author.avatarUrl" :alt="reply.author.username" class="block h-full w-full object-cover" />
                                            </template>
                                            <template x-if="!reply.author || !reply.author.avatarUrl">
                                                <span x-text="reply.author ? reply.author.initials : 'U'"></span>
                                            </template>
                                        </div>

                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                                <span class="text-xs font-extrabold text-[#172a37] dark:text-[#edf2f6]" x-text="'@' + (reply.author?.username || 'user')"></span>
                                                <span class="text-[10px] font-medium text-[#84948a] dark:text-[#7f91a0]" x-text="reply.createdAtHuman"></span>
                                                <span x-show="reply.isSpoiler" class="rounded bg-[#ea580c]/12 px-1.5 py-0.5 text-[9px] font-bold uppercase text-[#c2410c] dark:text-[#fb923c]">Spoiler</span>
                                            </div>

                                            <div class="mt-1">
                                                <div x-show="reply.body"
                                                     @click="if (!isRevealed(reply)) revealSpoiler(reply.id)"
                                                     class="relative inline-block max-w-full rounded-lg transition"
                                                     :class="!isRevealed(reply) ? 'cursor-pointer select-none' : ''">
                                                    <p class="whitespace-pre-line break-words text-xs leading-relaxed text-[#24323f] transition-all duration-300 dark:text-[#edf2f6]"
                                                       :class="!isRevealed(reply) ? 'blur-[6px] opacity-80' : 'blur-0 opacity-100'"
                                                       x-text="reply.body"></p>
                                                    <span x-show="!isRevealed(reply)"
                                                          class="pointer-events-none absolute inset-0 flex items-center justify-center">
                                                        <span class="rounded-full bg-[#172a37]/85 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-white shadow-sm backdrop-blur-sm">Spoiler</span>
                                                    </span>
                                                </div>

                                                <div x-show="reply.mediaUrl" class="mt-1.5">
                                                    <button type="button"
                                                            @click="isRevealed(reply) ? (lightboxUrl = reply.mediaUrl) : revealSpoiler(reply.id)"
                                                            class="group relative inline-block overflow-hidden rounded-lg border border-[#e0d9c8] dark:border-[#334353]">
                                                        <img :src="reply.mediaUrl"
                                                             alt="Reply attachment"
                                                             loading="lazy"
                                                             class="block max-h-48 max-w-full rounded-lg object-contain transition-all duration-300"
                                                             :class="!isRevealed(reply) ? 'blur-2xl scale-110 brightness-75' : 'blur-0 scale-100 group-hover:opacity-95'" />
                                                        <span x-show="!isRevealed(reply)"
                                                              class="pointer-events-none absolute inset-0 flex items-center justify-center bg-black/25">
                                                            <span class="rounded-full bg-black/75 px-3 py-1 text-[10px] font-extrabold uppercase tracking-widest text-white shadow-md backdrop-blur-md">Spoiler</span>
                                                        </span>
                                                        <span x-show="reply.isGif && isRevealed(reply)"
                                                              class="absolute left-1.5 top-1.5 rounded bg-black/75 px-1 py-0.5 font-mono text-[9px] font-bold text-[#2dd4bf]">GIF</span>
                                                    </button>
                                                </div>
                                            </div>

                                            <div class="mt-1.5 flex items-center gap-3 text-[11px] font-bold text-[#6f7e75] dark:text-[#7f91a0]">
                                                <button type="button" @click="toggleLike(reply)"
                                                        class="inline-flex items-center gap-1 transition"
                                                        :class="reply.likedByMe ? 'text-[#ea580c] dark:text-[#fb923c]' : 'hover:text-[#ea580c] dark:hover:text-[#fb923c]'">
                                                    <span class="text-[13px]" data-lucide="heart"></span>
                                                    <span class="tabular-nums" x-text="reply.likesCount || 0"></span>
                                                </button>

                                                <button type="button" x-show="reply.isOwner" @click="requestDelete(reply, comment)"
                                                        class="ml-auto inline-flex items-center gap-1 transition"
                                                        :class="confirmDeleteId === reply.id ? 'text-red-500' : 'hover:text-red-500'">
                                                    <span class="text-[12px]" data-lucide="trash-2"></span>
                                                    <span x-text="confirmDeleteId === reply.id ? 'Confirm?' : 'Delete'"></span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </article>
            </template>

            <div x-show="hasMore" class="pt-1 text-center">
                <button type="button" @click="load(page + 1, true)" :disabled="loadingMore"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#dcd2bd] bg-[#fbf9f4] px-4 py-2 text-xs font-bold text-[#0f766e] transition hover:bg-[#0f766e]/10 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#2dd4bf] disabled:opacity-50">
                    <span x-text="loadingMore ? 'Loading...' : 'Load more comments'">Load more comments</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Attachment Lightbox --}}
    <div x-show="lightboxUrl" x-cloak
         @click="lightboxUrl = null"
         @keydown.escape.window="lightboxUrl = null"
         class="fixed inset-0 z-[80] flex items-center justify-center bg-black/85 p-4 backdrop-blur-sm">
        <button type="button" @click="lightboxUrl = null" aria-label="Close preview"
                class="fixed right-4 top-4 grid h-10 w-10 place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25">
            <span class="text-xl" data-lucide="x"></span>
        </button>
        <img :src="lightboxUrl" alt="Full attachment" @click.stop class="max-h-[88vh] max-w-[92vw] rounded-2xl object-contain shadow-2xl" />
    </div>
</section>
