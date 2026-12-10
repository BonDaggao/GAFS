<script setup>
import AppShell from '@/components/layout/AppShell.vue'

const navItems = [
  { title: 'Dashboard', to: '/teacher/dashboard', icon: 'mdi-view-dashboard-outline' },
  { title: 'Sessions', to: '/teacher/sessions', icon: 'mdi-calendar-clock-outline' },
  { title: 'Reports', to: '/teacher/reports', icon: 'mdi-file-chart-outline' },
  { title: 'Parents & Notifications', to: '/teacher/notifications', icon: 'mdi-message-text-outline' },
  { title: 'Profile', to: '/teacher/profile', icon: 'mdi-account-circle-outline' },
]
</script>

<template>
  <AppShell
    portal-title="Teacher Portal"
    portal-subtitle="Teacher Portal"
    brand-icon="mdi-school-outline"
    :nav-items="navItems"
  />
</template>
