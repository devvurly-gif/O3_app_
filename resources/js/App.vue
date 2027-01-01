<template>
  <div id="app" class="antialiased">
    <!-- En veille, la page reste en place mais ne répond plus. -->
    <div :inert="lockedOut">
      <component :is="layout">
        <router-view />
      </component>
    </div>
    <LockScreen v-if="lockedOut" />
    <GlobalToast />
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from './layouts/AppLayout.vue'
import PosLayout from './layouts/PosLayout.vue'
import GlobalToast from './components/GlobalToast.vue'
import LockScreen from './components/LockScreen.vue'
import { useAuthStore } from '@/stores/authStore'

const route = useRoute()
const auth = useAuthStore()
const lockedOut = computed(() => auth.locked && auth.isAuthenticated && !route.meta?.guest)

// Pages with meta: { layout: 'app' } get the full shell.
// Pages with meta: { layout: 'pos' } get the POS fullscreen layout.
// Everything else (login, register, etc.) renders bare.
const layout = computed(() => {
  if (route.meta?.layout === 'app') return AppLayout
  if (route.meta?.layout === 'pos') return PosLayout
  return 'div'
})
</script>

<style scoped></style>
