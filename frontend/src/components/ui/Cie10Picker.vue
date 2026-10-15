<script setup>
import { ref, watch } from 'vue'
import { useClinicalData } from '../../composables/useClinicalData'

/**
 * Buscador de diagnósticos CIE-10.
 *
 * Sustituye a los dos campos de texto que había antes (código y descripción,
 * ambos escritos a mano). Ahora el profesional busca y elige: la descripción la
 * pone el catálogo, no él, y por eso dos consultas con el mismo código no
 * pueden acabar diciendo cosas distintas.
 */
const props = defineProps({
  modelValue: { type: Object, required: true },
})
const emit = defineEmits(['update:modelValue'])

const { buscarVocabulario } = useClinicalData()

const termino = ref('')
const resultados = ref([])
const abierto = ref(false)
const buscando = ref(false)

let temporizador = null

watch(termino, (q) => {
  clearTimeout(temporizador)

  if (!q || q.trim().length < 2) {
    resultados.value = []
    abierto.value = false
    return
  }

  // Se espera a que deje de teclear: una petición por pulsación sobraría.
  temporizador = setTimeout(async () => {
    buscando.value = true
    try {
      resultados.value = await buscarVocabulario('cie10', q)
      abierto.value = resultados.value.length > 0
    } finally {
      buscando.value = false
    }
  }, 250)
})

function elegir(concepto) {
  emit('update:modelValue', { code: concepto.code, description: concepto.description })
  termino.value = ''
  resultados.value = []
  abierto.value = false
}

function limpiar() {
  emit('update:modelValue', { code: '', description: '' })
}
</script>

<template>
  <div class="picker">
    <div v-if="modelValue.code" class="elegido">
      <code>{{ modelValue.code }}</code>
      <span>{{ modelValue.description }}</span>
      <button type="button" class="quitar" aria-label="Quitar diagnóstico" @click="limpiar">×</button>
    </div>

    <div v-else class="buscador">
      <input
        v-model="termino"
        type="text"
        placeholder="Escribe el diagnóstico o su código — ej. «hipertensi» o «I10»"
        autocomplete="off"
        @focus="abierto = resultados.length > 0"
      />
      <span v-if="buscando" class="estado-busqueda">Buscando…</span>

      <ul v-if="abierto" class="resultados">
        <li v-for="c in resultados" :key="c.code">
          <button type="button" @click="elegir(c)">
            <code>{{ c.code }}</code>
            <span class="desc">{{ c.description }}</span>
            <small v-if="c.chapter">{{ c.chapter }}</small>
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.picker {
  position: relative;
  flex: 1;
}

.buscador input {
  width: 100%;
  box-sizing: border-box;
}

.estado-busqueda {
  position: absolute;
  right: 12px;
  top: 10px;
  font-size: 12px;
  opacity: 0.6;
}

.elegido {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 11px;
  border: 1px solid var(--accent);
  border-radius: 8px;
  background: var(--accent-bg);
  font-size: 14px;
}

.elegido code {
  font-size: 12.5px;
  color: var(--accent);
}

.elegido span {
  flex: 1;
  color: var(--text-h);
}

.quitar {
  font: inherit;
  font-size: 18px;
  line-height: 1;
  border: none;
  background: none;
  color: var(--text);
  cursor: pointer;
  padding: 0 4px;
}

.quitar:hover {
  color: var(--danger);
}

.resultados {
  position: absolute;
  z-index: 10;
  top: calc(100% + 4px);
  left: 0;
  right: 0;
  max-height: 260px;
  overflow-y: auto;
  list-style: none;
  margin: 0;
  padding: 4px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface);
  box-shadow: var(--shadow);
}

.resultados button {
  width: 100%;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 2px;
  padding: 9px 11px;
  text-align: left;
  font: inherit;
  border: none;
  border-radius: 7px;
  background: none;
  color: var(--text);
  cursor: pointer;
}

.resultados button:hover {
  background: var(--accent-bg);
}

.resultados code {
  font-size: 12px;
  color: var(--accent);
}

.resultados .desc {
  font-size: 14px;
  color: var(--text-h);
}

.resultados small {
  font-size: 11.5px;
  opacity: 0.65;
}
</style>
