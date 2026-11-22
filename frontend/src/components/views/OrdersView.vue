<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useAuth } from '../../composables/useAuth'
import { useClinicalData } from '../../composables/useClinicalData'
import { useRefresh } from '../../composables/useRefresh'
import { fecha } from '../../utils/format'

/**
 * Órdenes clínicas.
 *
 * Cada orden es un comando en el backend: se guarda, se ejecuta ya o en una
 * fecha (por la cola), y se puede anular. La pantalla sólo arma los
 * parámetros de cada tipo y pinta el historial.
 */
const { user } = useAuth()
const {
  patients,
  protocols,
  cargarPacientes,
  cargarProtocolos,
  cargarTratamientos,
  cargarOrdenes,
  darOrden,
  anularOrden,
} = useClinicalData()
const { register } = useRefresh()

const ordenes = ref([])
const tipos = ref([])
const ventana = ref(24)
const tratamientos = ref([])
const ocupado = ref(false)
const error = ref(null)
const aviso = ref(null)

const nueva = reactive({
  type: 'nursing_task',
  patient_id: '',
  execute_at: '',
  protocol: '',
  treatment_id: '',
  reason: '',
  task: '',
})

const esMedico = computed(() => (user.value?.user?.role ?? user.value?.role) === 'medico')
const activos = computed(() =>
  tratamientos.value.filter((t) => t.patient_id === Number(nueva.patient_id) && t.state === 'active'),
)

const estados = {
  scheduled: { label: 'Programada', clase: 'warning' },
  executed: { label: 'Ejecutada', clase: 'success' },
  undone: { label: 'Anulada', clase: 'denied' },
  cancelled: { label: 'Cancelada', clase: 'denied' },
  failed: { label: 'Falló', clase: 'failure' },
}

function payload() {
  return {
    start_treatment: { protocol: nueva.protocol },
    suspend_treatment: { treatment_id: Number(nueva.treatment_id), reason: nueva.reason },
    nursing_task: { task: nueva.task },
  }[nueva.type]
}

async function cargar() {
  try {
    const respuesta = await cargarOrdenes()
    ordenes.value = respuesta.data
    tipos.value = respuesta.meta.types
    ventana.value = respuesta.meta.undo_window_hours
    tratamientos.value = await cargarTratamientos()
  } catch (e) {
    error.value = e.message
  }
}

async function enviar() {
  ocupado.value = true
  error.value = null
  aviso.value = null

  try {
    const orden = await darOrden({
      type: nueva.type,
      patient_id: Number(nueva.patient_id),
      payload: payload(),
      ...(nueva.execute_at ? { execute_at: new Date(nueva.execute_at).toISOString() } : {}),
    })
    aviso.value =
      orden.status === 'scheduled'
        ? `Orden programada para el ${fecha(orden.execute_at)}. Se ejecutará sola desde la cola.`
        : orden.status === 'failed'
          ? `La orden no se pudo ejecutar: ${orden.error}`
          : 'Orden ejecutada.'
    nueva.task = ''
    nueva.reason = ''
    nueva.execute_at = ''
    await cargar()
  } catch (e) {
    const errores = Object.values(e.errors ?? {}).flat()
    error.value = errores[0] ?? e.message
  } finally {
    ocupado.value = false
  }
}

async function anular(orden) {
  const motivo = window.prompt('Motivo de la anulación:')
  if (!motivo) return

  ocupado.value = true
  error.value = null

  try {
    await anularOrden(orden.id, motivo)
    aviso.value = orden.status === 'scheduled' ? 'Orden cancelada antes de ejecutarse.' : 'Orden anulada: su efecto se revirtió.'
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
    <PatternNote patron="Command">
      Cada orden es un objeto que sabe ejecutarse y deshacerse. Por eso se puede guardar, mandar a
      la cola para una fecha futura y anular si fue un error. El libro de órdenes no sabe qué hace
      cada tipo: sólo llama a «ejecutar» o a «deshacer».
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="aviso" class="aviso" role="status">{{ aviso }}</p>

    <section v-if="esMedico" class="card">
      <header class="card-head">
        <h2>Nueva orden</h2>
        <p class="nota">
          Déjala sin fecha para ejecutarla ya, o ponle fecha y hora para que se ejecute sola. Una
          orden ejecutada se puede anular durante {{ ventana }} horas.
        </p>
      </header>

      <form class="fila" @submit.prevent="enviar">
        <div class="campo">
          <label for="o-tipo">Tipo</label>
          <select id="o-tipo" v-model="nueva.type">
            <option v-for="t in tipos" :key="t.type" :value="t.type">{{ t.label }}</option>
          </select>
        </div>
        <div class="campo">
          <label for="o-pac">Paciente</label>
          <select id="o-pac" v-model="nueva.patient_id" required>
            <option value="" disabled>Elige un paciente</option>
            <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.name }}</option>
          </select>
        </div>

        <div v-if="nueva.type === 'start_treatment'" class="campo">
          <label for="o-prot">Protocolo</label>
          <select id="o-prot" v-model="nueva.protocol" required>
            <option value="" disabled>Elige un protocolo</option>
            <option v-for="p in protocols" :key="p.key" :value="p.key">{{ p.name }}</option>
          </select>
        </div>

        <template v-if="nueva.type === 'suspend_treatment'">
          <div class="campo">
            <label for="o-trat">Tratamiento activo</label>
            <select id="o-trat" v-model="nueva.treatment_id" required>
              <option value="" disabled>
                {{ activos.length ? 'Elige un tratamiento' : 'El paciente no tiene tratamientos activos' }}
              </option>
              <option v-for="t in activos" :key="t.id" :value="t.id">{{ t.protocol.name }}</option>
            </select>
          </div>
          <div class="campo ancho">
            <label for="o-motivo">Motivo</label>
            <input id="o-motivo" v-model="nueva.reason" required minlength="5" placeholder="Potasio 6,1 mEq/L" />
          </div>
        </template>

        <div v-if="nueva.type === 'nursing_task'" class="campo ancho">
          <label for="o-tarea">Tarea</label>
          <input id="o-tarea" v-model="nueva.task" required minlength="5" placeholder="Tomar potasio sérico y creatinina" />
        </div>

        <div class="campo">
          <label for="o-cuando">Ejecutar el (opcional)</label>
          <input id="o-cuando" v-model="nueva.execute_at" type="datetime-local" />
        </div>

        <button type="submit" class="btn" :disabled="ocupado || !nueva.patient_id">
          <AppIcon name="send" :size="16" />
          {{ nueva.execute_at ? 'Programar' : 'Ordenar ahora' }}
        </button>
      </form>
    </section>

    <section class="card">
      <header class="card-head">
        <h2>Historial de órdenes <span class="count">{{ ordenes.length }}</span></h2>
      </header>

      <p v-if="!ordenes.length" class="vacio">Aún no hay órdenes.</p>

      <ul v-else class="ordenes">
        <li v-for="o in ordenes" :key="o.id" :class="o.status">
          <div class="cabecera">
            <span class="estado" :class="estados[o.status]?.clase">{{ estados[o.status]?.label ?? o.status }}</span>
            <strong>{{ o.description }}</strong>
          </div>
          <p>
            {{ o.patient_name }} · ordenó {{ o.ordered_by }} el {{ fecha(o.created_at) }}
            <template v-if="o.status === 'scheduled'"> · se ejecutará el {{ fecha(o.execute_at) }}</template>
          </p>
          <p v-if="o.undo_reason" class="motivo">
            {{ o.status === 'cancelled' ? 'Cancelada' : 'Anulada' }} por {{ o.undone_by }}: {{ o.undo_reason }}
          </p>
          <p v-if="o.error" class="motivo">{{ o.error }}</p>
          <button
            v-if="esMedico && o.can_undo"
            type="button"
            class="btn ghost pequeno"
            :disabled="ocupado"
            @click="anular(o)"
          >
            <AppIcon name="undo" :size="15" />
            {{ o.status === 'scheduled' ? 'Cancelar' : 'Anular' }}
          </button>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.nota {
  font-size: 13.5px;
  max-width: 72ch;
}

.aviso {
  font-size: 14.5px;
  padding: 11px 14px;
  border-radius: 8px;
  color: var(--ok);
  background: var(--ok-bg);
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

.campo.ancho {
  flex: 1 1 280px;
}

.campo label {
  font-size: 13px;
}

.ordenes {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
}

.ordenes li {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 5px;
  padding: 12px 14px;
  border: 1px solid var(--border);
  border-left-width: 4px;
  border-left-color: var(--ok);
  border-radius: 10px;
}

.ordenes li.scheduled {
  border-left-color: var(--warning);
}

.ordenes li.undone,
.ordenes li.cancelled {
  border-left-color: var(--border);
  opacity: 0.75;
}

.ordenes li.failed {
  border-left-color: var(--danger);
}

.cabecera {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.cabecera strong {
  font-weight: 500;
  color: var(--text-h);
}

.ordenes p {
  margin: 0;
  font-size: 13px;
}

.motivo {
  font-style: italic;
}
</style>
