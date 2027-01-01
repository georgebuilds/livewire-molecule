(() => {
    'use strict';

    const script = document.currentScript;
    if (window.LivewireMolecule) {
        script.remove();
        deduplicateAssets();
        return;
    }
    const version = script.dataset.moleculeRuntime;
    const protocol = 1;
    const maxBytes = 8 * 1024 * 1024;
    const selector = '[data-molecule-viewer][wire\\:id]';
    const viewers = new Map();
    const waiting = [];
    let activeDownloads = 0;
    let vendorPromise;
    let vendorAttempts = 0;
    let hooksInstalled = false;
    let navigating = false;

    function deduplicateAssets() {
        const seen = new Set();
        const assets = document.querySelectorAll(
            'script[data-molecule-runtime], script[data-molecule-vendor], link[data-molecule-styles]',
        );
        for (const asset of assets) {
            const key = asset.src || asset.href;
            if (seen.has(key)) asset.remove();
            else seen.add(key);
        }
    }

    const messages = {
        empty: 'No molecule identifier provided. Select a structure to begin.',
        'source-conflict': 'Use a structure reference or a legacy input, one at a time.',
        'invalid-source': 'The molecule identifier is invalid.',
        'invalid-format': 'The structure must contain valid UTF-8 PDB or SDF text.',
        oversize: 'The structure exceeds the 8 MiB limit.',
        inaccessible: 'This structure is unavailable. Reload the page or check your access.',
        reload: 'Reload the page to establish a new molecule viewer.',
        'over-budget': 'Too many structure requests. Wait a minute and retry.',
        'refresh-throttled': 'Wait a moment before retrying.',
        'store-unavailable': 'The molecule ticket store is unavailable. Check the application cache configuration.',
        'upstream-timeout': 'The structure provider timed out. Try again.',
        upstream: 'Unable to load the molecule structure. Try again.',
        download: 'The structure download failed. Check your connection and retry.',
        script: 'Failed to load 3Dmol.js. Check the network and Content Security Policy.',
        render: 'Failed to render the molecule. Check that WebGL is available.',
        version: 'Molecule assets have changed. Reload the page or update the published assets.',
    };

    function failure(code) {
        return Object.assign(new Error(messages[code] || code), { code });
    }

    function pump() {
        while (activeDownloads < 4 && waiting.length) {
            const job = waiting.shift();
            activeDownloads++;
            job.run().then(job.resolve, job.reject).finally(() => {
                activeDownloads--;
                pump();
            });
        }
    }

    function queueDownload(signal, run) {
        return new Promise((resolve, reject) => {
            if (signal.aborted) {
                reject(signal.reason);
                return;
            }

            const job = { run, resolve, reject };
            const cancel = () => {
                const index = waiting.indexOf(job);
                if (index === -1) return;
                waiting.splice(index, 1);
                reject(signal.reason);
            };
            signal.addEventListener('abort', cancel, { once: true });
            job.run = () => {
                signal.removeEventListener('abort', cancel);
                return run();
            };
            waiting.push(job);
            pump();
        });
    }

    async function download(descriptor, controller) {
        const url = new URL(descriptor.url, location.href);
        if (url.origin !== location.origin) throw failure('inaccessible');
        const timeout = setTimeout(() => controller.abort(failure('download')), 45_000);

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                mode: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!response.ok) {
                const code = response.headers.get('X-Molecule-Error');
                await response.body?.cancel();
                throw failure(Object.hasOwn(messages, code) ? code : 'download');
            }

            const format = response.headers.get('X-Molecule-Format');
            if ((format !== 'pdb' && format !== 'sdf') || !response.body) {
                await response.body?.cancel();
                throw failure('invalid-format');
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder('utf-8', { fatal: true, ignoreBOM: true });
            const parts = [];
            let size = 0;

            try {
                for (;;) {
                    const { value, done } = await reader.read();
                    if (done) break;

                    size += value.byteLength;
                    if (size > maxBytes) throw failure('oversize');
                    try {
                        parts.push(decoder.decode(value, { stream: true }));
                    } catch (_) {
                        throw failure('invalid-format');
                    }
                }
                try {
                    parts.push(decoder.decode());
                } catch (_) {
                    throw failure('invalid-format');
                }

                if (!size) throw failure('invalid-format');
                return { text: parts.join(''), format };
            } catch (error) {
                await reader.cancel().catch(() => {});
                throw error;
            } finally {
                reader.releaseLock();
            }
        } catch (error) {
            throw controller.signal.reason || (error.code ? error : failure('download'));
        } finally {
            clearTimeout(timeout);
        }
    }

    function loadVendor() {
        if (vendorPromise) return vendorPromise;
        if (vendorAttempts >= 3) return Promise.reject(failure('script'));
        vendorAttempts++;

        const url = script.dataset.moleculeScript;
        vendorPromise = new Promise((resolve, reject) => {
            if (!url) {
                if (window.$3Dmol?.createViewer) {
                    resolve(window.$3Dmol);
                    return;
                }
                let attempts = 0;
                const poll = setInterval(() => {
                    if (window.$3Dmol?.createViewer || ++attempts >= 30) {
                        clearInterval(poll);
                        if (window.$3Dmol?.createViewer) resolve(window.$3Dmol);
                        else reject(failure('script'));
                    }
                }, 100);
                return;
            }

            const tag = document.createElement('script');
            tag.src = url;
            tag.dataset.moleculeVendor = '';
            if (script.nonce) tag.nonce = script.nonce;
            if (script.dataset.moleculeIntegrity) {
                tag.integrity = script.dataset.moleculeIntegrity;
                tag.crossOrigin = 'anonymous';
            }

            const finish = (loaded) => {
                clearTimeout(timer);
                tag.onload = tag.onerror = null;
                if (loaded && window.$3Dmol?.createViewer) {
                    resolve(window.$3Dmol);
                } else {
                    tag.remove();
                    reject(failure('script'));
                }
            };
            const timer = setTimeout(() => finish(false), 15_000);
            tag.onload = () => finish(true);
            tag.onerror = () => finish(false);
            document.head.append(tag);
        }).catch((error) => {
            vendorPromise = null;
            throw error;
        });

        return vendorPromise;
    }

    function mergeStyle(base, overrides) {
        const result = { ...base };
        for (const [key, value] of Object.entries(overrides || {})) {
            if (key === '__proto__' || key === 'constructor' || key === 'prototype') continue;
            result[key] = value && typeof value === 'object' && !Array.isArray(value)
                ? mergeStyle(result[key], value)
                : value;
        }
        return result;
    }

    const styles = {
        stick: { stick: {} },
        sphere: { sphere: {} },
        cartoon: { cartoon: { color: 'spectrum' } },
        line: { line: {} },
        cross: { cross: {} },
        'ball-and-stick': { stick: {}, sphere: { scale: 0.3 } },
    };

    class Viewer {
        constructor(root) {
            this.root = root;
            this.canvas = root.querySelector('[data-molecule-canvas]');
            this.status = root.querySelector('[data-molecule-status]');
            this.retry = root.querySelector('[data-molecule-retry]');
            this.message = root.querySelector('[data-molecule-message]');
            this.generation = -1;
            this.canvas.replaceChildren();
            this.onRetry = () => this.refresh();
            this.retry.addEventListener('click', this.onRetry);
        }

        sync() {
            const state = JSON.parse(this.root.querySelector('[data-molecule-state]').dataset.moleculeState);
            if (state.asset !== version || state.protocol !== protocol) {
                this.cancel();
                this.show('version');
                return;
            }

            const descriptor = state.descriptor;
            if (descriptor.generation < this.generation) return;

            const previous = this.display;
            this.display = state.display;
            const changed = (key) => JSON.stringify(previous?.[key]) !== JSON.stringify(this.display[key]);
            const sizeChanged = changed('width') || changed('height');
            for (const [property, fallback] of [['width', '100%'], ['height', '400px']]) {
                const value = this.display[property];
                const dimension = CSS.supports(property, value) ? value : fallback;
                if (this.root.style[property] !== dimension) this.root.style[property] = dimension;
            }

            // A failed ticket rotation can invalidate the viewer without advancing the active revision.
            if (descriptor.generation > this.generation || (descriptor.mode === 'error' && descriptor.error !== this.descriptor?.error)) {
                this.generation = descriptor.generation;
                this.descriptor = descriptor;
                this.load();
                return;
            }

            if (state.hint) this.show(state.hint);

            if (!this.model) return;

            try {
                if (changed('backgroundColor') || changed('viewerOptions') || changed('modelOptions')) {
                    this.build();
                    return;
                }
                const styleChanged = changed('style') || changed('styleOptions');
                if (styleChanged) this.applyStyle();
                if (changed('mode')) this.applyMode();
                if (sizeChanged) this.model.resize();
                if (styleChanged || sizeChanged) this.model.render();
            } catch (_) {
                this.disposeModel();
                this.show('render');
            }
        }

        async refresh() {
            if (this.refreshing || this.destroyed) return;
            this.refreshing = true;
            this.retry.disabled = true;
            try {
                await this.root.__livewire.$wire.$call('refresh');
            } catch (_) {
                if (!this.destroyed) this.show('download');
            } finally {
                this.refreshing = false;
                this.retry.disabled = false;
            }
        }

        load() {
            this.cancel();
            const descriptor = this.descriptor;
            if (descriptor.mode === 'empty' || descriptor.mode === 'error') {
                this.show(descriptor.error || 'empty');
                return;
            }

            if (descriptor.mode === 'ticket' && descriptor.expires * 1000 <= Date.now()) {
                this.show('inaccessible');
                if (!this.renewed) {
                    this.renewed = true;
                    this.refresh();
                }
                return;
            }
            this.renewed = false;
            this.show('loading');
            const controller = this.controller = new AbortController();
            const current = () => {
                if (controller.signal.aborted) throw controller.signal.reason;
                if (!this.root.isConnected || this.controller !== controller) throw failure('superseded');
            };

            const committed = descriptor.mode === 'raw' ? this.root.__livewire?.canonical : null;
            const text = committed?.sdf;
            const committedGeneration = committed?.descriptor?.generation;
            const content = descriptor.mode === 'raw'
                ? Promise.resolve().then(() => {
                    current();
                    // Livewire's canonical data is the last acknowledged snapshot. $wire is optimistic.
                    if (committedGeneration !== descriptor.generation) throw failure('superseded');
                    if (typeof text !== 'string' || !text) throw failure('invalid-format');
                    if (text.length > maxBytes || new TextEncoder().encode(text).byteLength > maxBytes) throw failure('oversize');
                    return { text, format: 'sdf' };
                })
                : queueDownload(controller.signal, () => download(descriptor, controller));

            this.pending = Promise.all([content, loadVendor()]).then(([result, vendor]) => {
                current();
                this.result = result;
                this.vendor = vendor;
                this.build();
                this.show('ready', result.format);
                return result;
            }).catch((error) => {
                if (this.controller === controller && this.root.isConnected) {
                    controller.abort(error);
                    this.disposeModel();
                    this.result = null;
                    this.show(error.code || 'render');
                }
                throw error;
            });
            this.pending.catch(() => {});
        }

        build() {
            this.disposeModel();
            const display = this.display;
            let viewer;
            try {
                viewer = this.vendor.createViewer(this.canvas, {
                    backgroundColor: display.backgroundColor,
                    ...display.viewerOptions,
                });
                this.model = viewer;
                viewer.addModel(this.result.text, this.result.format, display.modelOptions || {});
                this.applyStyle();
                this.applyMode();
                viewer.zoomTo();
                viewer.render();
            } catch (_) {
                throw failure('render');
            }
        }

        applyStyle() {
            const style = Object.hasOwn(styles, this.display.style) ? styles[this.display.style] : styles.stick;
            this.model.setStyle({}, mergeStyle(style, this.display.styleOptions));
        }

        applyMode() {
            clearInterval(this.rotation);
            const mode = this.display.mode;
            this.canvas.style.pointerEvents = mode === 'rotating' || mode === 'static' ? 'none' : 'auto';
            if (mode === 'rotating') {
                this.rotation = setInterval(() => {
                    this.model.rotate(1, 'y');
                    this.model.render();
                }, 50);
            }
        }

        disposeModel() {
            clearInterval(this.rotation);
            try {
                if (typeof this.model?.destroy === 'function') this.model.destroy();
                else this.model?.clear?.();
            } catch (_) {
                // Remove our canvas even if the vendor renderer cannot dispose a lost context.
            } finally {
                this.model = null;
                this.canvas.replaceChildren();
            }
        }

        show(code, format = null) {
            this.code = code;
            this.status.hidden = code === 'ready';
            this.status.classList.toggle('molecule-error', code !== 'ready' && code !== 'loading');
            this.message.textContent = code === 'loading' ? 'Loading molecule…' : messages[code] || '';
            this.retry.hidden = !['script', 'upstream', 'upstream-timeout', 'download', 'inaccessible', 'over-budget', 'refresh-throttled'].includes(code);
            this.root.dispatchEvent(new CustomEvent('molecule:status', { detail: { code, format } }));
        }

        cancel(reason = 'superseded') {
            this.controller?.abort(failure(reason));
            this.controller = null;
            this.pending = null;
            this.result = null;
            this.disposeModel();
        }

        destroy() {
            this.destroyed = true;
            this.retry.removeEventListener('click', this.onRetry);
            this.cancel('unmounted');
        }
    }

    function attach(root) {
        if (navigating || !root.matches(selector) || !root.__livewire || !root.querySelector('[data-molecule-state]')) return;
        if (!viewers.has(root)) viewers.set(root, new Viewer(root));
        viewers.get(root).sync();
    }

    function detach(root) {
        const viewer = viewers.get(root);
        viewers.delete(root);
        viewer?.destroy();
    }

    function scan(node) {
        if (node instanceof Element) attach(node);
        node.querySelectorAll(selector).forEach(attach);
    }

    function installHooks() {
        if (hooksInstalled || !window.Livewire) return;
        hooksInstalled = true;
        window.Livewire.hook('component.init', ({ component, cleanup }) => {
            attach(component.el);
            cleanup(() => detach(component.el));
        });
        window.Livewire.hook('morphed', ({ el }) => scan(el));
    }

    window.LivewireMolecule = Object.freeze({
        async getStructure(root) {
            const viewer = viewers.get(root);
            if (!viewer || !root.isConnected) throw failure('unmounted');
            if (!viewer.pending) throw failure(viewer.code);
            const pending = viewer.pending;
            const result = await pending;
            if (!root.isConnected || viewer.destroyed) throw failure('unmounted');
            if (viewer.pending !== pending) throw failure('superseded');
            if (viewer.code === 'render') throw failure('render');
            return { ...result };
        },
    });

    document.addEventListener('livewire:init', installHooks);
    document.addEventListener('livewire:initialized', () => scan(document));
    document.addEventListener('livewire:navigating', () => {
        navigating = true;
        for (const root of viewers.keys()) detach(root);
    });
    document.addEventListener('livewire:navigated', () => {
        navigating = false;
        deduplicateAssets();
        scan(document);
    });
    new MutationObserver((mutations) => {
        for (const root of viewers.keys()) {
            if (!root.isConnected) detach(root);
        }

        for (const mutation of mutations) {
            mutation.addedNodes.forEach((node) => {
                if (node instanceof Element) scan(node);
            });
        }
    }).observe(document.documentElement, { childList: true, subtree: true });
    installHooks();
    scan(document);
})();
