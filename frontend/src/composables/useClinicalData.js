import { computed, ref } from 'vue'
import { api } from '../services/api'

// Estado compartido: el resumen y las secciones de detalle leen los mismos
// datos, así que se cargan una vez y no una por vista.
const sessions = ref([])
const logs = ref([])
const readings = ref([])
const standards = ref([])
const seals = ref([])
const exportacion = ref(null)
const encounters = ref([])
const encounterTypes = ref([])
const templates = ref([])
const interactionSources = ref([])
const protocols = ref([])
const patients = ref([])
const error = ref(null)

async function cargar(recurso, destino) {
  try {
    const { data } = await api(recurso)
    destino.value = data
    error.value = null
  } catch (e) {
    error.value = e.message
  }
}

export function useClinicalData() {
  return {
    sessions,
    logs,
    readings,
    standards,
    seals,
    exportacion,
    encounters,
    encounterTypes,
    templates,
    interactionSources,
    protocols,
    patients,
    error,

    criticas: computed(() => readings.value.filter((r) => r.severity === 'critical').length),
    atencion: computed(() => readings.value.filter((r) => r.requires_attention).length),

    cargarSesiones: () => cargar('/sessions', sessions),
    cargarAuditoria: () => cargar('/audit-logs', logs),
    cargarLecturas: () => cargar('/device-readings', readings),
    cargarEstandares: () => cargar('/exchange-standards', standards),
    cargarSellos: () => cargar('/exchange-seals', seals),

    /** Abre un documento sellado, como haría el prestador que lo recibe. */
    async abrirDocumento(document) {
      const { data } = await api('/clinical-exports/open', { method: 'POST', body: { document } })
      return data
    },
    cargarAtenciones: () => cargar('/clinical-encounters', encounters),
    cargarTiposAtencion: () => cargar('/encounter-types', encounterTypes),
    cargarPlantillas: () => cargar('/encounter-templates', templates),
    cargarFuentesInteracciones: () => cargar('/interaction-sources', interactionSources),
    cargarProtocolos: () => cargar('/treatment-protocols', protocols),
    cargarPacientes: () => cargar('/patients', patients),

    /** Expediente filtrado por el rol de quien lo pide. */
    async cargarExpediente(id) {
      const { data } = await api(`/clinical-records/${id}`)
      return data
    },

    /**
     * Pide las notas por la puerta directa.
     *
     * Sirve para comprobar que el control no depende de que la interfaz oculte
     * el botón: si el rol no puede, el servidor responde 403 igual.
     */
    async intentarVerNotas(id) {
      const { data } = await api(`/clinical-records/${id}/encounters`)
      return data
    },

    /**
     * Busca en el vocabulario clínico controlado.
     *
     * Lo que vuelve son conceptos compartidos: el mismo código devuelve siempre
     * la misma descripción oficial, venga de donde venga la consulta.
     */
    async buscarVocabulario(sistema, q) {
      if (!q || q.trim().length < 2) return []
      const { data } = await api(`/vocabulary/${sistema}?q=${encodeURIComponent(q)}`)
      return data
    },

    /**
     * Atención completa en UNA petición.
     *
     * Antes esto eran hasta cinco llamadas encadenadas y había que saber el
     * orden. Ahora la fachada del backend coordina todo.
     */
    async atenderPaciente(payload) {
      const { data } = await api('/clinical-care', { method: 'POST', body: payload })
      await Promise.all([cargar('/clinical-encounters', encounters), cargar('/audit-logs', logs)])
      return data
    },

    /** Árbol completo del protocolo, con los indicadores ya agregados por nodo. */
    async cargarArbolProtocolo(key) {
      const { data } = await api(`/treatment-protocols/${key}`)
      return data
    },

    /**
     * Verifica el protocolo completo. El backend recolecta los medicamentos de
     * todo el árbol —aunque estén en fases distintas— y los verifica juntos.
     */
    async verificarProtocolo(key) {
      const { data } = await api(`/treatment-protocols/${key}/safety-check`, { method: 'POST' })
      return data
    },

    /**
     * Verifica interacciones. El cuerpo es idéntico sea cual sea la fuente: el
     * adaptador del backend absorbe las diferencias entre proveedores.
     */
    async verificarInteracciones(drugs, source = null) {
      const { data } = await api('/interaction-checks', {
        method: 'POST',
        body: { drugs, ...(source ? { source } : {}) },
      })
      return data
    },

    /**
     * Pide el borrador de una plantilla. Cada llamada devuelve una copia
     * independiente: el catálogo del servidor nunca se modifica.
     */
    async cargarBorrador(key) {
      const { data } = await api(`/encounter-templates/${key}/draft`)
      return data.payload
    },

    /** Guarda una nota ya registrada como plantilla reutilizable. */
    async guardarPlantilla({ encounterId, key, name }) {
      const { data } = await api('/encounter-templates', {
        method: 'POST',
        body: { encounter_id: encounterId, key, name },
      })
      templates.value = [...templates.value, data]
      return data
    },

    async cargarTodo() {
      await Promise.all([
        cargar('/sessions', sessions),
        cargar('/audit-logs', logs),
        cargar('/device-readings', readings),
        cargar('/clinical-encounters', encounters),
      ])
    },

    async registrarLectura(deviceType, payload) {
      const { data } = await api('/device-readings', {
        method: 'POST',
        body: { device_type: deviceType, payload },
      })
      readings.value = [data, ...readings.value]
      return data
    },

    /**
     * Pide el documento de intercambio. El único dato que viaja es el estándar:
     * la familia de serializadores la elige el backend.
     */
    async exportarHistoria(standard, seals = []) {
      const { data } = await api('/clinical-exports', {
        method: 'POST',
        body: { standard, ...(seals.length ? { seals } : {}) },
      })
      exportacion.value = data
      return data
    },

    /**
     * Envía la nota de atención. El backend la construye paso a paso: si queda
     * incompleta responde 422 con la lista de secciones que faltan.
     */
    async registrarAtencion(payload) {
      const { data } = await api('/clinical-encounters', { method: 'POST', body: payload })
      encounters.value = [data, ...encounters.value]
      return data
    },
  }
}
