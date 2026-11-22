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
     * Pasos del protocolo ya recorridos por el backend (patrón Iterator): una
     * lista plana, opcionalmente filtrada por tipo de paso o por día.
     */
    async recorrerProtocolo(key, { kind = null, day = null } = {}) {
      const params = new URLSearchParams()
      if (kind) params.set('kind', kind)
      if (day) params.set('day', day)
      const qs = params.toString()
      const { data } = await api(`/treatment-protocols/${key}/steps${qs ? `?${qs}` : ''}`)
      return data
    },

    /** Alertas dirigidas al rol de quien tiene la sesión (patrón Mediator). */
    async cargarAlertas(status = 'pending') {
      return api(`/clinical-alerts?status=${status}`)
    },

    async atenderAlerta(id) {
      const { data } = await api(`/clinical-alerts/${id}/acknowledge`, { method: 'POST' })
      return data
    },

    /**
     * Borradores de nota (patrón Memento). Todas las operaciones devuelven el
     * borrador completo con su lista de versiones, así la vista sólo pinta.
     */
    async cargarBorradores() {
      const { data } = await api('/clinical-drafts')
      return data
    },
    async abrirBorradorNota(id) {
      const { data } = await api(`/clinical-drafts/${id}`)
      return data
    },
    async crearBorradorNota(body) {
      const { data } = await api('/clinical-drafts', { method: 'POST', body })
      return data
    },
    async editarBorradorNota(id, cambios) {
      const { data } = await api(`/clinical-drafts/${id}`, { method: 'PATCH', body: cambios })
      return data
    },
    async deshacerBorrador(id) {
      const { data } = await api(`/clinical-drafts/${id}/undo`, { method: 'POST' })
      return data
    },
    async rehacerBorrador(id) {
      const { data } = await api(`/clinical-drafts/${id}/redo`, { method: 'POST' })
      return data
    },
    async restaurarVersionBorrador(id, version) {
      const { data } = await api(`/clinical-drafts/${id}/versions/${version}/restore`, { method: 'POST' })
      return data
    },
    async finalizarBorrador(id) {
      const { data } = await api(`/clinical-drafts/${id}/finalize`, { method: 'POST' })
      await cargar('/clinical-encounters', encounters)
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

    async registrarLectura(deviceType, payload, patientId = null) {
      const { data, meta } = await api('/device-readings', {
        method: 'POST',
        body: {
          device_type: deviceType,
          payload,
          // Sin paciente explícito la lectura se atribuye a quien tiene la
          // sesión abierta, que no es lo que se quiere al atender a otro.
          ...(patientId ? { patient_id: patientId } : {}),
        },
      })
      readings.value = [data, ...readings.value]
      // OBSERVER: el backend informa a qué suscriptores llegó la lectura.
      return { ...data, notified: meta?.notified ?? [] }
    },

    /** Criterios de interpretación (Strategy) y el que aplica a un paciente. */
    async cargarCriterios(patientId = null) {
      return api(`/reading-interpretations${patientId ? `?patient_id=${patientId}` : ''}`)
    },
    async marcarGestacion(patientId, isPregnant) {
      const { data } = await api(`/patients/${patientId}/profile`, {
        method: 'PATCH',
        body: { is_pregnant: isPregnant },
      })
      return data
    },

    /** Órdenes clínicas (patrón Command). */
    async cargarOrdenes(patientId = null) {
      return api(`/clinical-orders${patientId ? `?patient_id=${patientId}` : ''}`)
    },
    async darOrden(body) {
      const { data } = await api('/clinical-orders', { method: 'POST', body })
      return data
    },
    async anularOrden(id, reason) {
      const { data } = await api(`/clinical-orders/${id}/undo`, { method: 'POST', body: { reason } })
      return data
    },

    /** Reportes institucionales (patrón Template Method). */
    async cargarReportes() {
      const { data } = await api('/reports')
      return data
    },
    async generarReporte(key, filtros = {}) {
      const qs = new URLSearchParams(Object.entries(filtros).filter(([, v]) => v)).toString()
      const { data } = await api(`/reports/${key}${qs ? `?${qs}` : ''}`)
      return data
    },

    /** Tendencias de signos vitales que mantiene un observador del canal. */
    async cargarTendencias(patientId = null) {
      return api(`/vital-trends${patientId ? `?patient_id=${patientId}` : ''}`)
    },

    /** Reporte del protocolo calculado por un visitante (cost | fhir | checklist). */
    async reporteProtocolo(key, report) {
      return api(`/treatment-protocols/${key}/reports/${report}`)
    },

    /** Tratamientos asignados a pacientes (patrón State). */
    async cargarTratamientos(patientId = null) {
      const { data } = await api(`/patient-treatments${patientId ? `?patient_id=${patientId}` : ''}`)
      return data
    },
    async asignarTratamiento(body) {
      const { data } = await api('/patient-treatments', { method: 'POST', body })
      return data
    },
    async accionTratamiento(id, action, reason = null) {
      const { data } = await api(`/patient-treatments/${id}/${action}`, {
        method: 'POST',
        body: reason ? { reason } : {},
      })
      return data
    },

    /**
     * Pide el documento de intercambio de un paciente.
     *
     * Del formato sólo viaja el nombre del estándar: qué familia de
     * serializadores lo produce lo decide el backend.
     */
    async exportarHistoria(standard, seals = [], patientId = null) {
      const { data } = await api('/clinical-exports', {
        method: 'POST',
        body: {
          standard,
          // Sin paciente explícito el backend exporta la historia de quien
          // tiene la sesión abierta, que no es lo que se quiere al compartir.
          ...(patientId ? { patient_id: patientId } : {}),
          ...(seals.length ? { seals } : {}),
        },
      })
      exportacion.value = data
      return data
    },
  }
}
