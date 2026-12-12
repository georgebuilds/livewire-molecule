<script setup lang="ts">
import MoleculeViewer from './MoleculeViewer.vue'
import sdf from './molecules/aspirin.sdf?raw'
</script>

<template>
  <MoleculeViewer :sdf="sdf" representation="ball-and-stick" mode="rotating" />
</template>
