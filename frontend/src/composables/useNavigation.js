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
    label: 'Inicio',
    icon: 'grid',
    title: 'Inicio',
    description: 'Qué hacer y qué ha pasado con tus pacientes.',
  },
  {
    id: 'care',
    label: 'Atender paciente',
    icon: 'heart',
    title: 'Atender a un paciente',
    description: 'Documenta la consulta, revisa la fórmula y genera el documento, todo de una vez.',
  },
  {
    id: 'alerts',
    label: 'Alertas',
    icon: 'bell',
    title: 'Alertas para tu rol',
    description: 'Lecturas críticas e interacciones graves que alguien de tu equipo debe revisar.',
  },
  {
    id: 'drafts',
    label: 'Borradores',
    icon: 'undo',
    title: 'Borradores de notas',
    description: 'Escribe la nota con calma: cada cambio queda guardado y puedes deshacerlo o volver a una versión anterior.',
  },
  {
    id: 'record',
    label: 'Expediente',
    icon: 'shield',
    title: 'Expediente del paciente',
    description: 'Consulta la historia clínica. Lo que ves depende de tu rol.',
  },
  {
    id: 'readings',
    label: 'Signos vitales',
    icon: 'activity',
    title: 'Signos vitales y dispositivos',
    description: 'Registra mediciones de glucómetro, tensiómetro u oxímetro y ve cuáles necesitan atención.',
  },
  {
    id: 'encounters',
    label: 'Consultas',
    icon: 'note',
    title: 'Consultas registradas',
    description: 'Historial de las notas clínicas ya documentadas. Para atender, usa «Atender paciente».',
  },
  {
    id: 'protocols',
    label: 'Protocolos',
    icon: 'tree',
    title: 'Protocolos de tratamiento',
    description: 'Planes por fases para las enfermedades más frecuentes, con revisión de seguridad.',
  },
  {
    id: 'treatments',
    label: 'Tratamientos',
    icon: 'play',
    title: 'Tratamientos de los pacientes',
    description: 'Asigna un protocolo a un paciente y sigue su curso: iniciar, cambiar de fase, suspender, reanudar o terminar.',
  },
  {
    id: 'orders',
    label: 'Órdenes',
    icon: 'send',
    title: 'Órdenes clínicas',
    description: 'Da órdenes ahora o para una fecha, y anúlalas si fueron un error.',
  },
  {
    id: 'interactions',
    label: 'Interacciones',
    icon: 'pill',
    title: 'Interacciones entre medicamentos',
    description: 'Comprueba si los fármacos de una fórmula pueden ser peligrosos juntos.',
  },
  {
    id: 'interop',
    label: 'Compartir historia',
    icon: 'share',
    title: 'Compartir la historia clínica',
    description: 'Genera el documento para enviar a otra institución, con firma y cifrado.',
  },
  {
    id: 'reports',
    label: 'Reportes',
    icon: 'chart',
    title: 'Reportes institucionales',
    description: 'RIPS, seguimiento de tratamientos y lecturas críticas, descargables en CSV.',
  },
  {
    id: 'sessions',
    label: 'Mis sesiones',
    icon: 'shield',
    title: 'Mis sesiones activas',
    description: 'Dispositivos desde los que tu cuenta tiene la sesión abierta.',
  },
  {
    id: 'audit',
    label: 'Registro de accesos',
    icon: 'list',
    title: 'Registro de accesos',
    description: 'Quién consultó o modificó una historia clínica, y cuándo.',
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
