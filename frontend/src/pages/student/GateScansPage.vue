<script setup>
import { computed, onMounted, ref } from 'vue'
import { getGateScans } from '@/api/student'
import PageHeader from '@/components/ui/PageHeader.vue'

const loading = ref(true)
const loadingRecords = ref(false)
const error = ref('')
const dates = ref([])
const selectedDate = ref('')
const records = ref([])

const periods = [
  { key: 'morning', title: 'Morning', icon: 'mdi-weather-sunset-up' },
  { key: 'afternoon', title: 'Afternoon', icon: 'mdi-weather-sunny' },
]

const scansByPeriod = computed(() => {
  const grouped = { morning: [], afternoon: [] }

  for (const record of records.value) {
    if (grouped[record.period]) grouped[record.period].push(record)
  }

  return grouped
})

function formatDate(date) {
  return new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
    weekday: 'short',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

function formatTime(dateTime) {
  if (!dateTime) return '—'
  return new Date(dateTime).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
}

function scanLabel(record) {
  if (record.scan_type === 'duplicate') return 'Repeat scan (still IN)'
  return record.scan_type.toUpperCase()
}

function scanColor(record) {
  if (record.scan_type === 'out') return 'blue'
  if (record.scan_type === 'duplicate') return 'warning'
  return 'success'
}

async function loadScans(date) {
  if (date) loadingRecords.value = true
  else loading.value = true
  error.value = ''

  try {
    const { data } = await getGateScans(date)
    dates.value = data.dates
    selectedDate.value = data.selected_date || date || ''
    records.value = data.records
  } catch (err) {
    error.value = err.response?.data?.message || 'Could not load your gate scan history.'
  } finally {
    loading.value = false
    loadingRecords.value = false
  }
}

function selectDate(date) {
  if (date === selectedDate.value) return
  selectedDate.value = date
  loadScans(date)
}

onMounted(() => loadScans())
</script>

<template>
  <div>
    <PageHeader
      title="Gate Scan"
      subtitle="Review your morning and afternoon gate IN and OUT scans by date."
    />

    <v-alert v-if="error" type="error" variant="tonal" class="mb-4">
      {{ error }}
      <template #append>
        <v-btn variant="text" @click="loadScans(selectedDate || undefined)">Retry</v-btn>
      </template>
    </v-alert>

    <v-row>
      <v-col cols="12" md="3">
        <v-card class="app-card h-100">
          <v-card-title class="text-subtitle-1 font-weight-bold">Dates</v-card-title>
          <v-divider />
          <v-card-text v-if="loading" class="d-flex justify-center py-8">
            <v-progress-circular indeterminate color="primary" />
          </v-card-text>
          <v-list v-else-if="dates.length" density="comfortable" nav>
            <v-list-item
              v-for="date in dates"
              :key="date"
              :active="date === selectedDate"
              :title="formatDate(date)"
              prepend-icon="mdi-calendar-blank-outline"
              rounded="lg"
              @click="selectDate(date)"
            />
          </v-list>
          <v-card-text v-else class="text-body-2 text-medium-emphasis">
            No gate scans have been recorded yet.
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" md="9">
        <template v-if="selectedDate">
          <div class="d-flex flex-wrap align-center justify-space-between mb-3 ga-2">
            <h2 class="text-h6 font-weight-bold">{{ formatDate(selectedDate) }}</h2>
            <v-btn
              variant="tonal"
              prepend-icon="mdi-refresh"
              :loading="loadingRecords"
              @click="loadScans(selectedDate)"
            >
              Refresh
            </v-btn>
          </div>

          <v-row>
            <v-col v-for="period in periods" :key="period.key" cols="12" lg="6">
              <v-card class="app-card h-100" :loading="loadingRecords">
                <v-card-title class="d-flex align-center ga-2">
                  <v-icon :icon="period.icon" color="primary" />
                  <span>{{ period.title }}</span>
                </v-card-title>
                <v-divider />
                <v-list v-if="scansByPeriod[period.key].length" density="comfortable">
                  <v-list-item
                    v-for="record in scansByPeriod[period.key]"
                    :key="record.id"
                    :title="scanLabel(record)"
                    :subtitle="`Scan ${record.scan_number}`"
                    prepend-icon="mdi-clock-outline"
                  >
                    <template #append>
                      <v-chip :color="scanColor(record)" size="small" variant="tonal">
                        {{ formatTime(record.scanned_at) }}
                      </v-chip>
                    </template>
                  </v-list-item>
                </v-list>
                <v-card-text v-else class="text-body-2 text-medium-emphasis">
                  No {{ period.title.toLowerCase() }} scans for this date.
                </v-card-text>
              </v-card>
            </v-col>
          </v-row>
        </template>
        <v-card v-else-if="!loading" class="app-card">
          <v-card-text class="text-center text-medium-emphasis py-10">
            Your gate scan history will appear here after your first scan.
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>
