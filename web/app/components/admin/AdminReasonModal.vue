<script setup lang="ts">
const open = defineModel<boolean>({ default: false })
const props = defineProps<{ title: string, confirmLabel: string, requireReason?: boolean, danger?: boolean, busy?: boolean, description?: string }>()
const emit = defineEmits<{ confirm: [reason: string] }>()
const reason = ref('')
watch(open, (v) => { if (v) reason.value = '' })
const canConfirm = computed(() => !props.busy && (!props.requireReason || reason.value.trim().length > 0))
</script>

<template>
  <UiModal v-model="open" :title="title">
    <p v-if="description" class="mb-4 text-sm text-muted">{{ description }}</p>
    <slot />
    <label v-if="requireReason" class="block">
      <span class="label">Reason</span>
      <textarea v-model="reason" rows="3" maxlength="255" class="input mt-1.5 w-full" placeholder="The customer sees this reason." />
    </label>
    <div class="mt-5 flex justify-end gap-2">
      <button class="btn-ghost" @click="open = false">Cancel</button>
      <button :class="danger ? 'btn-danger' : 'btn-primary'" :disabled="!canConfirm" @click="emit('confirm', reason.trim())">
        {{ confirmLabel }}
      </button>
    </div>
  </UiModal>
</template>
