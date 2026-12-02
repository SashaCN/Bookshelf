<script setup lang="ts">
import { ref } from 'vue'

// Attributes (id, name, autocomplete, required, minlength, aria-*) belong to the <input>, not to the wrapper.
defineOptions({ inheritAttrs: false })

const model = defineModel<string>({ required: true })
const visible = ref(false)
</script>

<template>
  <div class="relative">
    <input
      v-bind="$attrs"
      v-model="model"
      :type="visible ? 'text' : 'password'"
      class="min-h-11 w-full rounded-lg border border-line bg-surface py-0 pl-3 pr-12 text-base text-ink outline-none focus:border-accent focus:ring-2 focus:ring-accent/30 aria-[invalid=true]:border-danger"
    >
    <button
      type="button"
      :aria-label="visible ? $t('auth.hidePassword') : $t('auth.showPassword')"
      :aria-pressed="visible"
      class="absolute inset-y-0 right-0 flex min-h-11 min-w-11 items-center justify-center rounded-lg text-ink-muted"
      @click="visible = !visible"
    >
      <svg v-if="visible" viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M3 3l18 18" />
        <path d="M10.6 6.1A9.8 9.8 0 0 1 12 6c5 0 8.5 4.2 9.5 6a12 12 0 0 1-2.6 3.2M6.5 7.6A12.4 12.4 0 0 0 2.5 12c1 1.8 4.5 6 9.5 6a9.6 9.6 0 0 0 4-.9" />
        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" />
      </svg>
      <svg v-else viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M2.5 12C3.5 10.2 7 6 12 6s8.5 4.2 9.5 6c-1 1.8-4.5 6-9.5 6S3.5 13.8 2.5 12z" />
        <circle cx="12" cy="12" r="3" />
      </svg>
    </button>
  </div>
</template>
