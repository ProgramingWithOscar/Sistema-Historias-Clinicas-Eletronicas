<script setup>
import PatternNote from '../ui/PatternNote.vue'
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import { useClinicalData } from '../../composables/useClinicalData'

const {
  standards,
  seals,
  patients,
  exportacion,
  error,
  cargarEstandares,
  cargarSellos,
  cargarPacientes,
  exportarHistoria,
  abrirDocumento,
} = useClinicalData()

// De quién es la historia que se va a compartir. Sin esto el backend exporta
// la del profesional conectado, que es su propio expediente y no el del
// paciente que se está remitiendo.
const paciente = ref('')

const standard = ref('fhir_r4')
const generando = ref(false)
const aviso = ref(null)
const copiado = ref(false)

// Sellos del documento (patrón Decorator). El ORDEN del arreglo es el orden en
// que se apilan, y cambia el resultado.
const aplicados = ref([])
const apertura = ref(null)
const abriendo = ref(false)

function alternar(seal) {
  const i = aplicados.value.indexOf(seal)
  if (i === -1) aplicados.value.push(seal)
  else aplicados.value.splice(i, 1)
  apertura.value = null
}

function posicion(seal) {
  const i = aplicados.value.indexOf(seal)
  return i === -1 ? null : i + 1
}

const familia = computed(() => standards.value.find((s) => s.standard === standard.value))

// El documento se muestra tal cual sale del backend: es la prueba de que cada
// familia produce una estructura completamente distinta.
const documento = computed(() =>
  exportacion.value ? JSON.stringify(exportacion.value.document, null, 2) : '',
)

async function generar() {
  generando.value = true
  aviso.value = null
  copiado.value = false

  try {
    apertura.value = null
    const salida = await exportarHistoria(standard.value, aplicados.value, paciente.value)
    aviso.value = {
      tono: 'success',
      texto: `${salida.label}: ${salida.observations} observación(es) en ${salida.filename}`,
    }
  } catch (e) {
    aviso.value = { tono: 'failure', texto: e.message }
  } finally {
    generando.value = false
  }
}

/** Abre el documento sellado, como haría el prestador receptor. */
async function abrir() {
  abriendo.value = true
  try {
    apertura.value = await abrirDocumento(exportacion.value.document)
  } catch (e) {
    aviso.value = { tono: 'failure', texto: e.message }
  } finally {
    abriendo.value = false
  }
}

async function copiar() {
  await navigator.clipboard.writeText(documento.value)
  copiado.value = true
}

onMounted(() => {
  cargarEstandares()
  cargarSellos()
  cargarPacientes()
})
</script>

<template>
  <div class="vista">
    <PatternNote patron="Abstract Factory + Decorator">
      Cada estándar necesita una familia completa de piezas que deben ser coherentes entre sí, y el Abstract Factory impide mezclarlas. Los sellos de firma, cifrado y compresión son decoradores que se apilan encima sin que ninguna de las tres familias se entere.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Generar documento de intercambio</h2>
        <p class="nota">
          Elige el formato que pida la institución que va a recibir la historia. Puedes además
          firmarla, cifrarla o comprimirla antes de enviarla.
        </p>
      </header>

      <div class="campo">
        <label for="pac-export">Paciente</label>
        <select id="pac-export" v-model="paciente">
          <option value="">Elige un paciente…</option>
          <option v-for="p in patients" :key="p.id" :value="p.id">
            {{ p.name }}<template v-if="p.document"> — {{ p.document }}</template>
          </option>
        </select>
      </div>

      <div class="familias">
        <button
          v-for="f in standards"
          :key="f.standard"
          type="button"
          class="familia"
          :class="{ activa: standard === f.standard }"
          :aria-pressed="standard === f.standard"
          @click="standard = f.standard"
        >
          <strong>{{ f.label }}</strong>
          <small>{{ f.legal_basis }}</small>
          <span class="estado" :class="f.identifies_patient ? 'warning' : 'normal'">
            {{ f.identifies_patient ? 'Datos identificables' : 'Disociado' }}
          </span>
        </button>
      </div>

      <div class="sellos">
        <p class="rotulo">Sellos del documento</p>
        <p class="nota">
          Se apilan sobre el sobre sin que las tres familias se enteren. El número indica el orden
          de aplicación, y <strong>el orden cambia el resultado</strong>: firmar y luego cifrar deja
          la firma protegida dentro del cifrado; al revés, la firma sólo cubre el bloque cifrado.
        </p>

        <div class="opciones">
          <button
            v-for="s in seals"
            :key="s.seal"
            type="button"
            class="sello"
            :class="{ activo: posicion(s.seal) }"
            :aria-pressed="Boolean(posicion(s.seal))"
            @click="alternar(s.seal)"
          >
            <span class="orden">{{ posicion(s.seal) ?? '+' }}</span>
            <span class="texto">
              <strong>{{ s.label }}</strong>
              <small>{{ s.purpose }}</small>
              <em>{{ s.note }}</em>
            </span>
          </button>
        </div>
      </div>

      <div class="acciones">
        <button
          type="button"
          class="btn"
          :disabled="generando || !standards.length || !paciente"
          @click="generar"
        >
          <AppIcon name="share" :size="17" />
          {{ generando ? 'Generando...' : 'Exportar historia' }}
        </button>

        <p v-if="!paciente" class="nota">Elige primero de qué paciente es la historia.</p>

        <p v-if="familia && !familia.identifies_patient" class="nota disociado">
          Esta familia sustituye al paciente por un seudónimo y agrupa la edad: ningún producto
          del documento publica datos identificables.
        </p>
      </div>

      <p v-if="aviso" class="aviso" :class="aviso.tono" role="status">{{ aviso.texto }}</p>
    </section>

    <section v-if="exportacion" class="card">
      <header class="card-head">
        <h2>
          Documento generado
          <span class="count">{{ exportacion.media_type }}</span>
        </h2>
        <span class="botones">
          <button
            v-if="exportacion.seals && exportacion.seals.length"
            type="button"
            class="btn ghost pequeno"
            :disabled="abriendo"
            @click="abrir"
          >
            {{ abriendo ? 'Abriendo...' : 'Abrir como el receptor' }}
          </button>
          <button type="button" class="btn ghost pequeno" @click="copiar">
            {{ copiado ? 'Copiado' : 'Copiar JSON' }}
          </button>
        </span>
        <p class="nota">
          Base legal: {{ exportacion.legal_basis }} · Archivo sugerido:
          <code>{{ exportacion.filename }}</code>
          <template v-if="exportacion.seals && exportacion.seals.length">
            <br />Sellos aplicados: <code>{{ exportacion.seals.join(' → ') }}</code>
          </template>
        </p>
      </header>

      <div class="scroll">
        <pre class="documento">{{ documento }}</pre>
      </div>

      <div v-if="apertura" class="apertura">
        <p class="rotulo">Documento abierto por el prestador receptor</p>
        <p class="nota">
          Capas retiradas: <code>{{ apertura.seals.join(' → ') }}</code>
          <template v-if="apertura.signature_valid !== null">
            · Firma:
            <strong :class="apertura.signature_valid ? 'ok' : 'mal'">
              {{ apertura.signature_valid ? 'válida' : 'INVÁLIDA — el documento fue alterado' }}
            </strong>
          </template>
        </p>
        <div class="scroll">
          <pre class="documento">{{ JSON.stringify(apertura.document, null, 2) }}</pre>
        </div>
      </div>
    </section>

    <section v-else class="card">
      <p class="vacio">Aún no se ha generado ningún documento en esta sesión.</p>
    </section>
  </div>
</template>

<style scoped>
.nota {
  font-size: 13.5px;
  max-width: 72ch;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 6px;
  max-width: 420px;
  margin-bottom: 20px;
}

.campo label {
  font-size: 13px;
}

.familias {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
  gap: 12px;
}

.familia {
  font: inherit;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  padding: 14px;
  text-align: left;
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 10px;
  background: none;
  cursor: pointer;
  transition: border-color 0.2s, background 0.2s;
}

.familia:hover {
  border-color: var(--accent);
}

.familia.activa {
  border-color: var(--accent);
  background: var(--accent-bg);
}

.familia strong {
  font-size: 14.5px;
  color: var(--text-h);
}

.familia small {
  font-size: 12.5px;
  opacity: 0.8;
}

.sellos {
  margin-top: 18px;
  padding: 14px;
  border: 1px dashed var(--border);
  border-radius: 10px;
}

.rotulo {
  font-size: 12px;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  opacity: 0.7;
  margin: 0 0 6px;
}

/* El párrafo va dentro de un bloque normal: aquí no vale `.disociado`, cuyo
   flex-basis se interpretaría como alto. */
.sellos > .nota {
  margin: 0 0 12px;
}

.opciones {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
  gap: 10px;
}

.sello {
  font: inherit;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px;
  text-align: left;
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 10px;
  background: none;
  cursor: pointer;
  transition: border-color 0.2s, background 0.2s;
}

.sello:hover {
  border-color: var(--accent);
}

.sello.activo {
  border-color: var(--accent);
  background: var(--accent-bg);
}

.orden {
  font-family: var(--mono);
  font-size: 12px;
  flex: none;
  width: 22px;
  height: 22px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  border: 1px solid var(--border);
}

.sello.activo .orden {
  color: #fff;
  border-color: transparent;
  background: var(--accent);
}

.texto {
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.texto strong {
  font-size: 14px;
  color: var(--text-h);
}

.texto small {
  font-size: 12.5px;
  opacity: 0.85;
}

.texto em {
  font-style: normal;
  font-size: 11.5px;
  opacity: 0.6;
}

.botones {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.apertura {
  margin-top: 18px;
  padding-top: 16px;
  border-top: 1px solid var(--border);
}

.apertura .ok {
  color: var(--ok);
}

.apertura .mal {
  color: var(--danger);
}

.acciones {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 14px;
  margin-top: 18px;
}

.disociado {
  flex: 1 1 320px;
  margin: 0;
}

.documento {
  font-family: var(--mono);
  font-size: 12.5px;
  line-height: 1.55;
  margin: 0;
  padding: 4px 0;
  max-height: 460px;
  overflow: auto;
  white-space: pre;
}

.aviso {
  margin-top: 16px;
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
</style>
