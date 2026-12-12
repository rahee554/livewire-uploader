/**
 * Full-screen image viewer.
 *
 * Built once, on first use, as a direct child of <body> — the same approach as
 * the editor, so it can never be trapped inside a transformed or overflow-
 * hidden ancestor of the uploader. One instance serves every uploader on the
 * page; open() simply replaces what it is showing.
 *
 * Interaction model:
 *
 *   zoom      wheel · pinch · double-click / double-tap · + and − · 0 resets
 *   pan       drag, once zoomed in
 *   navigate  ← → · swipe left / right · thumbnails · the side arrows
 *   close     Esc · the × · a click on the backdrop · swipe down
 *
 * It holds no state between sessions and no reference to the uploader that
 * opened it — it is handed plain { src, name, meta } items and gives focus back
 * to whatever had it when it closes.
 */

const MIN_SCALE = 1;
const MAX_SCALE = 6;
const DOUBLE_TAP_MS = 280;

const ICONS = {
    close: '<path d="M18 6 6 18M6 6l12 12"/>',
    prev: '<path d="m15 18-6-6 6-6"/>',
    next: '<path d="m9 18 6-6-6-6"/>',
    zoomIn: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5M11 8v6M8 11h6"/>',
    zoomOut: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5M8 11h6"/>',
    expand: '<path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/>',
    shrink: '<path d="M4 14h6v6M20 10h-6V4M14 10l7-7M3 21l7-7"/>',
    download: '<path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5M4 19h16"/>',
};

const icon = (name) =>
    `<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name]}</svg>`;

class Lightbox {
    constructor() {
        this.root = null;
        this.items = [];
        this.index = 0;
        this.returnFocus = null;
        this.previousOverflow = "";
        this.opened = false;

        this.view = { scale: 1, x: 0, y: 0 };
        this.pointers = new Map();
        this.gesture = null;
        this.lastTap = 0;

        this.onKeydown = this.onKeydown.bind(this);
        this.onFullscreenChange = this.onFullscreenChange.bind(this);
    }

    // ----------------------------------------------------------------- api

    /**
     * @param {{src: string, name?: string, meta?: string}[]} items
     * @param {number} index
     * @param {{returnFocus?: Element|null}} options
     */
    open(items, index = 0, options = {}) {
        if (!Array.isArray(items) || items.length === 0) return;

        this.build();

        const wasOpen = this.isOpen;

        this.items = items;
        this.index = Math.min(Math.max(0, index), items.length - 1);

        if (!wasOpen) {
            this.opened = true;
            this.returnFocus = options.returnFocus || document.activeElement;
            this.previousOverflow = document.documentElement.style.overflow;
            document.documentElement.style.overflow = "hidden";

            this.root.hidden = false;
            // Next frame, so the entrance transition has a start state.
            requestAnimationFrame(() => this.root.classList.add("is-open"));

            document.addEventListener("keydown", this.onKeydown, true);
            document.addEventListener("fullscreenchange", this.onFullscreenChange);
        }

        this.renderThumbs();
        this.show(this.index);
        this.refs.close.focus({ preventScroll: true });
    }

    close() {
        if (!this.isOpen) return;

        this.opened = false;

        if (document.fullscreenElement === this.root) document.exitFullscreen?.();

        this.root.classList.remove("is-open");
        document.removeEventListener("keydown", this.onKeydown, true);
        document.removeEventListener("fullscreenchange", this.onFullscreenChange);
        document.documentElement.style.overflow = this.previousOverflow;

        // Wait out the fade before hiding, so closing is not a hard cut.
        setTimeout(() => {
            if (this.opened) return;
            this.root.hidden = true;
            this.refs.image.removeAttribute("src");
        }, 200);

        const target = this.returnFocus;
        this.returnFocus = null;

        if (target && typeof target.focus === "function" && document.contains(target)) {
            target.focus({ preventScroll: true });
        }
    }

    go(delta) {
        if (this.items.length < 2) return;

        const next = (this.index + delta + this.items.length) % this.items.length;
        this.show(next, delta);
    }

    get isOpen() {
        return this.opened === true;
    }

    // -------------------------------------------------------------- render

    show(index, direction = 0) {
        const item = this.items[index];
        if (!item) return;

        this.index = index;
        this.resetView(false);

        const { image, stage, caption, name, meta, counter, download, live } = this.refs;
        const many = this.items.length > 1;

        stage.classList.add("is-loading");
        stage.classList.remove("has-error");
        stage.dataset.direction = direction > 0 ? "next" : direction < 0 ? "prev" : "";

        image.onload = () => {
            stage.classList.remove("is-loading");
            this.fitInfo();
        };
        image.onerror = () => {
            stage.classList.remove("is-loading");
            stage.classList.add("has-error");
        };
        image.alt = item.name || "";
        image.src = item.src;

        name.textContent = item.name || "";
        meta.textContent = item.meta || "";
        caption.hidden = !item.name && !item.meta;

        counter.textContent = many ? `${index + 1} / ${this.items.length}` : "";
        counter.hidden = !many;
        live.textContent = `${item.name || "Image"}${many ? `, ${index + 1} of ${this.items.length}` : ""}`;

        download.href = item.src;
        download.setAttribute("download", item.name || "image");

        this.root.classList.toggle("has-many", many);
        this.refs.thumbs.querySelectorAll(".af-lb-thumb").forEach((thumb, i) => {
            thumb.classList.toggle("is-active", i === index);
            thumb.setAttribute("aria-current", i === index ? "true" : "false");
            if (i === index) thumb.scrollIntoView({ block: "nearest", inline: "center" });
        });

        this.preload(index + 1);
        this.preload(index - 1);
    }

    renderThumbs() {
        const { thumbs } = this.refs;
        thumbs.innerHTML = "";
        thumbs.hidden = this.items.length < 2;

        this.items.forEach((item, i) => {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "af-lb-thumb";
            button.setAttribute("aria-label", `Show ${item.name || `image ${i + 1}`}`);

            const img = document.createElement("img");
            img.src = item.src;
            img.alt = "";
            img.loading = "lazy";
            img.draggable = false;

            button.appendChild(img);
            button.addEventListener("click", () => this.show(i, i > this.index ? 1 : -1));
            thumbs.appendChild(button);
        });
    }

    preload(index) {
        const item = this.items[(index + this.items.length) % this.items.length];
        if (item && this.items.length > 1) new Image().src = item.src;
    }

    // ---------------------------------------------------------------- zoom

    /** The image's laid-out size at scale 1, which bounds panning. */
    fitInfo() {
        const { image, stage } = this.refs;
        this.bounds = {
            imageWidth: image.offsetWidth,
            imageHeight: image.offsetHeight,
            stageWidth: stage.clientWidth,
            stageHeight: stage.clientHeight,
        };
    }

    resetView(animate = true) {
        this.view = { scale: 1, x: 0, y: 0 };
        this.apply(animate);
    }

    /**
     * Zoom to `scale`, keeping the point under (clientX, clientY) still —
     * which is what makes wheel and pinch zoom feel anchored to the finger.
     */
    zoomTo(scale, clientX = null, clientY = null, animate = true) {
        const next = Math.min(MAX_SCALE, Math.max(MIN_SCALE, scale));
        const { stage } = this.refs;
        const rect = stage.getBoundingClientRect();

        const px = (clientX ?? rect.left + rect.width / 2) - (rect.left + rect.width / 2);
        const py = (clientY ?? rect.top + rect.height / 2) - (rect.top + rect.height / 2);
        const ratio = next / this.view.scale;

        this.view.x = px - (px - this.view.x) * ratio;
        this.view.y = py - (py - this.view.y) * ratio;
        this.view.scale = next;

        if (next === 1) {
            this.view.x = 0;
            this.view.y = 0;
        }

        this.clamp();
        this.apply(animate);
    }

    /** Keep at least the image's edge on the stage edge — no flinging it off-screen. */
    clamp() {
        if (!this.bounds) this.fitInfo();

        const { imageWidth, imageHeight, stageWidth, stageHeight } = this.bounds;
        const maxX = Math.max(0, (imageWidth * this.view.scale - stageWidth) / 2);
        const maxY = Math.max(0, (imageHeight * this.view.scale - stageHeight) / 2);

        this.view.x = Math.min(maxX, Math.max(-maxX, this.view.x));
        this.view.y = Math.min(maxY, Math.max(-maxY, this.view.y));
    }

    apply(animate = true, opacity = 1) {
        const { image, stage } = this.refs;
        const { scale, x, y } = this.view;

        image.style.transition = animate ? "" : "none";
        image.style.transform = `translate3d(${x}px, ${y}px, 0) scale(${scale})`;
        image.style.opacity = String(opacity);

        stage.classList.toggle("is-zoomed", scale > 1.01);
        this.refs.zoomOut.disabled = scale <= MIN_SCALE + 0.01;
        this.refs.zoomIn.disabled = scale >= MAX_SCALE - 0.01;
    }

    // ------------------------------------------------------------- pointer

    onPointerDown(event) {
        const { stage } = this.refs;

        if (event.button !== undefined && event.button !== 0) return;
        if (event.target.closest("button, a")) return;

        stage.setPointerCapture?.(event.pointerId);
        this.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });

        if (this.pointers.size === 2) {
            const [a, b] = [...this.pointers.values()];
            this.gesture = {
                type: "pinch",
                distance: Math.hypot(a.x - b.x, a.y - b.y),
                scale: this.view.scale,
            };
            return;
        }

        this.gesture = {
            type: this.view.scale > 1.01 ? "pan" : "swipe",
            startX: event.clientX,
            startY: event.clientY,
            originX: this.view.x,
            originY: this.view.y,
            moved: false,
            onImage: event.target === this.refs.image,
        };
    }

    onPointerMove(event) {
        if (!this.pointers.has(event.pointerId) || !this.gesture) return;

        this.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });

        if (this.gesture.type === "pinch" && this.pointers.size === 2) {
            const [a, b] = [...this.pointers.values()];
            const distance = Math.hypot(a.x - b.x, a.y - b.y);
            const scale = this.gesture.scale * (distance / this.gesture.distance);

            this.zoomTo(scale, (a.x + b.x) / 2, (a.y + b.y) / 2, false);
            return;
        }

        const dx = event.clientX - this.gesture.startX;
        const dy = event.clientY - this.gesture.startY;

        if (Math.abs(dx) > 4 || Math.abs(dy) > 4) this.gesture.moved = true;

        if (this.gesture.type === "pan") {
            this.view.x = this.gesture.originX + dx;
            this.view.y = this.gesture.originY + dy;
            this.clamp();
            this.apply(false);
            return;
        }

        // Swipe feedback at scale 1: the picture follows the finger, and
        // fades as it is dragged down towards closing.
        if (this.gesture.type === "swipe" && this.gesture.moved) {
            const vertical = Math.abs(dy) > Math.abs(dx);
            this.view.x = vertical ? 0 : dx;
            this.view.y = vertical ? Math.max(0, dy) : 0;
            this.apply(false, vertical ? Math.max(0.35, 1 - Math.max(0, dy) / 400) : 1);
        }
    }

    onPointerUp(event) {
        if (!this.pointers.has(event.pointerId)) return;

        this.pointers.delete(event.pointerId);
        const gesture = this.gesture;

        if (gesture?.type === "pinch") {
            // Lifting one finger of a pinch should not start a swipe.
            if (this.pointers.size === 0) this.gesture = null;
            return;
        }

        this.gesture = null;
        if (!gesture) return;

        const dx = event.clientX - gesture.startX;
        const dy = event.clientY - gesture.startY;

        if (gesture.type === "swipe" && gesture.moved) {
            if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy)) {
                this.go(dx < 0 ? 1 : -1);
                return;
            }

            if (dy > 110 && Math.abs(dy) > Math.abs(dx)) {
                this.close();
                return;
            }

            this.resetView(true);
            return;
        }

        if (gesture.moved) return;

        // A tap. Two quick taps on the picture toggle zoom; a tap on the
        // backdrop closes.
        const now = Date.now();

        if (gesture.onImage) {
            if (now - this.lastTap < DOUBLE_TAP_MS) {
                this.lastTap = 0;
                this.toggleZoom(event.clientX, event.clientY);
            } else {
                this.lastTap = now;
            }
            return;
        }

        if (event.target === this.refs.stage) this.close();
    }

    toggleZoom(clientX, clientY) {
        if (this.view.scale > 1.01) {
            this.resetView(true);
        } else {
            this.zoomTo(2.5, clientX, clientY, true);
        }
    }

    onWheel(event) {
        event.preventDefault();

        // Trackpad pinch arrives as ctrl+wheel with small deltas; a mouse
        // wheel notch is ~100. One curve handles both.
        const factor = Math.exp(-event.deltaY * (event.ctrlKey ? 0.01 : 0.0015));
        this.zoomTo(this.view.scale * factor, event.clientX, event.clientY, false);
    }

    // ------------------------------------------------------------ keyboard

    onKeydown(event) {
        if (!this.isOpen) return;

        const keys = {
            Escape: () => this.close(),
            ArrowRight: () => this.go(1),
            ArrowLeft: () => this.go(-1),
            "+": () => this.zoomTo(this.view.scale * 1.5),
            "=": () => this.zoomTo(this.view.scale * 1.5),
            "-": () => this.zoomTo(this.view.scale / 1.5),
            "0": () => this.resetView(true),
            f: () => this.toggleFullscreen(),
        };

        const action = keys[event.key];

        if (action) {
            event.preventDefault();
            event.stopPropagation();
            action();
            return;
        }

        if (event.key === "Tab") this.trapFocus(event);
    }

    /** Keep Tab inside the viewer while it is open. */
    trapFocus(event) {
        const focusable = [...this.root.querySelectorAll("button:not([disabled]), a[href]")]
            .filter((element) => element.offsetParent !== null);

        if (focusable.length === 0) return;

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }

    // ---------------------------------------------------------- fullscreen

    toggleFullscreen() {
        if (document.fullscreenElement) {
            document.exitFullscreen?.();
        } else {
            this.root.requestFullscreen?.().catch(() => {});
        }
    }

    onFullscreenChange() {
        const active = document.fullscreenElement === this.root;
        this.refs.fullscreen.innerHTML = icon(active ? "shrink" : "expand");
        this.refs.fullscreen.setAttribute("aria-label", active ? "Exit full screen" : "Full screen");
        this.refs.fullscreen.setAttribute("aria-pressed", active ? "true" : "false");

        requestAnimationFrame(() => {
            this.fitInfo();
            this.clamp();
            this.apply(false);
        });
    }

    // --------------------------------------------------------------- build

    build() {
        if (this.root) return;

        const root = document.createElement("div");
        root.id = "af-lightbox";
        root.className = "af-lightbox";
        root.hidden = true;
        root.setAttribute("role", "dialog");
        root.setAttribute("aria-modal", "true");
        root.setAttribute("aria-label", "Image preview");

        const fullscreenSupported = !!document.documentElement.requestFullscreen;

        root.innerHTML = `
<div class="af-lb-top">
    <span class="af-lb-counter" data-lb="counter"></span>
    <div class="af-lb-tools">
        <button type="button" class="af-lb-tool" data-lb="zoomOut" aria-label="Zoom out" title="Zoom out (−)">${icon("zoomOut")}</button>
        <button type="button" class="af-lb-tool" data-lb="zoomIn" aria-label="Zoom in" title="Zoom in (+)">${icon("zoomIn")}</button>
        ${fullscreenSupported ? `<button type="button" class="af-lb-tool" data-lb="fullscreen" aria-label="Full screen" aria-pressed="false" title="Full screen (F)">${icon("expand")}</button>` : ""}
        <a class="af-lb-tool" data-lb="download" aria-label="Download" title="Download">${icon("download")}</a>
        <button type="button" class="af-lb-tool af-lb-close" data-lb="close" aria-label="Close" title="Close (Esc)">${icon("close")}</button>
    </div>
</div>
<div class="af-lb-stage" data-lb="stage">
    <img class="af-lb-image" data-lb="image" alt="" draggable="false">
    <span class="af-lb-spinner" aria-hidden="true"></span>
    <span class="af-lb-error">This image could not be loaded.</span>
</div>
<button type="button" class="af-lb-nav af-lb-prev" data-lb="prev" aria-label="Previous image">${icon("prev")}</button>
<button type="button" class="af-lb-nav af-lb-next" data-lb="next" aria-label="Next image">${icon("next")}</button>
<div class="af-lb-bottom">
    <div class="af-lb-caption" data-lb="caption">
        <span class="af-lb-name" data-lb="name"></span>
        <span class="af-lb-meta" data-lb="meta"></span>
    </div>
    <div class="af-lb-thumbs" data-lb="thumbs"></div>
</div>
<span class="af-lb-live" data-lb="live" aria-live="polite"></span>`;

        document.body.appendChild(root);

        this.root = root;
        this.refs = Object.fromEntries(
            [...root.querySelectorAll("[data-lb]")].map((element) => [element.dataset.lb, element])
        );

        // Placeholders when fullscreen is unsupported, so lookups stay safe.
        this.refs.fullscreen ??= document.createElement("button");

        const { stage } = this.refs;

        this.refs.close.addEventListener("click", () => this.close());
        this.refs.prev.addEventListener("click", () => this.go(-1));
        this.refs.next.addEventListener("click", () => this.go(1));
        this.refs.zoomIn.addEventListener("click", () => this.zoomTo(this.view.scale * 1.5));
        this.refs.zoomOut.addEventListener("click", () => this.zoomTo(this.view.scale / 1.5));
        this.refs.fullscreen.addEventListener("click", () => this.toggleFullscreen());

        stage.addEventListener("pointerdown", (event) => this.onPointerDown(event));
        stage.addEventListener("pointermove", (event) => this.onPointerMove(event));
        stage.addEventListener("pointerup", (event) => this.onPointerUp(event));
        stage.addEventListener("pointercancel", (event) => this.onPointerUp(event));
        stage.addEventListener("wheel", (event) => this.onWheel(event), { passive: false });

        // Native double-click covers mice; double-tap is handled in onPointerUp.
        this.refs.image.addEventListener("dblclick", (event) => event.preventDefault());

        window.addEventListener("resize", () => {
            if (!this.isOpen) return;
            this.fitInfo();
            this.clamp();
            this.apply(false);
        });
    }
}

export default new Lightbox();
