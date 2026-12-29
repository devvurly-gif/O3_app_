<template>
  <div
    class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-5 transition-shadow duration-150 hover:shadow-raised"
  >
    <div class="flex items-start justify-between gap-3">
      <h3 class="flex items-center gap-2 text-caption font-medium text-stone-600 dark:text-stone-400">
        <span class="w-2 h-2 rounded-full shrink-0" :class="markerClass" aria-hidden="true"></span>
        {{ title }}
      </h3>

      <span
        v-if="trend"
        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-caption font-medium tabular-nums"
        :class="trend > 0 ? 'bg-success-100 text-success-900 dark:bg-success-900/30 dark:text-success-300' : 'bg-danger-100 text-danger-900 dark:bg-danger-900/30 dark:text-danger-300'"
      >
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true">
          <path v-if="trend > 0" stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7" />
          <path v-else stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
        </svg>
        <span class="sr-only">{{ trend > 0 ? 'En hausse de' : 'En baisse de' }}</span>
        {{ Math.abs(trend) }}%
      </span>
    </div>

    <p class="mt-3 font-display text-3xl font-bold tabular-nums leading-tight text-stone-900 dark:text-stone-50">
      {{ formattedValue }}
    </p>
    <p v-if="subtitle" class="mt-1.5 text-label text-stone-600 dark:text-stone-400">{{ subtitle }}</p>

    <p
      v-if="footer"
      class="mt-4 pt-3 border-t border-stone-200 dark:border-stone-800 text-caption text-stone-500 dark:text-stone-400"
    >
      {{ footer }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  title: string
  value: number | string
  subtitle?: string
  footer?: string
  trend?: number
  variant?: 'default' | 'success' | 'warning' | 'danger' | 'info'
  format?: 'number' | 'currency' | 'percentage'
}

const props = withDefaults(defineProps<Props>(), {
  variant: 'default',
  format: 'number',
})

// La couleur signale, elle ne décore pas (charte §1) : un simple repère
// devant le titre porte la variante, la carte reste neutre.
const markerClass = computed(
  () =>
    ({
      default: 'bg-stone-400',
      success: 'bg-success-600',
      warning: 'bg-primary-600',
      danger: 'bg-danger-600',
      info: 'bg-stone-600',
    })[props.variant],
)

const formattedValue = computed(() => {
  const num = typeof props.value === 'string' ? parseFloat(props.value) : props.value

  switch (props.format) {
    case 'currency':
      return new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: 'MAD',
        maximumFractionDigits: 0,
      }).format(num)
    case 'percentage':
      return `${num.toFixed(1)}%`
    default:
      return new Intl.NumberFormat('fr-FR').format(num)
  }
})
</script>
