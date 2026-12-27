@php
    $scriptUrl = config('livewire-molecule.script_url', 'https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js');
    $scriptIntegrity = config('livewire-molecule.script_integrity');
    $resolvedMode = $mode ?? 'interactive';
    $resolvedStyle = $style ?? 'stick';
    $resolvedWidth = $width ?? '100%';
    $resolvedHeight = $height ?? '400px';
@endphp

<div
    x-data="moleculeViewer({
        moleculeData: @js($moleculeData),
        moleculeFormat: @js($moleculeFormat),
        mode: @js($resolvedMode),
        style: @js($resolvedStyle),
        backgroundColor: @js($backgroundColor),
        viewerOptions: @js($viewerOptions),
        modelOptions: @js($modelOptions),
        styleOptions: @js($styleOptions),
        width: @js($resolvedWidth),
        height: @js($resolvedHeight),
    })"
    wire:ignore.self
    class="molecule-viewer-container"
    style="width: {{ $resolvedWidth }}; height: {{ $resolvedHeight }}; position: relative;"
    :style="{ width: config.width, height: config.height }"
>
    @if($error)
        <div wire:key="molecule-server-error-{{ $this->getId() }}" class="molecule-error" style="
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100%;
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 8px;
            color: #dc2626;
            padding: 1rem;
            text-align: center;
        ">
            <div>
                <svg xmlns="http://www.w3.org/2000/svg" style="width: 24px; height: 24px; margin: 0 auto 8px;" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <p style="margin: 0; font-size: 14px;">{{ $error }}</p>
            </div>
        </div>
    @else
        <div
            wire:key="molecule-canvas-{{ $this->getId() }}"
            x-ref="viewer"
            x-show="!loading && !clientError"
            wire:ignore
            style="width: 100%; height: 100%;"
        ></div>

        <div
            x-show="clientError"
            x-cloak
            class="molecule-error"
            style="
                position: absolute;
                inset: 0;
                display: flex;
                align-items: center;
                justify-content: center;
                height: 100%;
                background: #fef2f2;
                border: 1px solid #fecaca;
                border-radius: 8px;
                color: #dc2626;
                padding: 1rem;
                text-align: center;
            "
        >
            <div>
                <svg xmlns="http://www.w3.org/2000/svg" style="width: 24px; height: 24px; margin: 0 auto 8px;" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <p style="margin: 0; font-size: 14px;" x-text="clientError"></p>
            </div>
        </div>

        <div
            x-show="loading && !clientError"
            style="
                position: absolute;
                inset: 0;
                display: flex;
                align-items: center;
                justify-content: center;
                background: rgba(255,255,255,0.8);
            "
        >
            <svg style="width: 32px; height: 32px; animation: spin 1s linear infinite;" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle style="opacity: 0.25;" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path style="opacity: 0.75;" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
        </div>
    @endif
</div>

@assets
@if($scriptUrl)
<script
    src="{{ $scriptUrl }}"
    @if($scriptIntegrity)
        integrity="{{ $scriptIntegrity }}"
        crossorigin="anonymous"
    @endif
></script>
@endif
<style>
    @keyframes spin {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }
</style>
@endassets

@script
<script>
    Alpine.data('moleculeViewer', (initialConfig) => ({
        viewer: null,
        rotationInterval: null,
        loadTimer: null,
        rebuildPending: false,
        destroyed: false,
        loading: true,
        clientError: null,
        config: { ...initialConfig },

        syncFromWire() {
            if (!this.$wire) return;

            this.config = {
                moleculeData: this.$wire.moleculeData !== undefined ? this.$wire.moleculeData : this.config.moleculeData,
                moleculeFormat: this.$wire.moleculeFormat || 'sdf',
                mode: this.$wire.mode || 'interactive',
                style: this.$wire.style || 'stick',
                backgroundColor: this.$wire.backgroundColor !== undefined ? this.$wire.backgroundColor : this.config.backgroundColor,
                viewerOptions: this.$wire.viewerOptions !== undefined ? (this.$wire.viewerOptions || {}) : (this.config.viewerOptions || {}),
                modelOptions: this.$wire.modelOptions !== undefined ? (this.$wire.modelOptions || {}) : (this.config.modelOptions || {}),
                styleOptions: this.$wire.styleOptions !== undefined ? (this.$wire.styleOptions || {}) : (this.config.styleOptions || {}),
                width: this.$wire.width || '100%',
                height: this.$wire.height || '400px',
            };
        },

        init() {
            this.syncFromWire();
            this.scheduleRebuild();

            if (!this.$wire || typeof this.$wire.$watch !== 'function') {
                return;
            }

            const rebuildViewer = () => this.scheduleRebuild();

            const restyleViewer = () => {
                this.syncFromWire();
                if (this.viewer) {
                    this.applyStyle();
                    this.viewer.render();
                } else {
                    this.scheduleRebuild();
                }
            };

            const resizeViewer = () => {
                this.syncFromWire();
                this.$nextTick(() => {
                    if (this.viewer && typeof this.viewer.resize === 'function') {
                        this.viewer.resize();
                        this.viewer.render();
                    }
                });
            };

            this.$wire.$watch('moleculeData', rebuildViewer);
            this.$wire.$watch('moleculeFormat', rebuildViewer);
            this.$wire.$watch('backgroundColor', rebuildViewer);
            this.$wire.$watch('viewerOptions', rebuildViewer);
            this.$wire.$watch('modelOptions', rebuildViewer);

            this.$wire.$watch('style', restyleViewer);
            this.$wire.$watch('styleOptions', restyleViewer);

            this.$wire.$watch('mode', () => {
                this.syncFromWire();
                this.applyMode();
            });

            this.$wire.$watch('width', resizeViewer);
            this.$wire.$watch('height', resizeViewer);
        },

        scheduleRebuild() {
            if (this.rebuildPending || this.destroyed) return;

            this.rebuildPending = true;
            this.$nextTick(() => {
                this.rebuildPending = false;
                if (!this.destroyed) this.createViewer();
            });
        },

        clearLoadTimer() {
            if (this.loadTimer) {
                clearTimeout(this.loadTimer);
                this.loadTimer = null;
            }
        },

        clearViewer() {
            this.clearLoadTimer();
            this.stopRotation();

            const viewer = Alpine.raw(this.viewer);
            this.viewer = null;

            try {
                if (typeof viewer?.destroy === 'function') {
                    viewer.destroy();
                    return;
                }
                viewer?.clear?.();
            } catch (_) {
                // Fall back to removing the canvas if viewer cleanup fails.
            }

            const element = this.$refs.viewer;
            if (element) {
                element.querySelectorAll('canvas').forEach((canvas) => {
                    try {
                        const gl = canvas.getContext('webgl2') || canvas.getContext('webgl');
                        gl?.getExtension('WEBGL_lose_context')?.loseContext();
                    } catch (_) {
                        // Ignore context release errors
                    }
                });
                element.innerHTML = '';
            }
        },

        createViewer(attempt = 0) {
            this.syncFromWire();
            this.clientError = null;

            const moleculeData = this.$wire ? this.$wire.moleculeData : this.config.moleculeData;
            if (!moleculeData) {
                this.clearViewer();
                this.loading = false;
                return;
            }

            this.loading = true;
            const element = this.$refs.viewer;
            if (!element) {
                this.loading = false;
                return;
            }

            if (typeof window.$3Dmol === 'undefined') {
                if (attempt < 30) {
                    this.clearLoadTimer();
                    this.loadTimer = setTimeout(() => this.createViewer(attempt + 1), 100);
                    return;
                }

                this.clientError = 'Failed to load 3Dmol.js. Check your network connection or Content Security Policy.';
                this.loading = false;
                return;
            }

            this.clearViewer();

            try {
                const viewerOptions = {
                    backgroundColor: this.config.backgroundColor,
                    ...(this.config.viewerOptions || {}),
                };
                this.viewer = window.$3Dmol.createViewer(element, viewerOptions);
                this.viewer.addModel(moleculeData, this.config.moleculeFormat, this.config.modelOptions || {});
                this.applyStyle();
                this.applyMode();
                this.viewer.zoomTo();
                this.viewer.render();
            } catch (err) {
                this.clearViewer();
                this.clientError = err instanceof Error ? err.message : 'Failed to render 3D molecule.';
            } finally {
                this.loading = false;
            }
        },

        mergeStyle(baseStyle, overrides) {
            const output = { ...baseStyle };

            Object.entries(overrides || {}).forEach(([key, value]) => {
                if (value && typeof value === 'object' && !Array.isArray(value)) {
                    output[key] = this.mergeStyle(output[key] || {}, value);
                } else {
                    output[key] = value;
                }
            });

            return output;
        },

        applyStyle() {
            if (!this.viewer) return;

            const styleMap = {
                'stick': { stick: {} },
                'sphere': { sphere: {} },
                'cartoon': { cartoon: { color: 'spectrum' } },
                'line': { line: {} },
                'cross': { cross: {} },
                'ball-and-stick': { stick: {}, sphere: { scale: 0.3 } },
            };

            const baseStyle = styleMap[this.config.style] || styleMap['stick'];
            const mergedStyle = this.mergeStyle(baseStyle, this.config.styleOptions || {});
            this.viewer.setStyle({}, mergedStyle);
        },

        applyMode() {
            if (!this.viewer) return;

            this.stopRotation();
            const viewerElement = this.$refs.viewer;

            if (this.config.mode === 'rotating') {
                // Disable mouse interactions in rotating mode
                if (viewerElement) {
                    viewerElement.style.pointerEvents = 'none';
                }
                this.startRotation();
            } else if (this.config.mode === 'static') {
                // Disable mouse interactions in static mode
                if (viewerElement) {
                    viewerElement.style.pointerEvents = 'none';
                }
            } else {
                // Enable mouse interactions for interactive mode
                if (viewerElement) {
                    viewerElement.style.pointerEvents = 'auto';
                }
            }
        },

        startRotation() {
            if (this.rotationInterval) return;

            this.rotationInterval = setInterval(() => {
                if (this.viewer) {
                    this.viewer.rotate(1, 'y');
                    this.viewer.render();
                }
            }, 50);
        },

        stopRotation() {
            if (this.rotationInterval) {
                clearInterval(this.rotationInterval);
                this.rotationInterval = null;
            }
        },

        destroy() {
            this.destroyed = true;
            this.clearViewer();
        },
    }));
</script>
@endscript
