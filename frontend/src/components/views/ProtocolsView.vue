<script setup>
import PatternNote from '../ui/PatternNote.vue'
import { onMounted, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import TreeNode from '../ui/TreeNode.vue'
import { useClinicalData } from '../../composables/useClinicalData'

const { protocols, error, cargarProtocolos, cargarArbolProtocolo, verificarProtocolo, recorrerProtocolo, reporteProtocolo } =
  useClinicalData()

const seleccionado = ref(null)
const arbol = ref(null)
const cargando = ref(false)
const verificando = ref(false)
const seguridad = ref(null)

// Recorrido del plan (patrón Iterator): el backend entrega la lista plana.
const tiposPaso = [
  { value: '', label: 'Todos los pasos' },
  { value: 'medication', label: 'Sólo medicamentos' },
  { value: 'procedure', label: 'Sólo controles y exámenes' },
  { value: 'education', label: 'Sólo educación' },
]
const etiquetaTipo = { medication: 'Medicamento', procedure: 'Control', education: 'Educación' }
const tipoPaso = ref('')
const dia = ref('')
const recorrido = ref(null)
const errorRecorrido = ref(null)

async function recorrer() {
  errorRecorrido.value = null

  try {
    recorrido.value = await recorrerProtocolo(seleccionado.value, {
      kind: tipoPaso.value || null,
      day: dia.value || null,
    })
  } catch (e) {
    recorrido.value = null
    errorRecorrido.value = e.errors?.day?.[0] ?? e.errors?.kind?.[0] ?? e.message
  }
}

// Reportes del protocolo (patrón Visitor): tres operaciones sobre el mismo árbol.
const reportes = [
  { key: 'cost', label: 'Costo estimado' },
  { key: 'checklist', label: 'Checklist de enfermería' },
  { key: 'fhir', label: 'CarePlan FHIR' },
]
const reporte = ref(null)
const tipoReporte = ref(null)
const cargandoReporte = ref(false)
const pesos = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 })

async function pedirReporte(key) {
  tipoReporte.value = key
  reporte.value = null
  cargandoReporte.value = true

  try {
    reporte.value = (await reporteProtocolo(seleccionado.value, key)).data
  } finally {
    cargandoReporte.value = false
  }
}

function rango(paso) {
  return paso.starts_on_day === paso.ends_on_day
    ? `Día ${paso.starts_on_day}`
    : `Días ${paso.starts_on_day}–${paso.ends_on_day}`
}

async function abrir(key) {
  seleccionado.value = key
  arbol.value = null
  seguridad.value = null
  recorrido.value = null
  reporte.value = null
  tipoReporte.value = null
  tipoPaso.value = ''
  dia.value = ''
  cargando.value = true

  try {
    arbol.value = await cargarArbolProtocolo(key)
    await recorrer()
  } finally {
    cargando.value = false
  }
}

async function verificar() {
  verificando.value = true
  seguridad.value = null

  try {
    const { interactions } = await verificarProtocolo(seleccionado.value)
    seguridad.value = interactions ?? { total: 0, has_warnings: false, interactions: [] }
  } finally {
    verificando.value = false
  }
}

onMounted(cargarProtocolos)
</script>

<template>
  <div class="vista">
    <PatternNote patron="Composite">
      Fases y pasos comparten la misma interfaz, así que se le puede preguntar lo mismo a una hoja que al árbol entero. Por eso aparece la interacción repartida entre dos fases: mirando paso a paso o fase a fase no se ve.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Protocolos de tratamiento</h2>
        <p class="nota">
          Un protocolo son fases, y cada fase tiene sus pasos. La duración total y el número de pasos
          se calculan solos. Pulsa «Verificar protocolo completo» para revisar si los medicamentos
          de fases distintas son peligrosos juntos.
        </p>
      </header>

      <div class="protocolos">
        <button
          v-for="p in protocols"
          :key="p.key"
          type="button"
          class="protocolo"
          :class="{ activo: seleccionado === p.key }"
          @click="abrir(p.key)"
        >
          <strong>{{ p.name }}</strong>
          <small>{{ p.indication }}</small>
          <span class="cifras">
            <em>{{ p.duration_days }} días</em>
            <em>{{ p.phase_count }} fases</em>
            <em>{{ p.step_count }} pasos</em>
          </span>
        </button>
      </div>
    </section>

    <section v-if="cargando" class="card">
      <p class="vacio">Cargando el árbol...</p>
    </section>

    <section v-else-if="arbol" class="card">
      <header class="card-head">
        <h2>{{ arbol.label }}</h2>
        <button type="button" class="btn" :disabled="verificando" @click="verificar">
          <AppIcon name="pill" :size="17" />
          {{ verificando ? 'Verificando...' : 'Verificar protocolo completo' }}
        </button>
        <p class="nota">
          {{ arbol.indication }}<template v-if="arbol.evidence"> · {{ arbol.evidence }}</template>
        </p>
      </header>

      <ul class="arbol">
        <TreeNode :nodo="arbol" />
      </ul>

      <p class="nota pie">
        Medicamentos recolectados de todo el árbol:
        <strong>{{ arbol.medications.join(' · ') }}</strong>
      </p>
    </section>

    <section v-if="arbol" class="card">
      <header class="card-head">
        <h2>
          Plan día a día
          <span v-if="recorrido" class="count">{{ recorrido.total }}</span>
        </h2>
        <p class="nota">
          Los mismos pasos del árbol, en orden y con el día del tratamiento en que caen. Escribe un
          día para ver qué le toca al paciente ese día —por ejemplo, para la llamada de seguimiento
          de enfermería—.
        </p>
      </header>

      <PatternNote patron="Iterator">
        El árbol no se recorre aquí: el servidor entrega un iterador que baja por fases y subfases
        con una pila propia y anota a cada paso su fase y su día. Los filtros «tipo» y «día» son
        iteradores que envuelven a otro, así que se combinan sin conocerse.
      </PatternNote>

      <form class="filtros-recorrido" @submit.prevent="recorrer">
        <div class="campo">
          <label for="tipo-paso">Qué ver</label>
          <select id="tipo-paso" v-model="tipoPaso" @change="recorrer">
            <option v-for="t in tiposPaso" :key="t.value" :value="t.value">{{ t.label }}</option>
          </select>
        </div>
        <div class="campo">
          <label for="dia-tratamiento">Día del tratamiento</label>
          <input
            id="dia-tratamiento"
            v-model="dia"
            type="number"
            min="1"
            :max="arbol.duration_days"
            :placeholder="`1 a ${arbol.duration_days}`"
            :aria-invalid="errorRecorrido ? 'true' : 'false'"
          />
        </div>
        <button type="submit" class="btn ghost">Ver</button>
        <button
          v-if="dia || tipoPaso"
          type="button"
          class="btn ghost"
          @click="((dia = ''), (tipoPaso = ''), recorrer())"
        >
          Quitar filtros
        </button>
        <span v-if="errorRecorrido" class="field-error" role="alert">{{ errorRecorrido }}</span>
      </form>

      <p v-if="recorrido && !recorrido.total" class="vacio">
        Ningún paso coincide{{ dia ? ` el día ${dia}` : '' }}.
      </p>

      <ol v-else-if="recorrido" class="pasos">
        <li v-for="(paso, idx) in recorrido.steps" :key="idx" :class="paso.kind">
          <span class="dias">{{ rango(paso) }}</span>
          <div>
            <strong>{{ paso.label }}</strong>
            <small>{{ etiquetaTipo[paso.kind] }} · {{ paso.path.join(' › ') }}</small>
          </div>
        </li>
      </ol>
    </section>

    <section v-if="arbol" class="card">
      <header class="card-head">
        <h2>Reportes del protocolo</h2>
        <div class="segmentos" role="group" aria-label="Reporte">
          <button
            v-for="r in reportes"
            :key="r.key"
            type="button"
            class="btn ghost pequeno"
            :aria-pressed="tipoReporte === r.key"
            @click="pedirReporte(r.key)"
          >
            {{ r.label }}
          </button>
        </div>
        <p class="nota">
          Lo que cuesta el plan para la EPS, la lista de chequeo para enfermería y el plan en
          formato FHIR para enviar a otra institución.
        </p>
      </header>

      <PatternNote patron="Visitor">
        Las tres son operaciones nuevas sobre el árbol y ninguna está escrita en sus nodos: cada una
        es un «visitante» que recorre el árbol. Cada nodo le dice qué es —medicamento, control,
        educación— y el visitante aplica su regla. Añadir un cuarto reporte no toca el árbol.
      </PatternNote>

      <p v-if="cargandoReporte" class="vacio">Calculando...</p>

      <template v-else-if="reporte && tipoReporte === 'cost'">
        <div class="scroll">
          <table>
            <thead>
              <tr>
                <th>Fase</th>
                <th>Concepto</th>
                <th>Detalle</th>
                <th class="num">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(l, i) in reporte.lines" :key="i">
                <td>{{ l.phase }}</td>
                <td>{{ l.concept }}</td>
                <td>{{ l.detail }}<template v-if="!l.priced"> · sin tarifa</template></td>
                <td class="num">{{ pesos.format(l.subtotal) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <ul class="subtotales">
          <li v-for="f in reporte.by_phase" :key="f.phase">
            <span>{{ f.phase }}</span><strong>{{ pesos.format(f.total) }}</strong>
          </li>
          <li class="total"><span>Total del tratamiento</span><strong>{{ pesos.format(reporte.total) }}</strong></li>
        </ul>
        <p class="nota pie">{{ reporte.note }}</p>
      </template>

      <div v-else-if="reporte && tipoReporte === 'checklist'" class="checklist">
        <div v-for="f in reporte.phases" :key="f.phase">
          <h3>{{ f.phase }}</h3>
          <label v-for="(item, i) in f.items" :key="i" :class="item.kind">
            <input type="checkbox" />
            {{ item.text }}
          </label>
        </div>
      </div>

      <pre v-else-if="reporte && tipoReporte === 'fhir'" class="json">{{ JSON.stringify(reporte, null, 2) }}</pre>

      <p v-else class="vacio">Elige un reporte.</p>
    </section>

    <section v-if="seguridad" class="card">
      <header class="card-head">
        <h2>
          Seguridad del protocolo
          <span v-if="seguridad.total" class="count">{{ seguridad.total }}</span>
        </h2>
        <p class="nota">
          La verificación no se hace paso a paso ni fase a fase: se hace sobre la lista completa que
          devuelve el árbol. Por eso detecta combinaciones que están repartidas entre fases
          distintas.
        </p>
      </header>

      <p v-if="!seguridad.total" class="aviso success" role="status">
        Sin interacciones entre los medicamentos del protocolo.
      </p>

      <ul v-else class="hallazgos">
        <li v-for="(i, idx) in seguridad.interactions" :key="idx" :class="i.severity">
          <div class="cabecera">
            <span class="par">{{ i.drug_a }} + {{ i.drug_b }}</span>
            <span class="estado" :class="i.severity">{{ i.severity_label }}</span>
          </div>
          <p>{{ i.description }}</p>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.segmentos {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.segmentos .btn[aria-pressed='true'] {
  color: var(--accent);
  border-color: var(--accent);
  background: var(--accent-bg);
}

.subtotales {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 4px;
  max-width: 420px;
  margin: 14px 0 0 auto;
  padding: 0;
  font-size: 14px;
}

.subtotales li {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}

.subtotales strong {
  font-family: var(--mono);
  font-weight: 500;
  color: var(--text-h);
}

.subtotales li.total {
  margin-top: 4px;
  padding-top: 8px;
  border-top: 1px solid var(--border);
  font-size: 15px;
}

.checklist {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 16px;
}

.checklist h3 {
  margin: 0 0 8px;
  font-size: 14px;
  color: var(--text-h);
}

.checklist label {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 6px 0;
  font-size: 13.5px;
  border-bottom: 1px solid var(--border);
}

.checklist input {
  margin-top: 3px;
  accent-color: var(--accent);
}

.json {
  max-height: 420px;
  overflow: auto;
  margin: 0;
  padding: 14px;
  font-family: var(--mono);
  font-size: 12.5px;
  border-radius: 10px;
  color: var(--text-h);
  background: var(--code-bg);
}

.filtros-recorrido {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 12px;
  margin-bottom: 16px;
}

.filtros-recorrido .campo {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 160px;
}

.filtros-recorrido label {
  font-size: 13px;
}

.pasos {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
}

.pasos li {
  display: flex;
  align-items: baseline;
  gap: 14px;
  padding: 10px 14px;
  border: 1px solid var(--border);
  border-left-width: 4px;
  border-radius: 10px;
}

.pasos li.medication {
  border-left-color: var(--accent);
}

.pasos li.procedure {
  border-left-color: var(--warning);
}

.pasos li.education {
  border-left-color: var(--ok);
}

.pasos .dias {
  flex: none;
  min-width: 92px;
  font-family: var(--mono);
  font-size: 12.5px;
  color: var(--text-h);
}

.pasos strong {
  display: block;
  font-weight: 500;
  color: var(--text-h);
}

.pasos small {
  font-size: 12.5px;
}

@media (max-width: 520px) {
  .pasos li {
    flex-direction: column;
    gap: 4px;
  }
}

.nota {
  font-size: 13.5px;
  max-width: 72ch;
}

.nota.pie {
  margin: 14px 0 0;
  padding-top: 14px;
  border-top: 1px solid var(--border);
}

.protocolos {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 12px;
}

.protocolo {
  font: inherit;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 7px;
  padding: 14px;
  text-align: left;
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 10px;
  background: none;
  cursor: pointer;
  transition: border-color 0.2s, background 0.2s;
}

.protocolo:hover {
  border-color: var(--accent);
}

.protocolo.activo {
  border-color: var(--accent);
  background: var(--accent-bg);
}

.protocolo strong {
  font-size: 14.5px;
  color: var(--text-h);
}

.protocolo small {
  font-size: 12.5px;
  opacity: 0.8;
}

.cifras {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.cifras em {
  font-style: normal;
  font-family: var(--mono);
  font-size: 11.5px;
  padding: 2px 7px;
  border-radius: 20px;
  color: var(--accent);
  background: var(--accent-bg);
}

.arbol {
  margin: 0;
  padding: 0;
}

.aviso {
  font-size: 14.5px;
  padding: 11px 14px;
  border-radius: 8px;
  color: var(--ok);
  background: var(--ok-bg);
}

.hallazgos {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
}

.hallazgos li {
  padding: 13px 15px;
  border-radius: 10px;
  border: 1px solid var(--border);
  border-left-width: 4px;
}

.hallazgos li.leve {
  border-left-color: var(--border);
}

.hallazgos li.moderada {
  border-left-color: var(--warning);
}

.hallazgos li.grave,
.hallazgos li.contraindicada {
  border-left-color: var(--danger);
}

.cabecera {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  margin-bottom: 6px;
}

.par {
  font-weight: 500;
  color: var(--text-h);
}

.hallazgos p {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.55;
}

.estado.contraindicada {
  color: var(--danger);
  background: var(--danger-bg);
}

.estado.moderada {
  color: var(--warning);
  background: var(--warning-bg);
}

.estado.leve {
  color: var(--text);
  background: var(--code-bg);
}
</style>
