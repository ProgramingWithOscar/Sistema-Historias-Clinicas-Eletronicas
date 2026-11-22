<script setup>
import { ref } from 'vue'
import AppIcon from './ui/AppIcon.vue'
import { useAuth } from '../composables/useAuth'

const { login, loading } = useAuth()

const email = ref('')
const password = ref('')
const verPassword = ref(false)
const message = ref(null)
const fieldErrors = ref({})

/**
 * Cuentas sembradas para la evaluación.
 *
 * Se muestran a propósito: son datos de demostración, no credenciales reales,
 * y quien revise el proyecto necesita poder entrar con cada rol para comprobar
 * que el control de acceso funciona.
 */
const cuentas = [
  { rol: 'Médico', email: 'medico@hce.test', ve: 'Expediente completo' },
  { rol: 'Enfermero', email: 'enfermero@hce.test', ve: 'Signos vitales, sin diagnósticos' },
  { rol: 'Administrativo', email: 'admin@hce.test', ve: 'Identificación y fechas' },
]

function usar(cuenta) {
  email.value = cuenta.email
  password.value = 'password'
  message.value = null
  fieldErrors.value = {}
}

async function submit() {
  message.value = null
  fieldErrors.value = {}

  try {
    await login({ email: email.value, password: password.value })
  } catch (e) {
    fieldErrors.value = e.errors ?? {}
    message.value = e.message
  }
}
</script>

<template>
  <div class="acceso">
    <!-- Panel de identidad: qué es esto, antes de pedir nada -->
    <aside class="marca">
      <div class="marca-interior">
        <div class="logo">
          <span class="mark"><AppIcon name="heart" :size="22" /></span>
          <span class="nombre">
            <strong>HCE</strong>
            <small>Historia Clínica Electrónica</small>
          </span>
        </div>

        <h1>El expediente del paciente, en un solo lugar.</h1>

        <ul class="puntos">
          <li>
            <AppIcon name="activity" :size="17" />
            <span>Monitoreo con dispositivos: glucómetro, tensiómetro y oxímetro</span>
          </li>
          <li>
            <AppIcon name="pill" :size="17" />
            <span>Alertas de interacciones medicamentosas y alergias</span>
          </li>
          <li>
            <AppIcon name="share" :size="17" />
            <span>Intercambio con otras instituciones en HL7 FHIR</span>
          </li>
          <li>
            <AppIcon name="shield" :size="17" />
            <span>Acceso por rol y trazabilidad de cada consulta</span>
          </li>
        </ul>

        <p class="norma">
          Conforme a la Ley 2015 de 2020, la Resolución 1995 de 1999 y el régimen de protección
          de datos sensibles de la Ley 1581 de 2012.
        </p>
      </div>
    </aside>

    <!-- Panel del formulario -->
    <main class="panel">
      <form class="formulario" @submit.prevent="submit">
        <header>
          <h2>Iniciar sesión</h2>
          <p>Accede con tus credenciales institucionales.</p>
        </header>

        <div class="campo">
          <label for="email">Correo institucional</label>
          <input
            id="email"
            v-model="email"
            type="email"
            autocomplete="username"
            required
            autofocus
            placeholder="nombre@institucion.test"
            :aria-invalid="Boolean(fieldErrors.email)"
          />
          <p v-if="fieldErrors.email" class="field-error">{{ fieldErrors.email[0] }}</p>
        </div>

        <div class="campo">
          <label for="password">Contraseña</label>
          <div class="con-boton">
            <input
              id="password"
              v-model="password"
              :type="verPassword ? 'text' : 'password'"
              autocomplete="current-password"
              required
              :aria-invalid="Boolean(fieldErrors.password)"
            />
            <button
              type="button"
              class="ojo"
              :aria-label="verPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
              @click="verPassword = !verPassword"
            >
              <AppIcon :name="verPassword ? 'eye-off' : 'eye'" :size="17" />
            </button>
          </div>
          <p v-if="fieldErrors.password" class="field-error">{{ fieldErrors.password[0] }}</p>
        </div>

        <button type="submit" class="entrar" :disabled="loading">
          <span v-if="loading" class="girando" aria-hidden="true" />
          {{ loading ? 'Verificando…' : 'Entrar' }}
        </button>

        <p v-if="message" class="aviso" role="alert">{{ message }}</p>

        <div class="demo">
          <p class="demo-titulo">Cuentas de demostración</p>
          <button v-for="c in cuentas" :key="c.email" type="button" class="cuenta" @click="usar(c)">
            <span class="cuenta-rol">{{ c.rol }}</span>
            <span class="cuenta-ve">{{ c.ve }}</span>
          </button>
        </div>
      </form>
    </main>
  </div>
</template>

<style scoped>
.acceso {
  display: grid;
  grid-template-columns: 1.05fr 1fr;
  min-height: 100svh;
}

/* ---------- Panel de identidad ---------- */
.marca {
  display: flex;
  align-items: center;
  padding: 48px;
  color: #fff;
  background:
    radial-gradient(120% 120% at 15% 0%, rgba(255, 255, 255, 0.14) 0%, transparent 55%),
    linear-gradient(155deg, #4a1273 0%, #7a21c9 45%, #aa3bff 100%);
}

.marca-interior {
  max-width: 430px;
}

.logo {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 44px;
}

.mark {
  display: inline-flex;
  padding: 10px;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.18);
  backdrop-filter: blur(4px);
}

.nombre {
  display: flex;
  flex-direction: column;
  line-height: 1.25;
}

.nombre strong {
  font-size: 19px;
  letter-spacing: 0.5px;
}

.nombre small {
  font-size: 12.5px;
  opacity: 0.85;
}

.marca h1 {
  font-size: 34px;
  font-weight: 500;
  line-height: 1.25;
  letter-spacing: -0.7px;
  margin: 0 0 32px;
  color: #fff;
}

.puntos {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 15px;
  margin: 0 0 40px;
  padding: 0;
}

.puntos li {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  font-size: 14.5px;
  line-height: 1.5;
  opacity: 0.93;
}

.puntos svg {
  flex: none;
  margin-top: 2px;
  opacity: 0.8;
}

.norma {
  font-size: 12px;
  line-height: 1.6;
  opacity: 0.68;
  margin: 0;
  padding-top: 22px;
  border-top: 1px solid rgba(255, 255, 255, 0.18);
}

/* ---------- Panel del formulario ---------- */
.panel {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 48px 32px;
  background: var(--bg);
}

.formulario {
  width: 100%;
  max-width: 380px;
  display: flex;
  flex-direction: column;
  gap: 18px;
}

.formulario header h2 {
  font-size: 26px;
  font-weight: 500;
  letter-spacing: -0.4px;
  margin: 0 0 6px;
  color: var(--text-h);
}

.formulario header p {
  font-size: 14px;
  margin: 0;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 7px;
}

.campo label {
  font-size: 13.5px;
  font-weight: 500;
  color: var(--text-h);
}

.campo input {
  font: inherit;
  font-size: 15px;
  width: 100%;
  box-sizing: border-box;
  padding: 11px 13px;
  border: 1px solid var(--border);
  border-radius: 9px;
  background: var(--surface);
  color: var(--text-h);
  transition: border-color 0.2s, box-shadow 0.2s;
}

.campo input:focus-visible {
  outline: none;
  border-color: var(--accent);
  box-shadow: 0 0 0 3px var(--accent-bg);
}

.campo input[aria-invalid='true'] {
  border-color: var(--danger);
}

.con-boton {
  position: relative;
}

.con-boton input {
  padding-right: 44px;
}

.ojo {
  position: absolute;
  right: 6px;
  top: 50%;
  transform: translateY(-50%);
  display: inline-flex;
  padding: 7px;
  border: none;
  border-radius: 7px;
  color: var(--text);
  background: none;
  cursor: pointer;
}

.ojo:hover {
  color: var(--accent);
  background: var(--accent-bg);
}

.entrar {
  font: inherit;
  font-size: 15px;
  font-weight: 500;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  margin-top: 4px;
  padding: 12px 16px;
  border: none;
  border-radius: 9px;
  color: #fff;
  background: var(--accent);
  cursor: pointer;
  transition: filter 0.2s, transform 0.08s;
}

.entrar:hover:not(:disabled) {
  filter: brightness(1.08);
}

.entrar:active:not(:disabled) {
  transform: translateY(1px);
}

.entrar:disabled {
  opacity: 0.7;
  cursor: progress;
}

.girando {
  width: 14px;
  height: 14px;
  border: 2px solid rgba(255, 255, 255, 0.4);
  border-top-color: #fff;
  border-radius: 50%;
  animation: giro 0.7s linear infinite;
}

@keyframes giro {
  to {
    transform: rotate(360deg);
  }
}

@media (prefers-reduced-motion: reduce) {
  .girando {
    animation: none;
  }
}

.aviso {
  margin: 0;
  padding: 11px 13px;
  font-size: 14px;
  border-radius: 9px;
  color: var(--danger);
  background: var(--danger-bg);
}

.field-error {
  margin: 0;
  font-size: 13px;
  color: var(--danger);
}

/* ---------- Cuentas de demostración ---------- */
.demo {
  margin-top: 6px;
  padding-top: 20px;
  border-top: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  gap: 7px;
}

.demo-titulo {
  font-size: 11.5px;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  opacity: 0.7;
  margin: 0 0 3px;
}

.cuenta {
  font: inherit;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 2px;
  padding: 9px 12px;
  text-align: left;
  border: 1px solid var(--border);
  border-radius: 9px;
  background: none;
  color: var(--text);
  cursor: pointer;
  transition: border-color 0.2s, background 0.2s;
}

.cuenta:hover {
  border-color: var(--accent);
  background: var(--accent-bg);
}

.cuenta-rol {
  font-size: 14px;
  font-weight: 500;
  color: var(--text-h);
}

.cuenta-ve {
  font-size: 12.5px;
}

/* ---------- Responsive ---------- */
@media (max-width: 880px) {
  .acceso {
    grid-template-columns: 1fr;
  }

  .marca {
    padding: 32px 24px;
  }

  .marca h1 {
    font-size: 26px;
    margin-bottom: 0;
  }

  /* En pantalla estrecha la columna de identidad se reduce a la cabecera. */
  .puntos,
  .norma {
    display: none;
  }

  .logo {
    margin-bottom: 24px;
  }

  .panel {
    padding: 32px 24px 48px;
  }
}
</style>
