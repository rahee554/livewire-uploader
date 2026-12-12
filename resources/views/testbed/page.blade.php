<div>
    <h1>AF Uploader testbed</h1>
    <p class="lede">
        Every configuration the component supports, on one page.
        Render count: <span data-testid="renders">{{ $renders }}</span>
    </p>

    {{--
        Each button applies a different host convention to <html>. The uploader
        should follow every one of them without being told, and fall back to the
        OS setting when "None" clears them all.
    --}}
    <div class="theme-bar" wire:ignore>
        <strong>Host theme:</strong>
        <button type="button" class="af-btn" data-host="none">None (follow OS)</button>
        <button type="button" class="af-btn" data-host="tailwind-dark">Tailwind <code>.dark</code></button>
        <button type="button" class="af-btn" data-host="tailwind-light">Tailwind light</button>
        <button type="button" class="af-btn" data-host="bs-dark">Bootstrap <code>data-bs-theme="dark"</code></button>
        <button type="button" class="af-btn" data-host="bs-light">Bootstrap light</button>
        <button type="button" class="af-btn" data-host="data-dark"><code>data-theme="dark"</code></button>
        <span>&rarr; resolved: <code data-testid="resolved-theme">…</code></span>
    </div>

    <script>
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-host]');
            if (!button) return;

            const root = document.documentElement;
            root.classList.remove('dark', 'light');
            root.removeAttribute('data-bs-theme');
            root.removeAttribute('data-theme');

            const apply = {
                'tailwind-dark': () => root.classList.add('dark'),
                'tailwind-light': () => root.classList.add('light'),
                'bs-dark': () => root.setAttribute('data-bs-theme', 'dark'),
                'bs-light': () => root.setAttribute('data-bs-theme', 'light'),
                'data-dark': () => root.setAttribute('data-theme', 'dark'),
            }[button.dataset.host];

            apply?.();
        });

        // Mirror whatever the uploader resolved, so the effect is visible.
        new MutationObserver(() => {
            const readout = document.querySelector('[data-testid="resolved-theme"]');
            if (readout) readout.textContent = document.documentElement.getAttribute('data-af-theme') ?? '—';
        }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-af-theme'] });
    </script>

    {{--
        Simulations. Everything here drives the real uploaders: files are
        generated in the page and handed to the same input / drop handlers a
        person would use, and the network switches wrap Livewire's own upload
        request. Nothing is mocked inside the component.
    --}}
    <section class="panel sim" wire:ignore data-testid="simulations">
        <h2>Simulations</h2>

        <div class="sim-row">
            <label>Target
                <select data-sim="target"></select>
            </label>
            <label>Deliver by
                <select data-sim="mode">
                    <option value="pick">File picker</option>
                    <option value="drop">Drag &amp; drop</option>
                </select>
            </label>
        </div>

        <div class="sim-row">
            <strong>Inject</strong>
            <button type="button" class="af-btn" data-inject="landscape">Landscape image</button>
            <button type="button" class="af-btn" data-inject="portrait">Portrait image</button>
            <button type="button" class="af-btn" data-inject="square">Square image</button>
            <button type="button" class="af-btn" data-inject="three">3 images</button>
            <button type="button" class="af-btn" data-inject="pdf">PDF</button>
            <button type="button" class="af-btn" data-inject="heic">HEIC photo</button>
            <button type="button" class="af-btn" data-inject="corrupt">Corrupt JPG</button>
            <button type="button" class="af-btn" data-inject="huge">13&nbsp;MB file</button>
            <button type="button" class="af-btn" data-inject="blocked">.exe file</button>
        </div>

        <div class="sim-row">
            <strong>Network</strong>
            <label><input type="checkbox" data-sim="slow"> Slow upload (4&nbsp;s)</label>
            <label><input type="checkbox" data-sim="fail"> Fail next upload</label>
        </div>

        <div class="sim-row">
            <strong>Server</strong>
            <button type="button" class="af-btn" wire:click="simulateSwapSavedCover" data-testid="sim-swap">Swap saved cover</button>
            <button type="button" class="af-btn" wire:click="simulateClearSavedCover" data-testid="sim-clear-saved">Clear saved cover</button>
            <button type="button" class="af-btn" wire:click="simulateRestoreSavedCover" data-testid="sim-restore">Restore saved cover</button>
            <button type="button" class="af-btn" wire:click="simulateDropPendingCover" data-testid="sim-drop-pending">Drop pending cover upload</button>
        </div>

        <div class="sim-row">
            <strong>Scenario</strong>
            <button type="button" class="af-btn af-btn-primary" data-scenario="replace-save">Replace &amp; save cover</button>
            <button type="button" class="af-btn" data-scenario="cancel">Start slow upload, then cancel</button>
            <button type="button" class="af-btn" data-scenario="fail">Failed upload</button>
        </div>

        <pre class="sim-log" data-testid="sim-log" aria-live="polite"></pre>
    </section>

    <script>
        (() => {
            if (window.afSim) return;

            const sim = (window.afSim = { slowMs: 0, failNext: false });
            const panel = document.querySelector('[data-testid="simulations"]');
            const logEl = panel.querySelector('.sim-log');

            const log = (line) => {
                const time = new Date().toLocaleTimeString([], { hour12: false });
                logEl.textContent = `${time}  ${line}\n` + logEl.textContent.split('\n').slice(0, 14).join('\n');
            };
            sim.log = log;

            // ---------------------------------------------------- targets

            const roots = () => [...document.querySelectorAll('.af-uploader-wrapper[wire\\:key]')];
            const targetSelect = panel.querySelector('[data-sim="target"]');

            const fillTargets = () => {
                const current = targetSelect.value;
                targetSelect.innerHTML = roots()
                    .map((root) => root.getAttribute('wire:key'))
                    .map((key) => `<option value="${key}">${key.replace(/^af-/, '')}</option>`)
                    .join('');
                targetSelect.value = current || 'af-cover';
            };

            const rootFor = (key) => document.querySelector(`.af-uploader-wrapper[wire\\:key="${key}"]`);

            // ----------------------------------------------- file factory

            const image = (width, height, label, hue) => new Promise((resolve) => {
                const canvas = Object.assign(document.createElement('canvas'), { width, height });
                const ctx = canvas.getContext('2d');
                const gradient = ctx.createLinearGradient(0, 0, width, height);
                gradient.addColorStop(0, `hsl(${hue} 70% 55%)`);
                gradient.addColorStop(1, `hsl(${(hue + 60) % 360} 70% 35%)`);
                ctx.fillStyle = gradient;
                ctx.fillRect(0, 0, width, height);
                ctx.fillStyle = 'rgba(255,255,255,.9)';
                ctx.font = `600 ${Math.round(Math.min(width, height) / 9)}px system-ui, sans-serif`;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(label, width / 2, height / 2);
                ctx.font = `${Math.round(Math.min(width, height) / 22)}px system-ui, sans-serif`;
                ctx.fillText(`${width} × ${height}`, width / 2, height / 2 + Math.min(width, height) / 7);
                canvas.toBlob((blob) => resolve(new File([blob], `${label.toLowerCase()}-${width}x${height}.png`, { type: 'image/png' })), 'image/png');
            });

            const pdf = () => {
                const body = '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF';
                return new File([body], 'sample.pdf', { type: 'application/pdf' });
            };

            const factories = {
                landscape: async () => [await image(1600, 900, 'Landscape', 200)],
                portrait: async () => [await image(900, 1400, 'Portrait', 320)],
                square: async () => [await image(1000, 1000, 'Square', 140)],
                three: async () => Promise.all([image(800, 600, 'One', 20), image(800, 600, 'Two', 100), image(800, 600, 'Three', 260)]),
                pdf: async () => [pdf()],
                huge: async () => [new File([new Uint8Array(13 * 1024 * 1024)], 'huge-photo.jpg', { type: 'image/jpeg' })],
                // Chrome, Edge and Firefox cannot decode HEIC; this is the
                // "fails for some files" case. The bytes are a stand-in.
                heic: async () => [new File([new Uint8Array([0, 0, 0, 24, 102, 116, 121, 112, 104, 101, 105, 99, 0, 0, 0, 0])], 'IMG_2041.HEIC', { type: 'image/heic' })],
                corrupt: async () => [new File([crypto.getRandomValues(new Uint8Array(4096))], 'damaged.jpg', { type: 'image/jpeg' })],
                blocked: async () => [new File(['MZ'], 'setup.exe', { type: 'application/x-msdownload' })],
            };

            // ------------------------------------------------- delivery

            sim.inject = async (key, kind, mode = 'pick') => {
                const root = rootFor(key);
                if (!root) return log(`no uploader "${key}"`);

                const files = await factories[kind]();
                const transfer = new DataTransfer();
                files.forEach((file) => transfer.items.add(file));

                if (mode === 'drop') {
                    root.querySelector('.af-dropzone').dispatchEvent(
                        new DragEvent('drop', { dataTransfer: transfer, bubbles: true, cancelable: true })
                    );
                } else {
                    const input = root.querySelector('input[type="file"]');
                    input.files = transfer.files;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }

                log(`${mode === 'drop' ? 'dropped' : 'picked'} ${files.map((f) => f.name).join(', ')} → ${key.replace(/^af-/, '')}`);
            };

            // ------------------------------------------------- network

            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            const abort = XMLHttpRequest.prototype.abort;

            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.__afUpload = /upload-file/.test(String(url));

                if (this.__afUpload && sim.failNext) {
                    setFail(false);
                    log('network: failing this upload (request sent to a dead URL)');
                    url = '/af-uploader/testbed/__simulated-failure__';
                }

                return open.call(this, method, url, ...rest);
            };

            XMLHttpRequest.prototype.abort = function () {
                this.__afAborted = true;
                return abort.call(this);
            };

            XMLHttpRequest.prototype.send = function (body) {
                if (!this.__afUpload || !sim.slowMs) return send.call(this, body);

                const xhr = this;
                const total = body instanceof FormData
                    ? [...body.values()].reduce((sum, value) => sum + (value.size || 0), 0) || 1
                    : 1;
                const steps = Math.max(1, Math.round(sim.slowMs / 200));
                let step = 0;

                log(`network: throttling upload to ${sim.slowMs / 1000}s`);

                const tick = () => {
                    if (xhr.__afAborted) return log('network: throttled upload aborted');

                    step += 1;

                    if (step >= steps) return send.call(xhr, body);

                    const loaded = Math.round(total * 0.9 * (step / steps));
                    xhr.upload.dispatchEvent(new ProgressEvent('progress', { lengthComputable: true, loaded, total }));
                    setTimeout(tick, 200);
                };

                setTimeout(tick, 200);
            };

            // ------------------------------------------------- scenarios

            const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
            const until = async (test, timeout = 15000) => {
                const start = Date.now();
                while (!test()) {
                    if (Date.now() - start > timeout) throw new Error('timed out');
                    await wait(100);
                }
            };
            const component = () => Livewire.find(document.querySelector('[data-testid="renders"]').closest('[wire\\:id]').getAttribute('wire:id'));
            const pendingCover = () => document.querySelector('[data-testid="state-existing"]').textContent;

            const scenarios = {
                'replace-save': async () => {
                    await sim.inject('af-cover', 'landscape');
                    await until(() => !pendingCover().includes('pending: none'));
                    log('scenario: replacement uploaded, saving…');
                    await component().call('saveCover');
                    log('scenario: saved — the uploader now shows the stored file');
                },
                cancel: async () => {
                    setSlow(true);
                    await sim.inject('af-cover', 'portrait');
                    await wait(1600);
                    rootFor('af-cover').querySelector('.af-cancel-upload')?.click();
                    log('scenario: cancel pressed mid-upload');
                    setSlow(false);
                },
                fail: async () => {
                    setFail(true);
                    await sim.inject('af-cover', 'square');
                },
            };

            // --------------------------------------------------- wiring

            function setSlow(on) {
                sim.slowMs = on ? 4000 : 0;
                panel.querySelector('[data-sim="slow"]').checked = on;
            }

            function setFail(on) {
                sim.failNext = on;
                panel.querySelector('[data-sim="fail"]').checked = on;
            }

            panel.addEventListener('change', (event) => {
                if (event.target.matches('[data-sim="slow"]')) setSlow(event.target.checked);
                if (event.target.matches('[data-sim="fail"]')) setFail(event.target.checked);
            });

            panel.addEventListener('click', (event) => {
                const inject = event.target.closest('[data-inject]');
                if (inject) {
                    sim.inject(targetSelect.value, inject.dataset.inject, panel.querySelector('[data-sim="mode"]').value);
                }

                const scenario = event.target.closest('[data-scenario]');
                if (scenario) {
                    log(`scenario: ${scenario.textContent.trim()}`);
                    scenarios[scenario.dataset.scenario]().catch((error) => log(`scenario failed: ${error.message}`));
                }
            });

            ['uploaded', 'failed', 'cleared', 'removed'].forEach((name) => {
                document.addEventListener(`af-uploader:${name}`, (event) => {
                    const { id, model, file, value } = event.detail || {};
                    const extra = file || (value ? String(value).slice(0, 48) : '');
                    log(`event af-uploader:${name}  ${id ?? ''} (${model ?? '—'}) ${extra}`);
                });
            });

            document.addEventListener('livewire:initialized', fillTargets);
            if (window.Livewire) setTimeout(fillTargets, 0);
        })();
    </script>

    <div class="toolbar">
        <button type="button" wire:click="rerender" data-testid="rerender">Force re-render</button>
        <button type="button" wire:click="save" data-testid="save">Store uploads</button>
        <button type="button" wire:click="reset_all" data-testid="reset">Reset all</button>
    </div>

    <div class="grid">
        {{--
            Saved files. The uploader shows what is already stored, lets the
            person replace it, and only offers removal when on-remove names a
            method that will actually delete it.
        --}}
        <section class="panel" data-panel="switches" style="grid-column: 1 / -1;">
            <h2>Switches and box shape</h2>
            <div class="slots" style="grid-template-columns: repeat(3, 1fr); align-items: start;">
                <div>
                    <x-af-uploader wire:model="shapeWide" id="shapeWide" :existing="$savedCover" width="320" aspect-ratio="16/9" editable />
                    <p class="note">width="320" aspect-ratio="16/9" editable: Crop opens on a 16:9 frame.</p>
                </div>
                <div>
                    <x-af-uploader wire:model="shapeSquare" id="shapeSquare" :existing="$savedCover" width="200" aspect-ratio="1" fit="cover" />
                    <p class="note">width="200" aspect-ratio="1" fit="cover".</p>
                </div>
                <div>
                    <x-af-uploader
                        wire:model="locked"
                        id="locked"
                        :existing="$savedCover"
                        on-remove="removeSavedCover"
                        height="180"
                        replace="false"
                        removable="false"
                        lightbox="false"
                        saved-badge="false"
                        editable="false"
                    />
                    <p class="note">Everything off: no Replace, remove, full-screen view, badge or Crop; click and drop do nothing.</p>
                </div>
            </div>
        </section>

        <section class="panel" data-panel="existing" style="grid-column: 1 / -1;">
            <h2>Saved file &mdash; crop, replace, save, remove</h2>
            <div class="slots" style="grid-template-columns: 2fr 1fr;">
                <div>
                    <x-af-uploader
                        wire:model="cover"
                        id="cover"
                        :existing="$savedCover"
                        on-remove="removeSavedCover"
                        editable
                        max-size="0"
                        accept="image/*"
                        label="Upload the certificate background"
                    />
                    <div class="toolbar" style="margin: 12px 0 0;">
                        <button type="button" wire:click="saveCover" data-testid="save-cover">Save cover</button>
                    </div>
                </div>
                <div>
                    <x-af-uploader
                        wire:model="coverReplaceOnly"
                        id="coverReplaceOnly"
                        :existing="$savedCover"
                        height="220"
                        fit="cover"
                    />
                    <p class="note">Replace only: no on-remove, so no remove button on the saved file.</p>
                </div>
            </div>
            <div class="state" data-testid="state-existing">saved: {{ \Illuminate\Support\Str::limit($savedCover ?? 'none', 60) }}
pending: {{ $cover ? $cover->getClientOriginalName() : 'none' }}</div>
        </section>

        <section class="panel" data-panel="album" style="grid-column: 1 / -1;">
            <h2>Gallery with saved files</h2>
            <x-af-uploader
                wire:model="album"
                id="album"
                multiple
                :existing="$savedAlbum"
                on-remove="removeFromAlbum"
                accept="image/*"
                height="200"
            />
            <div class="toolbar" style="margin: 12px 0 0;">
                <button type="button" wire:click="saveAlbum" data-testid="save-album">Save gallery</button>
            </div>
            <div class="state" data-testid="state-album">saved: {{ count($savedAlbum) }} &middot; pending: {{ count($album) }}</div>
        </section>

        <section class="panel" data-panel="simple">
            <h2>Simple image</h2>
            <x-af-uploader wire:model="simple" id="simple" height="170" />
            <p class="note">Auto-uploads. Accepts images only.</p>
            <div class="state" data-testid="state-simple">{{ $this->state['simple'] }}</div>
        </section>

        <section class="panel" data-panel="manual">
            <h2>Manual upload</h2>
            <x-af-uploader wire:model="manual" id="manual" auto-upload="false" height="170" />
            <p class="note">auto-upload="false" — an Upload button appears instead.</p>
            <div class="state" data-testid="state-manual">{{ $this->state['manual'] }}</div>
        </section>

        <section class="panel" data-panel="cropped">
            <h2>Editor, 16:9</h2>
            <x-af-uploader wire:model="cropped" id="cropped" editor ratio="16/9" convert="webp" height="170" />
            <p class="note">Opens the crop editor, exports WebP.</p>
            <div class="state" data-testid="state-cropped">{{ $this->state['cropped'] }}</div>
        </section>

        <section class="panel" data-panel="avatar">
            <h2>Circular avatar</h2>
            <x-af-uploader
                wire:model="avatar"
                id="avatar"
                editor
                is-circle
                variant="circled"
                target-size="200KB"
                height="170"
            />
            <p class="note">Circular mask, ratio pinned to 1:1, compressed under 200KB.</p>
            <div class="state" data-testid="state-avatar">{{ $this->state['avatar'] }}</div>
        </section>

        <section class="panel" data-panel="document">
            <h2>Document</h2>
            <x-af-uploader wire:model="document" id="document" accept=".pdf,.txt,.csv" max-size="5" height="170" />
            <p class="note">Non-image types get a file icon rather than a preview.</p>
            <div class="state" data-testid="state-document">{{ $this->state['document'] }}</div>
        </section>

        <section class="panel" data-panel="gallery">
            <h2>Multiple</h2>
            <x-af-uploader wire:model="gallery" id="gallery" multiple max-files="4" accept="image/*" height="170" />
            <p class="note">Up to four images at once.</p>
            <div class="state" data-testid="state-gallery">{{ $this->state['gallery'] }} file(s)</div>
        </section>
    </div>

    <h2 style="margin-top:32px">What each uploader accepts</h2>
    <div class="grid">
        <section class="panel" data-panel="imagesOnly">
            <h2>Images only</h2>
            <x-af-uploader wire:model="imagesOnly" id="imagesOnly" accept="image/*" multiple height="170" />
            <p class="note">accept="image/*" — a video or PDF is refused before it uploads.</p>
            <div class="state" data-testid="state-imagesOnly">{{ $this->state['imagesOnly'] }} file(s)</div>
        </section>

        <section class="panel" data-panel="videoOnly">
            <h2>Video only</h2>
            <x-af-uploader wire:model="videoOnly" id="videoOnly" accept="video/*" max-size="50" height="170" />
            <p class="note">accept="video/*" with a 50MB ceiling.</p>
            <div class="state" data-testid="state-videoOnly">{{ $this->state['videoOnly'] }}</div>
        </section>

        <section class="panel" data-panel="sized">
            <h2>Size-limited</h2>
            <x-af-uploader wire:model="sized" id="sized" accept="image/*,.pdf" max-size="0.05" height="170" />
            <p class="note">max-size="0.05" (50KB) — larger files are named and refused.</p>
            <div class="state" data-testid="state-sized">{{ $this->state['sized'] }}</div>
        </section>

        <section class="panel" data-panel="percent">
            <h2>Compress to 40%</h2>
            <x-af-uploader
                wire:model="percent"
                id="percent"
                convert="webp"
                compress="40%"
                show-savings
                height="170"
            />
            <p class="note">compress="40%" — output kept under 40% of whatever was picked.</p>
            <div class="state" data-testid="state-percent">{{ $this->state['percent'] }}</div>
        </section>

        <section class="panel" data-panel="both">
            <h2>Both ceilings</h2>
            <x-af-uploader
                wire:model="both"
                id="both"
                convert="webp"
                compress="50%"
                target-size="120KB"
                show-savings
                height="170"
            />
            <p class="note">compress="50%" plus target-size="120KB" — the tighter of the two applies.</p>
            <div class="state" data-testid="state-both">{{ $this->state['both'] }}</div>
        </section>

        <section class="panel" data-panel="manyFiles">
            <h2>Many files</h2>
            <x-af-uploader wire:model="manyFiles" id="manyFiles" multiple accept="image/*,.pdf,.csv" height="200" />
            <p class="note">Each tile removes on its own. Scrolls when it overflows.</p>
            <div class="state" data-testid="state-manyFiles">{{ $this->state['manyFiles'] }} file(s)</div>
        </section>
    </div>

    <h2 style="margin-top:32px">Variants</h2>
    <div class="grid">
        <section class="panel" data-panel="inline">
            <h2>Inline</h2>
            <x-af-uploader wire:model="inline" id="inline" variant="inline" accept="image/*,.pdf" />
            <p class="note">A single row — fits inside a form next to other fields.</p>
            <div class="state" data-testid="state-inline">{{ $this->state['inline'] }}</div>
        </section>

        <section class="panel" data-panel="squared">
            <h2>Squared</h2>
            <x-af-uploader wire:model="squared" id="squared" variant="squared" />
            <p class="note">1:1 box, sized by its container.</p>
            <div class="state" data-testid="state-squared">{{ $this->state['squared'] }}</div>
        </section>

        <section class="panel" data-panel="rect">
            <h2>Rect (16:9)</h2>
            <x-af-uploader wire:model="rect" id="rect" variant="rect" />
            <p class="note">16:9 box for banners and covers.</p>
            <div class="state" data-testid="state-rect">{{ $this->state['rect'] }}</div>
        </section>

        <section class="panel" data-panel="shrink">
            <h2>Compression report</h2>
            <x-af-uploader
                wire:model="shrink"
                id="shrink"
                convert="webp"
                quality="0.7"
                max-width="1000"
                show-savings
                height="170"
            />
            <p class="note">show-savings — reports before → after and the percentage saved.</p>
            <div class="state" data-testid="state-shrink">{{ $this->state['shrink'] }}</div>
        </section>

        <section class="panel" data-panel="tiny">
            <h2>Rejects big files</h2>
            <x-af-uploader wire:model="tiny" id="tiny" max-size="0.01" accept="image/*" height="170" />
            <p class="note">max-size="0.01" (10KB) — anything larger is refused client-side.</p>
            <div class="state" data-testid="state-tiny">{{ $this->state['tiny'] }}</div>
        </section>
    </div>

    <h2 style="margin-top:32px">Loop — ids must stay distinct and stable</h2>
    <div class="slots">
        @foreach ($loopFiles as $index => $loopFile)
            <x-af-uploader wire:model="loopFiles.{{ $index }}" height="130" label="Slot {{ $index + 1 }}" />
        @endforeach
    </div>

    <h2 style="margin-top:32px">Server results</h2>
    <div class="state" data-testid="saved">{{ $saved ? implode("\n", $saved) : 'nothing stored' }}</div>
    <div class="state" data-testid="errors">{{ $errors ? implode("\n", $errors) : 'no errors' }}</div>
</div>
