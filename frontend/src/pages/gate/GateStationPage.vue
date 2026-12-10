<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue'
import { getGateKey, setGateKey, clearGateKey, scanGateToken } from '@/api/gate'
import QrScanner from '@/components/QrScanner.vue'

const MODE_KEY = 'gafs_gate_scan_mode'

const gateKeyInput = ref('')
const configured = ref(!!getGateKey())
const scanMode = ref(localStorage.getItem(MODE_KEY) === 'camera' ? 'camera' : 'usb')
const scanInput = ref('')
const scanInputEl = ref(null)
const submitting = ref(false)
const cameraActive = ref(true)
const result = ref(null)
const recent = ref([])
const clock = ref(new Date())

let resultTimer = null
let clockTimer = null
let focusTimer = null

const isCameraMode = computed(() => scanMode.value === 'camera')

const resultTone = computed(() => {
  if (!result.value) return 'idle'
  if (['ok', 'checked_in', 'checked_out'].includes(result.value.status)) return 'success'
  if (['already_scanned', 'duplicate_scan', 'period_complete'].includes(result.value.status)) return 'warning'
  return 'error'
})

const resultTitle = computed(() => {
  if (!result.value) return 'Ready to scan'
  if (result.value.status === 'ok' || result.value.status === 'checked_in') return 'IN recorded'
  if (result.value.status === 'checked_out') return 'OUT recorded'
  if (result.value.status === 'duplicate_scan') return 'Duplicate scan'
  if (result.value.status === 'period_complete') {
    return result.value.period === 'morning' ? 'Morning scans complete' : 'Afternoon scans complete'
  }
  if (result.value.status === 'already_scanned') return 'Already recorded'
  return 'Scan failed'
})

const resultMessage = computed(() => {
  if (!result.value) {
    return isCameraMode.value
      ? 'Hold the student QR in front of the laptop camera'
      : 'Point the student QR at the USB scanner'
  }
  return result.value.message || ''
})

function formatTime(value) {
  if (!value) return '—'
  return new Date(value).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
}

function formatDate(value) {
  if (!value) return '—'
  const [year, month, day] = value.split('-').map(Number)
  return new Date(year, month - 1, day).toLocaleDateString([], {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  })
}

function saveKey() {
  const key = gateKeyInput.value.trim()
  if (!key) return
  setGateKey(key)
  configured.value = true
  nextTick(() => {
    if (!isCameraMode.value) focusScanInput()
  })
}

function disconnect() {
  clearGateKey()
  configured.value = false
  gateKeyInput.value = ''
  result.value = null
  recent.value = []
  cameraActive.value = false
}

function setMode(mode) {
  if (result.value?.student_name) return

  scanMode.value = mode
  localStorage.setItem(MODE_KEY, mode)
  result.value = null

  if (mode === 'camera') {
    cameraActive.value = true
  } else {
    cameraActive.value = false
    nextTick(focusScanInput)
  }
}

function focusScanInput() {
  if (isCameraMode.value) return
  scanInputEl.value?.focus()
}

async function processToken(token) {
  const cleaned = String(token || '').trim()
  if (!cleaned || submitting.value || result.value?.student_name) {
    if (!isCameraMode.value) focusScanInput()
    return
  }

  submitting.value = true
  cameraActive.value = false

  try {
    const { data } = await scanGateToken(cleaned)
    showResult({
      status: data.status,
      message: data.message,
      student_name: data.data?.student_name,
      student_number: data.data?.student_number,
      section: data.data?.section,
      profile_photo_url: data.data?.profile_photo_url,
      morning_time_in: data.data?.morning_time_in,
      afternoon_time_in: data.data?.afternoon_time_in,
      date: data.data?.date,
      period: data.data?.period,
      scan_type: data.data?.scan_type,
    })
  } catch (err) {
    const status = err.response?.data?.status || 'invalid'
    const message =
      err.response?.data?.message ||
      (err.response?.status === 401
        ? 'Gate key rejected. Reconnect with the correct key.'
        : 'Could not reach the server.')

    if (err.response?.status === 401) {
      clearGateKey()
      configured.value = false
    }

    showResult({
      status,
      message,
      student_name: err.response?.data?.data?.student_name,
      student_number: err.response?.data?.data?.student_number,
      section: err.response?.data?.data?.section,
      profile_photo_url: err.response?.data?.data?.profile_photo_url,
    })
  } finally {
    submitting.value = false
  }
}

function handleUsbSubmit() {
  const token = scanInput.value.trim()
  scanInput.value = ''
  processToken(token)
}

function handleCameraScan(token) {
  processToken(token)
}

function showResult(payload) {
  if (resultTimer) clearTimeout(resultTimer)
  result.value = payload

  if (payload.student_name) {
    recent.value = [
      {
        name: payload.student_name,
        number: payload.student_number,
        status: payload.status,
        action: payload.period && payload.scan_type
          ? `${payload.period} ${payload.scan_type.toUpperCase()}`
          : '',
        at: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }),
      },
      ...recent.value,
    ].slice(0, 8)
  } else {
    resultTimer = setTimeout(() => {
      result.value = null
      if (isCameraMode.value) {
        cameraActive.value = true
      } else {
        focusScanInput()
      }
    }, 3500)
  }
}

function acknowledgeResult() {
  if (resultTimer) clearTimeout(resultTimer)
  result.value = null
  if (isCameraMode.value) {
    cameraActive.value = true
  } else {
    nextTick(focusScanInput)
  }
}

function onWindowFocus() {
  if (configured.value && !isCameraMode.value) focusScanInput()
}

watch(isCameraMode, (camera) => {
  if (!configured.value) return
  cameraActive.value = camera && !result.value && !submitting.value
})

onMounted(() => {
  clockTimer = setInterval(() => {
    clock.value = new Date()
  }, 1000)

  focusTimer = setInterval(() => {
    if (
      configured.value &&
      !isCameraMode.value &&
      document.activeElement !== scanInputEl.value
    ) {
      focusScanInput()
    }
  }, 1500)

  window.addEventListener('focus', onWindowFocus)
  nextTick(() => {
    if (configured.value && isCameraMode.value) {
      cameraActive.value = true
    } else {
      focusScanInput()
    }
  })
})

onUnmounted(() => {
  if (resultTimer) clearTimeout(resultTimer)
  if (clockTimer) clearInterval(clockTimer)
  if (focusTimer) clearInterval(focusTimer)
  window.removeEventListener('focus', onWindowFocus)
})
</script>

<template>
  <div class="gate-station" :class="`gate-station--${resultTone}`">
    <!-- Setup: enter gate API key once on this laptop -->
    <div v-if="!configured" class="gate-setup">
      <div class="gate-setup-card">
        <div class="gate-badge">Gate Station</div>
        <h1>Connect scanner laptop</h1>
        <p>
          Enter the <strong>GATE_SCANNER_KEY</strong> from the backend
          <code>.env</code> file. Use a USB scanner or the laptop camera if hardware is unavailable.
        </p>

        <v-text-field
          v-model="gateKeyInput"
          label="Gate scanner key"
          type="password"
          variant="outlined"
          hide-details
          class="mb-4"
          @keyup.enter="saveKey"
        />

        <v-btn color="primary" size="large" block :disabled="!gateKeyInput.trim()" @click="saveKey">
          Start Gate Station
        </v-btn>

        <p class="hint">
          Tip: open this page fullscreen. Switch between USB and Camera after starting.
        </p>
      </div>
    </div>

    <!-- Live station -->
    <template v-else>
      <header class="gate-header">
        <div>
          <div class="gate-badge">GAFS A-Watch · Gate Station</div>
          <div class="gate-clock">
            {{ clock.toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric' }) }}
            ·
            {{ clock.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }) }}
          </div>
        </div>

        <div class="header-actions">
          <v-btn-toggle
            :model-value="scanMode"
            mandatory
            density="comfortable"
            color="primary"
            class="mode-toggle"
            :disabled="!!result?.student_name"
            @update:model-value="setMode"
          >
            <v-btn value="usb" prepend-icon="mdi-barcode-scan">USB</v-btn>
            <v-btn value="camera" prepend-icon="mdi-camera-outline">Camera</v-btn>
          </v-btn-toggle>
          <v-btn variant="text" color="inherit" size="small" @click="disconnect">Disconnect</v-btn>
        </div>
      </header>

      <main class="gate-main">
        <section class="scanner-panel">
          <div class="scanner-panel__heading">
            <v-icon icon="mdi-qrcode-scan" size="28" />
            <div>
              <h2>Student scanner</h2>
              <p>{{ isCameraMode ? 'Position the QR code in the camera frame' : 'Scan a student QR code to begin' }}</p>
            </div>
          </div>

          <div v-if="isCameraMode" class="camera-panel">
            <QrScanner :active="cameraActive && !submitting" @scan="handleCameraScan" />
            <p class="camera-hint">Allow camera access and aim at the student QR code.</p>
          </div>
          <div v-else class="usb-ready">
            <v-icon icon="mdi-barcode-scan" size="68" />
            <span class="waiting-pulse">Waiting for next scan…</span>
          </div>

          <div v-if="submitting" class="scanner-progress">
            <v-progress-circular indeterminate color="primary" size="24" />
            <span>Checking student...</span>
          </div>

          <form v-if="!isCameraMode" class="scan-trap" @submit.prevent="handleUsbSubmit">
            <input
              ref="scanInputEl"
              v-model="scanInput"
              class="scan-input"
              autocomplete="off"
              autocapitalize="off"
              spellcheck="false"
              aria-label="Scanner input"
            />
          </form>
        </section>

        <section class="student-panel" :class="`student-panel--${resultTone}`">
          <template v-if="result?.student_name">
            <v-avatar size="200" color="primary" class="student-photo">
              <v-img
                v-if="result.profile_photo_url"
                :src="result.profile_photo_url"
                :alt="`${result.student_name}'s profile photo`"
                cover
              />
              <v-icon v-else icon="mdi-account-school-outline" size="96" />
            </v-avatar>
            <div class="student-details">
              <p><strong>NAME:</strong> {{ result.student_name }}</p>
              <p><strong>LRN NO:</strong> {{ result.student_number || '—' }}</p>
              <p><strong>SECTION/PROGRAM BLOCK:</strong> {{ result.section || '—' }}</p>
              <p><strong>MORNING TIME IN:</strong> {{ formatTime(result.morning_time_in) }}</p>
              <p><strong>AFTERNOON TIME IN:</strong> {{ formatTime(result.afternoon_time_in) }}</p>
              <p><strong>DATE:</strong> {{ formatDate(result.date) }}</p>
            </div>
            <v-divider class="student-divider" />
            <div class="scan-result">
              <v-icon
                :icon="resultTone === 'success' ? 'mdi-check-circle' : resultTone === 'warning' ? 'mdi-information' : 'mdi-close-circle'"
                size="36"
              />
              <h2>{{ resultTitle }}</h2>
              <p>{{ resultMessage }}</p>
              <p v-if="result.student_name" class="done-instruction">
                Review your information, then tap Done to let the next student scan.
              </p>
              <v-btn
                v-if="result.student_name"
                color="white"
                variant="flat"
                size="large"
                class="done-button"
                prepend-icon="mdi-check"
                @click="acknowledgeResult"
              >
                Done
              </v-btn>
            </div>
          </template>
          <div v-else class="student-placeholder">
            <v-avatar size="144" color="white" variant="tonal" class="mb-5">
              <v-icon icon="mdi-account-school-outline" size="82" />
            </v-avatar>
            <h2>{{ result ? resultTitle : 'Student information' }}</h2>
            <p>{{ resultMessage }}</p>
          </div>
        </section>
      </main>

      <aside v-if="recent.length" class="gate-recent">
        <h2>Recent scans</h2>
        <ul>
          <li v-for="(item, index) in recent" :key="`${item.at}-${index}`">
            <span class="dot" :class="`dot--${item.status}`" />
            <span class="name">{{ item.name }}</span>
            <span class="meta">
              <template v-if="item.action">{{ item.action }} · </template>{{ item.number }} · {{ item.at }}
            </span>
          </li>
        </ul>
      </aside>
    </template>
  </div>
</template>

<style scoped>
.gate-station {
  min-height: 100vh;
  background:
    radial-gradient(circle at top, rgba(255, 255, 255, 0.12), transparent 40%),
    linear-gradient(160deg, #0f172a 0%, #1e293b 55%, #0b1220 100%);
  color: #f8fafc;
  padding: 24px;
  display: flex;
  flex-direction: column;
  transition: background 0.35s ease;
}

.gate-station--success {
  background: linear-gradient(160deg, #065f46 0%, #047857 45%, #064e3b 100%);
}

.gate-station--warning {
  background: linear-gradient(160deg, #92400e 0%, #b45309 45%, #78350f 100%);
}

.gate-station--error {
  background: linear-gradient(160deg, #7f1d1d 0%, #b91c1c 45%, #450a0a 100%);
}

.gate-setup {
  min-height: calc(100vh - 48px);
  display: grid;
  place-items: center;
}

.gate-setup-card {
  width: min(480px, 100%);
  background: rgba(255, 255, 255, 0.96);
  color: #0f172a;
  border-radius: 24px;
  padding: 32px;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.35);
}

.gate-setup-card h1 {
  font-size: 1.75rem;
  margin: 8px 0 12px;
}

.gate-setup-card p {
  color: #475569;
  margin-bottom: 20px;
  line-height: 1.5;
}

.gate-setup-card code {
  background: #e2e8f0;
  padding: 1px 6px;
  border-radius: 6px;
  font-size: 0.9em;
}

.hint {
  margin-top: 16px !important;
  font-size: 0.9rem;
}

.gate-badge {
  display: inline-flex;
  align-items: center;
  padding: 4px 10px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.14);
  font-size: 0.8rem;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  font-weight: 600;
}

.gate-setup-card .gate-badge {
  background: #dbeafe;
  color: #1d4ed8;
}

.gate-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 24px;
  flex-wrap: wrap;
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.mode-toggle {
  background: rgba(255, 255, 255, 0.1) !important;
  border-radius: 12px;
}

.gate-clock {
  margin-top: 8px;
  opacity: 0.85;
  font-size: 1rem;
}

.gate-main {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(320px, 0.9fr);
  gap: 24px;
  padding: 12px 0 24px;
  align-items: stretch;
}

.scanner-panel,
.student-panel {
  min-height: 440px;
  border-radius: 24px;
  padding: clamp(24px, 4vw, 48px);
  box-shadow: 0 20px 55px rgba(0, 0, 0, 0.16);
}

.scanner-panel {
  position: relative;
  overflow: hidden;
  color: #0f172a;
  background: #fff;
  display: flex;
  flex-direction: column;
}

.scanner-panel__heading {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 24px;
}

.scanner-panel__heading h2,
.student-placeholder h2 {
  font-size: 1.5rem;
  font-weight: 700;
  margin: 0;
}

.scanner-panel__heading p,
.student-placeholder p {
  color: #64748b;
  margin: 4px 0 0;
}

.usb-ready {
  flex: 1;
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 18px;
  color: #2563eb;
  background: #f1f5f9;
  border: 2px dashed #cbd5e1;
  border-radius: 20px;
}

.student-number {
  font-size: 1.2rem;
  color: #64748b;
  margin: 0;
}

.student-panel {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  background: #f8fafc;
  color: #0f172a;
  transition: background 0.25s ease;
}

.student-panel--success {
  background: #ecfdf5;
}

.student-panel--warning {
  background: #fffbeb;
}

.student-panel--error {
  background: #fef2f2;
}

.student-photo {
  border: 5px solid white;
  box-shadow: 0 8px 28px rgba(15, 23, 42, 0.16);
  margin-bottom: 20px;
  max-width: 200px;
  max-height: 200px;
}

.student-details {
  width: 100%;
  text-align: left;
  font-size: clamp(1rem, 1.5vw, 1.25rem);
  overflow-wrap: anywhere;
}

.student-details p {
  margin: 8px 0;
}

.student-details strong {
  display: inline-block;
  min-width: 220px;
}

.student-divider {
  width: 100%;
  margin: 24px 0;
}

.scan-result h2 {
  margin: 8px 0;
  font-size: clamp(1.5rem, 2.5vw, 2rem);
}

.scan-result p {
  color: #475569;
  font-size: 1.1rem;
  margin: 0;
}

.scan-result .done-instruction {
  margin-top: 16px;
  font-size: 1rem;
}

.done-button {
  margin-top: 20px;
  min-width: 180px;
}

.student-placeholder {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  max-width: 420px;
}

.waiting-pulse {
  margin-top: 24px;
  font-size: 1.15rem;
  opacity: 0.75;
  animation: pulse 1.8s ease-in-out infinite;
}

.camera-panel {
  width: 100%;
  margin: auto;
}

.camera-panel :deep(.app-card) {
  background: rgba(255, 255, 255, 0.96) !important;
}

.camera-hint {
  text-align: center;
  margin-top: 12px;
  opacity: 0.8;
  font-size: 0.95rem;
}

.scanner-progress {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: #475569;
  padding-top: 14px;
}

@keyframes pulse {
  0%,
  100% {
    opacity: 0.45;
  }
  50% {
    opacity: 1;
  }
}

.scan-trap {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
}

.scan-input {
  opacity: 0;
  width: 1px;
  height: 1px;
  border: 0;
  padding: 0;
}

.gate-recent {
  background: rgba(15, 23, 42, 0.35);
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 18px;
  padding: 16px 20px;
  max-width: 720px;
  width: 100%;
  margin: 0 auto;
}

@media (max-width: 800px) {
  .gate-main {
    grid-template-columns: 1fr;
  }

  .scanner-panel,
  .student-panel {
    min-height: 340px;
  }
}

.gate-recent h2 {
  font-size: 0.85rem;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  opacity: 0.7;
  margin: 0 0 12px;
}

.gate-recent ul {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  gap: 8px;
}

.gate-recent li {
  display: grid;
  grid-template-columns: 12px 1fr auto;
  gap: 10px;
  align-items: center;
}

.dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: #94a3b8;
}

.dot--ok,
.dot--checked_in {
  background: #4ade80;
}

.dot--checked_out {
  background: #60a5fa;
}

.dot--already_scanned,
.dot--duplicate_scan {
  background: #fbbf24;
}

.dot--invalid,
.dot--error {
  background: #f87171;
}

.name {
  font-weight: 600;
}

.meta {
  opacity: 0.7;
  font-size: 0.9rem;
}
</style>
