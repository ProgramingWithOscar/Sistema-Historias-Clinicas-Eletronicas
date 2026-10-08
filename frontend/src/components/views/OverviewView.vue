<script setup>
import { computed, onMounted } from 'vue'
import PatternNote from '../ui/PatternNote.vue'
import StatCard from '../ui/StatCard.vue'
import { useAuth } from '../../composables/useAuth'
import { useClinicalData } from '../../composables/useClinicalData'
import { useNavigation } from '../../composables/useNavigation'
import { useRefresh } from '../../composables/useRefresh'
import { acciones, dispositivos, fecha } from '../../utils/format'

const { user } = useAuth()
const { go } = useNavigation()
const { sessions, logs, readings, encounters, error, criticas, atencion, cargarTodo } =
  useClinicalData()
const { register } = useRefresh()

/**
 * El recorrido real de una consulta, en orden. Es lo que faltaba: la aplicación
 * tenía ocho secciones sueltas y nada que dijera por dónde se empieza.
 *
 * Cada paso se marca como hecho cuando hay datos que lo demuestran, así que el
 * bloque funciona también como lista de verificación.
 */
const pasos = computed(() => [
  {
    n: 1,
    titulo: 'Toma los signos vitales',
    detalle: 'Registra la medición del glucómetro, el tensiómetro o el oxímetro. El sistema la interpreta y avisa si está fuera de rango.',
    accion: 'Registrar una medición',
    ir: 'readings',
    hecho: readings.value.length > 0,
  },
  {
    n: 2,
    titulo: 'Documenta la consulta',
    detalle: 'Escribe el motivo, el diagnóstico y el tratamiento. Los signos vitales se incorporan solos y no te deja guardar una nota incompleta.',
    accion: 'Abrir una consulta',
    ir: 'encounters',
    hecho: encounters.value.length > 0,
  },
  {
    n: 3,
    titulo: 'Revisa que la fórmula sea segura',
    detalle: 'Comprueba si los medicamentos recetados pueden ser peligrosos juntos antes de entregarla al paciente.',
    accion: 'Verificar una fórmula',
    ir: 'interactions',
    hecho: false,
  },
  {
    n: 4,
    titulo: 'Comparte la historia si hace falta',
    detalle: 'Genera el documento para otra institución, firmado y cifrado si el caso lo pide.',
    accion: 'Generar el documento',
    ir: 'interop',
    hecho: false,
  },
])

const siguiente = computed(() => pasos.value.find((p) => !p.hecho) ?? pasos.value[0])

const ultimos = computed(() => logs.value.slice(0, 6))
const ultimasLecturas = computed(() => readings.value.slice(0, 5))

register(cargarTodo)
onMounted(cargarTodo)
</script>

<template>
  <div class="vista">
    <p v-if="error" class="error" role="alert">{{ error }}</p>

    <section class="card guia">
      <header class="card-head">
        <h2>Hola, {{ user.name }}</h2>
        <p class="nota">
          Así se atiende a un paciente de principio a fin. Puedes hacer los pasos en
          cualquier orden, pero éste es el recorrido habitual.
        </p>
      </header>

      <ol class="pasos">
        <li v-for="paso in pasos" :key="paso.n" :class="{ hecho: paso.hecho, siguiente: paso.n === siguiente.n }">
          <span class="numero" aria-hidden="true">{{ paso.hecho ? '✓' : paso.n }}</span>
          <span class="cuerpo">
            <strong>{{ paso.titulo }}</strong>
            <small>{{ paso.detalle }}</small>
          </span>
          <button type="button" class="btn ghost pequeno" @click="go(paso.ir)">
            {{ paso.accion }}
          </button>
        </li>
      </ol>
    </section>

    <section class="stats">
      <StatCard
        icon="heart"
        label="Necesitan atención"
        :value="atencion"
        :tone="atencion ? 'warning' : 'accent'"
        :hint="criticas ? `${criticas} en estado crítico` : 'Ninguna medición en estado crítico'"
      />
      <StatCard
        icon="activity"
        label="Mediciones registradas"
        :value="readings.length"
        hint="Glucómetro, tensiómetro y oxímetro"
      />
      <StatCard
        icon="note"
        label="Consultas documentadas"
        :value="encounters.length"
        hint="Urgencias, control y teleconsulta"
      />
      <StatCard
        icon="list"
        label="Accesos registrados"
        :value="logs.length"
        hint="Cada consulta a una historia queda trazada"
      />
    </section>

    <div class="columnas">
      <section class="card">
        <header class="card-head">
          <h2>Últimas lecturas</h2>
          <button type="button" class="btn ghost pequeno" @click="go('readings')">Ver todas</button>
        </header>
        <ul class="lista">
          <li v-for="r in ultimasLecturas" :key="r.id">
            <span class="punto" :class="r.severity" aria-hidden="true" />
            <span class="lista-texto">
              <strong>{{ r.display }}</strong>
              <small>{{ dispositivos[r.device_type] ?? r.device_type }} · {{ fecha(r.measured_at) }}</small>
            </span>
            <span class="valor">{{ r.value }} <small>{{ r.unit }}</small></span>
          </li>
          <li v-if="!readings.length" class="vacio">
            Aún no hay mediciones. Empieza registrando la de un glucómetro o un tensiómetro.
            <button type="button" class="btn ghost pequeno" @click="go('readings')">
              Registrar la primera
            </button>
          </li>
        </ul>
      </section>

      <section class="card">
        <header class="card-head">
          <h2>Actividad reciente</h2>
          <button type="button" class="btn ghost pequeno" @click="go('audit')">Ver auditoría</button>
        </header>
        <ul class="lista">
          <li v-for="log in ultimos" :key="log.id">
            <span class="punto" :class="log.outcome" aria-hidden="true" />
            <span class="lista-texto">
              <strong>{{ acciones[log.action] ?? log.action }}</strong>
              <small>{{ fecha(log.created_at) }} · {{ log.ip_address }}</small>
            </span>
            <span class="estado" :class="log.outcome">{{ log.outcome_label }}</span>
          </li>
          <li v-if="!logs.length" class="vacio">
            Nadie ha consultado ni modificado una historia todavía. Aquí aparecerá cada acceso.
          </li>
        </ul>
      </section>
    </div>

    <PatternNote patron="Los 8 patrones">
      Cada sección del menú está sostenida por un patrón de diseño distinto. Al entrar en
      cualquiera verás una nota como ésta explicando cuál y por qué. Apaga el modo docente
      en la barra superior para ver la aplicación como la vería un profesional de la salud.
    </PatternNote>

  </div>
</template>

<style scoped>
.stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 16px;
}

.columnas {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
  gap: 16px;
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
  padding-bottom: 0;
}

.lista-texto {
  flex: 1;
  display: flex;
  flex-direction: column;
  line-height: 1.3;
  min-width: 0;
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
  white-space: nowrap;
}

.valor small {
  font-size: 12px;
  opacity: 0.7;
}

.punto {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ok);
}

.punto.warning,
.punto.denied {
  background: var(--warning);
}

.punto.critical,
.punto.failure {
  background: var(--danger);
}

.guia .nota {
  flex-basis: 100%;
  margin-top: -6px;
  font-size: 13.5px;
  max-width: 76ch;
}

.pasos {
  list-style: none;
  counter-reset: paso;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.pasos li {
  display: flex;
  align-items: center;
  gap: 13px;
  padding: 13px 15px;
  border: 1px solid var(--border);
  border-radius: 10px;
  flex-wrap: wrap;
}

.pasos li.siguiente {
  border-color: var(--accent);
  background: var(--accent-bg);
}

.pasos li.hecho .numero {
  color: #fff;
  border-color: transparent;
  background: var(--ok);
}

.numero {
  flex: none;
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  border: 1px solid var(--border);
  font-family: var(--mono);
  font-size: 13px;
  color: var(--text-h);
}

.pasos li.siguiente .numero {
  color: #fff;
  border-color: transparent;
  background: var(--accent);
}

.cuerpo {
  flex: 1;
  min-width: 220px;
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.cuerpo strong {
  font-size: 15px;
  font-weight: 500;
  color: var(--text-h);
}

.cuerpo small {
  font-size: 13px;
  line-height: 1.5;
}

.vacio .btn {
  margin-top: 10px;
}

.vacio {
  color: var(--text);
  font-size: 14px;
  padding: 14px 0;
}
</style>
