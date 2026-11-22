<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import Cie10Picker from '../ui/Cie10Picker.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useClinicalData } from '../../composables/useClinicalData'

const {
  templates,
  encounterTypes,
  protocols,
  patients,
  readings,
  standards,
  seals,
  error,
  cargarPlantillas,
  cargarTiposAtencion,
  cargarProtocolos,
  cargarPacientes,
  cargarLecturas,
  registrarLectura,
  cargarEstandares,
  cargarSellos,
  cargarBorrador,
  atenderPaciente,
} = useClinicalData()

const paciente = ref('')
const tipo = ref('outpatient_control')
const campos = reactive({
  professional_license: 'RM-12345',
  present_illness: '',
  // Control ambulatorio
  history: '',
  follow_up_at: '',
  // Urgencias
  triage: '',
  physical_exam: '',
  service: '',
  // Teleconsulta
  consent: false,
  channel: '',
  // Contenido mínimo de la historia (Res. 1995 de 1999)
  chief_complaint: '',
  treatment_plan: '',
})

const diagnosticos = ref([{ code: '', description: '' }])

const receta = ref([])

function agregarMedicamento() {
  receta.value.push({ active_ingredient: '', dose: '', frequency: '', duration_days: 30 })
}

function quitarMedicamento(i) {
  receta.value.splice(i, 1)
}

const recetaValida = computed(() =>
  receta.value.filter((m) => m.active_ingredient && m.dose && m.frequency),
)

/**
 * Registro de signos vitales sin salir de la consulta.
 *
 * Una urgencia exige signos vitales, y mandar al profesional a otra pantalla a
 * mitad de la nota es la clase de cosa que hace que un sistema se sienta
 * burocrático. Se toma la medición aquí y se sigue.
 */
const equipos = {
  sphygmomanometer: {
    nombre: 'Tensiómetro',
    campos: [
      { name: 'systolic', label: 'Sistólica', min: 50, max: 300 },
      { name: 'diastolic', label: 'Diastólica', min: 20, max: 200 },
      { name: 'pulse', label: 'Pulso', min: 20, max: 250 },
    ],
  },
  glucometer: {
    nombre: 'Glucómetro',
    campos: [{ name: 'mg_dl', label: 'Glucemia (mg/dL)', min: 10, max: 900 }],
  },
  pulse_oximeter: {
    nombre: 'Oxímetro',
    campos: [
      { name: 'spo2', label: 'SpO₂ (%)', min: 50, max: 100 },
      { name: 'pulse', label: 'Pulso', min: 20, max: 250 },
    ],
  },
}

const equipo = ref('sphygmomanometer')
const medicion = reactive({})
const midiendo = ref(false)
const avisoMedicion = ref(null)

async function tomarSignos() {
  midiendo.value = true
  avisoMedicion.value = null

  const valores = Object.fromEntries(
    Object.entries(medicion).filter(([, v]) => v !== '' && v !== undefined),
  )

  try {
    const lectura = await registrarLectura(equipo.value, valores, paciente.value)
    avisoMedicion.value = {
      tono: lectura.requires_attention ? 'alerta' : 'ok',
      texto: `${lectura.display}: ${lectura.value} ${lectura.unit} — ${lectura.severity_label}`,
    }
    Object.keys(medicion).forEach((k) => delete medicion[k])
  } catch (e) {
    avisoMedicion.value = { tono: 'alerta', texto: e.errors?.payload?.[0] ?? e.message }
  } finally {
    midiendo.value = false
  }
}

const plantilla = ref('')
const protocolo = ref('')
const exportar = ref('')
const sellosElegidos = ref([])

const enviando = ref(false)
const resultado = ref(null)
const fieldErrors = ref({})
const aviso = ref(null)

/**
 * Al elegir plantilla se vuelca su contenido en el formulario.
 *
 * Es la copia del prototipo hecha visible: el profesional ve lo que va a
 * quedar en la historia y puede ajustarlo antes de registrar, en vez de
 * enviarlo a ciegas y descubrir después qué puso la plantilla.
 */
async function aplicarPlantilla() {
  if (!plantilla.value) return

  try {
    // El borrador lo clona el servidor: el catálogo queda intacto por mucho
    // que aquí se edite lo que llegó.
    const borrador = await cargarBorrador(plantilla.value)

    campos.chief_complaint = borrador.chief_complaint ?? ''
    campos.treatment_plan = borrador.treatment_plan ?? ''
    if (borrador.follow_up_at) campos.follow_up_at = borrador.follow_up_at

    diagnosticos.value = (borrador.diagnoses ?? []).map((d) => ({
      code: d.code,
      description: d.description,
    }))

    if (!diagnosticos.value.length) diagnosticos.value = [{ code: '', description: '' }]

    receta.value = (borrador.prescriptions ?? []).map((m) => ({ ...m }))
  } catch (e) {
    aviso.value = { tono: 'failure', texto: e.message }
  }
}

function agregarDiagnostico() {
  diagnosticos.value.push({ code: '', description: '' })
}

function quitarDiagnostico(i) {
  diagnosticos.value.splice(i, 1)
}

const diagnosticosValidos = computed(() =>
  diagnosticos.value.filter((d) => d.code && d.description),
)

const plantillasDelTipo = computed(() =>
  templates.value.filter((t) => t.encounter_type === tipo.value),
)

/** Mínimo del calendario: el backend exige que la cita sea posterior a hoy. */
const manana = new Date(Date.now() + 86_400_000).toISOString().slice(0, 10)

/** El tipo elegido, tal como lo describe el director que lo construye. */
const tipoActivo = computed(() =>
  encounterTypes.value.find((t) => t.encounter_type === tipo.value),
)

/**
 * Qué falta por diligenciar, en lenguaje del formulario.
 *
 * Antes el botón simplemente se quedaba apagado y no había forma de saber por
 * qué. Las reglas son las mismas que aplica el director de cada tipo de
 * atención en el backend, así que no se llega a enviar algo que vaya a volver
 * rechazado.
 */
const faltantes = computed(() => {
  const falta = []

  if (!campos.professional_license.trim()) falta.push('Registro profesional')
  if (campos.present_illness.trim().length < 10) {
    falta.push('Enfermedad actual (al menos 10 caracteres)')
  }

  if (!paciente.value) falta.push('Paciente')
  if (!campos.chief_complaint.trim()) falta.push('Motivo de consulta')
  if (!diagnosticosValidos.value.length) falta.push('Al menos un diagnóstico')
  if (campos.treatment_plan.trim().length < 10) {
    falta.push('Plan de manejo (al menos 10 caracteres)')
  }

  if (tipo.value === 'emergency') {
    if (!campos.triage) falta.push('Triaje')
    if (paciente.value && !tieneMediciones.value) {
      falta.push('Mediciones del paciente (una urgencia no se documenta sin signos vitales)')
    }
    if (campos.physical_exam.trim().length < 10) {
      falta.push('Examen físico (al menos 10 caracteres)')
    }
  }

  if (tipo.value === 'outpatient_control') {
    if (campos.history.trim().length < 10) {
      falta.push('Antecedentes (al menos 10 caracteres)')
    }
    if (!campos.follow_up_at) falta.push('Próxima cita')
  }

  if (tipo.value === 'teleconsultation') {
    if (!campos.consent) falta.push('Consentimiento informado del paciente')
    if (!campos.channel.trim()) falta.push('Canal de la atención')
  }

  return falta
})

/**
 * ¿El paciente tiene mediciones registradas?
 *
 * El director de urgencias toma los signos vitales de los dispositivos, así que
 * sin mediciones la nota no se puede cerrar. Mejor saberlo antes de enviar.
 */
const tieneMediciones = computed(() =>
  readings.value.some((r) => String(r.patient_id) === String(paciente.value)),
)

const listo = computed(() => faltantes.value.length === 0)

function alternarSello(s) {
  const i = sellosElegidos.value.indexOf(s)
  if (i === -1) sellosElegidos.value.push(s)
  else sellosElegidos.value.splice(i, 1)
}

async function atender() {
  enviando.value = true
  fieldErrors.value = {}
  aviso.value = null
  resultado.value = null

  try {
    resultado.value = await atenderPaciente({
      encounter_type: tipo.value,
      patient_id: paciente.value,
      professional_license: campos.professional_license,
      present_illness: campos.present_illness,
      chief_complaint: campos.chief_complaint,
      treatment_plan: campos.treatment_plan,
      diagnoses: diagnosticosValidos.value.map((d, i) => ({ ...d, primary: i === 0 })),
      ...(recetaValida.value.length
        ? { prescriptions: recetaValida.value.map((m) => ({ ...m, duration_days: Number(m.duration_days) })) }
        : {}),
      ...(campos.history ? { history: campos.history } : {}),
      ...(tipo.value === 'emergency'
        ? {
            triage: campos.triage,
            physical_exam: campos.physical_exam,
            ...(campos.service ? { service: campos.service } : {}),
          }
        : {}),
      ...(tipo.value === 'teleconsultation'
        ? { consent: campos.consent, channel: campos.channel }
        : {}),
      ...(campos.follow_up_at ? { follow_up_at: campos.follow_up_at } : {}),
      ...(plantilla.value ? { template: plantilla.value } : {}),
      ...(protocolo.value ? { protocol: protocolo.value } : {}),
      ...(exportar.value ? { export_as: exportar.value } : {}),
      ...(sellosElegidos.value.length ? { seals: sellosElegidos.value } : {}),
    })
  } catch (e) {
    fieldErrors.value = e.errors ?? {}
    aviso.value = { tono: 'failure', texto: e.message }
  } finally {
    enviando.value = false
  }
}

onMounted(() => {
  cargarPacientes()
  cargarTiposAtencion()
  cargarLecturas()
  cargarPlantillas()
  cargarProtocolos()
  cargarEstandares()
  cargarSellos()
})
</script>

<template>
  <div class="vista">
    <PatternNote patron="Facade">
      Esta pantalla hace en una sola petición lo que antes exigía hasta cinco, encadenadas y en
      el orden correcto. Una fachada coordina por detrás los seis subsistemas —plantilla,
      protocolo, nota, verificación de la fórmula, exportación y auditoría— y expone un único
      método. La fachada sólo coordina: no decide nada clínico, y las secciones individuales
      siguen funcionando por su cuenta.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Atender a un paciente</h2>
        <p class="nota">
          Llena lo mínimo y marca lo que quieras que el sistema haga por ti. Todo lo demás
          —diagnóstico, plan y medicación— puede venir de la plantilla y del protocolo.
        </p>
      </header>

      <form class="formulario" @submit.prevent="atender">
        <div class="campo ancho">
          <label for="pac">Paciente</label>
          <select id="pac" v-model="paciente">
            <option value="">Elige un paciente…</option>
            <option v-for="p in patients" :key="p.id" :value="p.id">
              {{ p.name }}<template v-if="p.document"> — {{ p.document }}</template>
            </option>
          </select>
        </div>

        <div class="campo">
          <label for="tipo">Tipo de atención</label>
          <select id="tipo" v-model="tipo" @change="plantilla = ''">
            <option v-for="t in encounterTypes" :key="t.encounter_type" :value="t.encounter_type">
              {{ t.label }}
            </option>
          </select>
          <small v-if="tipoActivo" class="ayuda">
            {{ tipoActivo.in_person ? 'Presencial' : 'No presencial' }} · exige
            {{ tipoActivo.required_sections.join(', ') }}
          </small>
        </div>

        <div class="campo">
          <label for="lic">Registro profesional</label>
          <input id="lic" v-model="campos.professional_license" type="text" required />
        </div>

        <div class="campo total">
          <label for="ea">Enfermedad actual</label>
          <small class="ayuda">Desde cuándo, cómo empezó y cómo ha evolucionado.</small>
          <textarea id="ea" v-model="campos.present_illness" rows="3" required />
          <p v-if="fieldErrors.present_illness" class="field-error">
            {{ fieldErrors.present_illness[0] }}
          </p>
        </div>

        <!-- Urgencias: triaje y examen físico son obligatorios -->
        <div v-if="tipo === 'emergency'" class="campo">
          <label for="tri">Triaje</label>
          <small class="ayuda">I es atención inmediata, V puede esperar.</small>
          <select id="tri" v-model="campos.triage">
            <option value="">Sin clasificar</option>
            <option value="I">I — Inmediata</option>
            <option value="II">II — Menos de 30 minutos</option>
            <option value="III">III — Menos de 2 horas</option>
            <option value="IV">IV — Menos de 4 horas</option>
            <option value="V">V — Menos de 6 horas</option>
          </select>
        </div>

        <div v-if="tipo === 'emergency'" class="campo ancho">
          <label for="serv">Servicio</label>
          <input id="serv" v-model="campos.service" type="text" placeholder="Urgencias adultos" />
        </div>

        <div v-if="tipo === 'emergency'" class="campo total">
          <label for="ef">Examen físico</label>
          <small class="ayuda">Hallazgos de la exploración. Obligatorio en urgencias.</small>
          <textarea id="ef" v-model="campos.physical_exam" rows="2" />
          <p v-if="fieldErrors.physical_exam" class="field-error">
            {{ fieldErrors.physical_exam[0] }}
          </p>
        </div>

        <!-- Teleconsulta: sin examen físico, pero con consentimiento -->
        <div v-if="tipo === 'teleconsultation'" class="campo ancho">
          <label for="can">Canal de la atención</label>
          <input id="can" v-model="campos.channel" type="text" placeholder="Videollamada institucional" />
        </div>

        <div v-if="tipo === 'teleconsultation'" class="campo consentimiento">
          <label for="cons">
            <input id="cons" v-model="campos.consent" type="checkbox" />
            Consentimiento informado del paciente
          </label>
          <small class="ayuda">Lo exige la Resolución 2654 de 2019 para telesalud.</small>
        </div>

        <div v-if="tipo === 'outpatient_control'" class="campo total">
          <label for="ant">Antecedentes</label>
          <small class="ayuda">Obligatorio en un control: sin ellos no hay con qué comparar.</small>
          <textarea id="ant" v-model="campos.history" rows="2" />
          <p v-if="fieldErrors.history" class="field-error">{{ fieldErrors.history[0] }}</p>
        </div>

        <div v-if="tipo === 'outpatient_control'" class="campo">
          <label for="cita">Próxima cita</label>
          <input id="cita" v-model="campos.follow_up_at" type="date" :min="manana" />
        </div>

        <div
          v-if="tipo === 'emergency' && paciente && !tieneMediciones"
          class="campo total signos"
        >
          <p class="signos-titulo">Este paciente no tiene signos vitales registrados</p>
          <p class="ayuda">
            Una urgencia no se puede documentar sin ellos. Tómalos aquí mismo y sigue con la nota.
          </p>

          <div class="signos-form">
            <div class="campo">
              <label for="eq">Equipo</label>
              <select id="eq" v-model="equipo">
                <option v-for="(e, id) in equipos" :key="id" :value="id">{{ e.nombre }}</option>
              </select>
            </div>

            <div v-for="c in equipos[equipo].campos" :key="c.name" class="campo corto">
              <label :for="c.name">{{ c.label }}</label>
              <input
                :id="c.name"
                v-model="medicion[c.name]"
                type="number"
                :min="c.min"
                :max="c.max"
              />
            </div>

            <button type="button" class="btn" :disabled="midiendo" @click="tomarSignos">
              <AppIcon name="activity" :size="16" />
              {{ midiendo ? 'Registrando…' : 'Registrar medición' }}
            </button>
          </div>

          <p v-if="avisoMedicion" class="medicion-aviso" :class="avisoMedicion.tono" role="status">
            {{ avisoMedicion.texto }}
          </p>
        </div>

        <div class="campo total">
          <label for="mc">Motivo de consulta</label>
          <small class="ayuda">Por qué vino el paciente, en sus palabras.</small>
          <input id="mc" v-model="campos.chief_complaint" type="text" />
        </div>

        <div class="campo total">
          <label>Diagnósticos (CIE-10)</label>
          <small class="ayuda">
            Busca por nombre o por código: la descripción oficial la pone el sistema. El primero
            de la lista es el principal.
          </small>

          <PatternNote patron="Flyweight">
            Este buscador no devuelve texto: devuelve una referencia a un concepto compartido. Da
            igual cuántas consultas usen I10 — existe un solo objeto con su descripción oficial, y
            cada diagnóstico sólo guarda lo suyo (si es el principal). Por eso el mismo código no
            puede acabar con dos descripciones distintas, que es justo lo que pasaba antes.
          </PatternNote>

          <div v-for="(d, i) in diagnosticos" :key="i" class="diagnostico">
            <Cie10Picker :model-value="d" @update:model-value="(v) => Object.assign(d, v)" />
            <button
              v-if="diagnosticos.length > 1"
              type="button"
              class="btn ghost pequeno"
              @click="quitarDiagnostico(i)"
            >
              Quitar
            </button>
          </div>

          <button type="button" class="btn ghost pequeno alinear" @click="agregarDiagnostico">
            <AppIcon name="plus" :size="15" /> Añadir diagnóstico
          </button>
        </div>

        <div class="campo total">
          <label for="plan">Plan de manejo</label>
          <small class="ayuda">Qué se va a hacer: medicamentos, cuidados, controles.</small>
          <textarea id="plan" v-model="campos.treatment_plan" rows="2" />
        </div>

        <div class="campo total">
          <label>Fórmula médica</label>
          <small class="ayuda">
            Opcional. Si aplicas un protocolo, su fase inicial se añade sola. El sistema revisa
            interacciones y alergias antes de cerrar la nota.
          </small>

          <div v-for="(m, i) in receta" :key="i" class="medicamento">
            <input v-model="m.active_ingredient" type="text" placeholder="Principio activo" />
            <input v-model="m.dose" type="text" placeholder="Dosis" class="corto-txt" />
            <input v-model="m.frequency" type="text" placeholder="Frecuencia" />
            <input v-model="m.duration_days" type="number" min="1" max="365" class="dias" />
            <button type="button" class="btn ghost pequeno" @click="quitarMedicamento(i)">
              Quitar
            </button>
          </div>

          <button type="button" class="btn ghost pequeno alinear" @click="agregarMedicamento">
            <AppIcon name="plus" :size="15" /> Añadir medicamento
          </button>
        </div>

        <div class="campo ancho">
          <label for="pl">Partir de una plantilla</label>
          <select id="pl" v-model="plantilla" @change="aplicarPlantilla">
            <option value="">Sin plantilla</option>
            <option v-for="p in plantillasDelTipo" :key="p.key" :value="p.key">{{ p.name }}</option>
          </select>
        </div>

        <div class="campo ancho">
          <label for="pr">Aplicar un protocolo</label>
          <small class="ayuda">Receta su fase inicial y revisa el plan completo.</small>
          <select id="pr" v-model="protocolo">
            <option value="">Sin protocolo</option>
            <option v-for="p in protocols" :key="p.key" :value="p.key">{{ p.name }}</option>
          </select>
        </div>

        <div class="campo ancho">
          <label for="ex">Generar documento para otra institución</label>
          <select id="ex" v-model="exportar">
            <option value="">No generar</option>
            <option v-for="e in standards" :key="e.standard" :value="e.standard">
              {{ e.label }}
            </option>
          </select>
        </div>

        <div v-if="exportar" class="campo total sellos">
          <label>Sellos del documento</label>
          <div class="opciones">
            <button
              v-for="s in seals"
              :key="s.seal"
              type="button"
              class="chip"
              :class="{ activo: sellosElegidos.includes(s.seal) }"
              @click="alternarSello(s.seal)"
            >
              {{ s.label }}
            </button>
          </div>
        </div>

        <ul v-if="faltantes.length" class="faltan">
          <li class="faltan-titulo">Para continuar falta:</li>
          <li v-for="f in faltantes" :key="f">{{ f }}</li>
        </ul>

        <button type="submit" class="btn grande" :disabled="enviando || !listo">
          <AppIcon name="heart" :size="18" />
          {{ enviando ? 'Atendiendo...' : 'Atender paciente' }}
        </button>
      </form>

      <p v-if="aviso" class="aviso failure" role="status">{{ aviso.texto }}</p>

      <ul v-if="fieldErrors.note" class="faltantes">
        <li>La nota quedó incompleta. Falta:</li>
        <li v-for="s in fieldErrors.note" :key="s"><code>{{ s }}</code></li>
      </ul>
    </section>

    <section v-if="resultado" class="card">
      <header class="card-head">
        <h2>Atención registrada <span class="count">#{{ resultado.encounter_id }}</span></h2>
      </header>

      <p class="rotulo">Lo que hizo el sistema</p>
      <ol class="pasos">
        <li v-for="(paso, i) in resultado.steps" :key="i">{{ paso }}</li>
      </ol>

      <div
        v-if="resultado.interactions"
        class="alerta"
        :class="resultado.has_warnings ? 'peligro' : 'bien'"
      >
        <strong v-if="resultado.has_warnings">
          Revisa la fórmula antes de entregarla
        </strong>
        <strong v-else>Fórmula sin interacciones relevantes</strong>

        <ul v-if="resultado.interactions.total">
          <li v-for="(x, i) in resultado.interactions.interactions" :key="i">
            <span class="estado" :class="x.severity">{{ x.severity_label }}</span>
            <span><strong>{{ x.drug_a }} + {{ x.drug_b }}</strong> — {{ x.description }}</span>
          </li>
        </ul>
      </div>

      <p v-if="resultado.protocol" class="nota pie">
        Protocolo <strong>{{ resultado.protocol.name }}</strong>:
        {{ resultado.protocol.duration_days }} días, {{ resultado.protocol.phase_count }} fases.
        Hoy se recetó la fase inicial; la verificación cubrió el plan completo.
      </p>

      <p v-if="resultado.export" class="nota pie">
        Documento generado: <code>{{ resultado.export.filename }}</code>
        ({{ resultado.export.media_type }}).
      </p>
    </section>
  </div>
</template>

<style scoped>
.nota {
  font-size: 13.5px;
  max-width: 76ch;
}

.nota.pie {
  margin: 12px 0 0;
  padding-top: 12px;
  border-top: 1px solid var(--border);
}

.formulario {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 14px;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 180px;
}

.campo.ancho {
  flex: 1 1 260px;
}

.campo.total {
  flex-basis: 100%;
}

.campo label {
  font-size: 13px;
}

.ayuda {
  font-size: 12.5px;
  line-height: 1.45;
  opacity: 0.75;
  margin-top: -2px;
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

.sellos .opciones {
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
}

.chip.activo {
  color: var(--accent);
  border-color: transparent;
  background: var(--accent-bg);
}

.signos {
  padding: 14px;
  border: 1px solid var(--warning);
  border-radius: 10px;
  background: var(--warning-bg);
}

.signos-titulo {
  margin: 0 0 4px;
  font-size: 14.5px;
  font-weight: 500;
  color: var(--warning);
}

.signos .ayuda {
  margin-bottom: 12px;
}

.signos-form {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 12px;
}

.signos-form .campo {
  min-width: 0;
}

.campo.corto {
  width: 120px;
}

.signos-form input,
.signos-form select {
  background: var(--bg);
}

.medicion-aviso {
  margin: 12px 0 0;
  padding: 9px 12px;
  border-radius: 8px;
  font-size: 13.5px;
  color: var(--ok);
  background: var(--ok-bg);
}

.medicion-aviso.alerta {
  color: var(--danger);
  background: var(--danger-bg);
}

.medicamento {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 8px;
}

.medicamento input {
  flex: 1;
  min-width: 110px;
}

.medicamento .corto-txt {
  flex: 0 0 90px;
}

.medicamento .dias {
  flex: 0 0 80px;
}

.diagnostico {
  display: flex;
  gap: 8px;
  margin-bottom: 8px;
}

.alinear {
  align-self: flex-start;
}

.faltan {
  flex-basis: 100%;
  list-style: none;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 11px 14px;
  font-size: 13.5px;
  border-radius: 9px;
  color: var(--warning);
  background: var(--warning-bg);
}

.faltan li:not(.faltan-titulo) {
  padding: 2px 9px;
  border-radius: 20px;
  background: var(--bg);
}

.faltan-titulo {
  font-weight: 500;
}

.consentimiento label {
  display: flex;
  align-items: center;
  gap: 9px;
  font-size: 14px;
  color: var(--text-h);
  cursor: pointer;
}

.consentimiento input {
  width: 17px;
  height: 17px;
  accent-color: var(--accent);
}

.btn.grande {
  flex-basis: 100%;
  justify-content: center;
  padding: 12px;
  font-size: 15px;
}

.rotulo {
  font-size: 12px;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  opacity: 0.7;
  margin: 0 0 8px;
}

.pasos {
  margin: 0 0 16px;
  padding-left: 20px;
  font-size: 13.5px;
  line-height: 1.7;
}

.alerta {
  padding: 13px 15px;
  border-radius: 10px;
  border: 1px solid var(--border);
  border-left-width: 4px;
}

.alerta.bien {
  border-left-color: var(--ok);
}

.alerta.peligro {
  border-left-color: var(--danger);
}

.alerta ul {
  list-style: none;
  margin: 10px 0 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 9px;
}

.alerta li {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  font-size: 13.5px;
  line-height: 1.5;
}

.aviso {
  margin-top: 14px;
  font-size: 14.5px;
  padding: 11px 14px;
  border-radius: 8px;
  color: var(--danger);
  background: var(--danger-bg);
}

.faltantes {
  list-style: none;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin: 12px 0 0;
  padding: 11px 14px;
  font-size: 13.5px;
  border-radius: 8px;
  color: var(--danger);
  background: var(--danger-bg);
}
</style>
