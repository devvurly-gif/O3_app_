<script setup lang="ts">
interface Props {
  title?: string
  padded?: boolean
}

withDefaults(defineProps<Props>(), {
  padded: true,
})
</script>

<template>
  <div
    class="bg-white dark:bg-stone-900 rounded-xl border border-stone-200 dark:border-stone-800"
  >
    <div
      v-if="title || $slots.header"
      class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-stone-200 dark:border-stone-800"
    >
      <slot name="header">
        <h3 class="text-label font-semibold text-stone-900 dark:text-stone-50">{{ title }}</h3>
      </slot>
    </div>

    <div :class="padded ? 'p-5' : ''">
      <slot />
    </div>

    <div
      v-if="$slots.footer"
      class="px-5 py-3 border-t border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/40 rounded-b-xl"
    >
      <slot name="footer" />
    </div>
  </div>
</template>
