<?php

return [
    /**
     * Default background color for the viewer (CSS color value).
     */
    'default_background' => '#ffffff',

    /**
     * Total timeout per external HTTP request (seconds).
     * Connections have a separate timeout of at most 3 seconds.
     */
    'timeout' => 10,

    /**
     * URL for the 3Dmol.js browser script.
     * Pinned to a versioned asset so a new 3Dmol.js major is never served silently.
     * Set to null if you bundle 3Dmol.js yourself (e.g. via Vite).
     */
    'script_url' => 'https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js',

    /**
     * Optional Subresource Integrity (SRI) hash for script_url, for example
     * 'sha384-...'. Rendered as the script integrity attribute with
     * crossorigin="anonymous" when set.
     *
     * The hash below matches the default versioned 3Dmol.js 3.0.0 asset:
     * 'sha384-im1q6KeE/I9CzisqKyDaaKEOraUbZkj2RCRtmq8lpMuZJTjPhLB1xXd8ZzMhxX3R'
     *
     * Clear or replace this value whenever you change script_url.
     */
    'script_integrity' => null,

    // Use the matching SRI hash only for the exact default URL and only when no explicit hash is set.
    'pinned_script_integrity' => false,

    // Null serves the packaged assets. For static delivery, publish molecule-assets and set
    // this to a path relative to public/, such as 'vendor/livewire-molecule'.
    'assets_path' => '',

    'tickets' => [
        // Use a persistent cache store with atomic locks. Empty uses the application default.
        'store' => '',

        // Additional middleware that selects the application's tenant and authentication guard.
        'middleware' => [],
    ],

    /**
     * Default options passed to $3Dmol.createViewer(...).
     * Merge behavior: component props override these defaults.
     *
     * Example: ['backgroundAlpha' => 0.0, 'disableFog' => true]
     * Docs: https://3dmol.csb.pitt.edu/doc/GLViewer.html
     */
    'viewer_options' => [],

    /**
     * Default options passed to viewer.addModel(...).
     * Merge behavior: component props override these defaults at the top level.
     *
     * Example: ['keepH' => true, 'doAssembly' => false]
     * Docs: https://3dmol.csb.pitt.edu/doc/GLViewer.html#addModel
     */
    'model_options' => [],

    /**
     * Default style overrides merged into the base style map.
     * Merge behavior: component props override these defaults at the top level;
     * the resulting style groups are deep-merged into the selected base style in the browser.
     *
     * Example: ['stick' => ['radius' => 0.2]]
     * Docs: https://3dmol.csb.pitt.edu/doc/GLViewer.html#setStyle
     */
    'style_options' => [],

    /**
     * Cache settings for resolved molecule data from external APIs.
     */
    'cache' => [
        /**
         * Enable or disable caching for external lookups.
         */
        'enabled' => true,

        /**
         * Cache TTL for successful lookups in seconds. Qualifying failures expire after 30 seconds.
         */
        'ttl' => 60 * 60 * 24,

        /**
         * Cache key prefix.
         */
        'prefix' => 'molecule_',
    ],
];
