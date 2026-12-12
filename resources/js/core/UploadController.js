import { extensionOf, fileKind, formatBytes, imageTypeFor, isDisplayableImage, matchesAccept } from "./files.js";
import { resolveBudget, transcode } from "./transcode.js";

/**
 * The editor pulls in the canvas, export and pointer modules. Most uploaders
 * never open it, so it is fetched on first use rather than on page load.
 */
let editorModule = null;

async function loadEditor() {
    editorModule ??= import("../editor/ImageEditor.js").then((module) => module.default);

    return editorModule;
}

/** The full-screen viewer, fetched the first time someone opens a picture. */
let lightboxModule = null;

async function loadLightbox() {
    lightboxModule ??= import("../lightbox/Lightbox.js").then((module) => module.default);

    return lightboxModule;
}

/**
 * The Alpine component behind <x-af-uploader>.
 *
 * One object owns the input for its whole lifetime: it is the only thing that
 * listens for change, drag and drop, and the only thing that talks to Livewire.
 * The previous build split those duties between this layer and a separate
 * cropper module that bound native listeners to the *same* elements and
 * communicated over window CustomEvents (AUDIT.md, HIGH-01, HIGH-02).
 *
 * All per-instance state lives on the instance. There is no page-global cache
 * keyed by property name, which is what let two components binding
 * wire:model="photo" overwrite each other's preview (AUDIT.md, CRIT-03).
 */
export function createUploader(options, entangled = null) {
    return {
        // ------------------------------------------------------------ config
        options,
        id: options.id,
        model: options.model,
        accept: options.accept,
        multiple: options.multiple,

        /**
         * Two-way binding to the Livewire property.
         *
         * Declared as a data property rather than read through a closure so
         * $watch can observe it and assignments propagate back to the server.
         */
        entangled,

        // ------------------------------------------------------------- state
        files: [],          // [{ name, size, preview, kind, existing? }]

        /**
         * Files already saved server-side, passed in with existing="...".
         * Shown whenever nothing new has been picked, and shown again when a
         * replacement is cleared, because the saved file is still there.
         */
        existing: [],
        existingSource: "",
        existingObserver: null,
        pending: [],        // File objects waiting for a manual upload
        uploading: false,
        progress: 0,
        message: "",
        messageTone: "",    // info | success | error
        dragging: false,
        busy: false,        // transcoding or cropping

        /**
         * True when the dropzone is too short for the circular progress ring.
         *
         * Measured rather than inferred from the variant, because height="70"
         * on a plain uploader is just as cramped as the inline variant. The
         * 54px ring plus its label needs about 120px of room; below that the
         * UI switches to a bar along the bottom edge.
         */
        compact: false,
        resizeObserver: null,

        /** Object URLs this instance created, revoked on teardown. */
        objectUrls: [],
        messageTimer: null,

        // ------------------------------------------------------------- setup

        init() {
            this.existing = this.describeExisting(this.options.existing);
            this.existingSource = JSON.stringify(this.options.existing || []);

            this.syncFromModel(this.entangled);
            this.showExisting();
            this.watchExisting();

            // Livewire is the source of truth: when the property changes
            // server-side (a reset, a validation failure, a programmatic set)
            // the UI follows it.
            this.$watch("entangled", (value) => this.syncFromModel(value));

            // Lets the host page clear an uploader without reaching inside it:
            //   $dispatch('af-uploader:clear') on any descendant element.
            this.$el.addEventListener("af-uploader:clear", () => this.clear());

            this.watchSize();
        },

        /** Alpine calls this when the element leaves the DOM. */
        destroy() {
            this.releaseUrls();
            clearTimeout(this.messageTimer);
            this.resizeObserver?.disconnect();
            this.existingObserver?.disconnect();
        },

        /**
         * Follow the saved files as the server changes them.
         *
         * The component root is wire:ignore, so the value is mirrored onto a
         * sibling marker that Livewire does morph. Its parent is observed
         * rather than the marker itself, since a morph may swap the node.
         */
        watchExisting() {
            const parent = this.$el.parentElement;
            if (!parent || typeof MutationObserver === "undefined") return;

            const selector = `[data-uploader-sync="${this.id}"]`;

            this.existingObserver = new MutationObserver(() => {
                const marker = parent.querySelector(selector);
                const source = marker?.dataset.value;

                if (source === undefined || source === this.existingSource) return;

                this.existingSource = source;

                try {
                    this.existing = this.describeExisting(JSON.parse(source));
                } catch {
                    return;
                }

                this.refreshExisting();
            });

            this.existingObserver.observe(parent, {
                subtree: true,
                childList: true,
                attributes: true,
                attributeFilter: ["data-value"],
            });
        },

        watchSize() {
            const dropzone = this.$el.querySelector(".af-dropzone");
            if (!dropzone) return;

            const measure = () => {
                this.compact = dropzone.getBoundingClientRect().height < 120;
            };

            measure();

            if (typeof ResizeObserver === "undefined") return;

            this.resizeObserver = new ResizeObserver(measure);
            this.resizeObserver.observe(dropzone);
        },

        get input() {
            return this.$refs.input;
        },

        get hasFiles() {
            return this.files.length > 0;
        },

        /** Anything picked in this session, as opposed to already saved. */
        get hasLocal() {
            return this.files.some((file) => !file.existing);
        },

        get showingExisting() {
            return this.hasFiles && !this.hasLocal;
        },

        /** Saved files can only be removed when the host says how. */
        get canRemoveExisting() {
            return !!this.options.onRemove;
        },

        get canClear() {
            if (this.uploading) return false;

            // Dismissing a message is always allowed; removing is a switch.
            if (this.message && this.messageTone !== "ready") return true;
            if (this.options.removable === false) return false;
            if (this.hasLocal) return true;

            return this.showingExisting && this.canRemoveExisting && !this.multiple;
        },

        /** Whether anything in the box can be shown full screen. */
        get canPreview() {
            return !!this.options.lightbox && this.files.some((file) => file.preview);
        },

        // ---------------------------------------------------------- preview

        /**
         * A click (or Enter) on the box.
         *
         * A single picture opens full screen — it looks like something to
         * look at, not a button. Everything else still opens the picker;
         * Replace stays one click away on the action bar.
         */
        activate() {
            if (!this.multiple && this.files[0]?.preview && this.options.lightbox && !this.uploading && !this.busy) {
                this.openPreview(0);
                return;
            }

            this.openPicker();
        },

        /** A gallery tile: pictures open full screen; others fall through to the picker. */
        onTileClick(event, index) {
            if (!this.options.lightbox || !this.files[index]?.preview) return;

            event.stopPropagation();
            this.openPreview(index);
        },

        /**
         * Open the viewer on files[index], with every other picture in this
         * uploader reachable by arrow, swipe or thumbnail.
         */
        async openPreview(index = 0) {
            const pictures = this.files.filter((file) => file.preview);
            const start = Math.max(0, pictures.indexOf(this.files[index]));

            if (pictures.length === 0) return;

            const lightbox = await loadLightbox();

            lightbox.open(
                pictures.map((file) => ({
                    src: file.preview,
                    name: file.name,
                    meta: [file.existing ? "Saved" : null, file.size || null].filter(Boolean).join(" · "),
                })),
                start,
                { returnFocus: document.activeElement }
            );

            this.$dispatch("af-uploader:preview", { id: this.id, model: this.model, index: start });
        },

        /**
         * A single picture in the box, saved or picked, that can be
         * re-cropped. Judged by kind rather than by the thumbnail, so Crop
         * still works with preview switched off.
         */
        get canCrop() {
            return !!this.options.editor?.editable
                && !this.multiple
                && (!!this.files[0]?.preview || this.files[0]?.kind === "image")
                && !this.uploading
                && !this.busy;
        },

        /**
         * Reopen the editor on the picture in the box and upload the result
         * in its place.
         *
         * A file picked in this session is re-cropped from what was picked,
         * not from its last crop, so cropping twice loses nothing. A saved
         * file is downloaded first; cancelling the editor leaves it as it is.
         */
        async cropCurrent() {
            const entry = this.files[0];
            if (!this.canCrop || !entry) return;

            let source = entry.source || null;

            if (!source) {
                this.busy = true;
                this.clearMessage();

                try {
                    source = await this.download(entry);
                } catch (error) {
                    this.busy = false;
                    this.fail(error?.message || "The saved picture could not be opened for editing.");
                    return;
                }

                this.busy = false;
            }

            await this.take([source], { crop: true });
        },

        /** A saved picture as a File the editor can open. */
        async download(entry) {
            let response;

            try {
                response = await fetch(entry.url, { credentials: "same-origin" });
            } catch (error) {
                // Almost always CORS: a picture on another host can be shown
                // without it, but not read back.
                console.warn(`[af-uploader] ${entry.url} could not be read for editing. A file on another host needs CORS headers that allow this site.`, error);

                throw new Error("The saved picture could not be opened for editing. Pick the file again to crop it.");
            }

            if (!response.ok) {
                throw new Error(`The saved picture could not be opened for editing (the server answered ${response.status}).`);
            }

            const blob = await response.blob();
            const type = blob.type.startsWith("image/") ? blob.type : imageTypeFor(entry.name || entry.url);

            if (!type) {
                throw new Error("The saved file is not a picture the editor can open.");
            }

            return new File([blob], entry.name || "image", { type, lastModified: Date.now() });
        },

        get canAddMore() {
            if (!this.multiple || this.uploading || this.busy) return false;

            return !this.options.maxFiles || this.files.length < this.options.maxFiles;
        },

        /** False when replace is off and a single file already fills the box. */
        get canSwap() {
            return this.options.replace !== false || this.multiple || !this.hasFiles;
        },

        get canReplace() {
            return !this.multiple && this.hasFiles && !this.uploading && !this.busy && !this.showOverlay;
        },

        get awaitingUpload() {
            return this.pending.length > 0 && !this.uploading;
        },

        /**
         * Whether the status overlay should cover the dropzone.
         *
         * The "ready" tone is excluded: it is a resting state shown alongside
         * the preview, and dimming the very file the message refers to reads
         * as an error.
         */
        get showOverlay() {
            return this.uploading || this.busy || (!!this.message && this.messageTone !== "ready");
        },

        get summary() {
            if (this.files.length === 0) return "";
            if (this.files.length === 1) return this.files[0].name;

            return `${this.files.length} files`;
        },

        /** Combined size of everything currently staged. */
        get totalSize() {
            const bytes = this.files.reduce((sum, file) => sum + (file.bytes || 0), 0);

            return bytes > 0 ? formatBytes(bytes) : "";
        },

        /** Short extension label for a file icon: PDF, DOCX, HEIC… */
        badgeFor(file) {
            const extension = extensionOf(file?.name || file?.url || "");

            if (extension && extension.length <= 5) return extension.toUpperCase();

            return (file?.kind && file.kind !== "file" ? file.kind : "file").toUpperCase();
        },

        // ------------------------------------------------------------ intake

        onPick(event) {
            const chosen = [...(event.target.files || [])];
            if (chosen.length === 0) return;

            this.accepted(chosen).then((files) => {
                // Always clear the input: without this, re-picking the same
                // file after a removal fires no change event at all.
                if (this.input) this.input.value = "";

                if (files.length > 0) this.take(files);
            });
        },

        onDrop(event) {
            this.dragging = false;

            const dropped = [...(event.dataTransfer?.files || [])];
            if (dropped.length === 0) return;

            if (!this.canSwap) {
                this.notify("Remove the current file to add another.", "info");
                return;
            }

            const chosen = this.multiple ? dropped : dropped.slice(0, 1);

            this.accepted(chosen).then((files) => {
                if (files.length > 0) this.take(files);
            });
        },

        openPicker() {
            if (this.uploading || this.busy || !this.canSwap) return;

            // A single file in the box is replaced by the next pick.
            this.input?.click();
        },

        /**
         * Filter a selection down to what this instance will accept.
         *
         * Drag-and-drop bypasses the browser's own accept filtering entirely,
         * so both paths are checked here. These checks are a convenience — the
         * server re-validates everything in UploadValidator.
         */
        async accepted(candidates) {
            const limit = this.options.maxSize > 0 ? this.options.maxSize * 1024 * 1024 : 0;
            const room = this.options.maxFiles && this.multiple
                ? this.options.maxFiles - this.files.length
                : Infinity;

            const kept = [];

            for (const file of candidates) {
                if (kept.length >= room) {
                    this.fail(`Only ${this.options.maxFiles} file(s) can be uploaded here.`);
                    break;
                }

                if (!matchesAccept(file, this.accept)) {
                    this.fail(`${file.name} is not an accepted file type.`);
                    continue;
                }

                if (limit && file.size > limit) {
                    this.fail(`${file.name} is larger than ${this.options.maxSize}MB.`);
                    continue;
                }

                kept.push(file);
            }

            return kept;
        },

        /**
         * Run the accepted files through the editor and the transcoder.
         * With crop, the editor opens even where it does not on a pick.
         */
        async take(files, { crop = false } = {}) {
            this.busy = true;
            this.clearMessage();

            try {
                const processed = [];

                for (const file of files) {
                    const prepared = await this.prepare(file, crop);

                    if (prepared) {
                        // Carry the original size through so the UI can report
                        // what the client-side pass actually saved, and the
                        // original itself so a re-crop starts from it.
                        prepared.originalSize = file.size;
                        prepared.afSource = file;
                        processed.push(prepared);
                    }
                }

                if (processed.length === 0) return;

                const tooLarge = this.overServerLimit(processed);

                if (tooLarge) {
                    this.fail(tooLarge);
                    return;
                }

                this.stage(processed);

                if (this.options.autoUpload) {
                    // Processing is over; the upload reports its own state.
                    // Staying busy through it blocked cancel() from putting
                    // the saved file back.
                    this.busy = false;
                    await this.upload();
                    return;
                }

                // "ready" is a resting state, not a transient status: it renders
                // as a small pill so the preview underneath stays visible,
                // rather than as the full blurred overlay the other tones use.
                this.notify(
                    processed.length === 1 ? "Ready to upload" : `${processed.length} files ready`,
                    "ready",
                    0
                );
            } catch (error) {
                this.fail(error?.message || "That file could not be processed.");
            } finally {
                this.busy = false;
            }
        },

        /**
         * Crop (if the editor is on) then re-encode. Returns null when the
         * person cancelled out of the editor.
         */
        async prepare(file, crop = false) {
            const { editor: editorOptions, image } = this.options;

            if ((editorOptions.enabled || crop) && file.type.startsWith("image/")) {
                const editor = await loadEditor();

                const cropped = await editor.open(file, {
                    ...editorOptions,
                    quality: image.quality,
                    maxWidth: image.maxWidth,
                    maxHeight: image.maxHeight,

                    // The crop is the encode, so the same budget applies here
                    // rather than in a second pass that would only lose data.
                    targetSize: resolveBudget(file.size, image.targetSize, image.compress),
                });

                if (!cropped) return null;

                // The editor already emitted the requested format at the
                // requested quality, so transcoding again would only lose data.
                return cropped;
            }

            return await transcode(file, image);
        },

        stage(files) {
            if (!this.multiple) this.releaseUrls();

            const entries = files.map((file) => ({
                existing: false,
                name: file.name,
                size: formatBytes(file.size),
                bytes: file.size,
                kind: fileKind(file),
                preview: this.previewFor(file),
                savings: this.savingsFor(file),

                // Why the file went up unprocessed, e.g. a HEIC this browser
                // cannot decode. Shown under the name, never as an error.
                note: file.afNote || null,

                // What was picked, before any crop or re-encode. Crop starts
                // from it again rather than from the last result.
                source: file.afSource || null,

                // Livewire's own hash for this upload, filled in once the
                // server has it. Removing one file from a multi-file property
                // needs the server's name, not the one the browser showed.
                serverName: null,
            }));

            this.pending = this.multiple ? [...this.pending, ...files] : files;
            this.files = this.multiple ? [...this.files, ...entries] : entries;
        },

        /**
         * The reason the server would refuse these files, or null.
         *
         * Checked after processing, because re-encoding usually brings a
         * phone photo well under the limit. The person gets a plain message;
         * the setting to change goes to the console for the developer.
         */
        overServerLimit(files) {
            const limits = this.options.serverLimits || {};
            const settings = {
                livewire: "livewire.temporary_file_upload.rules (max:)",
                php: "upload_max_filesize in php.ini",
            };

            if (limits.file) {
                const big = files.find((file) => file.size > limits.file);

                if (big) {
                    console.warn(`[af-uploader] ${big.name} (${formatBytes(big.size)}) exceeds ${settings[limits.fileSource] || "the server upload limit"} (${formatBytes(limits.file)}).`);

                    return `${big.name} is ${formatBytes(big.size)}. The server accepts files up to ${formatBytes(limits.file)}.`;
                }
            }

            const total = files.reduce((sum, file) => sum + file.size, 0);

            if (limits.request && total > limits.request) {
                console.warn(`[af-uploader] ${formatBytes(total)} in one request exceeds post_max_size in php.ini (${formatBytes(limits.request)}).`);

                return files.length > 1
                    ? `These ${files.length} files total ${formatBytes(total)}, over the ${formatBytes(limits.request)} the server accepts at once. Add fewer at a time.`
                    : `${files[0].name} is ${formatBytes(total)}. The server accepts up to ${formatBytes(limits.request)}.`;
            }

            return null;
        },

        /**
         * What the crop and re-encode pass saved, as "1.4 MB → 220 KB (−84%)".
         *
         * Off unless the caller asks for it with show-savings, so the ordinary
         * uploader stays a dropzone and a filename rather than a report. Null
         * whenever nothing was actually saved — there is no point announcing a
         * 0% reduction, and a file that grew is not a saving.
         */
        savingsFor(file) {
            if (!this.options.showSavings) return null;

            const before = file.originalSize;
            const after = file.size;

            if (!before || !after || after >= before) return null;

            const percent = Math.round((1 - after / before) * 100);

            if (percent < 1) return null;

            return {
                before: formatBytes(before),
                after: formatBytes(after),
                percent,

                // False when a target-size or compress budget was set and the
                // encoder could not reach it even after dropping resolution.
                // Reporting a reduction that missed its target as a plain
                // success would be misleading.
                met: file.budget ? file.budgetMet !== false : true,
                budget: file.budget ? formatBytes(file.budget) : null,

                text: `${formatBytes(before)} → ${formatBytes(after)} (−${percent}%)`,
            };
        },

        previewFor(file) {
            if (!this.options.preview || !file.type.startsWith("image/")) return null;

            const url = URL.createObjectURL(file);
            this.objectUrls.push(url);

            return url;
        },

        // ------------------------------------------------------------ upload

        async upload() {
            if (this.uploading || this.pending.length === 0 || !this.model) return;

            this.uploading = true;
            this.progress = 0;

            // Forget the last failure's message so it is not read back as
            // this one's. The morph only rewrites it if the server sets one.
            this.marker()?.setAttribute("data-error", "");
            this.notify("Uploading…", "info", 0);

            const files = this.pending;

            try {
                const uploaded = await new Promise((resolve, reject) => {
                    const onProgress = (event) => {
                        this.progress = Math.round(event.detail.progress);
                    };

                    // Livewire calls the cancelled callback unconditionally
                    // when cancelUpload() runs. Leaving it out threw a
                    // TypeError and left this promise pending for good.
                    const onCancelled = () => reject({ cancelled: true });

                    if (this.multiple) {
                        this.$wire.uploadMultiple(this.model, files, resolve, reject, onProgress, onCancelled);
                    } else {
                        this.$wire.upload(this.model, files[0], resolve, reject, onProgress, onCancelled);
                    }
                });

                this.adoptServerNames(uploaded, files.length);

                this.pending = [];
                this.progress = 100;

                // One second is enough to register. Any longer and the
                // confirmation is just hiding the file it refers to.
                this.notify("Uploaded", "success", 1000);

                this.$dispatch("af-uploader:uploaded", { id: this.id, model: this.model });
            } catch (error) {
                // cancel() has already reset the UI and said so.
                if (error?.cancelled) return;

                // A file that never reached the server must not sit in the
                // box looking uploaded, hiding the saved file behind it.
                this.uploading = false;
                this.unstage(files.length);
                this.fail(await this.failureReason(error));
                this.$dispatch("af-uploader:failed", { id: this.id, model: this.model, error });
            } finally {
                this.uploading = false;
            }
        },

        /** Drop the last `count` staged files after a failed upload. */
        unstage(count) {
            const dropped = this.files.splice(this.files.length - count, count);
            dropped.forEach((entry) => this.revoke(entry.preview));

            this.pending = [];

            if (this.input) this.input.value = "";

            this.showExisting();
        },

        /**
         * Actually abort the request.
         *
         * The previous implementation only flipped the UI flags, so the upload
         * ran to completion and its success callback then overwrote the
         * "cancelled" message with "Success" (AUDIT.md, HIGH-03).
         */
        cancel() {
            if (!this.uploading) return;

            this.$wire.cancelUpload?.(this.model);

            this.uploading = false;
            this.progress = 0;
            this.pending = [];
            this.releaseUrls();
            this.files = [];

            if (this.input) this.input.value = "";

            this.showExisting();
            this.notify("Upload cancelled", "info");
        },

        /**
         * Record the names Livewire gave each upload.
         *
         * Removing one file from a multi-file property has to name the file
         * the *server* knows about; the client filename it was picked under
         * means nothing to Livewire.
         */
        adoptServerNames(uploaded, count) {
            const names = Array.isArray(uploaded) ? uploaded : [uploaded];

            // The last `count` entries are the ones this call just uploaded.
            const staged = this.files.slice(this.files.length - count);

            staged.forEach((entry, index) => {
                if (names[index]) entry.serverName = names[index];
            });
        },

        /**
         * Remove one file, or everything when no index is given.
         *
         * discardUpload() is what stops livewire-tmp filling up with files
         * nobody will ever claim (AUDIT.md, HIGH-04).
         */
        async removeAt(index) {
            if (this.uploading || this.options.removable === false || index < 0 || index >= this.files.length) return;

            if (this.files[index].existing) {
                await this.removeExisting(this.files[index]);
                return;
            }

            // The entangled array holds only new uploads, so its index skips
            // the saved files shown ahead of them.
            const localIndex = this.files.slice(0, index).filter((file) => !file.existing).length;

            const [entry] = this.files.splice(index, 1);
            this.revoke(entry.preview);

            this.pending = this.pending.filter((file) => file.name !== entry.name);

            if (this.input) this.input.value = "";
            if (this.files.length === 0) this.clearMessage();

            if (!this.model) return;

            if (typeof this.$wire.discardUpload === "function") {
                await this.$wire.discardUpload(this.model, entry.serverName);
            } else if (Array.isArray(this.entangled)) {
                this.entangled = this.entangled.filter((_, i) => i !== localIndex);
            }

            this.$dispatch("af-uploader:cleared", {
                id: this.id,
                model: this.model,
                file: entry.name,
            });
        },

        /** Clear the whole dropzone. */
        async clear() {
            if (this.uploading) {
                this.cancel();
                return;
            }

            // With removing switched off, the button only ever dismisses a
            // message; the file stays.
            if (this.options.removable === false) {
                this.clearMessage();
                return;
            }

            // Only a saved file is showing: the clear button means "remove it".
            if (this.showingExisting && !this.multiple) {
                if (this.message && this.messageTone !== "ready") {
                    this.clearMessage();
                } else {
                    await this.removeExisting(this.files[0]);
                }

                return;
            }

            this.releaseUrls();
            this.files = [];
            this.pending = [];

            if (this.input) this.input.value = "";
            this.clearMessage();

            // The replacement is gone; the saved file it would have replaced
            // is still there.
            this.showExisting();

            if (!this.model) return;

            if (typeof this.$wire.discardUpload === "function") {
                await this.$wire.discardUpload(this.model, null);
            } else {
                // Component does not use the trait — fall back to clearing the
                // bound property and leave the temp file to Livewire's janitor.
                this.entangled = this.multiple ? [] : null;
            }

            this.$dispatch("af-uploader:cleared", { id: this.id, model: this.model });
        },

        // ------------------------------------------------------- model sync

        /**
         * Reflect the server's value.
         *
         * Only clearing is handled here. A freshly uploaded temporary file
         * comes back as an opaque hash with no usable URL, and the local blob
         * preview is both faster and correct, so it is left in place.
         */
        syncFromModel(value) {
            if (this.uploading || this.busy || this.pending.length > 0) return;

            const empty = value === null
                || value === undefined
                || value === ""
                || (Array.isArray(value) && value.length === 0);

            if (empty) {
                if (this.hasLocal) {
                    this.releaseUrls();
                    this.files = [];
                }

                this.showExisting();
                return;
            }

            if (this.hasLocal) return;

            const stored = this.describeStored(value);

            if (stored.length > 0) this.files = stored;
        },

        // ---------------------------------------------------- saved files

        describeExisting(items) {
            return (Array.isArray(items) ? items : [])
                .filter((item) => item && item.url)
                .map((item) => ({
                    existing: true,
                    url: item.url,
                    value: item.value ?? item.url,
                    name: item.name || "File",
                    size: item.size || "",
                    bytes: 0,
                    kind: fileKind(item.name || item.url),
                    preview: this.options.preview && isDisplayableImage(item.url, this.accept) ? item.url : null,
                    savings: null,
                    serverName: null,
                }));
        },

        /** Put the saved files back in the box when nothing new is in it. */
        showExisting() {
            if (this.hasLocal || this.uploading || this.busy || this.pending.length > 0) return;

            this.files = this.existing.map((entry) => ({ ...entry }));

            if (this.files.length === 0) this.resetAutoHeight();
        },

        /** The saved list changed server-side. */
        refreshExisting() {
            if (this.multiple) {
                const local = this.files.filter((file) => !file.existing);
                this.files = [...this.existing.map((entry) => ({ ...entry })), ...local];

                return;
            }

            this.showExisting();
        },

        /**
         * Remove a saved file through the host component's method.
         *
         * The file disappears straight away; the server call that actually
         * deletes it runs behind it, and the marker sync above corrects the
         * view if the host decides otherwise.
         */
        async removeExisting(entry) {
            if (!entry || !this.canRemoveExisting) return;

            this.existing = this.existing.filter((item) => item.url !== entry.url);
            this.files = this.files.filter((file) => !(file.existing && file.url === entry.url));

            if (this.files.length === 0) this.resetAutoHeight();

            this.$dispatch("af-uploader:removed", {
                id: this.id,
                model: this.model,
                url: entry.url,
                value: entry.value,
                existing: true,
            });

            const method = this.options.onRemove;

            if (typeof this.$wire?.[method] === "function") {
                // The value the host passed in, not the URL derived from it.
                await this.$wire[method](entry.value);
            }
        },

        // ------------------------------------------------------ preview fit

        /**
         * Size the box to the picture.
         *
         * Only for a plain uploader without an explicit height. The ceiling
         * comes from --af-preview-max-height so a tall portrait does not take
         * over the page.
         */
        onPreviewLoad(event) {
            if (!this.options.autoHeight || this.multiple) return;

            const image = event.target;
            const dropzone = this.$root.querySelector(".af-dropzone");

            if (!dropzone || !image.naturalWidth || !image.naturalHeight) return;

            dropzone.style.aspectRatio = `${image.naturalWidth} / ${image.naturalHeight}`;
            dropzone.classList.add("af-auto-height");
        },

        onPreviewError() {
            // A saved URL that no longer resolves falls back to the file icon.
            if (this.files[0]) this.files[0].preview = null;
        },

        resetAutoHeight() {
            const dropzone = this.$root.querySelector(".af-dropzone");
            if (!dropzone) return;

            dropzone.style.aspectRatio = "";
            dropzone.classList.remove("af-auto-height");
        },

        /** Build display entries for values already persisted server-side. */
        describeStored(value) {
            const items = Array.isArray(value) ? value : [value];

            return items
                .map((item) => {
                    const url = typeof item === "string"
                        ? item
                        : item?.preview_url || item?.temporary_url || item?.url || item?.path || null;

                    if (!url) return null;

                    // Livewire serialises a temporary upload as
                    // "livewire-file:<hash>". It names nothing displayable.
                    if (typeof url === "string" && /^livewire-files?:/.test(url)) return null;

                    // A bare Livewire temp hash is not addressable as a URL.
                    const isTempHash = typeof url === "string" && !url.includes("/") && /^[a-z0-9-]{20,}\./i.test(url);

                    return {
                        existing: false,
                        name: decodeURIComponent(String(url).split("/").pop() || "File"),
                        size: "",
                        kind: fileKind(url),
                        preview: !isTempHash && isDisplayableImage(url, this.accept) ? url : null,
                    };
                })
                .filter(Boolean);
        },

        // -------------------------------------------------------- messaging

        notify(text, tone = "info", autoHide = 2500) {
            clearTimeout(this.messageTimer);

            this.message = text;
            this.messageTone = tone;

            if (autoHide > 0) {
                this.messageTimer = setTimeout(() => this.clearMessage(), autoHide);
            }
        },

        fail(text) {
            this.notify(text, "error", 5000);
        },

        clearMessage() {
            clearTimeout(this.messageTimer);
            this.message = "";
            this.messageTone = "";
        },

        /**
         * The real reason an upload failed.
         *
         * Livewire calls the error callback with no arguments, but it does put
         * the server's validation message into the component's error bag,
         * which the marker sibling mirrors. That message is the most precise
         * thing available, so it wins; after it, being offline; after that,
         * the causes Livewire cannot distinguish.
         */
        async failureReason(error) {
            if (error && (typeof error === "string" || error.message)) return this.errorText(error);

            // Give Livewire's morph of the marker a moment to land.
            for (let attempt = 0; attempt < 5; attempt++) {
                const message = this.serverError();
                if (message) return message;

                await new Promise((resolve) => setTimeout(resolve, 40));
            }

            if (typeof navigator !== "undefined" && navigator.onLine === false) {
                return "You're offline. Reconnect and try again.";
            }

            return "The upload didn't reach the server. The connection may have dropped, the file may be over the web server's size limit, or the page may have been open too long — try again, or reload the page.";
        },

        marker() {
            return this.$root.parentElement?.querySelector(`[data-uploader-sync="${this.id}"]`) || null;
        },

        serverError() {
            const message = (this.marker()?.dataset.error || "").trim();

            // Livewire's generic "The x failed to upload." means the request
            // itself failed (connection, 413, expired session, 500) rather
            // than validation — the fallback below explains that better.
            if (/failed to upload\.?$/i.test(message)) return null;

            return message || null;
        },

        errorText(error) {
            if (!error) return "Upload failed.";
            if (typeof error === "string") return error;

            // Livewire hands the error callback the raw response body when
            // validation fails on the server.
            const message = error.message || error.detail?.message;

            return message || "Upload failed.";
        },

        // ------------------------------------------------------------ memory

        revoke(url) {
            if (!url || !url.startsWith("blob:")) return;

            URL.revokeObjectURL(url);
            this.objectUrls = this.objectUrls.filter((existing) => existing !== url);
        },

        releaseUrls() {
            this.objectUrls.forEach((url) => URL.revokeObjectURL(url));
            this.objectUrls = [];
        },
    };
}
