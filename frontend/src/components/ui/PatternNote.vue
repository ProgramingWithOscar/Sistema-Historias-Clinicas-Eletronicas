<script setup>
import { useTeachingMode } from '../../composables/useTeachingMode'

/**
 * Nota que explica qué patrón de diseño sostiene la pantalla.
 *
 * Sólo aparece con el modo docente encendido: con él apagado la interfaz no
 * menciona los patrones en ningún sitio.
 */
defineProps({
  patron: { type: String, required: true },
})

const { activo } = useTeachingMode()
</script>

<template>
  <aside v-if="activo" class="patron">
    <span class="insignia">{{ patron }}</span>
    <p><slot /></p>
  </aside>
</template>

<style scoped>
.patron {
  display: flex;
  align-items: flex-start;
  gap: 11px;
  margin-bottom: 16px;
  padding: 12px 14px;
  border: 1px dashed var(--accent);
  border-radius: 10px;
  background: var(--accent-bg);
}

.insignia {
  flex: none;
  font-family: var(--mono);
  font-size: 11.5px;
  padding: 3px 9px;
  border-radius: 20px;
  color: #fff;
  background: var(--accent);
  white-space: nowrap;
}

.patron p {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.55;
  max-width: 78ch;
}
</style>
