import client from './client'

export function getDashboard() {
  return client.get('/teacher/dashboard')
}

export function getProfile() {
  return client.get('/teacher/profile')
}

export function getAttendanceReport(params) {
  return client.get('/teacher/reports/attendance', { params })
}

export function getAttendanceReportPdf(params) {
  return client.get('/teacher/reports/attendance/pdf', {
    params,
    responseType: 'blob',
  })
}

export function getGateNotifications() {
  return client.get('/teacher/reports/notifications')
}

export function getSessionOptions() {
  return client.get('/teacher/session-options')
}

export function getSessions() {
  return client.get('/teacher/sessions')
}

export function createSession(data) {
  return client.post('/teacher/sessions', data)
}

export function getSession(id) {
  return client.get(`/teacher/sessions/${id}`)
}

export function closeSession(id) {
  return client.post(`/teacher/sessions/${id}/close`)
}

export function deleteSession(id) {
  return client.delete(`/teacher/sessions/${id}`)
}

export function getSessionRoster(id) {
  return client.get(`/teacher/sessions/${id}/roster`)
}

export function updateAttendance(sessionId, data) {
  return client.post(`/teacher/sessions/${sessionId}/attendance`, data)
}
