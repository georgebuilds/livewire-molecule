# Raw SDF in Camavel Vue + Inertia

This example renders a bundled PubChem SDF fixture with 3Dmol.js in a Camavel Inertia page. It supports stick, ball-and-stick, sphere, line and cross representations, and interactive, rotating and static modes. The browser loads the SDF with the page bundle. Identifier lookup, coordinate generation and server-side caching are Livewire Molecule features and are outside this example. The Vue viewer requires WebGL.

## Run the example

Use [Camavel v0.2.0](https://github.com/georgebuilds/camavel/releases/tag/v0.2.0), its [pinned toolchain](https://georgebuilds.github.io/camavel/guide/getting-started.html), and Node.js 24+ for 3Dmol.js 3.0.0. Run the following from a clone of Livewire Molecule, with the Camavel CLI on your PATH and an unused target directory.

```sh
camavel new /tmp/molecule-demo --minimal --db sqlite
node examples/camavel/prepare.mjs /tmp/molecule-demo
cd /tmp/molecule-demo
npm install --save-exact 3dmol@3.0.0
camavel migrate
camavel dev
```

When building Camavel from its v0.2.0 source checkout, add `--framework-path /absolute/path/to/camavel` to the first command. Open the URL printed by `camavel dev`. To try a snippet from the playground, replace `resources/js/pages/Home.vue` with the copied code. The setup step copies each playground preset into the scaffold's `resources/js/pages/molecules/` directory.
