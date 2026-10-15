<script setup>
import { onMounted, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import PatternNote from '../ui/PatternNote.vue'
import { useAuth } from '../../composables/useAuth'
import { useClinicalData } from '../../composables/useClinicalData'
import { fecha } from '../../utils/format'

const { user } = useAuth()
const { patients, error, cargarPacientes, cargarExpediente, intentarVerNotas } = useClinicalData()

const elegido = ref('')
const expediente = ref(null)
const cargando = ref(false)
const intento = ref(null)
const probando = ref(false)

async function abrir() {
  if (!elegido.value) return

  cargando.value = true
  expediente.value = null
  intento.value = null

  try {
    expediente.value = await cargarExpediente(elegido.value)
  } catch (e) {
    intento.value = { ok: false, texto: e.message }
  } finally {
    cargando.value = false
  }
}

/**
 * Pide las notas por la puerta directa.
 *
 * Demuestra que el control no está en que la interfaz esconda el botón: aunque
 * se llame al endpoint a mano, el servidor responde 403 y deja constancia.
 */
async function probarPuertaDirecta() {
  probando.value = true
  intento.value = null

  try {
    const notas = await intentarVerNotas(elegido.value)
    intento.value = { ok: true, texto: `Acceso concedido: ${notas.length} nota(s) devueltas.` }
  } catch (e) {
    intento.value = {
      ok: false,
      texto: e.message,
      detalle: 'El intento quedó registrado como denegado en «Registro de accesos».',
    }
  } finally {
    probando.value = false
  }
}

onMounted(cargarPacientes)
</script>

<template>
  <div class="vista">
    <PatternNote patron="Proxy">
      Quien pide el expediente nunca recibe la historia real: recibe un intermediario con la
      misma interfaz que decide qué entregar según el rol, audita cada consulta —incluidas las
      denegadas— y ni siquiera llega a leer la base de datos si el acceso se niega. Por eso no
      hay forma de esquivarlo pidiendo otra cosa.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Abrir un expediente</h2>
        <p class="nota">
          Estás conectado como <strong>{{ user.name }}</strong>. Lo que veas depende de tu rol: el
          sistema aplica el principio de mínimo necesario, no te muestra todo y luego oculta.
        </p>
      </header>

      <div class="formulario">
        <div class="campo ancho">
          <label for="pac">Paciente</label>
          <select id="pac" v-model="elegido" @change="abrir">
            <option value="">Elige un paciente…</option>
            <option v-for="p in patients" :key="p.id" :value="p.id">
              {{ p.name }}<template v-if="p.document"> — {{ p.document }}</template>
            </option>
          </select>
        </div>
      </div>
    </section>

    <section v-if="cargando" class="card">
      <p class="vacio">Abriendo el expediente…</p>
    </section>

    <template v-else-if="expediente">
      <section class="card permisos" :class="expediente.permissions.role">
        <div class="cabecera">
          <AppIcon name="shield" :size="18" />
          <div>
            <strong>{{ expediente.permissions.role_label }}</strong>
            <small>{{ expediente.permissions.scope }}</small>
          </div>
        </div>

        <ul class="capacidades">
          <li v-for="(puede, clave) in expediente.permissions.can" :key="clave" :class="{ si: puede }">
            <span aria-hidden="true">{{ puede ? '✓' : '×' }}</span>
            {{
              {
                patient: 'Identificación',
                summary: 'Fechas y conteos',
                vitals: 'Signos vitales',
                encounters: 'Notas y diagnósticos',
                export: 'Exportar la historia',
              }[clave] ?? clave
            }}
          </li>
        </ul>
      </section>

      <div class="columnas">
        <section class="card">
          <header class="card-head"><h2>Paciente</h2></header>
          <dl class="datos">
            <dt>Nombre</dt>
            <dd>{{ expediente.patient.name }}</dd>
            <template v-if="expediente.patient.document_number">
              <dt>Documento</dt>
              <dd>{{ expediente.patient.document_type }} {{ expediente.patient.document_number }}</dd>
            </template>
            <template v-if="expediente.patient.age">
              <dt>Edad</dt>
              <dd>{{ expediente.patient.age }} años</dd>
            </template>
            <template v-if="expediente.patient.allergies">
              <dt>Alergias</dt>
              <dd>
                <span v-if="!expediente.patient.allergies.length">Ninguna declarada</span>
                <span v-for="a in expediente.patient.allergies" :key="a" class="estado critical">
                  {{ a }}
                </span>
              </dd>
            </template>
          </dl>
        </section>

        <section class="card">
          <header class="card-head"><h2>Resumen</h2></header>
          <dl class="datos">
            <dt>Consultas</dt>
            <dd>{{ expediente.summary.encounters }}</dd>
            <dt>Mediciones</dt>
            <dd>{{ expediente.summary.readings }}</dd>
            <dt>Última consulta</dt>
            <dd>{{ fecha(expediente.summary.last_encounter_at) }}</dd>
          </dl>
        </section>
      </div>

      <section v-if="expediente.vitals" class="card">
        <header class="card-head">
          <h2>Signos vitales <span class="count">{{ expediente.vitals.length }}</span></h2>
        </header>
        <ul class="lista">
          <li v-for="v in expediente.vitals" :key="v.id">
            <span class="punto" :class="v.severity" aria-hidden="true" />
            <span class="lista-texto">
              <strong>{{ v.display }}</strong>
              <small>{{ fecha(v.measured_at) }}</small>
            </span>
            <span class="valor">{{ v.value }} <small>{{ v.unit }}</small></span>
          </li>
          <li v-if="!expediente.vitals.length" class="vacio">Sin mediciones registradas.</li>
        </ul>
      </section>

      <section v-if="expediente.encounters" class="card">
        <header class="card-head">
          <h2>Notas de atención <span class="count">{{ expediente.encounters.length }}</span></h2>
        </header>
        <ul class="notas">
          <li v-for="n in expediente.encounters" :key="n.id">
            <div class="cabecera-nota">
              <strong>{{ n.chief_complaint }}</strong>
              <span class="meta">{{ n.type }} · {{ fecha(n.attended_at) }}</span>
            </div>
            <p class="dx">
              <code>{{ n.diagnoses[0]?.code }}</code> {{ n.diagnoses[0]?.description }}
            </p>
            <p class="plan">{{ n.treatment_plan }}</p>
          </li>
          <li v-if="!expediente.encounters.length" class="vacio">Sin consultas registradas.</li>
        </ul>
      </section>

      <section class="card prueba">
        <header class="card-head">
          <h2>Comprobar el control de acceso</h2>
          <p class="nota">
            Esto pide las notas al servidor directamente, sin pasar por la pantalla. Si tu rol no
            puede verlas, el servidor responde que no — y lo deja registrado.
          </p>
        </header>

        <button type="button" class="btn ghost" :disabled="probando" @click="probarPuertaDirecta">
          <AppIcon name="shield" :size="17" />
          {{ probando ? 'Probando…' : 'Pedir las notas directamente' }}
        </button>

        <p v-if="intento" class="resultado" :class="intento.ok ? 'ok' : 'negado'" role="status">
          <strong>{{ intento.ok ? 'Acceso concedido' : 'Acceso denegado' }}</strong>
          {{ intento.texto }}
          <em v-if="intento.detalle">{{ intento.detalle }}</em>
        </p>
      </section>
    </template>
  </div>
</template>

<style scoped>
.nota {
  font-size: 13.5px;
  max-width: 76ch;
}

.formulario {
  display: flex;
  flex-wrap: wrap;
  gap: 14px;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.campo.ancho {
  flex: 1 1 320px;
}

.campo label {
  font-size: 13px;
}

.permisos {
  border-left: 4px solid var(--accent);
}

.permisos.enfermero {
  border-left-color: var(--warning);
}

.permisos.administrativo {
  border-left-color: var(--border);
}

.cabecera {
  display: flex;
  align-items: center;
  gap: 11px;
  margin-bottom: 12px;
}

.cabecera strong {
  display: block;
  font-size: 15px;
  color: var(--text-h);
}

.cabecera small {
  font-size: 13px;
}

.capacidades {
  list-style: none;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0;
  padding: 0;
}

.capacidades li {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  padding: 5px 11px;
  border-radius: 20px;
  border: 1px solid var(--border);
  opacity: 0.55;
}

.capacidades li.si {
  opacity: 1;
  color: var(--accent);
  border-color: transparent;
  background: var(--accent-bg);
}

.columnas {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
  gap: 16px;
}

.datos {
  display: grid;
  grid-template-columns: minmax(110px, auto) 1fr;
  gap: 8px 16px;
  margin: 0;
}

.datos dt {
  font-size: 12.5px;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  opacity: 0.7;
}

.datos dd {
  margin: 0;
  font-size: 14.5px;
  color: var(--text-h);
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.lista {
  list-style: none;
  margin: 0;
  padding: 0;
}

.lista li {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 0;
  border-bottom: 1px solid var(--border);
}

.lista li:last-child {
  border-bottom: none;
}

.lista-texto {
  flex: 1;
  display: flex;
  flex-direction: column;
}

.lista-texto strong {
  font-size: 15px;
  font-weight: 500;
  color: var(--text-h);
}

.lista-texto small {
  font-size: 12.5px;
}

.valor {
  font-family: var(--mono);
  font-size: 15px;
  color: var(--text-h);
}

.punto {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ok);
}

.punto.warning {
  background: var(--warning);
}

.punto.critical {
  background: var(--danger);
}

.notas {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin: 0;
  padding: 0;
}

.notas li {
  padding: 13px 15px;
  border: 1px solid var(--border);
  border-radius: 10px;
}

.cabecera-nota {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 7px;
}

.cabecera-nota strong {
  font-size: 15px;
  color: var(--text-h);
}

.meta {
  font-size: 12.5px;
  opacity: 0.75;
}

.dx,
.plan {
  margin: 0 0 4px;
  font-size: 13.5px;
  line-height: 1.5;
}

.resultado {
  margin-top: 14px;
  padding: 12px 15px;
  border-radius: 10px;
  font-size: 14px;
  line-height: 1.55;
}

.resultado strong {
  display: block;
  margin-bottom: 3px;
}

.resultado em {
  display: block;
  margin-top: 6px;
  font-style: normal;
  font-size: 12.5px;
  opacity: 0.8;
}

.resultado.ok {
  color: var(--ok);
  background: var(--ok-bg);
}

.resultado.negado {
  color: var(--danger);
  background: var(--danger-bg);
}
</style>
