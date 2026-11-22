<script setup>
import { onMounted, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useClinicalData } from '../../composables/useClinicalData'

/**
 * Reportes institucionales.
 *
 * Todos los reportes pasan por el mismo método plantilla del backend:
 * autorizar, reunir, anonimizar si toca, resumir y auditar. Por eso esta
 * vista pinta cualquiera de ellos con la misma tabla.
 */
const { cargarReportes, generarReporte } = useClinicalData()

const baseURL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

const catalogo = ref([])
const seleccionado = ref(null)
const reporte = ref(null)
const cargando = ref(false)
const error = ref(null)
const filtros = reactive({ from: '', to: '' })

const etiquetasResumen = {
  total: 'Total',
  codes: 'Códigos distintos',
  diagnoses: 'Diagnósticos registrados',
  groups: 'Grupos',
  critical_readings: 'Lecturas críticas',
}

async function abrir(key) {
  seleccionado.value = key
  cargando.value = true
  error.value = null
  reporte.value = null

  try {
    reporte.value = await generarReporte(key, key === 'rips_diagnoses' ? filtros : {})
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}

function csv() {
  const qs = new URLSearchParams({
    format: 'csv',
    ...(seleccionado.value === 'rips_diagnoses' ? Object.fromEntries(Object.entries(filtros).filter(([, v]) => v)) : {}),
  })
  window.open(`${baseURL}/reports/${seleccionado.value}?${qs}`, '_blank')
}

function celda(valor) {
  if (valor === null || valor === undefined || valor === '') return '—'
  return valor
}

onMounted(async () => {
  catalogo.value = await cargarReportes()
})
</script>

<template>
  <div class="vista">
    <PatternNote patron="Template Method">
      Todos los reportes siguen los mismos pasos en el mismo orden —autorizar, reunir los datos,
      anonimizar si corresponde, resumir y auditar— porque los fija un único método que ningún
      reporte puede cambiar. Cada reporte sólo escribe lo suyo: qué consulta y qué columnas, y
      decide en sus «ganchos» quién puede verlo y si hay que ocultar nombres.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Reportes disponibles</h2>
      </header>

      <div class="reportes">
        <button
          v-for="r in catalogo"
          :key="r.key"
          type="button"
          class="reporte"
          :class="{ activo: seleccionado === r.key }"
          :disabled="!r.available"
          @click="abrir(r.key)"
        >
          <strong>{{ r.title }}</strong>
          <small>{{ r.description }}</small>
          <em v-if="!r.available">No disponible para tu rol</em>
        </button>
      </div>
    </section>

    <section v-if="cargando" class="card">
      <p class="vacio">Generando...</p>
    </section>

    <section v-else-if="reporte" class="card">
      <header class="card-head">
        <h2>{{ reporte.title }} <span class="count">{{ reporte.rows.length }}</span></h2>
        <button type="button" class="btn ghost" @click="csv">
          <AppIcon name="list" :size="16" />
          Descargar CSV
        </button>
        <p class="nota">
          Generado el {{ new Date(reporte.generated_at).toLocaleString('es-CO') }}
          <template v-if="reporte.anonymized"> · <strong>anonimizado para tu rol</strong></template>
        </p>
      </header>

      <form v-if="reporte.key === 'rips_diagnoses'" class="filtros" @submit.prevent="abrir(reporte.key)">
        <div class="campo">
          <label for="r-desde">Desde</label>
          <input id="r-desde" v-model="filtros.from" type="date" />
        </div>
        <div class="campo">
          <label for="r-hasta">Hasta</label>
          <input id="r-hasta" v-model="filtros.to" type="date" />
        </div>
        <button type="submit" class="btn ghost">Aplicar</button>
      </form>

      <dl class="resumen">
        <template v-for="(valor, clave) in reporte.summary" :key="clave">
          <template v-if="typeof valor !== 'object'">
            <dt>{{ etiquetasResumen[clave] ?? clave }}</dt>
            <dd>{{ valor }}</dd>
          </template>
          <template v-else>
            <template v-for="(n, estado) in valor" :key="estado">
              <dt>{{ estado }}</dt>
              <dd>{{ n }}</dd>
            </template>
          </template>
        </template>
      </dl>

      <p v-if="!reporte.rows.length" class="vacio">El reporte no tiene filas todavía.</p>

      <div v-else class="scroll">
        <table>
          <thead>
            <tr>
              <th v-for="(titulo, clave) in reporte.columns" :key="clave">{{ titulo }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(fila, i) in reporte.rows" :key="i">
              <td v-for="(titulo, clave) in reporte.columns" :key="clave">{{ celda(fila[clave]) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>

<style scoped>
.nota {
  font-size: 13.5px;
  max-width: 72ch;
}

.reportes {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 12px;
}

.reporte {
  font: inherit;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  padding: 14px;
  text-align: left;
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 10px;
  background: none;
  cursor: pointer;
}

.reporte:hover:not(:disabled),
.reporte.activo {
  border-color: var(--accent);
}

.reporte.activo {
  background: var(--accent-bg);
}

.reporte:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.reporte strong {
  color: var(--text-h);
}

.reporte small {
  font-size: 12.5px;
}

.reporte em {
  font-size: 12px;
  font-style: normal;
  color: var(--warning);
}

.filtros {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 12px;
  margin-bottom: 14px;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.campo label {
  font-size: 13px;
}

.resumen {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0 0 14px;
}

.resumen dt {
  font-size: 12.5px;
}

.resumen dd {
  margin: 0 14px 0 0;
  font-family: var(--mono);
  font-weight: 500;
  color: var(--text-h);
}
</style>
