<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useClinicalData } from '../../composables/useClinicalData'
import { useNavigation } from '../../composables/useNavigation'
import { fecha, tiposAtencion } from '../../utils/format'

/**
 * Borradores de notas de atención.
 *
 * La vista nunca guarda versiones por su cuenta ni sabe deshacer: pide al
 * backend «guarda», «deshaz», «rehaz» o «vuelve a la versión N» y pinta el
 * borrador que le devuelve. El historial lo lleva el cuidador del servidor, y
 * lo que llega de cada versión es sólo su etiqueta, nunca su contenido.
 */
const {
  patients,
  templates,
  cargarPacientes,
  cargarPlantillas,
  cargarBorradores,
  abrirBorradorNota,
  crearBorradorNota,
  editarBorradorNota,
  deshacerBorrador,
  rehacerBorrador,
  restaurarVersionBorrador,
  finalizarBorrador,
} = useClinicalData()
const { go } = useNavigation()

const lista = ref([])
const borrador = ref(null)
const ocupado = ref(false)
const error = ref(null)
const faltantes = ref([])
const aviso = ref(null)

const nuevo = reactive({ patient_id: '', encounter_type: 'outpatient_control', template: '' })

// Copia editable del contenido. Se compara con el borrador para enviar sólo lo
// que cambió: así cada versión dice exactamente qué se tocó.
const TEXTOS = [
  'professional_license',
  'chief_complaint',
  'present_illness',
  'history',
  'physical_exam',
  'treatment_plan',
  'triage',
  'channel',
  'follow_up_at',
]
const campos = reactive({})
const diagnosticos = ref([])

const nombres = {
  encounter_type: 'tipo de atención',
  patient_id: 'paciente',
  professional_license: 'registro profesional',
  chief_complaint: 'motivo de consulta',
  present_illness: 'enfermedad actual',
  history: 'antecedentes',
  physical_exam: 'examen físico',
  diagnoses: 'diagnósticos',
  treatment_plan: 'plan de manejo',
  prescriptions: 'fórmula',
  triage: 'triaje',
  consent: 'consentimiento',
  channel: 'canal',
  follow_up_at: 'control',
  program: 'programa',
}

const estados = { active: 'vigente', undone: 'deshecha', discarded: 'descartada' }

const tipo = computed(() => borrador.value?.content?.encounter_type ?? borrador.value?.encounter_type)
const abierto = computed(() => borrador.value && !borrador.value.finalized_at)

const cambios = computed(() => {
  if (!borrador.value) return {}
  const actual = borrador.value.content ?? {}
  const diff = {}

  for (const campo of TEXTOS) {
    const nuevoValor = (campos[campo] ?? '').toString().trim()
    if (nuevoValor !== (actual[campo] ?? '').toString()) diff[campo] = nuevoValor || null
  }

  const limpios = diagnosticos.value
    .filter((d) => d.code.trim() && d.description.trim())
    .map((d) => ({ code: d.code.trim().toUpperCase(), description: d.description.trim() }))
  const previos = (actual.diagnoses ?? []).map((d) => ({ code: d.code, description: d.description }))
  if (JSON.stringify(limpios) !== JSON.stringify(previos)) diff.diagnoses = limpios

  if (tipo.value === 'teleconsultation' && !!campos.consent !== !!actual.consent) {
    diff.consent = !!campos.consent
  }

  return diff
})

const hayCambios = computed(() => Object.keys(cambios.value).length > 0)

function cargarEnFormulario(data) {
  borrador.value = data
  const c = data.content ?? {}

  for (const campo of TEXTOS) campos[campo] = c[campo] ?? ''
  campos.consent = !!c.consent
  diagnosticos.value = (c.diagnoses ?? []).map((d) => ({ code: d.code, description: d.description }))
  if (!diagnosticos.value.length) diagnosticos.value.push({ code: '', description: '' })
}

async function ejecutar(accion, mensaje = null) {
  ocupado.value = true
  error.value = null
  faltantes.value = []
  aviso.value = null

  try {
    const data = await accion()
    if (mensaje) aviso.value = mensaje
    return data
  } catch (e) {
    error.value = e.errors?.history?.[0] ?? e.message
    faltantes.value = Object.entries(e.errors ?? {})
      .filter(([campo]) => campo !== 'history')
      .map(([campo, mensajes]) => `${nombres[campo.split('.')[0]] ?? campo}: ${mensajes[0]}`)
    return null
  } finally {
    ocupado.value = false
  }
}

async function refrescarLista() {
  lista.value = (await ejecutar(cargarBorradores)) ?? lista.value
}

async function abrir(id) {
  const data = await ejecutar(() => abrirBorradorNota(id))
  if (data) cargarEnFormulario(data)
}

async function crear() {
  const data = await ejecutar(() =>
    crearBorradorNota({
      encounter_type: nuevo.encounter_type,
      ...(nuevo.patient_id ? { patient_id: Number(nuevo.patient_id) } : {}),
      ...(nuevo.template ? { template: nuevo.template } : {}),
    }),
  )
  if (!data) return
  cargarEnFormulario(data)
  await refrescarLista()
}

async function guardar() {
  if (!hayCambios.value) return
  const data = await ejecutar(() => editarBorradorNota(borrador.value.id, cambios.value), 'Versión guardada.')
  if (data) {
    cargarEnFormulario(data)
    await refrescarLista()
  }
}

async function deshacer() {
  const data = await ejecutar(() => deshacerBorrador(borrador.value.id))
  if (data) cargarEnFormulario(data)
}

async function rehacer() {
  const data = await ejecutar(() => rehacerBorrador(borrador.value.id))
  if (data) cargarEnFormulario(data)
}

async function restaurar(numero) {
  const data = await ejecutar(
    () => restaurarVersionBorrador(borrador.value.id, numero),
    `Se recuperó la versión ${numero}. Quedó guardada como una versión nueva.`,
  )
  if (data) cargarEnFormulario(data)
}

async function finalizar() {
  if (hayCambios.value) await guardar()
  const data = await ejecutar(
    () => finalizarBorrador(borrador.value.id),
    'Nota registrada en la historia clínica.',
  )
  if (data) {
    cargarEnFormulario(data.draft)
    await refrescarLista()
  }
}

function etiquetaCampos(lista) {
  return lista.map((c) => nombres[c] ?? c).join(', ')
}

onMounted(async () => {
  await Promise.all([cargarPacientes(), cargarPlantillas(), refrescarLista()])
  if (lista.value.length) await abrir(lista.value[0].id)
})
</script>

<template>
  <div class="vista">
    <PatternNote patron="Memento">
      Cada vez que guardas, el borrador se fotografía a sí mismo y entrega la foto sellada. El
      historial la guarda sin poder leerla: sólo ve la etiqueta y qué campos cambiaron. Deshacer,
      rehacer o volver a una versión es pedirle al borrador que se restaure desde una foto, y
      ninguna versión se borra nunca.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <div v-if="faltantes.length" class="error" role="alert">
      Para registrar la nota falta:
      <ul>
        <li v-for="f in faltantes" :key="f">{{ f }}</li>
      </ul>
    </div>
    <p v-if="aviso" class="aviso" role="status">{{ aviso }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Empezar un borrador</h2>
        <p class="nota">
          Un borrador no forma parte de la historia clínica hasta que lo registras. Si partes de una
          plantilla, su copia es la versión 1.
        </p>
      </header>

      <form class="fila" @submit.prevent="crear">
        <div class="campo">
          <label for="b-pac">Paciente</label>
          <select id="b-pac" v-model="nuevo.patient_id" required>
            <option value="" disabled>Elige un paciente</option>
            <option v-for="p in patients" :key="p.id" :value="p.id">
              {{ p.name }}{{ p.review_required ? ' · requiere revisión' : '' }}
            </option>
          </select>
        </div>
        <div class="campo">
          <label for="b-tipo">Tipo de atención</label>
          <select id="b-tipo" v-model="nuevo.encounter_type">
            <option v-for="(label, valor) in tiposAtencion" :key="valor" :value="valor">{{ label }}</option>
          </select>
        </div>
        <div class="campo">
          <label for="b-plantilla">Plantilla (opcional)</label>
          <select id="b-plantilla" v-model="nuevo.template">
            <option value="">Sin plantilla</option>
            <option v-for="t in templates" :key="t.key" :value="t.key">{{ t.name }}</option>
          </select>
        </div>
        <button type="submit" class="btn" :disabled="ocupado || !nuevo.patient_id">
          <AppIcon name="plus" :size="17" />
          Crear borrador
        </button>
      </form>

      <div v-if="lista.length" class="abiertos">
        <span class="rotulo">Tus borradores abiertos</span>
        <button
          v-for="b in lista"
          :key="b.id"
          type="button"
          class="chip"
          :aria-pressed="borrador?.id === b.id"
          @click="abrir(b.id)"
        >
          {{ b.patient_name ?? 'Sin paciente' }} · {{ b.chief_complaint ?? tiposAtencion[b.encounter_type] }}
          <small>{{ b.versions }} v.</small>
        </button>
      </div>
    </section>

    <div v-if="borrador" class="editor">
      <section class="card">
        <header class="card-head">
          <h2>
            {{ tiposAtencion[tipo] ?? 'Borrador' }}
            <span class="count">v{{ borrador.current_version }}</span>
          </h2>
          <div class="acciones">
            <button
              type="button"
              class="icon-btn"
              title="Deshacer"
              aria-label="Deshacer"
              :disabled="ocupado || !borrador.can_undo || hayCambios"
              @click="deshacer"
            >
              <AppIcon name="undo" :size="18" />
            </button>
            <button
              type="button"
              class="icon-btn"
              title="Rehacer"
              aria-label="Rehacer"
              :disabled="ocupado || !borrador.can_redo || hayCambios"
              @click="rehacer"
            >
              <AppIcon name="redo" :size="18" />
            </button>
          </div>
          <p v-if="borrador.finalized_at" class="nota">
            Registrado en la historia clínica el {{ fecha(borrador.finalized_at) }}. Ya no se puede
            modificar.
            <button type="button" class="enlace" @click="go('encounters')">Ver consultas</button>
          </p>
          <p v-else-if="hayCambios" class="nota">
            Cambios sin guardar en: {{ etiquetaCampos(Object.keys(cambios)) }}. Guárdalos para poder
            deshacerlos después.
          </p>
        </header>

        <fieldset class="formulario" :disabled="!abierto || ocupado">
          <div class="campo">
            <label for="d-rm">Registro profesional</label>
            <input id="d-rm" v-model="campos.professional_license" placeholder="RM-12345" />
          </div>
          <div class="campo">
            <label for="d-control">Fecha de control</label>
            <input id="d-control" v-model="campos.follow_up_at" type="date" />
          </div>
          <div v-if="tipo === 'emergency'" class="campo">
            <label for="d-triage">Triaje</label>
            <select id="d-triage" v-model="campos.triage">
              <option value="">Sin clasificar</option>
              <option v-for="n in ['I', 'II', 'III', 'IV', 'V']" :key="n" :value="n">{{ n }}</option>
            </select>
          </div>
          <template v-if="tipo === 'teleconsultation'">
            <div class="campo">
              <label for="d-canal">Canal</label>
              <input id="d-canal" v-model="campos.channel" placeholder="Videollamada" />
            </div>
            <div class="campo checkbox">
              <label for="d-consent">Consentimiento de telesalud</label>
              <input id="d-consent" v-model="campos.consent" type="checkbox" />
            </div>
          </template>

          <div class="campo ancho">
            <label for="d-motivo">Motivo de consulta</label>
            <input id="d-motivo" v-model="campos.chief_complaint" />
          </div>
          <div class="campo ancho">
            <label for="d-ea">Enfermedad actual</label>
            <textarea id="d-ea" v-model="campos.present_illness" rows="3" />
          </div>
          <div class="campo ancho">
            <label for="d-ant">Antecedentes</label>
            <textarea id="d-ant" v-model="campos.history" rows="2" />
          </div>
          <div v-if="tipo !== 'teleconsultation'" class="campo ancho">
            <label for="d-ef">Examen físico</label>
            <textarea id="d-ef" v-model="campos.physical_exam" rows="2" />
          </div>

          <div class="campo ancho">
            <span class="rotulo">Diagnósticos (CIE-10)</span>
            <div v-for="(d, i) in diagnosticos" :key="i" class="diagnostico">
              <input v-model="d.code" aria-label="Código CIE-10" placeholder="I10" class="codigo" />
              <input v-model="d.description" aria-label="Descripción" placeholder="Hipertensión esencial" />
              <button
                type="button"
                class="icon-btn"
                aria-label="Quitar diagnóstico"
                @click="diagnosticos.splice(i, 1)"
              >
                ×
              </button>
            </div>
            <button
              type="button"
              class="btn ghost pequeno"
              @click="diagnosticos.push({ code: '', description: '' })"
            >
              Añadir diagnóstico
            </button>
          </div>

          <div class="campo ancho">
            <label for="d-plan">Plan de manejo</label>
            <textarea id="d-plan" v-model="campos.treatment_plan" rows="2" />
          </div>

          <p v-if="borrador.content?.prescriptions?.length" class="formula">
            Fórmula de la plantilla:
            {{ borrador.content.prescriptions.map((p) => `${p.active_ingredient} ${p.dose}`).join(' · ') }}
          </p>
        </fieldset>

        <div v-if="abierto" class="botones">
          <button type="button" class="btn ghost" :disabled="ocupado || !hayCambios" @click="guardar">
            Guardar versión
          </button>
          <button type="button" class="btn" :disabled="ocupado" @click="finalizar">
            <AppIcon name="note" :size="17" />
            Registrar en la historia
          </button>
        </div>
      </section>

      <section class="card">
        <header class="card-head">
          <h2>Versiones <span class="count">{{ borrador.versions.length }}</span></h2>
          <p class="nota">
            Sólo se ve qué cambió en cada una, no su contenido. Las deshechas y descartadas siguen
            aquí y se pueden recuperar.
          </p>
        </header>

        <ol class="versiones" reversed>
          <li
            v-for="v in [...borrador.versions].reverse()"
            :key="v.number"
            :class="[v.status, { actual: v.current }]"
          >
            <div class="cabecera">
              <strong>v{{ v.number }}</strong>
              <span class="estado" :class="v.current ? 'success' : v.status === 'active' ? '' : 'denied'">
                {{ v.current ? 'actual' : estados[v.status] }}
              </span>
            </div>
            <p>{{ v.label }}</p>
            <small>{{ fecha(v.created_at) }}</small>
            <button
              v-if="abierto && !v.current"
              type="button"
              class="btn ghost pequeno"
              :disabled="ocupado || hayCambios"
              @click="restaurar(v.number)"
            >
              Volver a esta versión
            </button>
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

.aviso {
  font-size: 14.5px;
  padding: 11px 14px;
  border-radius: 8px;
  color: var(--ok);
  background: var(--ok-bg);
}

.error ul {
  margin: 6px 0 0;
  padding-left: 20px;
}

.fila,
.formulario {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 14px;
}

.formulario {
  border: none;
  margin: 0;
  padding: 0;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 170px;
}

.campo label,
.rotulo {
  font-size: 13px;
}

.campo.ancho {
  flex-basis: 100%;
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

.card textarea {
  font: inherit;
  font-size: 14.5px;
  padding: 9px 11px;
  border: 1px solid var(--border);
  border-radius: 8px;
  color: var(--text-h);
  background: var(--bg);
  resize: vertical;
}

.card textarea:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 1px;
}

.diagnostico {
  display: flex;
  gap: 8px;
}

.diagnostico input {
  flex: 1;
  min-width: 0;
}

.diagnostico .codigo {
  flex: none;
  width: 90px;
  font-family: var(--mono);
}

.formula {
  flex-basis: 100%;
  margin: 0;
  font-size: 13.5px;
}

.abiertos {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin-top: 18px;
  padding-top: 14px;
  border-top: 1px solid var(--border);
}

.abiertos .rotulo {
  flex-basis: 100%;
}

.chip {
  font: inherit;
  font-size: 13px;
  padding: 5px 11px;
  border: 1px solid var(--border);
  border-radius: 20px;
  color: var(--text-h);
  background: none;
  cursor: pointer;
}

.chip[aria-pressed='true'] {
  color: var(--accent);
  border-color: var(--accent);
  background: var(--accent-bg);
}

.chip small {
  font-family: var(--mono);
  opacity: 0.75;
}

.editor {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
  gap: 16px;
  align-items: start;
}

@media (max-width: 900px) {
  .editor {
    grid-template-columns: minmax(0, 1fr);
  }
}

.acciones {
  display: flex;
  gap: 6px;
}

.enlace {
  font: inherit;
  padding: 0;
  border: none;
  color: var(--accent);
  background: none;
  text-decoration: underline;
  cursor: pointer;
}

.botones {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 18px;
}

.versiones {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
}

.versiones li {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: 10px;
}

.versiones li.actual {
  border-color: var(--accent);
  background: var(--accent-bg);
}

.versiones li.undone,
.versiones li.discarded {
  opacity: 0.7;
  border-style: dashed;
}

.versiones .cabecera {
  display: flex;
  align-items: center;
  gap: 8px;
}

.versiones strong {
  font-family: var(--mono);
  color: var(--text-h);
}

.versiones p {
  margin: 0;
  font-size: 13.5px;
  color: var(--text-h);
}

.versiones small {
  font-size: 12px;
}
</style>
