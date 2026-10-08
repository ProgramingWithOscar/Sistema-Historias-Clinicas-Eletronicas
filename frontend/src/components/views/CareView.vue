<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useClinicalData } from '../../composables/useClinicalData'

const {
  templates,
  protocols,
  standards,
  seals,
  error,
  cargarPlantillas,
  cargarProtocolos,
  cargarEstandares,
  cargarSellos,
  atenderPaciente,
} = useClinicalData()

const tipo = ref('outpatient_control')
const campos = reactive({
  professional_license: 'RM-12345',
  present_illness: '',
  history: '',
  follow_up_at: '',
})

const plantilla = ref('')
const protocolo = ref('')
const exportar = ref('')
const sellosElegidos = ref([])

const enviando = ref(false)
const resultado = ref(null)
const fieldErrors = ref({})
const aviso = ref(null)

const plantillasDelTipo = computed(() =>
  templates.value.filter((t) => t.encounter_type === tipo.value),
)

const listo = computed(() => campos.present_illness.trim().length >= 10)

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
      professional_license: campos.professional_license,
      present_illness: campos.present_illness,
      ...(campos.history ? { history: campos.history } : {}),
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
        <div class="campo">
          <label for="tipo">Tipo de atención</label>
          <select id="tipo" v-model="tipo" @change="plantilla = ''">
            <option value="outpatient_control">Control ambulatorio</option>
            <option value="emergency">Urgencias</option>
            <option value="teleconsultation">Teleconsulta</option>
          </select>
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

        <div v-if="tipo === 'outpatient_control'" class="campo total">
          <label for="ant">Antecedentes</label>
          <small class="ayuda">Obligatorio en un control: sin ellos no hay con qué comparar.</small>
          <textarea id="ant" v-model="campos.history" rows="2" />
          <p v-if="fieldErrors.history" class="field-error">{{ fieldErrors.history[0] }}</p>
        </div>

        <div v-if="tipo === 'outpatient_control'" class="campo">
          <label for="cita">Próxima cita</label>
          <input id="cita" v-model="campos.follow_up_at" type="date" />
        </div>

        <div class="campo ancho">
          <label for="pl">Partir de una plantilla</label>
          <select id="pl" v-model="plantilla">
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
