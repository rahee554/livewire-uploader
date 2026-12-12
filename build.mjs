/**
 * Bundles resources/js into dist/js.
 *
 *   npm run build                       one-off build
 *   npm run watch                       rebuild on change
 *   npm run watch -- --copy-to=<dir>    also mirror dist/ into <dir>, e.g. an
 *                                       app's public/vendor/af-uploader
 *
 * Why one file: browsers fetch every ES module by URL, and before 0.5.1 the
 * modules uploader.js imported were requested at bare URLs, so a CDN or
 * browser cache could pair a new Blade view with an old controller. Now the
 * editor, lightbox and controller are all inside dist/js/uploader.js, loaded
 * as uploader.js?id=<content hash>. One file, one versioned URL; nothing
 * needs purging. The editor and lightbox are still only set up on first use.
 *
 * resources/css/uploader.css is copied to dist/css unchanged, so dist/ is
 * exactly what gets published. dist/ is committed — consumers install with
 * composer alone.
 */
import * as esbuild from "esbuild";
import { copyFileSync, cpSync, existsSync, mkdirSync, readdirSync, rmSync, statSync, watch as watchFiles } from "node:fs";
import { join, relative, resolve } from "node:path";

const dist = resolve("dist");
const outdir = join(dist, "js");
const css = resolve("resources/css/uploader.css");
const watch = process.argv.includes("--watch");
const copyTo = process.argv.find((arg) => arg.startsWith("--copy-to="))?.slice("--copy-to=".length);

/** Every file under dir, as paths relative to it. */
function listFiles(dir, base = dir) {
    if (!existsSync(dir)) return [];

    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        return statSync(path).isDirectory() ? listFiles(path, base) : [relative(base, path)];
    });
}

function copyCss() {
    mkdirSync(join(dist, "css"), { recursive: true });
    copyFileSync(css, join(dist, "css", "uploader.css"));
}

function mirror() {
    if (!copyTo) return;

    mkdirSync(copyTo, { recursive: true });
    cpSync(dist, copyTo, { recursive: true });
}

/** Drop files a previous build left behind, copy the CSS, mirror if asked. */
const tidy = {
    name: "af-tidy",
    setup(build) {
        build.onEnd((result) => {
            if (result.errors.length || !result.metafile) return;

            const written = new Set(Object.keys(result.metafile.outputs).map((file) => relative(outdir, resolve(file))));

            for (const file of listFiles(outdir)) {
                if (!written.has(file)) rmSync(join(outdir, file));
            }

            // Empty folders from the chunked builds before 0.5.2.
            for (const name of readdirSync(outdir)) {
                const path = join(outdir, name);

                if (statSync(path).isDirectory() && listFiles(path).length === 0) rmSync(path, { recursive: true });
            }

            copyCss();
            mirror();

            console.log(`[af-uploader] built ${written.size} file(s)${copyTo ? ` → ${copyTo}` : ""}`);
        });
    },
};

const options = {
    entryPoints: { uploader: "resources/js/uploader.js" },
    outdir,
    bundle: true,
    format: "esm",
    // No splitting: the dynamic imports of the editor and lightbox are
    // inlined, so the whole client is a single file.
    splitting: false,
    target: "es2020",
    charset: "utf8",
    entryNames: "[name]",
    // Readable output: whitespace and syntax are minified, identifiers kept,
    // so a stack trace from a consumer's site still names real functions.
    minifyWhitespace: true,
    minifySyntax: true,
    legalComments: "none",
    metafile: true,
    logLevel: "warning",
    plugins: [tidy],
};

if (watch) {
    const context = await esbuild.context(options);
    await context.watch();

    watchFiles(css, () => {
        copyCss();
        mirror();
        console.log("[af-uploader] css copied");
    });

    console.log("[af-uploader] watching resources/js and resources/css …");
} else {
    await esbuild.build(options);
}
