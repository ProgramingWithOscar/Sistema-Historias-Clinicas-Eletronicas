<script setup>
import { ref } from 'vue'
import AppIcon from './AppIcon.vue'

/**
 * Nodo del árbol de tratamiento.
 *
 * Se renderiza a sí mismo recursivamente —se usa dentro de su propio template—
 * exactamente como el Composite del backend se recorre a sí mismo. Y por el
 * mismo motivo: no necesita saber si el hijo es un paso o una fase entera.
 */
const props = defineProps({
  nodo: { type: Object, required: true },
  nivel: { type: Number, default: 0 },
})

const abierto = ref(props.nivel < 2)

const esRama = () => Array.isArray(props.nodo.children) && props.nodo.children.length > 0

const iconos = {
  protocol: 'grid',
  phase: 'list',
  medication: 'pill',
  procedure: 'activity',
  education: 'note',
}
</script>

<template>
  <li class="nodo" :class="[nodo.kind, { rama: esRama() }]">
    <div class="fila">
      <button
        v-if="esRama()"
        type="button"
        class="toggle"
        :aria-expanded="abierto"
        :aria-label="abierto ? 'Contraer' : 'Expandir'"
        @click="abierto = !abierto"
      >
        {{ abierto ? '−' : '+' }}
      </button>
      <span v-else class="toggle hueco" aria-hidden="true">·</span>

      <AppIcon :name="iconos[nodo.kind] ?? 'list'" :size="15" class="tipo" />

      <span class="etiqueta">{{ nodo.label }}</span>

      <span v-if="nodo.goal" class="meta">{{ nodo.goal }}</span>

      <span class="indicadores">
        <span v-if="nodo.duration_days" class="chip" title="Duración agregada por el nodo">
          {{ nodo.duration_days }} d
        </span>
        <span v-if="esRama()" class="chip" title="Pasos que cuelgan de este nodo">
          {{ nodo.step_count }} pasos
        </span>
      </span>
    </div>

    <p v-if="nodo.notes" class="notas">{{ nodo.notes }}</p>

    <!-- Recursión: el mismo componente para el hijo, sea hoja o rama -->
    <ul v-if="esRama() && abierto" class="hijos">
      <TreeNode v-for="(hijo, i) in nodo.children" :key="i" :nodo="hijo" :nivel="nivel + 1" />
    </ul>
  </li>
</template>

<style scoped>
.nodo {
  list-style: none;
}

.fila {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 7px 0;
  flex-wrap: wrap;
}

.toggle {
  font: inherit;
  font-size: 13px;
  width: 20px;
  height: 20px;
  flex: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 1px solid var(--border);
  border-radius: 5px;
  color: var(--text);
  background: none;
  cursor: pointer;
}

.toggle:hover {
  color: var(--accent);
  border-color: var(--accent);
}

.toggle.hueco {
  border-color: transparent;
  opacity: 0.45;
  cursor: default;
}

.tipo {
  flex: none;
  opacity: 0.65;
}

.etiqueta {
  font-size: 14px;
  color: var(--text-h);
}

.nodo.protocol > .fila > .etiqueta,
.nodo.phase > .fila > .etiqueta {
  font-weight: 500;
}

.nodo.medication > .fila > .tipo {
  color: var(--accent);
  opacity: 1;
}

.meta {
  font-size: 12.5px;
  opacity: 0.7;
}

.indicadores {
  display: flex;
  gap: 5px;
  margin-left: auto;
}

.chip {
  font-family: var(--mono);
  font-size: 11.5px;
  padding: 2px 7px;
  border-radius: 20px;
  color: var(--accent);
  background: var(--accent-bg);
}

.notas {
  margin: 0 0 4px 50px;
  font-size: 12.5px;
  opacity: 0.75;
}

.hijos {
  margin: 0 0 0 14px;
  padding: 0 0 0 14px;
  border-left: 1px dashed var(--border);
}
</style>
