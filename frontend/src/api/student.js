import client from './client'

export function getDashboard() {
  return client.get('/student/dashboard')
}

export function getProfile() {
  return client.get('/student/profile')
}

export function updateProfilePhoto(photo) {
  return optimizeProfilePhoto(photo).then(async (optimizedPhoto) => {
    const bytes = new Uint8Array(await optimizedPhoto.arrayBuffer())
    let binary = ''
    const chunkSize = 0x8000

    for (let offset = 0; offset < bytes.length; offset += chunkSize) {
      binary += String.fromCharCode(...bytes.subarray(offset, offset + chunkSize))
    }

    return client.post('/student/profile/photo', {
      photo: btoa(binary),
      content_type: optimizedPhoto.type,
    })
  })
}

export function deleteProfilePhoto() {
  return client.delete('/student/profile/photo')
}

async function optimizeProfilePhoto(photo) {
  if (!['image/jpeg', 'image/png'].includes(photo.type)) {
    throw new Error('Choose a JPG or PNG image.')
  }

  if (photo.size > 20 * 1024 * 1024) {
    throw new Error('Choose an image smaller than 20 MB.')
  }

  let image
  try {
    image = await createImageBitmap(photo)
  } catch {
    throw new Error('The selected photo could not be opened. Choose a valid JPG or PNG image.')
  }

  try {
    let scale = Math.min(1, 1000 / Math.max(image.width, image.height))
    const qualities = [0.78, 0.66, 0.54, 0.42]
    const maxBytes = 350 * 1024

    for (let attempt = 0; attempt < 10; attempt += 1) {
      const canvas = document.createElement('canvas')
      canvas.width = Math.max(1, Math.round(image.width * scale))
      canvas.height = Math.max(1, Math.round(image.height * scale))

      const context = canvas.getContext('2d')
      if (!context) throw new Error('Your browser could not process this image.')

      context.fillStyle = '#fff'
      context.fillRect(0, 0, canvas.width, canvas.height)
      context.drawImage(image, 0, 0, canvas.width, canvas.height)

      for (const quality of qualities) {
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality))
        if (blob && blob.size <= maxBytes) return blob
      }

      scale *= 0.75
    }

    throw new Error('Could not reduce this image enough. Try a smaller photo.')
  } finally {
    image.close()
  }
}

export function getMyQr() {
  return client.get('/student/qr')
}

export function getGateScans(date) {
  return client.get('/student/gate-scans', { params: date ? { date } : {} })
}
