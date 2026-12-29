<template>
  <AppLayout>
    <div class="flex flex-col gap-6">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 class="font-display text-h1 font-bold text-stone-900 dark:text-stone-50">Tableau de bord</h1>
          <p class="text-label text-stone-600 dark:text-stone-400">Vue d'ensemble de l'activité du jour</p>
        </div>
        <div class="flex gap-2">
          <BaseButton variant="secondary">Exporter</BaseButton>
          <BaseButton>Nouvelle vente</BaseButton>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatsCard title="Chiffre d'affaires" :value="184250" format="currency" :trend="12" subtitle="Ce mois" />
        <StatsCard title="Achats" :value="96400" format="currency" :trend="-4" variant="warning" subtitle="Ce mois" />
        <StatsCard title="Encours clients" :value="41300" format="currency" variant="danger" footer="3 factures échues" />
        <StatsCard title="Produits actifs" :value="1284" variant="success" />
      </div>

      <BaseCard title="Derniers documents">
        <div class="flex flex-wrap items-center gap-2">
          <StatusBadge status="draft" />
          <StatusBadge status="confirmed" />
          <StatusBadge status="pending" />
          <StatusBadge status="partial" />
          <StatusBadge status="paid" />
          <StatusBadge status="cancelled" />
        </div>
        <div class="mt-5 grid gap-4 sm:grid-cols-2">
          <BaseInput label="Prix de vente" type="number" model-value="690" helper-text="Hors taxe, en MAD." />
          <BaseInput label="Désignation" model-value="" error="Ce champ est obligatoire." required />
        </div>
      </BaseCard>
    </div>
  </AppLayout>
</template>

<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue'
import BaseButton from '@/components/BaseButton.vue'
import BaseCard from '@/components/BaseCard.vue'
import BaseInput from '@/components/BaseInput.vue'
import StatsCard from '@/components/StatsCard.vue'
import StatusBadge from '@/components/StatusBadge.vue'
</script>
