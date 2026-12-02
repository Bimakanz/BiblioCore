<x-manga-layout title="404 — Page Not Found | BiblioCore">
    <div class="mx-auto flex min-h-[65vh] max-w-xl flex-col items-center justify-center px-4 text-center">
        <div class="mb-5 grid h-20 w-20 place-items-center rounded-3xl border border-[#e0d9c8] bg-white shadow-sm">
            <span class="material-symbols-rounded text-4xl text-[#0f766e]">explore_off</span>
        </div>
        <p class="font-mono text-xs font-bold uppercase tracking-widest text-[#f97316]">Error 404</p>
        <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-[#172a37] sm:text-3xl">
            Page not found
        </h1>
        <p class="mt-3 text-sm leading-relaxed text-[#5f6b63]">
            {{ $exception?->getMessage() ?: 'The manga, anime, or chapter you are looking for might have been moved or does not exist.' }}
        </p>

        <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
            <a href="{{ route('manga.index') }}"
               class="inline-flex items-center gap-2 rounded-full bg-[#0f766e] px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-[#115e59]">
                <span class="material-symbols-rounded text-[18px]">menu_book</span>
                Browse Manga
            </a>
            <a href="{{ route('anime.index') }}"
               class="inline-flex items-center gap-2 rounded-full border border-[#dcd2bd] bg-white px-5 py-2.5 text-sm font-bold text-[#172a37] shadow-sm transition hover:border-[#0f766e] hover:text-[#0f766e]">
                <span class="material-symbols-rounded text-[18px]">smart_display</span>
                Browse Anime
            </a>
        </div>
    </div>
</x-manga-layout>
