{{--
    Icon for the current file: one page shape, tinted by kind, with a small
    symbol for the kind and the real extension on a badge.

    The extension is HTML text rather than glyphs drawn into the SVG, so it is
    always legible and never clipped (the old PDF icon read "PD"). The colour
    comes from the .af-kind-* class on the parent. Symbols use x-show: a
    <template> inside <svg> is not a real template, so x-if cannot work there.
--}}
<span class="af-file-glyph">
    <svg viewBox="0 0 40 48" aria-hidden="true">
        <path class="af-glyph-page" d="M8 1.5h18.5L38.5 13.5V42a4.5 4.5 0 0 1-4.5 4.5H8A4.5 4.5 0 0 1 3.5 42V6A4.5 4.5 0 0 1 8 1.5z" />
        <path class="af-glyph-fold" d="M26.5 1.5V9a4.5 4.5 0 0 0 4.5 4.5h7.5" />

        <g class="af-glyph-symbol">
            <path x-show="files[0]?.kind === 'image'" d="M12 28l5-6 4 4.5 3-3.5 5 5H12z M24.5 18.5a2 2 0 1 1-4 0a2 2 0 0 1 4 0z" />
            <path x-show="files[0]?.kind === 'video'" d="M17 17.5v11l9-5.5z" />
            <path x-show="files[0]?.kind === 'audio'" d="M23 15v9.2a3 3 0 1 1-2-2.8V17l-4 1v8.2a3 3 0 1 1-2-2.8V16.5z" />
            <path x-show="files[0]?.kind === 'sheet'" d="M12 16h16v12H12z M12 20h16 M12 24h16 M19 16v12" fill="none" stroke="currentColor" stroke-width="1.6" />
            <path x-show="files[0]?.kind === 'slide'" d="M12 16.5h16v10H12z M20 26.5v3 M16.5 29.5h7" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
            <path x-show="files[0]?.kind === 'archive'" d="M18 9h3v3h-3z M21 12h3v3h-3z M18 15h3v3h-3z M21 18h3v3h-3z M18 22h6v6h-6z" />
            <path x-show="!['image', 'video', 'audio', 'sheet', 'slide', 'archive'].includes(files[0]?.kind)" d="M12 18h16 M12 22.5h16 M12 27h10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
        </g>
    </svg>

    <span class="af-file-badge" x-text="badgeFor(files[0])"></span>
</span>
