import { createUploader } from "./core/UploadController.js";
import { ensureThemeSync } from "./core/theme.js";

/**
 * The contract between this script and the Blade view: which getters and
 * methods the markup may call. Bump it together with
 * FileUploaderServiceProvider::CLIENT_API whenever that changes.
 *
 * Published before Alpine starts so the view can check it first: a view that
 * finds another number shows a notice instead of throwing an Alpine error
 * for every name the loaded controller lacks.
 */
export const CLIENT_API = 3;

window.afUploaderApi = CLIENT_API;

/**
 * AF Uploader entry point.
 *
 * Registers a single Alpine component. Everything else — state, uploads, the
 * editor — hangs off that one registration.
 *
 * The previous build shipped its Alpine code as a 30 KB inline <script> inside
 * a Blade partial and assigned window.afUploader directly, which meant the
 * function had to exist before Alpine evaluated any x-data on the page and
 * broke whenever the script tag landed after Livewire's. Registering through
 * Alpine.data() removes that ordering constraint entirely.
 */

const NAME = "afUploader";

function register(Alpine) {
    if (Alpine.__afUploaderRegistered) return;

    Alpine.__afUploaderRegistered = true;

    Alpine.data(NAME, (options, entangled = null) => {
        // A view from another release (an old page cache, or views published
        // into resources/views/vendor and never refreshed) would call names
        // this controller may not have.
        if (options?.api !== CLIENT_API) return staleUploader(options?.api);

        // The first uploader to initialise starts theme syncing; subsequent
        // calls are no-ops. Resolving it here rather than at module load means
        // the mode from config/af-uploader.php is already available.
        ensureThemeSync(options?.theme);

        return createUploader(options, entangled);
    });
}

/**
 * A value that absorbs anything: any property, call or assignment gives
 * itself back, and it prints as an empty string.
 */
function inert() {
    const nothing = new Proxy(function () {}, {
        get: (target, key) => (key === Symbol.toPrimitive ? () => "" : key === Symbol.iterator ? [][Symbol.iterator].bind([]) : nothing),
        apply: () => nothing,
        set: () => true,
    });

    return nothing;
}

/**
 * Stand-in for an uploader whose view and script disagree: one console
 * message for the page and a short notice in place of the field.
 *
 * Alpine queues every directive in the subtree before x-data runs, so the
 * markup's expressions will be evaluated no matter what init() does. The
 * stand-in therefore claims every name: anything the markup asks for
 * resolves to an inert value instead of throwing "x is not defined". The
 * same object is written inline in the Blade view
 * (FileUploaderServiceProvider::alpineData) for scripts too old to carry it.
 */
function staleUploader(viewApi) {
    const nothing = inert();

    const stub = {
        init() {
            const root = this.$el;

            // Hidden, never removed: a detached child loses the scope above it
            // and Alpine would report its names after all.
            setTimeout(() => {
                for (const child of root.children) child.style.setProperty("display", "none", "important");

                root.prepend(
                    Object.assign(document.createElement("p"), {
                        className: "af-stale-notice",
                        textContent: "The file uploader could not start. Reload the page; if this keeps happening, let the site administrator know.",
                    })
                );
                root.removeAttribute("x-cloak");
            });

            if (window.afUploaderStaleWarned) return;
            window.afUploaderStaleWarned = true;

            console.error(
                `af-uploader: stale assets, republish and clear cache. The Blade view speaks client API ${viewApi ?? "1 (before 0.5.1)"}, ` +
                    `uploader.js speaks ${CLIENT_API}. Run "php artisan af-uploader:publish", then "php artisan view:clear"; ` +
                    "if you published the views to resources/views/vendor/af-uploader, republish those too."
            );
        },
    };

    // String names only. Claiming symbols too would answer
    // Symbol.unscopables, which tells `with (scope)` to skip this object for
    // every name — the exact errors this exists to prevent.
    return new Proxy(stub, {
        has: (target, key) => typeof key === "string",
        get: (target, key) => (typeof key !== "string" || key in target ? target[key] : nothing),
    });
}

// Resolve the palette immediately, not at alpine:init, so the uploader is
// never painted in the wrong theme first.
ensureThemeSync();

if (window.Alpine) {
    // Alpine already started — this module loaded late.
    register(window.Alpine);
} else {
    document.addEventListener("alpine:init", () => register(window.Alpine), { once: true });
}

export { createUploader, staleUploader };
