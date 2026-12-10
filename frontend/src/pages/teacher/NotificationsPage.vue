<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { getGateNotifications } from '@/api/teacher'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataCard from '@/components/ui/DataCard.vue'

const loading = ref(false)
const error = ref('')
const notifications = ref([])
const gateScans = ref([])
const students = ref([])
const todayKey = ref(manilaDateKey())
let dayRefreshTimer

const todayGateScans = computed(() => gateScans.value.filter((item) => item.scan_date === todayKey.value))
const previousGateScans = computed(() => gateScans.value.filter((item) => item.scan_date !== todayKey.value))
const todayNotifications = computed(() => notifications.value.filter((item) => (
  notificationDateKey(item) === todayKey.value
)))
const previousNotifications = computed(() => notifications.value.filter((item) => (
  notificationDateKey(item) !== todayKey.value
)))

const notificationHeaders = [
  { title: 'Student', key: 'student_name' },
  { title: 'Parent/Guardian', key: 'parent_names' },
  { title: 'Status', key: 'status' },
  { title: 'Sent at', key: 'sent_at' },
]

const gateScanHeaders = [
  { title: 'Student', key: 'student_name' },
  { title: 'Section', key: 'section' },
  { title: 'Period', key: 'period' },
  { title: 'Scan', key: 'scan_type' },
  { title: 'Scanned at', key: 'scanned_at' },
]

const contactHeaders = [
  { title: 'Student', key: 'name' },
  { title: 'Student No.', key: 'student_number' },
  { title: 'Grade', key: 'grade_level' },
  { title: 'Section', key: 'section' },
  { title: 'Parent/Guardian', key: 'parents' },
  { title: 'Parent Email', key: 'parent_email' },
  { title: 'SMS Number', key: 'parent_guardian_number' },
]

function manilaDateKey(value = new Date()) {
  const date = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(date.getTime())) return ''

  const parts = new Intl.DateTimeFormat('en', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    timeZone: 'Asia/Manila',
  }).formatToParts(date)
  const part = (type) => parts.find((item) => item.type === type)?.value

  return `${part('year')}-${part('month')}-${part('day')}`
}

function notificationDateKey(item) {
  if (/^\d{4}-\d{2}-\d{2}$/.test(item.scan_date ?? '')) {
    return item.scan_date
  }

  return manilaDateKey(item.sent_at || item.created_at)
}

function formatDateTime(value) {
  if (!value) return '—'

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'

  return new Intl.DateTimeFormat(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    timeZone: 'Asia/Manila',
  }).format(date)
}

function statusColor(status) {
  return {
    sent: 'success',
    pending: 'warning',
    failed: 'error',
  }[status] ?? 'default'
}

function statusLabel(status) {
  return {
    sent: 'Sent',
    pending: 'Pending',
    failed: 'Failed',
  }[status] ?? status
}

function parentEmails(item) {
  const emails = item.parents?.map((parent) => parent.email).filter(Boolean) ?? []
  return item.parent_email || emails.join(', ') || '—'
}

function errorMessage(error) {
  return error.response?.data?.message
    || error.message
    || 'Could not load email and SMS notifications.'
}

async function loadNotifications() {
  loading.value = true
  error.value = ''

  try {
    const { data } = await getGateNotifications()
    gateScans.value = data.gate_scans ?? []
    notifications.value = data.notifications ?? []
    students.value = data.students ?? []
  } catch (requestError) {
    error.value = errorMessage(requestError)
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  loadNotifications()
  dayRefreshTimer = window.setInterval(() => {
    const currentDay = manilaDateKey()
    if (currentDay !== todayKey.value) {
      todayKey.value = currentDay
      loadNotifications()
    }
  }, 60_000)
})

onUnmounted(() => {
  window.clearInterval(dayRefreshTimer)
})
</script>

<template>
  <div>
    <PageHeader
      title="Parents & Notifications"
      subtitle="See each student's daily gate scan and whether a parent/guardian notification was sent."
    />

    <v-alert v-if="error" type="error" variant="tonal" class="mb-4">
      {{ error }}
    </v-alert>

    <DataCard
      title="Today's Gate Scans"
      :headers="gateScanHeaders"
      :items="todayGateScans"
      :loading="loading"
      :search-keys="['student_name', 'section', 'period', 'scan_type']"
      search-placeholder="Search student or scan..."
      class="mb-4"
    >
      <template #toolbar>
        <v-btn
          variant="tonal"
          prepend-icon="mdi-refresh"
          :loading="loading"
          @click="loadNotifications"
        >
          Refresh
        </v-btn>
      </template>
      <template #item.period="{ item }">
        {{ item.period ? item.period.charAt(0).toUpperCase() + item.period.slice(1) : '—' }}
      </template>
      <template #item.scan_type="{ item }">
        {{ item.scan_type ? item.scan_type.toUpperCase() : '—' }}
      </template>
      <template #item.scanned_at="{ item }">
        {{ formatDateTime(item.scanned_at) }}
      </template>
    </DataCard>

    <DataCard
      v-if="previousGateScans.length"
      title="Previous Gate Scans"
      :headers="gateScanHeaders"
      :items="previousGateScans"
      :loading="loading"
      :search-keys="['student_name', 'section', 'period', 'scan_type']"
      search-placeholder="Search student or scan..."
      class="mb-4"
    >
      <template #item.period="{ item }">
        {{ item.period ? item.period.charAt(0).toUpperCase() + item.period.slice(1) : '—' }}
      </template>
      <template #item.scan_type="{ item }">
        {{ item.scan_type ? item.scan_type.toUpperCase() : '—' }}
      </template>
      <template #item.scanned_at="{ item }">
        {{ formatDateTime(item.scanned_at) }}
      </template>
    </DataCard>

    <DataCard
      title="Today's Gate Scans & Parent Notifications"
      :headers="notificationHeaders"
      :items="todayNotifications"
      :loading="loading"
      :search-keys="['student_name', 'parent_names', 'status']"
      search-placeholder="Search student or parent..."
    >
      <template #toolbar>
        <v-btn
          variant="tonal"
          prepend-icon="mdi-refresh"
          :loading="loading"
          @click="loadNotifications"
        >
          Refresh
        </v-btn>
      </template>
      <template #item.status="{ item }">
        <v-chip :color="statusColor(item.status)" size="small" variant="tonal">
          {{ statusLabel(item.status) }}
        </v-chip>
        <div v-if="item.failure_reason" class="text-caption text-error mt-1">
          {{ item.failure_reason }}
        </div>
      </template>
      <template #item.sent_at="{ item }">
        {{ formatDateTime(item.sent_at || item.created_at) }}
      </template>
    </DataCard>

    <v-alert
      v-if="!loading && !error && !todayNotifications.length && previousNotifications.length"
      type="info"
      variant="tonal"
      class="mt-4"
    >
      No gate-scan notifications have been recorded today.
    </v-alert>

    <DataCard
      v-if="previousNotifications.length"
      title="Previous Gate Scans & Parent Notifications"
      :headers="notificationHeaders"
      :items="previousNotifications"
      :loading="loading"
      :search-keys="['student_name', 'parent_names', 'status']"
      search-placeholder="Search student or parent..."
      class="mt-4"
    >
      <template #item.status="{ item }">
        <v-chip :color="statusColor(item.status)" size="small" variant="tonal">
          {{ statusLabel(item.status) }}
        </v-chip>
        <div v-if="item.failure_reason" class="text-caption text-error mt-1">
          {{ item.failure_reason }}
        </div>
      </template>
      <template #item.sent_at="{ item }">
        {{ formatDateTime(item.sent_at || item.created_at) }}
      </template>
    </DataCard>

    <v-alert v-if="!loading && !error && !notifications.length" type="info" variant="tonal" class="mt-4">
      No gate-scan notifications have been recorded for your students yet.
    </v-alert>

    <DataCard
      title="Your Students & Parent/Guardian Contacts"
      :headers="contactHeaders"
      :items="students"
      :loading="loading"
      :search-keys="['name', 'student_number', 'section', 'parent_email', 'parent_guardian_number']"
      search-placeholder="Search student or contact..."
      class="mt-4"
    >
      <template #item.parents="{ item }">
        <div v-if="item.parents?.length">
          <div v-for="(parent, index) in item.parents" :key="parent.email || parent.name || index">
            {{ parent.name || parent.email }}
          </div>
        </div>
        <span v-else>—</span>
      </template>
      <template #item.parent_email="{ item }">
        {{ parentEmails(item) }}
      </template>
      <template #item.parent_guardian_number="{ item }">
        {{ item.parent_guardian_number || '—' }}
      </template>
    </DataCard>
  </div>
</template>
