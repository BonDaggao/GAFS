<script setup>
import { computed, ref, onMounted } from 'vue'
import { getTeachers, createTeacher, updateTeacher } from '@/api/admin'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataCard from '@/components/ui/DataCard.vue'
import FormDialog from '@/components/ui/FormDialog.vue'
import StatusChip from '@/components/ui/StatusChip.vue'

const loading = ref(false)
const teachers = ref([])
const activeTeachers = computed(() => teachers.value.filter((teacher) => teacher.status === 'active'))
const inactiveTeachers = computed(() => teachers.value.filter((teacher) => teacher.status === 'inactive'))
const dialog = ref(false)
const editing = ref(null)
const saving = ref(false)
const error = ref('')
const formRef = ref(null)
const form = ref({ name: '', email: '', password: '', contact_number: '', status: 'active' })
const statuses = [
  { title: 'Active', value: 'active' },
  { title: 'Inactive', value: 'inactive' },
]

const headers = [
  { title: 'Name', key: 'user.name' },
  { title: 'Email', key: 'user.email' },
  { title: 'Contact Info', key: 'contact_number' },
  { title: 'Classes', key: 'assignments' },
  { title: 'Status', key: 'status' },
  { title: 'Actions', key: 'actions', sortable: false },
]

function assignmentCount(item) {
  return item.teaching_assignments?.length ?? 0
}

async function loadData() {
  loading.value = true
  try {
    const { data } = await getTeachers()
    teachers.value = data.data ?? data
  } finally {
    loading.value = false
  }
}

function openDialog(item = null) {
  editing.value = item
  error.value = ''
  form.value = item
    ? {
        name: item.user?.name ?? '',
        email: item.user?.email ?? '',
        password: '',
        contact_number: item.contact_number ?? '',
        status: item.status ?? 'active',
      }
    : { name: '', email: '', password: '', contact_number: '', status: 'active' }
  dialog.value = true
}

async function save() {
  const { valid } = await formRef.value.validate()
  if (!valid) return

  saving.value = true
  error.value = ''
  try {
    if (editing.value) {
      await updateTeacher(editing.value.id, form.value)
    } else {
      await createTeacher(form.value)
    }
    await loadData()
    dialog.value = false
  } catch (err) {
    error.value =
      err.response?.data?.message ||
      Object.values(err.response?.data?.errors ?? {}).flat()[0] ||
      'Unable to save teacher changes. Please try again.'
  } finally {
    saving.value = false
  }
}

async function toggleStatus(item) {
  const status = item.status === 'active' ? 'inactive' : 'active'
  if (status === 'inactive' && !confirm(`Mark ${item.user?.name} as inactive? Their account access will be disabled.`)) return
  await updateTeacher(item.id, { status })
  await loadData()
}

onMounted(loadData)
</script>

<template>
  <div>
    <PageHeader title="Teachers" subtitle="Manage teacher accounts, contact info, assigned classes, and active status.">
      <template #actions>
        <v-btn color="primary" prepend-icon="mdi-plus" @click="openDialog()">Add Teacher</v-btn>
      </template>
    </PageHeader>

    <div class="d-flex flex-column ga-6">
      <DataCard
        title="Active Teachers"
        :headers="headers"
        :items="activeTeachers"
        :loading="loading"
        search-placeholder="Search active teachers..."
        :search-keys="['user.name', 'user.email', 'contact_number', 'status']"
      >
        <template #item.assignments="{ item }">
          <v-chip size="small" :color="assignmentCount(item) ? 'primary' : 'default'" variant="tonal">
            {{ assignmentCount(item) }} class{{ assignmentCount(item) === 1 ? '' : 'es' }}
          </v-chip>
        </template>
        <template #item.status="{ item }">
          <StatusChip :value="item.status" preset="teacher" />
        </template>
        <template #item.actions="{ item }">
          <v-btn icon="mdi-pencil-outline" variant="text" size="small" @click="openDialog(item)" />
          <v-btn
            icon="mdi-account-off-outline"
            title="Mark inactive"
            variant="text"
            size="small"
            color="warning"
            @click="toggleStatus(item)"
          />
        </template>
      </DataCard>

      <DataCard
        title="Inactive Teachers"
        :headers="headers"
        :items="inactiveTeachers"
        :loading="loading"
        search-placeholder="Search inactive teachers..."
        :search-keys="['user.name', 'user.email', 'contact_number', 'status']"
      >
        <template #item.assignments="{ item }">
          <v-chip size="small" :color="assignmentCount(item) ? 'primary' : 'default'" variant="tonal">
            {{ assignmentCount(item) }} class{{ assignmentCount(item) === 1 ? '' : 'es' }}
          </v-chip>
        </template>
        <template #item.status="{ item }">
          <StatusChip :value="item.status" preset="teacher" />
        </template>
        <template #item.actions="{ item }">
          <v-btn icon="mdi-pencil-outline" variant="text" size="small" @click="openDialog(item)" />
          <v-btn
            icon="mdi-account-check-outline"
            title="Mark active"
            variant="text"
            size="small"
            color="success"
            @click="toggleStatus(item)"
          />
        </template>
      </DataCard>
    </div>

    <FormDialog v-model="dialog" :title="editing ? 'Edit Teacher' : 'Add Teacher'" :saving="saving" @save="save">
      <v-form ref="formRef">
        <v-alert v-if="error" type="error" class="mb-4">{{ error }}</v-alert>
        <v-row dense>
          <v-col cols="12" md="6">
            <v-text-field v-model="form.name" label="Full Name" :rules="[(v) => !!v || 'Required']" />
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field v-model="form.email" label="Email" type="email" :rules="[(v) => !!v || 'Required']" />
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
              v-model="form.contact_number"
              label="Contact Info"
              type="tel"
              autocomplete="tel"
            />
          </v-col>
          <v-col cols="12" md="6">
            <v-select
              v-model="form.status"
              :items="statuses"
              label="Teacher Status"
            />
          </v-col>
        </v-row>
      </v-form>
    </FormDialog>
  </div>
</template>
