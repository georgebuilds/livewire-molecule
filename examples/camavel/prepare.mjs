import { copyFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { join, resolve } from "node:path";
import { runInNewContext } from "node:vm";

const target = process.argv[2];
if (!target) throw new Error("Usage: node examples/camavel/prepare.mjs <fresh Camavel scaffold>");

const pages = resolve(target, "resources/js/pages");
const home = join(pages, "Home.vue");
const vitePath = resolve(target, "vite.config.ts");
if (!existsSync(home) || !existsSync(vitePath) || !existsSync(resolve(target, "dune-project"))) {
  throw new Error("Create a minimal Camavel Vue scaffold first.");
}

const original = readFileSync(home, "utf8");
const vite = readFileSync(vitePath, "utf8");
if (!original.includes('data-testid="minimal-home"') ||
    !vite.includes("defineConfig({") || !vite.includes('base: "/build/"')) {
  throw new Error("Use a fresh scaffold with its original Home.vue.");
}

const landing = readFileSync(new URL("../../landing/index.html", import.meta.url), "utf8");
const match = landing.match(/const PRESETS = (\{[\s\S]*?\n\s*\});/);
if (!match) throw new Error("The landing presets could not be read.");
// The checked-in playground is the sole source of the example's raw fixtures.
const presets = runInNewContext("(" + match[1] + ")", Object.create(null), { timeout: 100 });
const entries = Object.entries(presets);
if (!entries.length || entries.some(([key, preset]) =>
  !/^[a-z]+$/.test(key) || typeof preset.sdf !== "string" || !preset.sdf.endsWith("$$$$"))) {
  throw new Error("Invalid playground fixture.");
}

const molecules = join(pages, "molecules");
mkdirSync(molecules);
for (const [key, preset] of entries) {
  writeFileSync(join(molecules, key + ".sdf"), preset.sdf + "\n");
}
copyFileSync(new URL("./MoleculeViewer.vue", import.meta.url), join(pages, "MoleculeViewer.vue"));
copyFileSync(new URL("./Home.vue", import.meta.url), home);
// Camavel's dev root references /@vite/client; production assets use /build/.
writeFileSync(vitePath, vite
  .replace("defineConfig({", "defineConfig(({ command }) => ({")
  .replace('base: "/build/"', 'base: command === "build" ? "/build/" : "/"')
  .replace(/\}\);\s*$/, "}));\n"));
