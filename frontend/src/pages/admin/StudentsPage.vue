<script setup>
import { computed, ref, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import {
  getStudents,
  createStudent,
  updateStudent,
  deleteStudent,
  getSections,
  importStudents,
  getStudentsPdf,
} from '@/api/admin'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataCard from '@/components/ui/DataCard.vue'
import FormDialog from '@/components/ui/FormDialog.vue'
import SearchSelect from '@/components/ui/SearchSelect.vue'
import StatusChip from '@/components/ui/StatusChip.vue'

const router = useRouter()
const loading = ref(false)
const students = ref([])
const sections = ref([])
const dialog = ref(false)
const editing = ref(null)
const formRef = ref(null)
const importDialog = ref(false)
const importFile = ref(null)
const selectedImportFile = computed(() => (
  Array.isArray(importFile.value) ? importFile.value[0] : importFile.value
))
const initialPassword = ref('')
const importing = ref(false)
const importError = ref('')
const importResult = ref(null)
const unmappedStrands = ref([])
const newBlockMappings = ref({})
const canSubmitImport = computed(() => (
  selectedImportFile.value
  && initialPassword.value.length >= 8
  && unmappedStrands.value.every((strand) => (
    newBlockMappings.value[strand]?.name?.trim()
    && newBlockMappings.value[strand]?.grade_level
  ))
))
const exportingPdf = ref(false)
const exportError = ref('')
const form = ref({
  name: '',
  email: '',
  password: '',
  student_number: '',
  grade_level: '',
  section_id: null,
  student_type: 'regular',
  contact_number: '',
  parent_name: '',
  parent_guardian_number: '',
  parent_email: '',
})

watch(importDialog, (isOpen) => {
  if (!isOpen) {
    importFile.value = null
    initialPassword.value = ''
    importError.value = ''
    unmappedStrands.value = []
    newBlockMappings.value = {}
  }
})

watch(selectedImportFile, () => {
  unmappedStrands.value = []
  newBlockMappings.value = {}
})

const lrnNumberRules = [
  (value) => !!value || 'LRN Number is required',
  (value) => /^\d{12}$/.test(value) || 'LRN Number must be exactly 12 digits',
]

const studentTypes = [
  { title: 'Regular', value: 'regular' },
  { title: 'Irregular', value: 'irregular' },
]

const yearLevels = [
  { title: 'Grade 11', value: '11' },
  { title: 'Grade 12', value: '12' },
]

function updateGradeLevel(gradeLevel) {
  const selectedSection = sections.value.find(
    (section) => String(section.id) === String(form.value.section_id),
  )

  form.value.grade_level = gradeLevel
  if (selectedSection && String(selectedSection.grade_level) !== String(gradeLevel)) {
    form.value.section_id = null
  }
}

const headers = [
  { title: 'LRN Number', key: 'student_number' },
  { title: 'Name', key: 'user.name' },
  { title: 'Email', key: 'user.email' },
  { title: 'Year Level', key: 'grade_level' },
  { title: 'Home Block', key: 'section.name' },
  { title: 'Type', key: 'student_type' },
  { title: 'Student Contact', key: 'contact_number' },
  { title: 'Parent/Guardian', key: 'parent_name' },
  { title: 'Parent/Guardian Number', key: 'parent_guardian_number' },
  { title: 'Parent Email', key: 'parent_email' },
  { title: 'Classes', key: 'enrollments_count' },
  { title: 'Actions', key: 'actions', sortable: false },
]

async function loadData() {
  loading.value = true
  try {
    const [studentsRes, sectionsRes] = await Promise.all([getStudents(), getSections()])
    students.value = studentsRes.data.data ?? studentsRes.data
    sections.value = sectionsRes.data.data ?? sectionsRes.data
  } finally {
    loading.value = false
  }
}

function openDialog(item = null) {
  editing.value = item
  form.value = item
    ? {
        name: item.user?.name ?? '',
        email: item.user?.email ?? '',
        password: '',
        student_number: item.student_number ?? '',
        grade_level: item.grade_level ?? '',
        section_id: item.section_id ?? null,
        student_type: item.student_type ?? 'regular',
        contact_number: item.contact_number ?? '',
        parent_name: item.parent_name ?? '',
        parent_guardian_number: item.parent_guardian_number ?? '',
        parent_email: item.parent_email ?? '',
      }
    : {
        name: '',
        email: '',
        password: '',
        student_number: '',
        grade_level: '',
        section_id: null,
        student_type: 'regular',
        contact_number: '',
        parent_name: '',
        parent_guardian_number: '',
        parent_email: '',
      }
  dialog.value = true
}

async function save() {
  const { valid } = await formRef.value.validate()
  if (!valid) return

  if (editing.value) {
    await updateStudent(editing.value.id, form.value)
  } else {
    await createStudent(form.value)
  }
  dialog.value = false
  await loadData()
}

async function remove(item) {
  if (!confirm(`Delete student ${item.user?.name}?`)) return
  await deleteStudent(item.id)
  await loadData()
}

async function importRoster() {
  const file = selectedImportFile.value
  if (!file || initialPassword.value.length < 8) return

  importing.value = true
  importError.value = ''

  try {
    const { data } = await importStudents(file, initialPassword.value, newBlockMappings.value)
    importResult.value = data.data
    importDialog.value = false
    importFile.value = null
    initialPassword.value = ''
    await loadData()
  } catch (error) {
    const responseData = error.response?.data
    if (error.response?.status === 409 && responseData?.data?.requires_mapping) {
      unmappedStrands.value = responseData.data.strands ?? []
      for (const strand of unmappedStrands.value) {
        if (!newBlockMappings.value[strand]) {
          newBlockMappings.value[strand] = { name: '', grade_level: '' }
        }
      }
      return
    }

    const validationMessage = Object.values(error.response?.data?.errors ?? {}).flat()[0]
    importError.value = validationMessage || responseData?.message || error.message
  } finally {
    importing.value = false
  }
}

async function exportPdf() {
  exportingPdf.value = true
  exportError.value = ''

  try {
    const { data } = await getStudentsPdf()
    const url = window.URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = 'student-roster.pdf'
    link.click()
    window.URL.revokeObjectURL(url)
  } catch (error) {
    exportError.value = error.response?.data?.message || error.message
  } finally {
    exportingPdf.value = false
  }
}

function downloadCsvTemplate() {
  const headers = "LRN,STUDENT'S NAME,CONTACT #,EMAIL,STRAND,PARENT NAME,CONTACT #,EMAIL\r\n"
  const blob = new Blob(['\uFEFF', headers], { type: 'text/csv;charset=utf-8' })
  const url = window.URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = 'student-roster-template.csv'
  link.click()
  window.URL.revokeObjectURL(url)
}

onMounted(loadData)
</script>

<template>
  <div>
    <PageHeader
      title="Students"
      subtitle="Manage student accounts. Enroll them in classes from the Enrollments page."
    >
      <template #actions>
        <v-btn variant="tonal" prepend-icon="mdi-file-upload-outline" @click="importDialog = true">
          Import CSV/PDF
        </v-btn>
        <v-btn
          variant="tonal"
          prepend-icon="mdi-file-pdf-box"
          :loading="exportingPdf"
          @click="exportPdf"
        >
          Export PDF
        </v-btn>
        <v-btn color="primary" prepend-icon="mdi-plus" @click="openDialog()">Add Student</v-btn>
      </template>
    </PageHeader>

    <v-alert v-if="exportError" type="error" variant="tonal" class="mb-4">
      {{ exportError }}
    </v-alert>

    <v-alert v-if="importResult" type="info" variant="tonal" class="mb-4">
      <div class="d-flex flex-wrap ga-2 mb-2">
        <v-chip size="small" color="success" variant="tonal">Imported: {{ importResult.imported }}</v-chip>
        <v-chip size="small" color="error" variant="tonal">Failed: {{ importResult.failed }}</v-chip>
      </div>
      <div v-if="importResult.errors?.length">
        <div v-for="(message, index) in importResult.errors" :key="index" class="text-caption">
          {{ message }}
        </div>
      </div>
      <div v-if="importResult.errors_truncated" class="text-caption mt-2">
        Showing the first 100 errors.
      </div>
      <div v-if="importResult.warnings?.length" class="mt-3">
        <div class="text-body-2 font-weight-medium mb-1">Imported with incomplete details:</div>
        <div v-for="(message, index) in importResult.warnings" :key="`warning-${index}`" class="text-caption">
          {{ message }}
        </div>
      </div>
      <div v-if="importResult.warnings_truncated" class="text-caption mt-2">
        Showing the first 100 warnings.
      </div>
    </v-alert>

    <DataCard
      :headers="headers"
      :items="students"
      :loading="loading"
      search-placeholder="Search students..."
      :search-keys="['student_number', 'user.name', 'user.email', 'section.name', 'grade_level']"
    >
      <template #item.student_type="{ item }">
        <StatusChip :value="item.student_type" preset="student_type" />
      </template>
      <template #item.enrollments_count="{ item }">
        <v-chip size="small" color="info" variant="tonal">{{ item.enrollments_count ?? 0 }} classes</v-chip>
      </template>
      <template #item.actions="{ item }">
        <v-btn
          icon="mdi-school-outline"
          variant="text"
          size="small"
          title="Manage enrollments"
          @click="router.push({ name: 'admin-enrollments', query: { student: item.id } })"
        />
        <v-btn icon="mdi-pencil-outline" variant="text" size="small" @click="openDialog(item)" />
        <v-btn icon="mdi-delete-outline" variant="text" size="small" color="error" @click="remove(item)" />
      </template>
    </DataCard>

    <v-dialog v-model="importDialog" max-width="600">
      <v-card class="app-card">
        <v-card-title class="text-h6 font-weight-bold px-6 pt-6">Import Student Roster</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-2">
            Standard strands automatically use or create Grade 11 blocks named ABM, HUMSS, STEM, GAS, or TVL.
            For other strands, you can enter a program-block name and grade before importing.
          </p>
          <p class="text-caption text-medium-emphasis mb-4">
            Columns follow the roster order: LRN, student name, contact, email, strand, parent name, contact, email.
            Student name is required; LRN, email, strand, contacts, and parent details may be blank and filled in later.
            Rows without an email cannot sign in until one is added. PDFs must contain selectable text; scanned images are not supported.
          </p>
          <v-btn
            variant="text"
            prepend-icon="mdi-download"
            class="mb-3"
            @click="downloadCsvTemplate"
          >
            Download CSV template
          </v-btn>
          <v-file-input
            v-model="importFile"
            label="CSV or text-based PDF"
            accept=".csv,.pdf,text/csv,application/pdf"
            prepend-icon="mdi-file-upload-outline"
          />
          <v-text-field
            v-model="initialPassword"
            label="Initial password for imported student accounts"
            type="password"
            autocomplete="new-password"
            hint="At least 8 characters. This password will be applied to every imported account."
            persistent-hint
            class="mt-2"
          />
          <div v-if="unmappedStrands.length" class="mt-4">
            <p class="text-body-2 mb-2">
              Enter the block name and grade for each unrecognized strand. This applies to every row with that strand.
            </p>
            <template v-for="strand in unmappedStrands" :key="strand">
              <v-text-field
                v-model="newBlockMappings[strand].name"
                :label="`Program Block Name for ${strand}`"
                class="mb-2"
              />
              <v-select
                v-model="newBlockMappings[strand].grade_level"
                :items="yearLevels"
                :label="`Grade Level for ${strand}`"
                class="mb-2"
              />
            </template>
          </div>
          <v-alert v-if="importError" type="error" variant="tonal" class="mt-4">
            {{ importError }}
          </v-alert>
        </v-card-text>
        <v-card-actions class="px-6 pb-6">
          <v-spacer />
          <v-btn variant="text" @click="importDialog = false">Cancel</v-btn>
          <v-btn
            color="primary"
            :loading="importing"
            :disabled="!canSubmitImport"
            @click="importRoster"
          >
            {{ unmappedStrands.length ? 'Import Students' : 'Import' }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <FormDialog v-model="dialog" :title="editing ? 'Edit Student' : 'Add Student'" @save="save">
      <v-form ref="formRef">
        <v-row dense>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.student_number"
              label="LRN Number"
              inputmode="numeric"
              maxlength="12"
              counter="12"
              :rules="editing ? [(v) => !v || /^\d{12}$/.test(v) || 'LRN Number must be exactly 12 digits'] : lrnNumberRules"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field v-model="form.name" label="Full Name" :rules="[(v) => !!v || 'Required']" />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.password"
              label="Password"
              type="password"
              :rules="editing ? [] : [(v) => !!v || 'Required']"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.email"
              label="Email"
              type="email"
              :rules="editing ? [(v) => !v || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) || 'Invalid email'] : [(v) => !!v || 'Required']"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field v-model="form.contact_number" label="Student Contact Number" type="tel" autocomplete="tel" />
          </v-col>
          <v-col cols="12" md="6">
            <v-select
              v-model="form.grade_level"
              :items="yearLevels"
              label="Year Level"
              :rules="editing ? [] : [(v) => !!v || 'Required']"
              @update:model-value="updateGradeLevel"
            />
          </v-col>
          <v-col cols="12" md="6">
            <SearchSelect
              v-model="form.section_id"
              :items="sections.filter((section) => String(section.grade_level) === String(form.grade_level))"
              item-title="name"
              item-value="id"
              label="Strand / Section"
              :rules="editing ? [] : [(v) => !!v || 'Required']"
              :disabled="!form.grade_level"
            />
          </v-col>
          <v-col cols="12" md="6">
            <SearchSelect
              v-model="form.student_type"
              :items="studentTypes"
              item-title="title"
              item-value="value"
              label="Student Type"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              v-model="form.parent_guardian_number"
              label="Parent/Guardian Number"
              type="tel"
              autocomplete="tel"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field v-model="form.parent_name" label="Parent/Guardian Name" />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field v-model="form.parent_email" label="Parent Email" type="email" />
          </v-col>
        </v-row>
      </v-form>
    </FormDialog>
  </div>
</template>
