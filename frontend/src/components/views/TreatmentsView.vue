<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useAuth } from '../../composables/useAuth'
import { useClinicalData } from '../../composables/useClinicalData'
import { useRefresh } from '../../composables/useRefresh'
import { fecha } from '../../utils/format'

/**
 * Tratamientos asignados a pacientes.
 *
 * La pantalla no sabe qué se puede hacer en cada estado: pinta los botones de
 * `allowed_actions`, que vienen del estado actual del backend. Si mañana se
 * añade un estado nuevo, esta vista no cambia.
 */
const { user } = useAuth()
const {
  patients,
  protocols,
  cargarPacientes,
  cargarProtocolos,
  cargarTratamientos,
  asignarTratamiento,
  accionTratamiento,
} = useClinicalData()
const { register } = useRefresh()

const tratamientos = ref([])
const seleccionado = ref(null)
const ocupado = ref(false)
const error = ref(null)
const nuevo = reactive({ patient_id: '', protocol: '', start_now: true })

const esMedico = computed(() => (user.value?.user?.role ?? user.value?.role) === 'medico')
const actual = computed(() => tratamientos.value.find((t) => t.id === seleccionado.value) ?? null)

const acciones = {
  start: { label: 'Iniciar', icon: 'play', tono: '' },
  advance: { label: 'Pasar a la siguiente fase', icon: 'plus', tono: '' },
  suspend: { label: 'Suspender', icon: 'shield', tono: 'ghost', motivo: true },
  resume: { label: 'Reanudar', icon: 'play', tono: '' },
  complete: { label: 'Dar por completado', icon: 'note', tono: 'ghost' },
  cancel: { label: 'Cancelar', icon: 'logout', tono: 'ghost', motivo: true },
}

const verbos = {
  prescribe: 'Prescrito',
  start: 'Iniciado',
  advance: 'Cambio de fase',
  suspend: 'Suspendido',
  resume: 'Reanudado',
  complete: 'Completado',
  cancel: 'Cancelado',
}

const etapas = ['scheduled', 'active', 'suspended', 'completed', 'cancelled']
const nombresEtapa = {
  scheduled: 'Programado',
  active: 'Activo',
  suspended: 'Suspendido',
  completed: 'Completado',
  cancelled: 'Cancelado',
}

async function cargar() {
  try {
    tratamientos.value = await cargarTratamientos()
    if (!actual.value && tratamientos.value.length) seleccionado.value = tratamientos.value[0].id
  } catch (e) {
    error.value = e.message
  }
}

async function asignar() {
  ocupado.value = true
  error.value = null

  try {
    const t = await asignarTratamiento({
      patient_id: Number(nuevo.patient_id),
      protocol: nuevo.protocol,
      start_now: nuevo.start_now,
    })
    await cargar()
    seleccionado.value = t.id
  } catch (e) {
    error.value = e.message
  } finally {
    ocupado.value = false
  }
}

async function ejecutar(accion) {
  let motivo = null

  if (acciones[accion].motivo) {
    motivo = window.prompt(`Motivo para ${acciones[accion].label.toLowerCase()} el tratamiento:`)
    if (!motivo) return
  }

  ocupado.value = true
  error.value = null

  try {
    await accionTratamiento(actual.value.id, accion, motivo)
    await cargar()
  } catch (e) {
    error.value = e.errors?.reason?.[0] ?? e.message
  } finally {
    ocupado.value = false
  }
}

register(cargar)
onMounted(async () => {
  await Promise.all([cargarPacientes(), cargarProtocolos(), cargar()])
})
</script>

<template>
  <div class="vista">
    <PatternNote patron="State">
      Un tratamiento programado, activo, suspendido o terminado responde distinto a la misma
      orden. Cada etapa es una clase que decide qué se puede hacer en ella y a qué etapa se pasa:
      por eso los botones cambian solos, y por eso «avanzar» en la última fase termina el
      tratamiento sin que nadie lo programe aparte.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section v-if="esMedico" class="card">
      <header class="card-head">
        <h2>Asignar un protocolo</h2>
        <p class="nota">El tratamiento queda programado; puedes iniciarlo ya o más tarde.</p>
      </header>

      <form class="fila" @submit.prevent="asignar">
        <div class="campo">
          <label for="t-pac">Paciente</label>
          <select id="t-pac" v-model="nuevo.patient_id" required>
            <option value="" disabled>Elige un paciente</option>
            <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.name }}</option>
          </select>
        </div>
        <div class="campo">
          <label for="t-prot">Protocolo</label>
          <select id="t-prot" v-model="nuevo.protocol" required>
            <option value="" disabled>Elige un protocolo</option>
            <option v-for="p in protocols" :key="p.key" :value="p.key">{{ p.name }}</option>
          </select>
        </div>
        <div class="campo checkbox">
          <label for="t-ya">Iniciar hoy</label>
          <input id="t-ya" v-model="nuevo.start_now" type="checkbox" />
        </div>
        <button type="submit" class="btn" :disabled="ocupado || !nuevo.patient_id || !nuevo.protocol">
          <AppIcon name="plus" :size="17" />
          Asignar
        </button>
      </form>
    </section>

    <section class="card">
      <header class="card-head">
        <h2>Tratamientos <span class="count">{{ tratamientos.length }}</span></h2>
        <p v-if="!esMedico" class="nota">
          Puedes consultar el curso y la agenda de hoy; los cambios los hace el médico.
        </p>
      </header>

      <p v-if="!tratamientos.length" class="vacio">Aún no hay tratamientos asignados.</p>

      <div v-else class="lista">
        <button
          v-for="t in tratamientos"
          :key="t.id"
          type="button"
          class="tratamiento"
          :class="{ activo: seleccionado === t.id }"
          @click="seleccionado = t.id"
        >
          <span class="etiqueta" :class="t.state">{{ t.state_label }}</span>
          <strong>{{ t.patient_name }}</strong>
          <small>{{ t.protocol.name }}</small>
          <small v-if="t.current_phase">Fase {{ t.current_phase }} de {{ t.phase_count }}</small>
        </button>
      </div>
    </section>

    <div v-if="actual" class="detalle">
      <section class="card">
        <header class="card-head">
          <h2>{{ actual.patient_name }} · {{ actual.protocol.name }}</h2>
          <p class="nota">
            Prescrito por {{ actual.prescribed_by ?? '—' }}
            <template v-if="actual.started_at"> · iniciado el {{ fecha(actual.started_at) }}</template>
          </p>
        </header>

        <ol class="etapas" aria-label="Etapas del tratamiento">
          <li
            v-for="e in etapas"
            :key="e"
            :class="{ actual: actual.state === e }"
            :aria-current="actual.state === e ? 'step' : undefined"
          >
            {{ nombresEtapa[e] }}
          </li>
        </ol>

        <p v-if="actual.phase_label" class="fase">
          <strong>{{ actual.phase_label }}</strong> · fase {{ actual.current_phase }} de
          {{ actual.phase_count }}
        </p>
        <p v-if="actual.suspension_reason" class="aviso warning">
          Suspendido: {{ actual.suspension_reason }}
        </p>

        <div v-if="esMedico && actual.allowed_actions.length" class="botones">
          <button
            v-for="a in actual.allowed_actions"
            :key="a"
            type="button"
            class="btn"
            :class="acciones[a].tono"
            :disabled="ocupado"
            @click="ejecutar(a)"
          >
            <AppIcon :name="acciones[a].icon" :size="16" />
            {{ acciones[a].label }}
          </button>
        </div>
        <p v-else-if="actual.is_final" class="nota">
          Este tratamiento terminó: ya no admite cambios.
        </p>

        <h3>Hoy le toca</h3>
        <ul v-if="actual.today.length" class="hoy">
          <li v-for="(p, i) in actual.today" :key="i" :class="p.kind">
            {{ p.label }}
          </li>
        </ul>
        <p v-else class="vacio">
          {{
            actual.state === 'active'
              ? 'Nada programado para hoy en esta fase.'
              : `Un tratamiento ${actual.state_label.toLowerCase()} no tiene agenda.`
          }}
        </p>
      </section>

      <section class="card">
        <header class="card-head">
          <h2>Bitácora <span class="count">{{ actual.events.length }}</span></h2>
        </header>

        <ol class="bitacora">
          <li v-for="(e, i) in [...actual.events].reverse()" :key="i">
            <div class="cabecera">
              <strong>{{ verbos[e.action] ?? e.action }}</strong>
              <small v-if="e.from && e.from !== e.to">{{ nombresEtapa[e.from] }} → {{ nombresEtapa[e.to] }}</small>
              <small v-else-if="e.action === 'advance'">a la fase {{ e.phase }}</small>
            </div>
            <p v-if="e.reason">{{ e.reason }}</p>
            <small>{{ e.actor ?? '—' }} · {{ fecha(e.at) }}</small>
          </li>
        </ol>
      </section>
    </div>
  </div>
</template>

<style scoped>
.nota {
  font-size: 13.5px;
  max-width: 72ch;
}

.fila {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 14px;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 190px;
}

.campo label {
  font-size: 13px;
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

.lista {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 10px;
}

.tratamiento {
  font: inherit;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
  padding: 12px 14px;
  text-align: left;
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 10px;
  background: none;
  cursor: pointer;
}

.tratamiento:hover,
.tratamiento.activo {
  border-color: var(--accent);
}

.tratamiento.activo {
  background: var(--accent-bg);
}

.tratamiento strong {
  color: var(--text-h);
}

.tratamiento small {
  font-size: 12.5px;
}

.etiqueta {
  font-size: 11.5px;
  padding: 2px 9px;
  border-radius: 20px;
  background: var(--code-bg);
}

.etiqueta.active {
  color: var(--ok);
  background: var(--ok-bg);
}

.etiqueta.suspended {
  color: var(--warning);
  background: var(--warning-bg);
}

.etiqueta.cancelled {
  color: var(--danger);
  background: var(--danger-bg);
}

.etiqueta.scheduled {
  color: var(--accent);
  background: var(--accent-bg);
}

.detalle {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
  gap: 16px;
  align-items: start;
}

@media (max-width: 900px) {
  .detalle {
    grid-template-columns: minmax(0, 1fr);
  }
}

.etapas {
  list-style: none;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0 0 14px;
  padding: 0;
}

.etapas li {
  font-size: 12.5px;
  padding: 4px 11px;
  border: 1px solid var(--border);
  border-radius: 20px;
  opacity: 0.6;
}

.etapas li.actual {
  opacity: 1;
  color: #fff;
  border-color: var(--accent);
  background: var(--accent);
}

.fase {
  margin: 0 0 12px;
  font-size: 14px;
}

.fase strong {
  color: var(--text-h);
}

.aviso.warning {
  font-size: 14px;
  padding: 10px 13px;
  border-radius: 8px;
  color: var(--warning);
  background: var(--warning-bg);
}

.botones {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 6px 0 18px;
}

h3 {
  margin: 0 0 8px;
  font-size: 14px;
  color: var(--text-h);
}

.hoy {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin: 0;
  padding: 0;
}

.hoy li {
  padding: 9px 12px;
  font-size: 13.5px;
  color: var(--text-h);
  border: 1px solid var(--border);
  border-left-width: 4px;
  border-radius: 8px;
}

.hoy li.medication {
  border-left-color: var(--accent);
}

.hoy li.procedure {
  border-left-color: var(--warning);
}

.hoy li.education {
  border-left-color: var(--ok);
}

.bitacora {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
}

.bitacora li {
  padding: 0 0 10px;
  border-bottom: 1px solid var(--border);
}

.bitacora .cabecera {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 8px;
}

.bitacora strong {
  color: var(--text-h);
}

.bitacora p {
  margin: 4px 0;
  font-size: 13.5px;
}

.bitacora small {
  font-size: 12px;
}
</style>
