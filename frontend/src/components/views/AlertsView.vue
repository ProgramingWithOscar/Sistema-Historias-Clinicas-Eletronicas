<script setup>
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useAuth } from '../../composables/useAuth'
import { useClinicalData } from '../../composables/useClinicalData'
import { useRefresh } from '../../composables/useRefresh'
import { fecha } from '../../utils/format'

/**
 * Bandeja de alertas del rol conectado.
 *
 * La pantalla no decide nada: muestra lo que el mediador del backend dirigió
 * a este rol y permite atenderlo. Si con eso el paciente se queda sin alertas
 * pendientes, es el mediador el que retira la marca del expediente.
 */
const { user } = useAuth()
const { cargarAlertas, atenderAlerta } = useClinicalData()
const { register } = useRefresh()

const alertas = ref([])
const meta = ref(null)
const estado = ref('pending')
const cargando = ref(false)
const atendiendo = ref(null)
const error = ref(null)
const aviso = ref(null)

const roles = { medico: 'médico', enfermero: 'enfermería', administrativo: 'administrativo' }
const rol = computed(() => roles[meta.value?.role ?? user.value?.role] ?? 'tu rol')

async function cargar() {
  cargando.value = true
  error.value = null

  try {
    const respuesta = await cargarAlertas(estado.value)
    alertas.value = respuesta.data
    meta.value = respuesta.meta
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}

async function atender(alerta) {
  atendiendo.value = alerta.id
  aviso.value = null

  try {
    const actualizada = await atenderAlerta(alerta.id)
    await cargar()

    aviso.value = actualizada.record_flagged
      ? `Alerta atendida. El expediente de ${alerta.patient_name} sigue marcado: quedan alertas pendientes.`
      : `Alerta atendida. El expediente de ${alerta.patient_name} ya no requiere revisión.`
  } catch (e) {
    error.value = e.message
  } finally {
    atendiendo.value = null
  }
}

function cambiarEstado(valor) {
  estado.value = valor
  cargar()
}

const origen = { vital_signs: 'Signos vitales', medications: 'Medicación' }

register(cargar)
onMounted(cargar)
</script>

<template>
  <div class="vista">
    <PatternNote patron="Mediator">
      El monitor de signos vitales, el de medicación, el notificador del equipo y la marca del
      expediente no se conocen entre sí: todos hablan con un mediador. Él decide, por ejemplo, que
      una glucosa crítica en un paciente con glibenclamida no sólo avisa a enfermería, sino que se
      escala al médico. Y cuando se atiende la última alerta del paciente, él retira la marca.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="aviso" class="aviso" role="status">{{ aviso }}</p>

    <section class="card">
      <header class="card-head">
        <h2>
          Alertas para {{ rol }}
          <span v-if="meta?.pending" class="count">{{ meta.pending }}</span>
        </h2>
        <div class="segmentos" role="group" aria-label="Qué alertas ver">
          <button
            type="button"
            class="btn ghost pequeno"
            :aria-pressed="estado === 'pending'"
            @click="cambiarEstado('pending')"
          >
            Pendientes
          </button>
          <button
            type="button"
            class="btn ghost pequeno"
            :aria-pressed="estado === 'all'"
            @click="cambiarEstado('all')"
          >
            Todas
          </button>
        </div>
        <p class="nota">
          Llegan solas: al registrar una lectura crítica de un dispositivo o una fórmula con una
          interacción grave. Cada alerta va a un rol, y la atiende cualquiera de ese rol.
          <template v-if="meta?.flagged_patients">
            Hay <strong>{{ meta.flagged_patients }}</strong>
            {{ meta.flagged_patients === 1 ? 'paciente' : 'pacientes' }} con el expediente marcado
            para revisión.
          </template>
        </p>
      </header>

      <p v-if="cargando && !alertas.length" class="vacio">Cargando...</p>

      <p v-else-if="!alertas.length" class="vacio">
        {{ estado === 'pending' ? 'No hay alertas pendientes para tu rol.' : 'Aún no hay alertas para tu rol.' }}
      </p>

      <ul v-else class="alertas">
        <li
          v-for="a in alertas"
          :key="a.id"
          :class="[a.priority, { atendida: a.acknowledged_at }]"
        >
          <div class="cabecera">
            <span class="estado" :class="a.acknowledged_at ? 'success' : 'critical'">
              {{ a.acknowledged_at ? 'Atendida' : a.priority === 'urgente' ? 'Urgente' : 'Alta' }}
            </span>
            <span class="origen">{{ origen[a.source] ?? a.source }}</span>
            <span v-if="a.escalated" class="escalada">Escalada al médico</span>
          </div>

          <strong class="titulo">{{ a.title }}</strong>

          <p class="paciente">
            {{ a.patient_name }}
            <template v-if="a.record_flagged"> · expediente marcado para revisión</template>
          </p>

          <p v-if="a.detail?.related_medications?.length" class="detalle">
            Toma actualmente: {{ a.detail.related_medications.join(', ') }}.
          </p>
          <p v-else-if="a.detail?.description" class="detalle">{{ a.detail.description }}</p>

          <div class="pie">
            <small>
              {{ fecha(a.created_at) }}
              <template v-if="a.acknowledged_at">
                · atendida por {{ a.acknowledged_by }} el {{ fecha(a.acknowledged_at) }}
              </template>
            </small>
            <button
              v-if="!a.acknowledged_at"
              type="button"
              class="btn pequeno"
              :disabled="atendiendo === a.id"
              @click="atender(a)"
            >
              <AppIcon name="shield" :size="15" />
              {{ atendiendo === a.id ? 'Guardando...' : 'Marcar como atendida' }}
            </button>
          </div>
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

.segmentos {
  display: flex;
  gap: 6px;
}

.segmentos .btn[aria-pressed='true'] {
  color: var(--accent);
  border-color: var(--accent);
  background: var(--accent-bg);
}

.aviso {
  font-size: 14.5px;
  padding: 11px 14px;
  border-radius: 8px;
  color: var(--ok);
  background: var(--ok-bg);
}

.alertas {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
}

.alertas li {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 13px 15px;
  border: 1px solid var(--border);
  border-left-width: 4px;
  border-left-color: var(--danger);
  border-radius: 10px;
}

.alertas li.alta {
  border-left-color: var(--warning);
}

.alertas li.atendida {
  border-left-color: var(--ok);
  opacity: 0.8;
}

.cabecera {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.origen,
.escalada {
  font-size: 12px;
  padding: 3px 9px;
  border-radius: 20px;
  background: var(--code-bg);
}

.escalada {
  color: var(--accent);
  background: var(--accent-bg);
}

.titulo {
  font-weight: 500;
  color: var(--text-h);
}

.paciente,
.detalle {
  margin: 0;
  font-size: 13.5px;
}

.pie {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-top: 4px;
}

.pie small {
  font-size: 12.5px;
}
</style>
