<script setup lang="ts">
import { smsParts } from '~/utils/sms'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Follow-up texts · Admin · Trackr' })

type Locale = 'bn' | 'en'
interface Text { value: string, default: string, custom: boolean }
interface Message {
  key: string
  label: string
  channels: ('email' | 'sms')[]
  urgent: boolean
  placeholders: Record<string, string[]>
  limits: Record<string, number>
  texts: Record<Locale, Record<string, Text>>
}
interface Preview { subject: string | null, html: string | null, sms: string | null }

const PART_LABELS: Record<string, string> = {
  subject: 'Subject', lines: 'Email text', action: 'Button', reason: 'Footer note', sms: 'SMS',
  greeting: 'Greeting', greeting_plain: 'Greeting when the name is unknown', salutation: 'Sign-off', unsubscribe: 'Unsubscribe line',
}
const LANGUAGES: { code: Locale, name: string }[] = [{ code: 'bn', name: 'Bangla' }, { code: 'en', name: 'English' }]

const toast = useToast()
const messages = ref<Message[]>([])
const loaded = ref(false)
const locale = ref<Locale>('bn')
const open = ref<string | null>(null)
/** What is typed for the open message, by part. */
const form = ref<Record<string, string>>({})
const errors = ref<Record<string, string[]>>({})
const preview = ref<Preview | null>(null)
const busy = ref<'save' | 'preview' | 'reset' | null>(null)

onMounted(async () => {
  messages.value = (await api<{ data: { messages: Message[] } }>('/api/v1/admin/followup-texts')).data.messages
  loaded.value = true
})

const current = computed(() => messages.value.find(m => m.key === open.value) ?? null)
const edited = (m: Message) => Object.values(m.texts[locale.value]).some(t => t.custom)
const dirty = computed(() => !!current.value && Object.entries(current.value.texts[locale.value]).some(([part, t]) => form.value[part] !== t.value))

function fill(m: Message) {
  form.value = Object.fromEntries(Object.entries(m.texts[locale.value]).map(([part, t]) => [part, t.value]))
  errors.value = {}
  preview.value = null
}
function toggle(m: Message) {
  if (open.value === m.key) { open.value = null; return }
  open.value = m.key
  fill(m)
}
watch(locale, () => { if (current.value) fill(current.value) })

function hint(m: Message, part: string) {
  const names = m.placeholders[part] ?? []
  const use = names.length ? `Can use: ${names.map(n => `:${n}`).join(', ')}.` : 'No placeholders.'
  if (part === 'lines') return `One paragraph per block; leave an empty line between paragraphs. ${use}`
  if (part === 'unsubscribe') return `Must contain :url, the link people unsubscribe with. Write the link as [text](:url).`
  return use
}
const sms = computed(() => smsParts(form.value.sms ?? ''))

function replace(m: Message) {
  const i = messages.value.findIndex(x => x.key === m.key)
  messages.value[i] = m
  fill(m)
}
async function run(action: 'save' | 'preview' | 'reset') {
  const m = current.value!
  const path = `/api/v1/admin/followup-texts/${m.key}/${locale.value}`
  errors.value = {}
  busy.value = action
  try {
    if (action === 'preview') {
      preview.value = (await api<{ data: Preview }>(`${path}/preview`, { method: 'POST', body: { parts: form.value } })).data
    } else if (action === 'save') {
      replace((await api<{ data: Message }>(path, { method: 'PUT', body: { parts: form.value } })).data)
      toast.ok('Text saved')
    } else {
      replace((await api<{ data: Message }>(path, { method: 'DELETE' })).data)
      toast.ok('Back to the default text')
    }
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    if (!Object.keys(err.errors).length) toast.bad(err.message)
  } finally { busy.value = null }
}
</script>

<template>
  <div>
    <AdminPageHeader title="Follow-up texts" subtitle="The words of every reminder email and SMS, in both languages. A saved text is used from the next hourly run.">
      <template #actions>
        <div class="inline-flex rounded-full bg-surface p-0.5 text-xs ring-1 ring-line" role="group" aria-label="Language">
          <button
            v-for="l in LANGUAGES" :key="l.code" type="button" class="rounded-full px-3 py-1.5"
            :class="locale === l.code ? 'bg-signal text-ink font-medium' : 'text-muted hover:text-fg'" :aria-pressed="locale === l.code" @click="locale = l.code"
          >
            {{ l.name }}
          </button>
        </div>
      </template>
    </AdminPageHeader>

    <div v-if="!loaded" class="card mt-6 h-64 animate-pulse" />
    <div v-else class="mt-6 space-y-3">
      <p class="text-sm text-muted">
        Users get Bangla unless they chose English on their Account page. Words such as <span class="mono">:container</span> are placeholders, replaced with the real name when the message is sent. Who gets each message, and when, is not changed here.
      </p>
      <section v-for="m in messages" :key="m.key" class="card overflow-hidden" :data-testid="`text-${m.key}`">
        <h2>
          <button type="button" class="flex w-full flex-wrap items-center gap-2 px-6 py-4 text-left" :aria-expanded="open === m.key" @click="toggle(m)">
            <span class="font-display text-base font-semibold">{{ m.label }}</span>
            <span class="ml-auto flex items-center gap-2">
              <span v-if="edited(m)" class="rounded-full bg-signal/15 px-2 py-0.5 text-xs text-signal">Edited</span>
              <span v-for="c in m.channels" :key="c" class="rounded-full bg-surface-2 px-2 py-0.5 text-xs text-muted">{{ c === 'sms' ? 'SMS' : 'Email' }}</span>
            </span>
          </button>
        </h2>

        <div v-if="open === m.key" class="border-t border-line px-6 py-5">
          <p v-if="m.urgent" class="mb-4 text-xs text-faint">A service alert: it is sent even to people who unsubscribed, so its email has no unsubscribe line.</p>
          <div class="grid gap-4">
            <UiField
              v-for="(_, part) in m.texts[locale]" :id="`t-${m.key}-${part}`" :key="part"
              :label="PART_LABELS[part] ?? String(part)" :hint="hint(m, String(part))" :error="errors[`parts.${part}`]"
            >
              <textarea
                v-if="part === 'lines' || part === 'sms'" :id="`t-${m.key}-${part}`" v-model="form[part]"
                :rows="part === 'lines' ? 9 : 3" :maxlength="m.limits[part]" class="input mt-1.5 w-full"
              />
              <input v-else :id="`t-${m.key}-${part}`" v-model="form[part]" :maxlength="m.limits[part]" class="input mt-1.5 w-full">
              <p v-if="part === 'sms'" class="mt-1.5 text-xs" :class="sms.parts > 1 ? 'text-warn' : 'text-faint'">
                <span data-testid="sms-count">{{ sms.length }} characters · {{ sms.parts }} SMS</span>
                <span v-if="sms.unicode"> (Bangla text: 70 characters fit in one SMS)</span><span v-else> (160 characters fit in one SMS)</span>. Counted before names are filled in.
              </p>
            </UiField>
          </div>

          <div class="mt-5 flex flex-wrap items-center gap-2">
            <button class="btn-primary" :disabled="busy !== null || !dirty" @click="run('save')">Save</button>
            <button class="btn-ghost" :disabled="busy !== null" @click="run('preview')">Preview</button>
            <button v-if="edited(m)" class="btn-ghost text-bad" :disabled="busy !== null" @click="run('reset')">Reset to default</button>
            <span v-if="dirty" class="text-xs text-faint">Not saved yet.</span>
          </div>

          <div v-if="preview" class="mt-5 rounded-lg border border-line p-4" data-testid="preview">
            <p class="label">Preview with sample names, not saved</p>
            <template v-if="preview.html">
              <p class="mt-2 text-sm"><span class="text-muted">Subject:</span> {{ preview.subject }}</p>
              <iframe :srcdoc="preview.html" sandbox="" title="Email preview" class="mt-3 h-[560px] w-full rounded-lg border border-line bg-white" />
            </template>
            <template v-if="preview.sms">
              <p class="mt-3 text-sm text-muted">SMS:</p>
              <p class="mono mt-1 whitespace-pre-wrap rounded-lg bg-surface-2 p-3 text-sm">{{ preview.sms }}</p>
            </template>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>
