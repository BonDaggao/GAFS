<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { getSessions, createSession, getSessionOptions } from '@/api/teacher'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataCard from '@/components/ui/DataCard.vue'
import FormDialog from '@/components/ui/FormDialog.vue'
import SearchSelect from '@/components/ui/SearchSelect.vue'
import StatusChip from '@/components/ui/StatusChip.vue'

const router = useRouter()
const loading = ref(false)
const sessions = ref([])
const classes = ref([])
const dialog = ref(false)
const saving = ref(false)
const saveError = ref('')
const formRef = ref(null)

function localDateString() {
  const today = new Date()
  const year = today.getFullYear()
  const month = String(today.getMonth() + 1).padStart(2, '0')
  const day = String(today.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const form = ref({
  teaching_assignment_id: null,
  session_date: localDateString(),
  start_hour: '8',
  start_minute: '00',
  start_period: 'AM',
  end_hour: '9',
  end_minute: '00',
  end_period: 'AM',
})
const timeHours = Array.from({ length: 12 }, (_, index) => String(index + 1))
const timeMinutes = Array.from({ length: 60 }, (_, index) => String(index).padStart(2, '0'))
const timePeriods = ['AM', 'PM']

const prefilledClasses = ref([])

const headers = [
  { title: 'Date', key: 'session_date' },
  { title: 'Subject', key: 'subject.name' },
  { title: 'Program Block', key: 'section.name' },
  { title: 'Start', key: 'start_time' },
  { title: 'End', key: 'end_time' },
  { title: 'Status', key: 'status' },
  { title: 'Actions', key: 'actions', sortable: false },
]

async function loadData() {
  loading.value = true
  try {
    const [sessionsRes, optionsRes] = await Promise.all([getSessions(), getSessionOptions()])
    sessions.value = sessionsRes.data.data ?? sessionsRes.data
    classes.value = optionsRes.data.classes ?? []
    buildPrefilledClasses()
  } finally {
    loading.value = false
  }
}

function openDialog() {
  form.value.teaching_assignment_id = classes.value[0]?.id ?? null
  saveError.value = ''
  dialog.value = true
}

function buildPrefilledClasses() {
  const map = new Map()

  for (const session of sessions.value) {
    const assignmentId = session.teaching_assignment_id
    if (!assignmentId || map.has(assignmentId)) continue

    map.set(assignmentId, {
      teaching_assignment_id: assignmentId,
      subject: session.subject?.name ?? 'Unknown subject',
      section: session.section?.name ?? 'Unknown section',
      start_time: session.start_time,
      end_time: session.end_time,
    })
  }

  prefilledClasses.value = Array.from(map.values())
}

function formatDateFull(value) {
  if (!value) return '—'
  const date = new Date(`${String(value).slice(0, 10)}T00:00:00`)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat(undefined, {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  }).format(date)
}

function formatTime12Hour(value) {
  if (!value) return '—'
  const [hours, minutes] = String(value).slice(0, 5).split(':').map(Number)
  if (!Number.isFinite(hours) || !Number.isFinite(minutes)) return '—'
  const period = hours >= 12 ? 'PM' : 'AM'
  const hour = hours % 12 || 12
  return `${hour}:${String(minutes).padStart(2, '0')} ${period}`
}

function apply12HourTime(prefix, value) {
  if (!value) return

  const [hourValue, minuteValue] = String(value).slice(0, 5).split(':')
  let hour = Number(hourValue)
  const period = hour >= 12 ? 'PM' : 'AM'
  hour = hour % 12 || 12

  form.value[`${prefix}_hour`] = String(hour)
  form.value[`${prefix}_minute`] = minuteValue
  form.value[`${prefix}_period`] = period
}

function startPrefilledSession(prefill) {
  form.value = {
    teaching_assignment_id: prefill.teaching_assignment_id,
    session_date: localDateString(),
    start_hour: '8',
    start_minute: '00',
    start_period: 'AM',
    end_hour: '9',
    end_minute: '00',
    end_period: 'AM',
  }

  apply12HourTime('start', prefill.start_time)
  apply12HourTime('end', prefill.end_time)
  saveError.value = ''
  dialog.value = true
}

async function save() {
  const { valid } = await formRef.value.validate()
  if (!valid) return

  saving.value = true
  saveError.value = ''

  try {
    const { data } = await createSession({
      teaching_assignment_id: form.value.teaching_assignment_id,
      session_date: form.value.session_date,
      start_time: to24Hour('start'),
      end_time: to24Hour('end'),
    })
    dialog.value = false
    await loadData()

    const sessionId = data.data?.id ?? data.id
    if (sessionId) {
      router.push({ name: 'teacher-session-detail', params: { id: sessionId } })
    }
  } catch (error) {
    const validationMessage = Object.values(error.response?.data?.errors ?? {}).flat()[0]
    saveError.value = validationMessage
      || error.response?.data?.message
      || 'Unable to start the session. Please try again.'
  } finally {
    saving.value = false
  }
}

function to24Hour(prefix) {
  let hour = Number(form.value[`${prefix}_hour`]) % 12
  if (form.value[`${prefix}_period`] === 'PM') hour += 12
  return `${String(hour).padStart(2, '0')}:${form.value[`${prefix}_minute`]}`
}

onMounted(loadData)
</script>

<template>
  <div>
    <PageHeader title="Class Sessions" subtitle="Start attendance sessions for your assigned classes.">
      <template #actions>
        <v-btn color="primary" prepend-icon="mdi-plus" @click="openDialog">New Session</v-btn>
      </template>
    </PageHeader>

    <v-card v-if="prefilledClasses.length" class="app-card mb-4">
      <v-card-text>
        <div class="text-subtitle-2 mb-3">Prefilled Sessions</div>
        <div class="d-flex flex-wrap ga-3">
          <v-btn
            v-for="prefill in prefilledClasses"
            :key="prefill.teaching_assignment_id"
            variant="tonal"
            color="primary"
            prepend-icon="mdi-play-circle-outline"
            :loading="saving"
            @click="startPrefilledSession(prefill)"
          >
            {{ prefill.subject }} · {{ prefill.section }} · {{ formatTime12Hour(prefill.start_time) }}-{{ formatTime12Hour(prefill.end_time) }}
          </v-btn>
        </div>
      </v-card-text>
    </v-card>

    <v-alert v-if="saveError" type="error" class="mb-4">
      {{ saveError }}
    </v-alert>

    <DataCard
      :headers="headers"
      :items="sessions"
      :loading="loading"
      search-placeholder="Search sessions..."
      :search-keys="['subject.name', 'section.name', 'session_date', 'status']"
    >
      <template #item.session_date="{ item }">
        {{ formatDateFull(item.session_date) }}
      </template>
      <template #item.start_time="{ item }">
        {{ formatTime12Hour(item.start_time) }}
      </template>
      <template #item.end_time="{ item }">
        {{ formatTime12Hour(item.end_time) }}
      </template>
      <template #item.status="{ item }">
        <StatusChip :value="item.status" preset="session" />
      </template>
      <template #item.actions="{ item }">
        <v-btn
          variant="tonal"
          color="primary"
          size="small"
          @click="router.push({ name: 'teacher-session-detail', params: { id: item.id } })"
        >
          Open
        </v-btn>
      </template>
    </DataCard>

    <FormDialog
      v-model="dialog"
      title="Start Class Session"
      save-label="Start Session"
      :saving="saving"
      @save="save"
    >
      <v-form ref="formRef">
        <v-alert v-if="saveError" type="error" class="mb-4">
          {{ saveError }}
        </v-alert>
        <SearchSelect
          v-model="form.teaching_assignment_id"
          :items="classes"
          item-title="label"
          item-value="id"
          label="Class"
          :rules="[(v) => !!v || 'Required']"
          :disabled="!classes.length"
        />
        <v-row dense class="mt-2">
          <v-col cols="12">
            <v-text-field v-model="form.session_date" label="Date" type="date" :rules="[(v) => !!v || 'Required']" />
          </v-col>
          <v-col cols="12" sm="6">
            <div class="text-subtitle-2 mb-1">Start Time</div>
            <v-row dense>
              <v-col cols="4">
                <v-select v-model="form.start_hour" label="Hour" :items="timeHours" :rules="[(v) => !!v || 'Required']" />
              </v-col>
              <v-col cols="4">
                <v-select v-model="form.start_minute" label="Minute" :items="timeMinutes" :rules="[(v) => !!v || 'Required']" />
              </v-col>
              <v-col cols="4">
                <v-select v-model="form.start_period" label="AM/PM" :items="timePeriods" :rules="[(v) => !!v || 'Required']" />
              </v-col>
            </v-row>
          </v-col>
          <v-col cols="12" sm="6">
            <div class="text-subtitle-2 mb-1">End Time</div>
            <v-row dense>
              <v-col cols="4">
                <v-select v-model="form.end_hour" label="Hour" :items="timeHours" :rules="[(v) => !!v || 'Required']" />
              </v-col>
              <v-col cols="4">
                <v-select v-model="form.end_minute" label="Minute" :items="timeMinutes" :rules="[(v) => !!v || 'Required']" />
              </v-col>
              <v-col cols="4">
                <v-select v-model="form.end_period" label="AM/PM" :items="timePeriods" :rules="[(v) => !!v || 'Required']" />
              </v-col>
            </v-row>
          </v-col>
        </v-row>
        <v-alert v-if="!classes.length" type="warning" class="mt-4">
          Ask an admin to assign classes to your account.
        </v-alert>
      </v-form>
    </FormDialog>
  </div>
</template>
