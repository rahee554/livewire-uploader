# Contributing

Thanks for taking an interest. Bug reports, questions and pull requests are all
welcome, and you do not need permission to open any of them.

Repository: <https://github.com/rahee554/livewire-uploader>

---

## Reporting a bug

Open an issue using the **Bug report** template. The two things that make a
report actionable are:

1. **A minimal reproduction.** The `<x-af-uploader>` tag as you wrote it, plus
   the relevant properties on the Livewire component. Ten lines beats a
   description of an entire form.
2. **What you expected versus what happened.** "The preview does not appear" and
   "the file uploads but the preview does not appear" are different bugs.

Also useful: PHP, Laravel and Livewire versions, the browser, and anything in
the browser console.

If you can reproduce it on the testbed page (`/af-uploader/testbed` in a local
app), say which panel — that removes most of the guesswork.

### Security issues

Do **not** open a public issue for anything exploitable — path traversal, a
bypass of the upload validation, stored XSS through a filename. Email the
maintainer instead. See [SECURITY.md](SECURITY.md).

---

## Suggesting a feature

Open an issue with the **Feature request** template and describe the problem
before the solution. "I need square avatars under 100KB" tells us more than
"add a `squareCompress` prop", and often the feature already exists under a
different name.

The package deliberately stays close to one job — putting a file on the server
with as little ceremony as possible. Features that belong to the *application*
(image galleries, media libraries, S3 lifecycle rules) are usually better built
on top of it than inside it.

---

## Working on the code

### Getting set up

```bash
git clone https://github.com/rahee554/livewire-uploader.git
cd livewire-uploader
composer install
npm install
npm run build
composer test
```

`resources/js` and `resources/css` are the sources; `npm run build` bundles
them into `dist/`, which is what the package publishes and what is committed —
users never run a build. Rebuild and commit `dist/` with every JS or CSS
change (CI checks it is current).

The suite runs on [Orchestra Testbench](https://packages.tools/testbench) — no
host application required.

### Testing your change inside a real app

Point a Laravel app's `composer.json` at your clone:

```json
"repositories": [
    { "type": "path", "url": "../livewire-uploader", "options": { "symlink": true } }
]
```

```bash
composer require artflow-studio/uploader:*
php artisan af-uploader:install
php artisan storage:link
```

Composer symlinks the package, so PHP and Blade edits are live. The CSS and JS
are served from the app's `public/vendor/af-uploader`, which is a *copy* of
`dist/`. Keep it current while you work by running the watcher from the package
and pointing it at the app:

```bash
npm run watch -- --copy-to=../your-app/public/vendor/af-uploader
```

Every rebuild is mirrored into the app. Do **not** symlink or junction that
folder back into the package: `composer update` in the app publishes assets
(the `laravel-assets` tag), and copying files onto themselves through a link
truncates them. `af-uploader:publish` refuses a linked target for that reason.

Add `/public/vendor/af-uploader` to the app's `.gitignore`.

Then open `/af-uploader/testbed` — every configuration the component supports on
one page. Add a panel there for whatever you are working on; it is the fastest
way to check a change against the other variants.

### Reproducing with the simulations

The testbed's **Simulations** panel drives the real uploaders, so most bugs can
be reproduced without hunting for the right file:

| Control | Use it for |
| --- | --- |
| Inject → *Landscape / Portrait / Square / 3 images* | Generated PNGs, by picker or drag and drop, into any uploader. |
| Inject → *PDF*, *HEIC photo*, *Corrupt JPG* | Non-image icons, and files the browser cannot decode. |
| Inject → *13 MB file*, *.exe file* | Client and server size limits; blocked types. |
| Network → *Slow upload* / *Fail next upload* | Progress UI, cancelling, failure messages. |
| Server → *Swap / Clear / Restore saved cover*, *Drop pending* | Saved-file sync with Livewire. |
| Scenario buttons | Replace-and-save, slow-then-cancel, failed upload, end to end. |

Everything is scriptable from the console or a browser test:

```js
afSim.inject('af-cover', 'heic', 'drop');
afSim.slowMs = 4000;
afSim.failNext = true;
Alpine.$data(document.querySelector('[wire\\:key="af-cover"]'));   // instance state
```

### Checking a UI change

Before calling a visual change done, look at it in:

- light **and** dark (the testbed's *Host theme* buttons),
- the `plain`, `inline` and `circled` variants and a `multiple` grid,
- an empty box, a picked file, an uploading file (*Slow upload*), an error, and a
  saved file — not only the state you were working on.

### Before opening a pull request

```bash
npm run build    # if you touched resources/js or resources/css; commit dist/
composer lint    # Pint, the same style Laravel uses
composer test
```

Both run in CI, so running them locally saves a round trip.

---

## What we look for in a pull request

**Tests.** A bug fix should come with a test that fails without it. A feature
should have coverage for the interesting cases, not only the happy path. Look at
`tests/Unit/OptionsTest.php` for the shape.

**One thing at a time.** A focused diff gets reviewed quickly. A pull request
that fixes a bug *and* reformats a file *and* renames a method usually does not.

**Comments that explain why.** The codebase leans on comments to record the
reasoning behind non-obvious decisions — why the instance id avoids the request
URI, why `@entangle` cannot be used in an anonymous component. If your change
involves a constraint the next reader will not guess, write it down. Please do
not add comments that restate the code.

**Public API changes need a note.** New props go in the README table,
`config/uploader.php` and the skill (see below). Anything breaking goes in
`docs/CHANGELOG.md` under Breaking, with the upgrade step spelled out.

### Things worth knowing before you dig in

- The browser checks are a convenience. `Support/UploadValidator` is the
  enforcement boundary, and anything reachable from the browser must assume its
  arguments are hostile.
- `resources/js` is plain ES modules; esbuild bundles it into `dist/` so that
  every URL the browser fetches is versioned. The package must stay installable
  with `composer require` alone, so `dist/` is committed and runtime code takes
  no npm dependencies.
- The uploader is one Alpine component that owns its input for its whole
  lifetime. Adding a second thing that listens on the same element is how the
  previous version accumulated most of its bugs; `AUDIT.md` has the details.
- Every class is namespaced `af-*`, and colours come from `--af-*` custom
  properties. A rule that styles a bare element selector will leak into the host
  application.

---

## Working with AI assistants

The repository carries three files for AI tools. Keep them true when you change
behaviour:

| File | Audience |
| --- | --- |
| [`AGENTS.md`](AGENTS.md) (imported by `CLAUDE.md`) | Agents working **on this package**: the map, the commands, the traps. |
| [`skills/af-uploader-development/SKILL.md`](skills/af-uploader-development/SKILL.md) | Agents working in an **app that uses** the package. Read from GitHub by skill installers. |
| `resources/boost/skills/af-uploader-development/SKILL.md` | The same skill, shipped in the package so Laravel Boost installs it. |

The two `SKILL.md` files must be identical — edit one and copy it over the
other. `tests/Unit/SkillFilesTest.php` fails if they drift.

---

## Releasing

1. Bump `version` in `composer.json` and `VERSION` in
   `FileUploaderServiceProvider` (a test keeps them equal).
2. Move the notes into a dated section of `docs/CHANGELOG.md`.
3. `npm run build && composer lint && composer test`, and commit `dist/`.
4. Tag `X.Y.Z` (no `v`, matching earlier tags) on `main` and push both:
   `git push origin main --tags`. Packagist only sees a release once its tag is
   on GitHub.

---

## Code of conduct

Be decent to each other. Assume the person on the other end is doing their best
with incomplete information, because they usually are. Anything else —
harassment, condescension, bad faith — is not welcome here, and maintainers will
act on it.

---

## Licence

Contributions are made under the [MIT licence](LICENSE) that covers the project.
