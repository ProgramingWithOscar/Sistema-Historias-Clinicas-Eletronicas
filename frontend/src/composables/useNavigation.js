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
    title: 'Consultas y notas clínicas',
    description: 'Documenta la atención del paciente: motivo, diagnóstico, tratamiento y fórmula.',
  },
  {
    id: 'protocols',
    label: 'Protocolos',
    icon: 'tree',
    title: 'Protocolos de tratamiento',
    description: 'Planes por fases para las enfermedades más frecuentes, con revisión de seguridad.',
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
