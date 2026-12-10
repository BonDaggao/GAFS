<script setup>
import { computed, ref } from 'vue'
import { getAttendanceReport, getAttendanceReportPdf } from '@/api/teacher'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataCard from '@/components/ui/DataCard.vue'

const loading = ref(false)
const reports = ref([])
const filters = ref({ from: '', to: '' })
const studentSearch = ref('')
const subjectFilter = ref(null)

const subjects = computed(() => [...new Set(
  reports.value.map((record) => record.class_session?.subject?.name).filter(Boolean),
)].sort())

const filteredReports = computed(() => {
  const query = String(studentSearch.value ?? '').trim().toLowerCase()

  return reports.value.filter((record) => {
    const name = record.student?.user?.name?.toLowerCase() ?? ''
    const matchesName = !query || name.includes(query)
    const matchesSubject = !subjectFilter.value
      || record.class_session?.subject?.name === subjectFilter.value

    return matchesName && matchesSubject
  })
})

const attendanceByDate = computed(() => {
  const days = new Map()

  for (const record of filteredReports.value) {
    if (!['present', 'absent'].includes(record.status)) continue

    const date = String(record.class_session?.session_date ?? '').slice(0, 10)
    if (!date) continue

    if (!days.has(date)) {
      days.set(date, { date, present: [], absent: [] })
    }

    days.get(date)[record.status].push(record)
  }

  return [...days.values()].sort((first, second) => second.date.localeCompare(first.date))
})

const headers = [
  { title: 'Student', key: 'student.user.name' },
  { title: 'Date', key: 'class_session.session_date' },
  { title: 'Program Block', key: 'class_session.section.name' },
  { title: 'Subject', key: 'class_session.subject.name' },
  { title: 'Status', key: 'status' },
]

function formatSessionDate(value) {
  if (!value) return '—'

  const normalizedValue = String(value).replace(/(\.\d{3})\d+(?=Z$)/, '$1')
  const date = new Date(normalizedValue)
  if (Number.isNaN(date.getTime())) return '—'

  return new Intl.DateTimeFormat(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    timeZone: 'Asia/Manila',
  }).format(date)
}

async function fetchReports() {
  loading.value = true
  try {
    const { data } = await getAttendanceReport(filters.value)
    reports.value = data.data ?? []
  } finally {
    loading.value = false
  }
}

async function exportPdf() {
  const { data } = await getAttendanceReportPdf({
    ...filters.value,
    student: studentSearch.value || undefined,
    subject: subjectFilter.value || undefined,
  })
  const url = window.URL.createObjectURL(data)
  const link = document.createElement('a')
  link.href = url
  link.download = 'attendance-report.pdf'
  link.click()
  window.URL.revokeObjectURL(url)
}
</script>

<template>
  <div>
    <PageHeader title="Attendance Reports" subtitle="Review and export attendance for your classes." />

    <v-card class="app-card mb-4">
      <v-card-text>
        <v-row dense>
          <v-col cols="12" md="4">
            <v-text-field v-model="filters.from" label="From" type="date" prepend-inner-icon="mdi-calendar-start" />
          </v-col>
          <v-col cols="12" md="4">
            <v-text-field v-model="filters.to" label="To" type="date" prepend-inner-icon="mdi-calendar-end" />
          </v-col>
          <v-col cols="12" md="4" class="d-flex align-center ga-2">
            <v-btn color="primary" prepend-icon="mdi-chart-box-outline" :loading="loading" @click="fetchReports">
              Generate
            </v-btn>
            <v-btn
              variant="tonal"
              prepend-icon="mdi-download"
              :disabled="!filteredReports.length"
              @click="exportPdf"
            >
              Export PDF
            </v-btn>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <DataCard
      :headers="headers"
      :items="filteredReports"
      :loading="loading"
      :searchable="false"
    >
      <template #item.class_session.session_date="{ item }">
        {{ formatSessionDate(item.class_session?.session_date) }}
      </template>
      <template #toolbar>
        <v-text-field
          v-model="studentSearch"
          placeholder="Search student..."
          prepend-inner-icon="mdi-magnify"
          hide-details
          density="compact"
          style="max-width: 240px"
          clearable
        />
        <v-select
          v-model="subjectFilter"
          :items="subjects"
          label="Subject"
          prepend-inner-icon="mdi-book-open-variant"
          hide-details
          density="compact"
          style="max-width: 220px"
          clearable
        />
      </template>
    </DataCard>

    <v-card
      v-for="day in attendanceByDate"
      :key="day.date"
      class="app-card mt-4"
    >
      <v-card-title class="d-flex flex-wrap align-center ga-2 pa-4">
        <v-icon icon="mdi-calendar" color="primary" />
        <span>{{ formatSessionDate(day.date) }}</span>
        <v-spacer />
        <v-chip size="small" color="success" variant="tonal">
          Present {{ day.present.length }}
        </v-chip>
        <v-chip size="small" color="error" variant="tonal">
          Absent {{ day.absent.length }}
        </v-chip>
      </v-card-title>
      <v-divider />
      <v-row dense class="pa-2">
        <v-col cols="12" md="6">
          <div class="d-flex align-center px-2 pt-2">
            <v-icon icon="mdi-check-circle-outline" color="success" class="mr-2" />
            <span class="text-subtitle-2 font-weight-medium">Present Students</span>
          </div>
          <v-list v-if="day.present.length" density="compact">
            <v-list-item v-for="record in day.present" :key="record.id">
              <template #prepend>
                <v-avatar color="success" variant="tonal" size="32">
                  <v-icon icon="mdi-account-check-outline" size="18" />
                </v-avatar>
              </template>
              <v-list-item-title>{{ record.student?.user?.name ?? 'Unknown student' }}</v-list-item-title>
              <v-list-item-subtitle>
                {{ record.class_session?.subject?.name ?? 'Unknown subject' }}
              </v-list-item-subtitle>
            </v-list-item>
          </v-list>
          <v-card-text v-else class="text-medium-emphasis">No present students.</v-card-text>
        </v-col>

        <v-col cols="12" md="6">
          <div class="d-flex align-center px-2 pt-2">
            <v-icon icon="mdi-close-circle-outline" color="error" class="mr-2" />
            <span class="text-subtitle-2 font-weight-medium">Absent Students</span>
          </div>
          <v-list v-if="day.absent.length" density="compact">
            <v-list-item v-for="record in day.absent" :key="record.id">
              <template #prepend>
                <v-avatar color="error" variant="tonal" size="32">
                  <v-icon icon="mdi-account-off-outline" size="18" />
                </v-avatar>
              </template>
              <v-list-item-title>{{ record.student?.user?.name ?? 'Unknown student' }}</v-list-item-title>
              <v-list-item-subtitle>
                {{ record.class_session?.subject?.name ?? 'Unknown subject' }}
              </v-list-item-subtitle>
            </v-list-item>
          </v-list>
          <v-card-text v-else class="text-medium-emphasis">No absent students.</v-card-text>
        </v-col>
      </v-row>
    </v-card>
  </div>
</template>