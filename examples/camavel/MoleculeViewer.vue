<script setup lang="ts">
import { createViewer, type GLViewer } from "3dmol";
import { onBeforeUnmount, onMounted, ref, watch } from "vue";

const styles = {
  stick: { stick: {} },
  sphere: { sphere: {} },
  "ball-and-stick": { stick: {}, sphere: { scale: 0.3 } },
  line: { line: {} },
  cross: { cross: {} },
};

const props = defineProps<{
  sdf: string;
  representation: keyof typeof styles;
  mode: "interactive" | "rotating" | "static";
}>();

const container = ref<HTMLElement | null>(null);
const failed = ref(false);
let viewer: GLViewer | undefined;

function render() {
  if (!viewer) return;

  try {
    viewer.spin(false);
    viewer.removeAllModels();
    viewer.addModel(props.sdf, "sdf");
    viewer.setStyle({}, styles[props.representation]);
    viewer.zoomTo();
    viewer.render();
    if (props.mode === "rotating") viewer.spin("y");
    failed.value = false;
  } catch {
    failed.value = true;
  }
}

onMounted(() => {
  if (!container.value) return;
  try {
    viewer = createViewer(container.value, { backgroundColor: "#070a1b" });
    render();
  } catch {
    failed.value = true;
  }
});

watch(() => [props.sdf, props.representation, props.mode], render);
onBeforeUnmount(() => viewer?.destroy());
</script>

<template>
  <div
    ref="container"
    class="molecule-viewer"
    :class="{ locked: mode !== 'interactive' }"
    role="img"
    aria-label="3D molecule"
  />
  <p v-if="failed" role="status">The viewer could not render this structure. Check WebGL support and the SDF data.</p>
</template>

<style scoped>
.molecule-viewer {
  position: relative;
  height: 360px;
  width: 100%;
  background: #070a1b;
}

.molecule-viewer.locked {
  pointer-events: none;
}
</style>
