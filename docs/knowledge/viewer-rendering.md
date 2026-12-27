---
type: "architecture"
title: "Viewer rendering and deployment"
tags: [livewire, 3dmol, github-pages]
generated:
  by: "quality-pass/2.3.1"
  at: "2026-12-11T00:00:00Z"
---

# Viewer rendering and deployment

The Livewire component resolves the molecule data and format on the server. The Alpine viewer batches changes to inputs that require a rebuild, disposes the previous 3Dmol viewer and its resources, then initializes 3Dmol.js with the latest component state. Style, mode, and size updates have their own rendering paths.

The landing page is a standalone demo. It starts with a 2D canvas projection of the 3D structure and upgrades to WebGL when 3Dmol.js is available. If WebGL fails during initialization or a preset redraw, the demo resumes the canvas renderer with the selected preset and displays the active renderer in the badge.

The playground updates both copyable snippets from its selected preset, representation, and mode. The Vue + Inertia example uses the same raw SDF fixtures in a fresh Camavel scaffold. It renders client-side with WebGL. Identifier resolution and server-side caching are Livewire features.

GitHub Pages deploys after changes to the landing directory reach main. Composer installs stable versions from package tags. A Pages deployment has no effect on the Composer package version.

The repository README covers the component API. CONTRIBUTING.md describes how to run the browser tests.
