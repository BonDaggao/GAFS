<script setup>
import { ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { deleteProfilePhoto, getProfile, updateProfilePhoto } from '@/api/student'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataCard from '@/components/ui/DataCard.vue'
import StatusChip from '@/components/ui/StatusChip.vue'

const loading = ref(true)
const user = ref(null)
const student = ref(null)
const classmates = ref(0)
const enrollments = ref([])
const photoInput = ref(null)
const photoUploading = ref(false)
const photoDeleting = ref(false)
const photoError = ref('')
const photoSuccess = ref('')
let profileRequestId = 0

async function loadProfile() {
  const requestId = ++profileRequestId
  loading.value = true
  user.value = null
  student.value = null
  classmates.value = 0
  enrollments.value = []

  try {
    const { data } = await getProfile()
    if (requestId !== profileRequestId) return
    user.value = data.user ?? null
    student.value = data.student ?? null
    classmates.value = data.classmates ?? 0
    enrollments.value = data.enrollments ?? []
  } finally {
    if (requestId === profileRequestId) loading.value = false
  }
}

const auth = useAuthStore()
watch(
  () => auth.user?.id,
  (userId) => {
    if (userId) {
      loadProfile()
    } else {
      profileRequestId += 1
      user.value = null
      student.value = null
      classmates.value = 0
      enrollments.value = []
      photoError.value = ''
      photoSuccess.value = ''
      loading.value = false
    }
  },
  { immediate: true },
)

async function handlePhotoSelection(event) {
  const photo = event.target.files?.[0]
  event.target.value = ''
  if (!photo) return

  photoError.value = ''
  photoSuccess.value = ''
  photoUploading.value = true
  const uploadingUserId = auth.user?.id

  try {
    const { data } = await updateProfilePhoto(photo)
    if (uploadingUserId !== auth.user?.id) return

    const savedPhoto = data.profile_photo_url
    if (typeof savedPhoto !== 'string' || !savedPhoto.startsWith('data:image/')) {
      throw new Error('The server did not return the saved photo. Please try uploading again.')
    }

    if (student.value) student.value.profile_photo_url = savedPhoto
    photoSuccess.value = 'Your profile photo was updated.'
  } catch (error) {
    const validationMessage = Object.values(error.response?.data?.errors || {}).flat()[0]
    photoError.value =
      error.response?.data?.message ||
      validationMessage ||
      (error.response
        ? `Upload failed (HTTP ${error.response.status}).`
        : error.message || 'Could not upload your profile photo.')
  } finally {
    photoUploading.value = false
  }
}

async function handlePhotoDelete() {
  if (!student.value?.profile_photo_url || !window.confirm('Delete your profile photo?')) return

  photoError.value = ''
  photoSuccess.value = ''
  photoDeleting.value = true
  const deletingUserId = auth.user?.id

  try {
    await deleteProfilePhoto()
    if (deletingUserId !== auth.user?.id) return

    student.value.profile_photo_url = null
    photoSuccess.value = 'Your profile photo was deleted.'
  } catch (error) {
    photoError.value =
      error.response?.data?.message ||
      (error.response
        ? `Delete failed (HTTP ${error.response.status}).`
        : error.message || 'Could not delete your profile photo.')
  } finally {
    photoDeleting.value = false
  }
}
</script>

<template>
  <div>
    <PageHeader title="My Profile" subtitle="Your account details and enrolled classes." />

    <v-row>
      <v-col cols="12" md="4" class="d-flex">
        <v-card class="app-card profile-summary-card flex-grow-1" :loading="loading">
          <v-card-title class="font-weight-bold">Profile Photo</v-card-title>
          <v-card-text class="d-flex flex-column align-center text-center">
            <v-avatar :key="student?.student_number" size="144" color="primary" variant="tonal" class="mb-4">
              <v-img
                v-if="student?.profile_photo_url"
                :src="student.profile_photo_url"
                alt="Your profile photo"
                cover
              />
              <v-icon v-else icon="mdi-account-school-outline" size="72" />
            </v-avatar>
            <p class="text-body-2 text-medium-emphasis mb-4">
              This photo will be shown at the gate when your QR code is scanned.
              JPG or PNG; your photo will be resized to fit the upload limit.
            </p>
            <input
              ref="photoInput"
              class="d-none"
              type="file"
              accept=".jpg,.jpeg,.png,image/jpeg,image/png"
              @change="handlePhotoSelection"
            >
            <div class="d-flex flex-wrap justify-center ga-2">
              <v-btn
                color="primary"
                variant="tonal"
                prepend-icon="mdi-camera"
                :loading="photoUploading"
                :disabled="photoDeleting"
                @click="photoInput?.click()"
              >
                {{ student?.profile_photo_url ? 'Change photo' : 'Upload photo' }}
              </v-btn>
              <v-btn
                v-if="student?.profile_photo_url"
                color="error"
                variant="tonal"
                prepend-icon="mdi-delete-outline"
                :loading="photoDeleting"
                :disabled="photoUploading"
                @click="handlePhotoDelete"
              >
                Delete photo
              </v-btn>
            </div>
            <v-alert v-if="photoError" type="error" variant="tonal" density="compact" class="mt-4">
              {{ photoError }}
            </v-alert>
            <v-alert v-if="photoSuccess" type="success" variant="tonal" density="compact" class="mt-4">
              {{ photoSuccess }}
            </v-alert>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" md="4" class="d-flex">
        <v-card class="app-card profile-summary-card flex-grow-1" :loading="loading">
          <v-card-title class="font-weight-bold">Account Details</v-card-title>
          <v-card-text v-if="user">
            <div class="info-grid">
              <div><span class="text-medium-emphasis">Name</span><strong>{{ user.name }}</strong></div>
              <div><span class="text-medium-emphasis">Email</span><strong>{{ user.email }}</strong></div>
              <div><span class="text-medium-emphasis">Role</span><v-chip size="small" color="primary" variant="tonal">Student</v-chip></div>
              <div><span class="text-medium-emphasis">Parent Email</span><strong>{{ student?.parent_email || '—' }}</strong></div>
              <div><span class="text-medium-emphasis">Parent/Guardian Number</span><strong>{{ student?.parent_guardian_number || '—' }}</strong></div>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12" md="4" class="d-flex">
        <v-card class="app-card profile-summary-card flex-grow-1" :loading="loading">
          <v-card-title class="font-weight-bold">School Details</v-card-title>
          <v-card-text v-if="student">
            <div class="info-grid">
              <div><span class="text-medium-emphasis">Student Number</span><strong>{{ student.student_number || '—' }}</strong></div>
              <div><span class="text-medium-emphasis">Year Level</span><v-chip size="small" variant="tonal">Year {{ student.grade_level || '—' }}</v-chip></div>
              <div><span class="text-medium-emphasis">Home Program Block</span><strong>{{ student.section?.name || '—' }}</strong></div>
              <div><span class="text-medium-emphasis">Student Type</span><StatusChip :value="student.student_type" preset="student_type" /></div>
              <div><span class="text-medium-emphasis">Classmates</span><strong>{{ classmates }}</strong></div>
            </div>
          </v-card-text>
        </v-card>
      </v-col>

      <v-col cols="12">
        <DataCard
          title="My Enrolled Classes"
          :headers="[
            { title: 'Subject', key: 'subject' },
            { title: 'Teacher', key: 'teacher_name' },
            { title: 'Program Block', key: 'block' },
            { title: 'Type', key: 'enrollment_type' },
          ]"
          :items="enrollments"
          :loading="loading"
          search-placeholder="Search classes..."
          :search-keys="['subject', 'teacher_name', 'block', 'enrollment_type']"
        >
          <template #item.enrollment_type="{ item }">
            <StatusChip :value="item.enrollment_type" preset="enrollment" />
          </template>
        </DataCard>
      </v-col>
    </v-row>
  </div>
</template>

<style scoped>
.info-grid {
  display: grid;
  gap: 14px;
}

.profile-summary-card {
  min-height: 100%;
}

.info-grid div {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
</style>
