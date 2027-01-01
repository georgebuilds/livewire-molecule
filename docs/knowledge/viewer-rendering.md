---
type: "architecture"
title: "Viewer rendering and deployment"
tags: [livewire, 3dmol, github-pages]
generated:
  by: "quality-pass/2.3.1"
  at: "2026-12-11T00:00:00Z"
---

# Viewer rendering and deployment

The Livewire component accepts source changes from its parent and emits a small versioned descriptor. The browser requests identifier or reference bytes from the session-bound structure route. The resolver checks access, retrieves and validates content, and reuses the public cache when enabled. Raw SDF uses the committed child snapshot. The package runtime owns each viewer and disposes it on source change, unmount and navigation. Style, mode and size updates reuse the loaded structure.

The package serves digest-versioned JavaScript and CSS. Applications can publish the same bytes for static delivery and can publish the Blade wrapper separately. The integration contracts are documented in the upgrade and deployment guides under docs.

The landing page is a standalone demo. It starts with a 2D canvas projection of the 3D structure and upgrades to WebGL when 3Dmol.js is available. If WebGL fails during initialization or a preset redraw, the demo resumes the canvas renderer with the selected preset and displays the active renderer in the badge.

The playground updates both copyable snippets from its selected preset, representation, and mode. The Vue + Inertia example uses the same raw SDF fixtures in a fresh Camavel scaffold. It renders client-side with WebGL. Identifier resolution and server-side caching are Livewire features.

GitHub Pages deploys after changes to the landing directory reach main. Composer installs stable versions from package tags. A Pages deployment has no effect on the Composer package version.

The repository README covers the component API. CONTRIBUTING.md describes how to run the browser tests.
