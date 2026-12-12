# AGENTS.md

Guidance for AI coding agents working **on this package**. If you are working
in an application that *uses* the package, read the skill instead:
[`skills/af-uploader-development/SKILL.md`](skills/af-uploader-development/SKILL.md).

## What this is

`artflow-studio/uploader` — a Livewire file uploader (`<x-af-uploader>`) with a
crop/rotate editor, client-side re-encoding, saved-file display and per-instance
isolation. PHP 8.2+, Laravel 11–13, Livewire 3–4. No JS build step.

## Map

| Path | What lives there |
| --- | --- |
| `src/Support/Options.php` | The **only** place props and config are merged into the JSON the browser receives. New props start here. |
| `src/Support/ServerLimits.php` | Livewire / php.ini upload ceilings handed to the browser. |
| `src/Support/UploadValidator.php` | Server-side enforcement. Treat every argument as hostile. |
| `src/Concerns/WithUploader.php` | Trait: `storeUpload`, `storeUploads`, `discardUpload`, `deleteStoredUpload`. |
| `src/Support/InstanceId.php`, `InstanceIdHook.php` | Deterministic ids across Livewire renders. Do not hash request data. |
| `resources/views/components/uploader.blade.php` | The component. Root is `wire:ignore`; the `data-uploader-sync` sibling carries server state (saved files, error) back in. |
| `resources/js/core/UploadController.js` | The Alpine component: intake, staging, upload, saved files, messages. |
| `resources/js/core/transcode.js`, `files.js` | Decode / re-encode, file kinds, failure reasons. |
| `resources/js/editor/*` | Lazy-loaded crop editor. |
| `resources/js/lightbox/Lightbox.js` | Lazy-loaded full-screen viewer, one shared `#af-lightbox` on `<body>`. Opened by `openPreview()` in the controller. |
| `resources/css/uploader.css` | All styles; `af-*` classes, `--af-*` variables. |
| `src/Livewire/UploaderTestbed.php`, `resources/views/testbed/*` | `/af-uploader/testbed` and its Simulations panel. |
| `skills/…/SKILL.md`, `resources/boost/skills/…/SKILL.md` | The consumer-facing skill — two identical copies (see below). |

## Commands

```bash
composer test            # PHPUnit on Testbench — must pass
composer lint            # Pint — run before finishing
```

## Rules that are easy to break

- **No build step.** Plain ES modules only; never introduce bundler-only syntax
  or npm dependencies.
- **One owner per element.** Only `UploadController` listens on the uploader's
  input and dropzone. A second listener is how the old build broke (`AUDIT.md`).
- **No `data-af-*` attributes.** A test forbids them; they were a drifting second
  config channel. Config goes through `Options::build()` into `x-data`.
- **Inside Alpine handlers `this.$el` is the element that fired the event**, not
  the root. Use `this.$root` for lookups.
- **`<template x-if>` does not work inside `<svg>`.** Use `x-show` on SVG nodes.
- **`@error` is a Blade directive.** Write `x-on:error`, not `@error`, on elements.
- **Livewire calls `cancelledCallback` unconditionally** — always pass all six
  arguments to `$wire.upload` / `$wire.uploadMultiple`.
- **Failure messages say why.** Never surface a bare "Upload failed"; see
  `failureReason()` and `unreadableReason()`.
- New props: `Options::build()`, the `@props` list, `config/uploader.php`, the
  README table, the skill, and a test.

## Verifying UI changes

Run the testbed in a host app (see CONTRIBUTING.md → *Testing your change inside
a real app*) and drive it with the Simulations panel or from a browser:

```js
afSim.inject('af-cover', 'landscape' /* portrait square three pdf heic corrupt huge blocked */, 'pick' /* or 'drop' */);
afSim.slowMs = 4000;     // throttle uploads to watch progress / cancel
afSim.failNext = true;   // fail the next upload
Alpine.$data(document.querySelector('[wire\\:key="af-cover"]')); // instance state
```

Check light and dark (the testbed's host-theme buttons), the `inline` and
`circled` variants, and `multiple`, not only the panel you changed.

## The skill has two copies

`skills/af-uploader-development/SKILL.md` (for skill installers that read a
repository's `skills/` folder) and
`resources/boost/skills/af-uploader-development/SKILL.md` (shipped in the
package; Laravel Boost installs it). Edit one, copy it over the other —
`tests/Unit/SkillFilesTest.php` fails when they differ.
