<script setup>
import PatternNote from '../ui/PatternNote.vue'
import { onMounted, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import TreeNode from '../ui/TreeNode.vue'
import { useClinicalData } from '../../composables/useClinicalData'

const { protocols, error, cargarProtocolos, cargarArbolProtocolo, verificarProtocolo } =
  useClinicalData()

const seleccionado = ref(null)
const arbol = ref(null)
const cargando = ref(false)
const verificando = ref(false)
const seguridad = ref(null)

async function abrir(key) {
  seleccionado.value = key
  arbol.value = null
  seguridad.value = null
  cargando.value = true

  try {
    arbol.value = await cargarArbolProtocolo(key)
  } finally {
    cargando.value = false
  }
}

async function verificar() {
  verificando.value = true
  seguridad.value = null

  try {
    const { interactions } = await verificarProtocolo(seleccionado.value)
    seguridad.value = interactions ?? { total: 0, has_warnings: false, interactions: [] }
  } finally {
    verificando.value = false
  }
}

onMounted(cargarProtocolos)
</script>

<template>
  <div class="vista">
    <PatternNote patron="Composite">
      Fases y pasos comparten la misma interfaz, así que se le puede preguntar lo mismo a una hoja que al árbol entero. Por eso aparece la interacción repartida entre dos fases: mirando paso a paso o fase a fase no se ve.
    </PatternNote>

    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card">
      <header class="card-head">
        <h2>Protocolos de tratamiento</h2>
        <p class="nota">
          Un protocolo son fases, y cada fase tiene sus pasos. La duración total y el número de pasos
          se calculan solos. Pulsa «Verificar protocolo completo» para revisar si los medicamentos
          de fases distintas son peligrosos juntos.
        </p>
      </header>

      <div class="protocolos">
        <button
          v-for="p in protocols"
          :key="p.key"
          type="button"
          class="protocolo"
          :class="{ activo: seleccionado === p.key }"
          @click="abrir(p.key)"
        >
          <strong>{{ p.name }}</strong>
          <small>{{ p.indication }}</small>
          <span class="cifras">
            <em>{{ p.duration_days }} días</em>
            <em>{{ p.phase_count }} fases</em>
            <em>{{ p.step_count }} pasos</em>
          </span>
        </button>
      </div>
    </section>

    <section v-if="cargando" class="card">
      <p class="vacio">Cargando el árbol...</p>
    </section>

    <section v-else-if="arbol" class="card">
      <header class="card-head">
        <h2>{{ arbol.label }}</h2>
        <button type="button" class="btn" :disabled="verificando" @click="verificar">
          <AppIcon name="pill" :size="17" />
          {{ verificando ? 'Verificando...' : 'Verificar protocolo completo' }}
        </button>
        <p class="nota">
          {{ arbol.indication }}<template v-if="arbol.evidence"> · {{ arbol.evidence }}</template>
        </p>
      </header>

      <ul class="arbol">
        <TreeNode :nodo="arbol" />
      </ul>

      <p class="nota pie">
        Medicamentos recolectados de todo el árbol:
        <strong>{{ arbol.medications.join(' · ') }}</strong>
      </p>
    </section>

    <section v-if="seguridad" class="card">
      <header class="card-head">
        <h2>
          Seguridad del protocolo
          <span v-if="seguridad.total" class="count">{{ seguridad.total }}</span>
        </h2>
        <p class="nota">
          La verificación no se hace paso a paso ni fase a fase: se hace sobre la lista completa que
          devuelve el árbol. Por eso detecta combinaciones que están repartidas entre fases
          distintas.
        </p>
      </header>

      <p v-if="!seguridad.total" class="aviso success" role="status">
        Sin interacciones entre los medicamentos del protocolo.
      </p>

      <ul v-else class="hallazgos">
        <li v-for="(i, idx) in seguridad.interactions" :key="idx" :class="i.severity">
          <div class="cabecera">
            <span class="par">{{ i.drug_a }} + {{ i.drug_b }}</span>
            <span class="estado" :class="i.severity">{{ i.severity_label }}</span>
          </div>
          <p>{{ i.description }}</p>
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

.nota.pie {
  margin: 14px 0 0;
  padding-top: 14px;
  border-top: 1px solid var(--border);
}

.protocolos {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 12px;
}

.protocolo {
  font: inherit;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 7px;
  padding: 14px;
  text-align: left;
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 10px;
  background: none;
  cursor: pointer;
  transition: border-color 0.2s, background 0.2s;
}

.protocolo:hover {
  border-color: var(--accent);
}

.protocolo.activo {
  border-color: var(--accent);
  background: var(--accent-bg);
}

.protocolo strong {
  font-size: 14.5px;
  color: var(--text-h);
}

.protocolo small {
  font-size: 12.5px;
  opacity: 0.8;
}

.cifras {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.cifras em {
  font-style: normal;
  font-family: var(--mono);
  font-size: 11.5px;
  padding: 2px 7px;
  border-radius: 20px;
  color: var(--accent);
  background: var(--accent-bg);
}

.arbol {
  margin: 0;
  padding: 0;
}

.aviso {
  font-size: 14.5px;
  padding: 11px 14px;
  border-radius: 8px;
  color: var(--ok);
  background: var(--ok-bg);
}

.hallazgos {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
}

.hallazgos li {
  padding: 13px 15px;
  border-radius: 10px;
  border: 1px solid var(--border);
  border-left-width: 4px;
}

.hallazgos li.leve {
  border-left-color: var(--border);
}

.hallazgos li.moderada {
  border-left-color: var(--warning);
}

.hallazgos li.grave,
.hallazgos li.contraindicada {
  border-left-color: var(--danger);
}

.cabecera {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  margin-bottom: 6px;
}

.par {
  font-weight: 500;
  color: var(--text-h);
}

.hallazgos p {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.55;
}

.estado.contraindicada {
  color: var(--danger);
  background: var(--danger-bg);
}

.estado.moderada {
  color: var(--warning);
  background: var(--warning-bg);
}

.estado.leve {
  color: var(--text);
  background: var(--code-bg);
}
</style>
