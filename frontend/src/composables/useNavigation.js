import { computed, ref } from 'vue'

/**
 * Navegación de la aplicación.
 *
 * No usamos vue-router a propósito: el panel es una sola pantalla con secciones
 * y añadir el router traería dependencia, historial y guardas que hoy no
 * aportan nada. Si más adelante hacen falta URLs profundas, este composable es
 * el único punto que habría que sustituir.
 */
const sections = [
  {
    id: 'overview',
    label: 'Resumen',
    icon: 'grid',
    title: 'Resumen clínico',
    description: 'Estado general de la sesión y de los datos registrados.',
  },
  {
    id: 'readings',
    label: 'Dispositivos IoT',
    icon: 'activity',
    title: 'Monitoreo con dispositivos IoT',
    description: 'Lecturas normalizadas por el patrón Factory Method.',
  },
  {
    id: 'encounters',
    label: 'Atenciones',
    icon: 'note',
    title: 'Notas de atención clínica',
    description: 'Historias armadas paso a paso por el patrón Builder.',
  },
  {
    id: 'protocols',
    label: 'Protocolos',
    icon: 'tree',
    title: 'Protocolos de tratamiento',
    description: 'Planes jerárquicos armados con el patrón Composite.',
  },
  {
    id: 'interactions',
    label: 'Interacciones',
    icon: 'pill',
    title: 'Interacciones medicamentosas',
    description: 'Fuentes externas unificadas por el patrón Adapter.',
  },
  {
    id: 'interop',
    label: 'Interoperabilidad',
    icon: 'share',
    title: 'Exportación de la historia clínica',
    description: 'Documentos de intercambio construidos por el patrón Abstract Factory.',
  },
  {
    id: 'sessions',
    label: 'Sesiones',
    icon: 'shield',
    title: 'Sesiones activas',
    description: 'Dispositivos con sesión abierta contra tu cuenta.',
  },
  {
    id: 'audit',
    label: 'Auditoría',
    icon: 'list',
    title: 'Trazabilidad de auditoría',
    description: 'Eventos registrados por el Singleton AuditLogger.',
  },
]

const current = ref('overview')
const sidebarOpen = ref(false)

export function useNavigation() {
  return {
    sections,
    current,
    sidebarOpen,
    section: computed(() => sections.find((s) => s.id === current.value)),
    go(id) {
      current.value = id
      sidebarOpen.value = false
    },
    toggleSidebar() {
      sidebarOpen.value = !sidebarOpen.value
    },
  }
}
