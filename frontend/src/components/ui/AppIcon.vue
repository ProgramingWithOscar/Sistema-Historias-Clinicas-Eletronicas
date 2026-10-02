<script setup>
/**
 * Iconografía en línea (trazo, 24×24). Van como paths dentro del componente en
 * lugar de un sprite externo para que hereden `currentColor` y no dependan de
 * una petición extra ni de una librería de iconos.
 */
defineProps({
  name: { type: String, required: true },
  size: { type: [Number, String], default: 20 },
})

const paths = {
  grid: ['M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z'],
  activity: ['M3 12h4l3 8 4-16 3 8h4'],
  shield: ['M12 3l7 3v6c0 4.5-3 7.6-7 9-4-1.4-7-4.5-7-9V6z'],
  list: ['M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01'],
  menu: ['M4 6h16M4 12h16M4 18h16'],
  refresh: ['M20 11a8 8 0 1 0-2.3 6.3', 'M20 5v6h-6'],
  logout: ['M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3', 'M10 17l-5-5 5-5', 'M5 12h11'],
  plus: ['M12 5v14M5 12h14'],
  heart: ['M12 20s-7-4.4-7-9.5A4 4 0 0 1 12 8a4 4 0 0 1 7 2.5C19 15.6 12 20 12 20z'],
  tree: ['M12 3v5', 'M12 8H6v4', 'M12 8h6v4', 'M6 12v4h3', 'M18 12v4h-3', 'M4 16h4v4H4zM13 16h4v4h-4z'],
  pill: ['M10.5 3.5a4.95 4.95 0 0 1 7 7l-7 7a4.95 4.95 0 0 1-7-7z', 'M7 7l7 7'],
  note: ['M6 3h9l3.5 3.5V21H6z', 'M14.5 3v4h4', 'M9 12h6M9 16h4'],
  share: ['M18 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 'M6 15a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 'M18 21a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 'M8.2 11.3l7.6-4.1M8.2 13.7l7.6 4.1'],
}
</script>

<template>
  <svg
    class="icon"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.7"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <path v-for="(d, i) in paths[name]" :key="i" :d="d" />
  </svg>
</template>

<style scoped>
.icon {
  flex: none;
}
</style>
