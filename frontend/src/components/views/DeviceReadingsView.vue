<script setup>
import PatternNote from '../ui/PatternNote.vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import { useAuth } from '../../composables/useAuth'
import { useClinicalData } from '../../composables/useClinicalData'
import { useRefresh } from '../../composables/useRefresh'
import { dispositivos, fecha } from '../../utils/format'

const {
  readings,
  patients,
  error,
  cargarLecturas,
  cargarPacientes,
  registrarLectura,
  cargarTendencias,
  cargarCriterios,
  marcarGestacion,
} = useClinicalData()
const { user } = useAuth()
const { register } = useRefresh()

/**
 * Campos de cada dispositivo. Reflejan el `payloadRules()` de la fábrica
 * correspondiente en el backend: cada equipo manda lo suyo, y el formulario
 * cambia con el mismo criterio con el que el resolver elige la fábrica.
 */
const formularios = {
  glucometer: [
    { name: 'mg_dl', label: 'Glucemia (mg/dL)', type: 'number', min: 10, max: 900, step: 1 },
    { name: 'fasting', label: 'Muestra en ayunas', type: 'checkbox' },
  ],
  sphygmomanometer: [
    { name: 'systolic', label: 'Sistólica (mm[Hg])', type: 'number', min: 50, max: 300, step: 1 },
    { name: 'diastolic', label: 'Diastólica (mm[Hg])', type: 'number', min: 20, max: 200, step: 1 },
    { name: 'pulse', label: 'Pulso (lpm)', type: 'number', min: 20, max: 250, step: 1 },
  ],
  pulse_oximeter: [
    { name: 'spo2', label: 'SpO₂ (%)', type: 'number', min: 50, max: 100, step: 1 },
    { name: 'pulse', label: 'Pulso (lpm)', type: 'number', min: 20, max: 250, step: 1 },
  ],
}

/**
 * A quién se le tomó la medición.
 *
 * Sin este dato el backend atribuye la lectura a quien tiene la sesión
 * abierta, así que la glucemia del paciente terminaba en el expediente del
 * profesional que la registró.
 */
const paciente = ref('')

const deviceType = ref('glucometer')
const valores = reactive({})
const enviando = ref(false)
const fieldErrors = ref({})
const aviso = ref(null)
const filtro = ref('')

// STRATEGY: con qué criterio se juzgará la lectura del paciente elegido.
const criterios = ref([])
const criterio = ref(null)
const perfil = ref(null)
const esMedico = computed(() => (user.value?.user?.role ?? user.value?.role) === 'medico')
const criterioActual = computed(() => criterios.value.find((c) => c.key === criterio.value) ?? null)

async function cargarCriterio() {
  if (!paciente.value) {
    criterio.value = null
    perfil.value = null
    return
  }

  try {
    const respuesta = await cargarCriterios(paciente.value)
    criterios.value = respuesta.data
    criterio.value = respuesta.meta.selected
    perfil.value = respuesta.meta.patient
  } catch {
    criterio.value = null
  }
}

async function cambiarGestacion(evento) {
  await marcarGestacion(paciente.value, evento.target.checked)
  await cargarCriterio()
}

watch(paciente, cargarCriterio)

// OBSERVER: a quién llegó la última lectura y las tendencias que mantiene uno
// de esos suscriptores.
const notificados = ref([])
const tendencias = ref([])
const suscriptores = ref([])
const flechas = { rising: '↗', falling: '↘', stable: '→', insufficient: '·' }

async function refrescarTendencias() {
  try {
    const respuesta = await cargarTendencias()
    tendencias.value = respuesta.data
    suscriptores.value = respuesta.meta?.subscribers ?? []
  } catch {
    // Las tendencias son complementarias: si fallan, la vista sigue sirviendo.
  }
}

const campos = computed(() => formularios[deviceType.value])

const visibles = computed(() =>
  filtro.value ? readings.value.filter((r) => r.device_type === filtro.value) : readings.value,
)

function cambiarDispositivo() {
  Object.keys(valores).forEach((clave) => delete valores[clave])
  fieldErrors.value = {}
  aviso.value = null
}

async function enviar() {
  enviando.value = true
  fieldErrors.value = {}
  aviso.value = null

  // Los campos vacíos no se mandan: son opcionales en las reglas del backend.
  const payload = Object.fromEntries(
    Object.entries(valores).filter(([, valor]) => valor !== '' && valor !== undefined),
  )

  try {
    const lectura = await registrarLectura(deviceType.value, payload, paciente.value)
    aviso.value = {
      tono: lectura.requires_attention ? lectura.severity : 'success',
      texto: `${lectura.display}: ${lectura.value} ${lectura.unit} — ${lectura.severity_label} (criterio: ${lectura.interpretation_label})`,
    }
    cambiarDispositivo()
    notificados.value = lectura.notified
    refrescarTendencias()
  } catch (e) {
    fieldErrors.value = e.errors ?? {}
    aviso.value = { tono: 'failure', texto: e.message }
  } finally {
    enviando.value = false
  }
}

register(cargarLecturas)
register(refrescarTendencias)

onMounted(() => {
  cargarLecturas()
  cargarPacientes()
  refrescarTendencias()
})
</script>

<template>
  <div class="vista">
    <PatternNote patron="Factory Method">
      Cada equipo manda sus datos en un formato distinto. Una clase «fábrica» por dispositivo traduce lo que llega a una observación clínica estándar, de modo que añadir un termómetro no obliga a tocar nada de lo ya escrito.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Registrar lectura</h2>
        <p class="nota">
          Elige el equipo y llena lo que midió. El sistema interpreta la cifra y te dice si está
          en rango normal, si merece seguimiento o si es crítica.
        </p>
      </header>

      <form class="formulario" @submit.prevent="enviar">
        <div class="campo ancho">
          <label for="pac-lectura">Paciente</label>
          <select id="pac-lectura" v-model="paciente">
            <option value="">Elige un paciente…</option>
            <option v-for="p in patients" :key="p.id" :value="p.id">
              {{ p.name }}<template v-if="p.document"> — {{ p.document }}</template>
            </option>
          </select>
          <p v-if="fieldErrors.patient_id" class="field-error">{{ fieldErrors.patient_id[0] }}</p>
        </div>

        <div v-if="criterioActual" class="criterio">
          <div class="cabecera-criterio">
            <span>
              Se juzgará como <strong>{{ criterioActual.label }}</strong>
              <template v-if="perfil?.age !== null"> · {{ perfil.age }} años</template>
            </span>
            <label v-if="esMedico" class="gestante">
              <input type="checkbox" :checked="perfil?.is_pregnant" @change="cambiarGestacion" />
              Gestante
            </label>
          </div>
          <ul>
            <li v-for="(meta, clave) in criterioActual.targets" :key="clave">{{ meta }}</li>
          </ul>
          <PatternNote patron="Strategy">
            El mismo valor no significa lo mismo en todos: 100 mg/dL en ayunas es normal en un adulto
            y alerta en una gestante. Cada perfil es una estrategia intercambiable; la fábrica de
            lecturas recibe la que corresponde al paciente y no sabe cuál es.
          </PatternNote>
        </div>

        <div class="campo">
          <label for="device">Dispositivo</label>
          <select id="device" v-model="deviceType" @change="cambiarDispositivo">
            <option v-for="(nombre, id) in dispositivos" :key="id" :value="id">{{ nombre }}</option>
          </select>
        </div>

        <div v-for="campo in campos" :key="campo.name" class="campo" :class="campo.type">
          <label :for="campo.name">{{ campo.label }}</label>
          <input
            :id="campo.name"
            v-model="valores[campo.name]"
            :type="campo.type"
            :min="campo.min"
            :max="campo.max"
            :step="campo.step"
            :required="campo.type === 'number' && campo.name !== 'pulse'"
            :aria-invalid="Boolean(fieldErrors[campo.name])"
          />
          <p v-if="fieldErrors[campo.name]" class="field-error">{{ fieldErrors[campo.name][0] }}</p>
        </div>

        <button type="submit" class="btn" :disabled="enviando || !paciente">
          <AppIcon name="plus" :size="17" />
          {{ enviando ? 'Enviando...' : 'Registrar' }}
        </button>

        <p v-if="!paciente" class="nota falta">Elige primero a quién se le tomó la medición.</p>
      </form>

      <p v-if="aviso" class="aviso" :class="aviso.tono" role="status">{{ aviso.texto }}</p>

      <p v-if="notificados.length" class="notificados">
        La lectura se envió a:
        <span v-for="n in notificados" :key="n" class="suscriptor">{{ n }}</span>
      </p>
    </section>

    <section class="card">
      <header class="card-head">
        <h2>Tendencias por paciente <span class="count">{{ tendencias.length }}</span></h2>
        <p class="nota">
          Se actualizan solas con cada medición: compara las últimas tres lecturas del mismo signo
          vital y dice si van en subida, en bajada o estables.
        </p>
      </header>

      <PatternNote patron="Observer">
        Cada lectura se publica en un canal y le llega a todos los suscritos:
        {{ suscriptores.join(', ') || 'auditoría, alertas y tendencias' }}. La fábrica que registra
        la lectura no sabe quiénes son: las tendencias se añadieron esta semana sin tocarla.
      </PatternNote>

      <p v-if="!tendencias.length" class="vacio">
        Registra varias lecturas de un mismo paciente para ver su tendencia.
      </p>

      <ul v-else class="tendencias">
        <li v-for="t in tendencias" :key="`${t.patient_id}-${t.loinc_code}`" :class="t.direction">
          <span class="flecha" aria-hidden="true">{{ flechas[t.direction] }}</span>
          <div>
            <strong>{{ t.patient_name }} · {{ t.display }}</strong>
            <small>{{ t.values.join(' → ') }} {{ t.unit }}</small>
          </div>
          <span class="direccion">{{ t.direction_label }}</span>
        </li>
      </ul>
    </section>

    <section class="card">
      <header class="card-head">
        <h2>Lecturas registradas <span class="count">{{ visibles.length }}</span></h2>
        <div class="filtros">
          <button
            type="button"
            class="chip"
            :class="{ activo: filtro === '' }"
            @click="filtro = ''"
          >
            Todos
          </button>
          <button
            v-for="(nombre, id) in dispositivos"
            :key="id"
            type="button"
            class="chip"
            :class="{ activo: filtro === id }"
            @click="filtro = id"
          >
            {{ nombre }}
          </button>
        </div>
      </header>

      <div class="scroll">
        <table>
          <thead>
            <tr>
              <th>Dispositivo</th>
              <th>Observación</th>
              <th>LOINC</th>
              <th>Valor</th>
              <th>Criticidad</th>
              <th>Criterio</th>
              <th>Medición</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in visibles" :key="r.id">
              <td>{{ dispositivos[r.device_type] ?? r.device_type }}</td>
              <td>{{ r.display }}</td>
              <td><code>{{ r.loinc_code }}</code></td>
              <td class="num">{{ r.value }} <small>{{ r.unit }}</small></td>
              <td><span class="estado" :class="r.severity">{{ r.severity_label }}</span></td>
              <td>{{ r.interpretation_label ?? 'Adulto' }}</td>
              <td>{{ fecha(r.measured_at) }}</td>
            </tr>
            <tr v-if="!visibles.length">
              <td colspan="7" class="vacio">Sin lecturas para este filtro.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>

<style scoped>
.criterio {
  flex-basis: 100%;
  padding: 12px 14px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface);
}

.cabecera-criterio {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  font-size: 14px;
}

.cabecera-criterio strong {
  color: var(--accent);
}

.gestante {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
}

.gestante input {
  accent-color: var(--accent);
}

.criterio ul {
  margin: 8px 0 0;
  padding-left: 18px;
  font-size: 12.5px;
  line-height: 1.6;
}

.criterio :deep(.patron) {
  margin: 10px 0 0;
}

.notificados {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 12px 0 0;
  font-size: 13px;
}

.suscriptor {
  font-size: 12px;
  padding: 2px 9px;
  border-radius: 20px;
  color: var(--accent);
  background: var(--accent-bg);
}

.tendencias {
  list-style: none;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 10px;
  margin: 0;
  padding: 0;
}

.tendencias li {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 13px;
  border: 1px solid var(--border);
  border-radius: 10px;
}

.tendencias .flecha {
  flex: none;
  width: 30px;
  height: 30px;
  display: grid;
  place-items: center;
  font-size: 17px;
  border-radius: 50%;
  background: var(--code-bg);
}

.tendencias li.rising .flecha,
.tendencias li.falling .flecha {
  color: var(--warning);
  background: var(--warning-bg);
}

.tendencias li.stable .flecha {
  color: var(--ok);
  background: var(--ok-bg);
}

.tendencias div {
  flex: 1;
  min-width: 0;
}

.tendencias strong {
  display: block;
  font-size: 13.5px;
  font-weight: 500;
  color: var(--text-h);
}

.tendencias small {
  font-family: var(--mono);
  font-size: 12px;
}

.tendencias .direccion {
  flex: none;
  font-size: 12px;
}

.nota {
  font-size: 13.5px;
  max-width: 62ch;
}

.formulario {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 14px;
  margin-top: 18px;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 170px;
}

.campo label {
  font-size: 13px;
}

/*
 * El paciente ocupa su propia fila: es la primera decisión del formulario y
 * conviene que se lea antes que el dispositivo.
 *
 * `flex-basis` aquí sí es anchura porque `.formulario` es un contenedor en
 * fila; en uno en columna este mismo valor se convertiría en altura.
 */
.campo.ancho {
  flex-basis: 100%;
  max-width: 420px;
}

.falta {
  flex-basis: 100%;
  margin: 0;
}

.campo.checkbox {
  flex-direction: row-reverse;
  align-items: center;
  justify-content: flex-end;
  min-width: 0;
  padding-bottom: 9px;
}

.campo.checkbox input {
  width: 17px;
  height: 17px;
  accent-color: var(--accent);
}

.filtros {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip {
  font: inherit;
  font-size: 13px;
  padding: 5px 11px;
  border: 1px solid var(--border);
  border-radius: 20px;
  color: var(--text);
  background: none;
  cursor: pointer;
  transition: color 0.2s, background 0.2s, border-color 0.2s;
}

.chip:hover {
  color: var(--text-h);
}

.chip.activo {
  color: var(--accent);
  border-color: transparent;
  background: var(--accent-bg);
}

.aviso {
  margin-top: 16px;
  font-size: 14.5px;
  padding: 11px 14px;
  border-radius: 8px;
  color: var(--ok);
  background: var(--ok-bg);
}

.aviso.warning {
  color: var(--warning);
  background: var(--warning-bg);
}

.aviso.critical,
.aviso.failure {
  color: var(--danger);
  background: var(--danger-bg);
}

.num small {
  font-size: 12px;
  opacity: 0.7;
}
</style>
