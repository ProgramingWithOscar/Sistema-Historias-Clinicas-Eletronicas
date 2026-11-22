<script setup>
import { onMounted } from 'vue'
import AppShell from './components/AppShell.vue'
import LoginForm from './components/LoginForm.vue'
import AlertsView from './components/views/AlertsView.vue'
import AuditView from './components/views/AuditView.vue'
import CareView from './components/views/CareView.vue'
import DeviceReadingsView from './components/views/DeviceReadingsView.vue'
import DraftsView from './components/views/DraftsView.vue'
import EncountersView from './components/views/EncountersView.vue'
import InteractionsView from './components/views/InteractionsView.vue'
import RecordView from './components/views/RecordView.vue'
import ProtocolsView from './components/views/ProtocolsView.vue'
import InteroperabilityView from './components/views/InteroperabilityView.vue'
import OrdersView from './components/views/OrdersView.vue'
import OverviewView from './components/views/OverviewView.vue'
import ReportsView from './components/views/ReportsView.vue'
import SessionsView from './components/views/SessionsView.vue'
import TreatmentsView from './components/views/TreatmentsView.vue'
import { useAuth } from './composables/useAuth'
import { useNavigation } from './composables/useNavigation'

const { isAuthenticated, ready, restore } = useAuth()
const { current } = useNavigation()

// Cada sección es un componente; `<component :is>` hace de router mínimo.
const vistas = {
  overview: OverviewView,
  care: CareView,
  alerts: AlertsView,
  drafts: DraftsView,
  record: RecordView,
  readings: DeviceReadingsView,
  encounters: EncountersView,
  protocols: ProtocolsView,
  treatments: TreatmentsView,
  orders: OrdersView,
  reports: ReportsView,
  interactions: InteractionsView,
  interop: InteroperabilityView,
  sessions: SessionsView,
  audit: AuditView,
}

onMounted(restore)
</script>

<template>
  <p v-if="!ready" class="cargando">Cargando...</p>

  <AppShell v-else-if="isAuthenticated">
    <!-- `key` fuerza el remontaje al cambiar de sección: cada vista recarga sus datos. -->
    <component :is="vistas[current]" :key="current" />
  </AppShell>

  <LoginForm v-else />
</template>

<style scoped>
.cargando {
  min-height: 100svh;
  display: flex;
  flex-direction: column;
  gap: 28px;
  align-items: center;
  justify-content: center;
  padding: 32px 20px;
  box-sizing: border-box;
}
</style>
