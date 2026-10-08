import { ref, watch } from 'vue'

/**
 * Modo docente.
 *
 * El proyecto tiene dos audiencias con necesidades opuestas: quien evalúa
 * necesita ver qué patrón de diseño sostiene cada pantalla, y quien usaría la
 * aplicación no debería tropezarse con esa jerga nunca.
 *
 * En lugar de elegir una, se separan: con el modo apagado la interfaz habla
 * sólo de clínica; al encenderlo aparecen las insignias y las notas que
 * explican el patrón de cada sección.
 */
const CLAVE = 'hce.modo-docente'

function leerPreferencia() {
  try {
    return localStorage.getItem(CLAVE) === '1'
  } catch {
    // Navegación privada o almacenamiento bloqueado: se arranca apagado.
    return false
  }
}

const activo = ref(leerPreferencia())

watch(activo, (valor) => {
  try {
    localStorage.setItem(CLAVE, valor ? '1' : '0')
  } catch {
    // Que no se pueda recordar la preferencia no debe romper nada.
  }
})

export function useTeachingMode() {
  return {
    activo,
    alternar: () => {
      activo.value = !activo.value
    },
  }
}
