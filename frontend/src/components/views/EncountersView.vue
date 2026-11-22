<script setup>
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useClinicalData } from '../../composables/useClinicalData'
import { useNavigation } from '../../composables/useNavigation'
import { useRefresh } from '../../composables/useRefresh'
import { fecha, tiposAtencion } from '../../utils/format'

/**
 * Historial de consultas.
 *
 * Esta pantalla sólo consulta: documentar una atención se hace en «Atender
 * paciente», que es el único formulario. Antes había dos que hacían casi lo
 * mismo y fueron divergiendo, y cada campo que faltaba había que arreglarlo
 * por duplicado.
 */
const { encounters, error, cargarAtenciones, guardarPlantilla } = useClinicalData()
const { go } = useNavigation()
const { register } = useRefresh()

const filtro = ref('')
const abierta = ref(null)
const guardando = ref(null)
const aviso = ref(null)

const visibles = computed(() =>
  filtro.value ? encounters.value.filter((e) => e.type === filtro.value) : encounters.value,
)

/** Convierte una nota ya registrada en plantilla reutilizable. */
async function guardarComoPlantilla(encuentro) {
  const nombre = window.prompt('Nombre de la plantilla:', encuentro.chief_complaint)
  if (!nombre) return

  const clave = nombre
    .toLowerCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, 60)

  guardando.value = encuentro.id
  aviso.value = null

  try {
    await guardarPlantilla({ encounterId: encuentro.id, key: clave, name: nombre })
    aviso.value = {
      tono: 'success',
      texto: `Plantilla «${nombre}» guardada sin los datos del paciente.`,
    }
  } catch (e) {
    aviso.value = { tono: 'failure', texto: e.errors?.key?.[0] ?? e.message }
  } finally {
    guardando.value = null
  }
}

register(cargarAtenciones)
onMounted(cargarAtenciones)
</script>

<template>
  <div class="vista">
    <PatternNote patron="Builder + Prototype">
      Cada nota de esta lista se armó paso a paso y sólo quedó registrada porque cumplía el
      contenido mínimo que exige la ley: si faltaba algo, nunca llegó a existir. Y cualquiera de
      ellas puede convertirse en plantilla, copiando su estructura pero descartando el relato del
      paciente que la originó.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Consultas registradas <span class="count">{{ visibles.length }}</span></h2>
        <button type="button" class="btn" @click="go('care')">
          <AppIcon name="heart" :size="17" />
          Atender a un paciente
        </button>
        <div class="filtros">
          <button type="button" class="chip" :class="{ activo: filtro === '' }" @click="filtro = ''">
            Todas
          </button>
          <button
            v-for="(nombre, id) in tiposAtencion"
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

      <p v-if="aviso" class="aviso" :class="aviso.tono" role="status">{{ aviso.texto }}</p>

      <div class="scroll">
        <table>
          <thead>
            <tr>
              <th>Tipo</th>
              <th>Motivo</th>
              <th>Diagnóstico principal</th>
              <th>Triaje</th>
              <th>Atención</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <template v-for="e in visibles" :key="e.id">
              <tr>
                <td>{{ e.type_label }}</td>
                <td>{{ e.chief_complaint }}</td>
                <td><code>{{ e.diagnoses[0]?.code }}</code> {{ e.diagnoses[0]?.description }}</td>
                <td>{{ e.triage ?? '—' }}</td>
                <td>{{ fecha(e.attended_at) }}</td>
                <td class="acciones-fila">
                  <button
                    type="button"
                    class="btn ghost pequeno"
                    @click="abierta = abierta === e.id ? null : e.id"
                  >
                    {{ abierta === e.id ? 'Cerrar' : 'Ver nota' }}
                  </button>
                  <button
                    type="button"
                    class="btn ghost pequeno"
                    :disabled="guardando === e.id"
                    title="Copia la estructura de esta nota sin los datos del paciente"
                    @click="guardarComoPlantilla(e)"
                  >
                    {{ guardando === e.id ? 'Guardando…' : 'Guardar plantilla' }}
                  </button>
                </td>
              </tr>

              <tr v-if="abierta === e.id">
                <td colspan="6" class="detalle">
                  <dl>
                    <dt>Enfermedad actual</dt>
                    <dd>{{ e.present_illness }}</dd>

                    <template v-if="e.history">
                      <dt>Antecedentes</dt>
                      <dd>{{ e.history }}</dd>
                    </template>

                    <template v-if="e.physical_exam">
                      <dt>Examen físico</dt>
                      <dd>{{ e.physical_exam }}</dd>
                    </template>

                    <template v-if="e.vital_signs.length">
                      <dt>Signos vitales</dt>
                      <dd>
                        <span
                          v-for="(v, i) in e.vital_signs"
                          :key="i"
                          class="estado"
                          :class="v.severity"
                        >
                          {{ v.display }}: {{ v.value }} {{ v.unit }}
                        </span>
                      </dd>
                    </template>

                    <dt>Plan de manejo</dt>
                    <dd>{{ e.treatment_plan }}</dd>

                    <template v-if="e.prescriptions.length">
                      <dt>Fórmula</dt>
                      <dd>
                        <span v-for="(p, i) in e.prescriptions" :key="i">
                          {{ p.active_ingredient }} {{ p.dose }} {{ p.frequency }}
                          ({{ p.duration_days }} días)
                        </span>
                      </dd>
                    </template>

                    <dt>Profesional</dt>
                    <dd>Registro {{ e.professional_license }}</dd>
                  </dl>
                </td>
              </tr>
            </template>

            <tr v-if="!visibles.length">
              <td colspan="6" class="vacio">
                {{
                  filtro
                    ? 'No hay consultas de este tipo.'
                    : 'Aún no hay consultas registradas.'
                }}
                <button type="button" class="btn ghost pequeno" @click="go('care')">
                  Atender a un paciente
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>

<style scoped>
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

.acciones-fila {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.detalle {
  background: var(--code-bg);
}

.detalle dl {
  display: grid;
  grid-template-columns: minmax(140px, auto) 1fr;
  gap: 6px 16px;
  margin: 0;
  padding: 6px 0;
}

.detalle dt {
  font-size: 12.5px;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  opacity: 0.7;
}

.detalle dd {
  margin: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.aviso {
  margin-bottom: 16px;
  font-size: 14.5px;
  padding: 11px 14px;
  border-radius: 8px;
  color: var(--ok);
  background: var(--ok-bg);
}

.aviso.failure {
  color: var(--danger);
  background: var(--danger-bg);
}

.vacio .btn {
  margin-left: 10px;
}
</style>
