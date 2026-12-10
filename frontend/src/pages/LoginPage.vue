<script setup>
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { roleHome } from '@/constants/roles'

const route = useRoute()
const auth = useAuthStore()

const email = ref('')
const password = ref('')
const error = ref(null)
const submitting = ref(false)
const formRef = ref(null)

async function handleLogin() {
  const { valid } = await formRef.value.validate()
  if (!valid) return

  error.value = null
  submitting.value = true

  try {
    const { user } = await auth.login({
      email: email.value,
      password: password.value,
    })

    if (!user?.role) {
      error.value = 'Login succeeded but user role is missing.'
      return
    }

    const redirectPath = route.query.redirect || roleHome[user.role]
    if (!redirectPath) {
      error.value = 'Unknown user role. Cannot redirect.'
      return
    }

    window.location.assign(redirectPath)
  } catch (err) {
    const data = err.response?.data
    error.value =
      data?.errors?.email?.[0] ||
      data?.message ||
      'Unable to sign in. Check your email and password.'
    submitting.value = false
  }
}
</script>

<template>
  <div class="login-frame">
    <v-card class="login-layout" flat>
      <section class="login-brand">
        <img class="login-brand__logo" src="/GAFS%20LOGO.jpg" alt="Gamu Agri-Fishery School logo" />
        <h1 class="login-brand__title">Gamu Agri-Fishery School</h1>
        <p class="login-brand__description">
          Attendance, made simple. Keep track of your school day with GAFS A-Watch.
        </p>
      </section>

      <section class="login-form-panel">
        <div class="login-welcome">
          <h2 class="login-welcome__title">Welcome</h2>
          <p class="text-body-2 text-medium-emphasis">Sign in to continue</p>
          <v-avatar color="primary" variant="tonal" size="48" class="mt-5">
            <v-icon icon="mdi-lock-outline" size="24" />
          </v-avatar>
        </div>

        <v-form ref="formRef" @submit.prevent="handleLogin">
          <v-text-field
            v-model="email"
            label="Email"
            type="email"
            prepend-inner-icon="mdi-email-outline"
            :rules="[(v) => !!v || 'Email is required']"
            autocomplete="username"
            class="mb-2"
          />
          <v-text-field
            v-model="password"
            label="Password"
            type="password"
            prepend-inner-icon="mdi-lock-outline"
            :rules="[(v) => !!v || 'Password is required']"
            autocomplete="current-password"
            class="mb-2"
          />

          <v-alert v-if="error" type="error" class="mb-4">{{ error }}</v-alert>

          <v-btn type="submit" color="primary" block size="large" :loading="submitting">
            Sign In
          </v-btn>
        </v-form>
      </section>
    </v-card>
  </div>
</template>
