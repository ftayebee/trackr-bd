<script setup lang="ts">
import type { Invitation } from '~/utils/types'

definePageMeta({ layout: 'auth' })
useSeoMeta({ title: 'Invitation · Trackr' })

const route = useRoute()
const auth = useAuth()
const toast = useToast()
const token = route.params.token as string
const invitation = ref<Invitation | null>(null)
const error = ref('')
const busy = ref(false)

onMounted(async () => {
  try {
    invitation.value = (await api<{ data: Invitation }>(`/api/v1/invitations/${token}`)).data
  } catch (e) {
    error.value = toApiError(e).message
  }
  if (!auth.loaded) await auth.fetchMe()
})

const wrongAccount = computed(() => auth.user && invitation.value && auth.user.email.toLowerCase() !== invitation.value.email.toLowerCase())

async function accept() {
  busy.value = true
  try {
    await api(`/api/v1/invitations/${token}/accept`, { method: 'POST' })
    await auth.fetchMe()
    toast.ok(`You joined ${invitation.value?.workspace.name}`)
    await navigateTo('/app')
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="card p-7">
    <template v-if="error && !invitation">
      <h1 class="font-display text-2xl font-semibold">Invitation unavailable</h1>
      <p class="mt-2 text-sm text-muted">{{ error }}</p>
      <NuxtLink to="/login" class="btn-ghost mt-6 w-full">Go to sign in</NuxtLink>
    </template>
    <template v-else-if="invitation">
      <p class="label">Invitation</p>
      <h1 class="font-display text-2xl font-semibold">Join {{ invitation.workspace.name }}</h1>
      <p class="mt-2 text-sm text-muted">
        {{ invitation.invited_by }} invited <span class="text-fg">{{ invitation.email }}</span> as
        <span class="capitalize text-signal">{{ invitation.role }}</span>.
      </p>
      <p v-if="error" class="mt-4 text-sm text-bad">{{ error }}</p>

      <div class="mt-6 space-y-2">
        <template v-if="!auth.user">
          <NuxtLink :to="{ path: '/register', query: { redirect: route.fullPath, email: invitation.email } }" class="btn-primary w-full">Create account to join</NuxtLink>
          <NuxtLink :to="{ path: '/login', query: { redirect: route.fullPath } }" class="btn-ghost w-full">I already have an account</NuxtLink>
        </template>
        <template v-else-if="wrongAccount">
          <p class="text-sm text-warn">You're signed in as {{ auth.user.email }}. Sign in as {{ invitation.email }} to accept.</p>
          <button class="btn-ghost w-full" @click="auth.logout()">Sign out</button>
        </template>
        <button v-else class="btn-primary w-full" :disabled="busy" @click="accept"><UiSpinner v-if="busy" /> Accept invitation</button>
      </div>
    </template>
    <div v-else class="grid place-items-center py-10 text-muted"><UiSpinner /></div>
  </div>
</template>
