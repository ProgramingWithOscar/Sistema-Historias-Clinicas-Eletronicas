export function fecha(iso) {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('es-CO', {
    dateStyle: 'short',
    timeStyle: 'medium',
  })
}

export function navegador(userAgent) {
  if (!userAgent) return 'Desconocido'
  const match = userAgent.match(/(Firefox|Edg|Chrome|Safari)\/[\d.]+/)
  return match ? match[0].replace('Edg', 'Edge') : userAgent.slice(0, 40)
}

/** Etiquetas legibles de las acciones que registra el AuditLogger. */
export const acciones = {
  'auth.login.succeeded': 'Inicio de sesión',
  'auth.login.failed': 'Intento fallido',
  'auth.login.throttled': 'Bloqueado por intentos',
  'auth.logout': 'Cierre de sesión',
  'auth.session.read': 'Lectura de sesión',
  'iot.reading.ingested': 'Lectura IoT recibida',
  'hce.export.generated': 'Exportación de la HCE',
  'hce.encounter.created': 'Nota de atención registrada',
  'hce.template.applied': 'Plantilla aplicada',
  'hce.template.saved': 'Plantilla guardada',
  'hce.interaction.checked': 'Interacciones verificadas',
  'hce.protocol.safety_checked': 'Protocolo verificado',
  'hce.care.completed': 'Atención completa',
  'hce.record.patient': 'Identificación consultada',
  'hce.record.summary': 'Resumen del expediente',
  'hce.record.vitals': 'Signos vitales consultados',
  'hce.record.encounters': 'Notas de atención consultadas',
  'hce.record.export': 'Historia exportada desde el expediente',
  'hce.alert.raised': 'Alerta clínica generada',
  'hce.alert.acknowledged': 'Alerta clínica atendida',
  'hce.draft.created': 'Borrador de nota creado',
  'hce.draft.undone': 'Cambio deshecho en borrador',
  'hce.draft.redone': 'Cambio rehecho en borrador',
  'hce.draft.restored': 'Versión de borrador restaurada',
  'hce.draft.finalized': 'Borrador registrado en la historia',
  'hce.treatment.start': 'Tratamiento iniciado',
  'hce.treatment.advance': 'Tratamiento: cambio de fase',
  'hce.treatment.suspend': 'Tratamiento suspendido',
  'hce.treatment.resume': 'Tratamiento reanudado',
  'hce.treatment.complete': 'Tratamiento completado',
  'hce.treatment.cancel': 'Tratamiento cancelado',
  'hce.order.executed': 'Orden clínica ejecutada',
  'hce.order.scheduled': 'Orden clínica programada',
  'hce.order.undone': 'Orden clínica anulada',
  'hce.order.cancelled': 'Orden programada cancelada',
  'hce.order.failed': 'Orden clínica fallida',
  'hce.report.generated': 'Reporte generado',
}

/** Tipos de atención que atiende el resolver de directores del backend. */
export const tiposAtencion = {
  emergency: 'Urgencias',
  outpatient_control: 'Control ambulatorio',
  teleconsultation: 'Teleconsulta',
}

/** Nombres de los dispositivos que atiende el resolver del backend. */
export const dispositivos = {
  glucometer: 'Glucómetro',
  sphygmomanometer: 'Tensiómetro',
  pulse_oximeter: 'Oxímetro de pulso',
}
