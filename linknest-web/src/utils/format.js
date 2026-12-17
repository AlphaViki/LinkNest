export function initials(name) {
  return (name ?? '').trim().split(/\s+/).filter(Boolean).map(w => w[0]).slice(0, 2).join('').toUpperCase()
}

export function formatTime(iso) {
  return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
}

export function formatDate(iso) {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' })
}

function daysAgo(date) {
  const midnight = d => new Date(d.getFullYear(), d.getMonth(), d.getDate())
  return Math.round((midnight(new Date()) - midnight(date)) / 86_400_000)
}

/** Heading between days in a thread. */
export function formatDay(iso) {
  const d = new Date(iso)
  const days = daysAgo(d)
  if (days === 0) return 'Today'
  if (days === 1) return 'Yesterday'
  const sameYear = d.getFullYear() === new Date().getFullYear()
  return d.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', ...(sameYear ? {} : { year: 'numeric' }) })
}

/** Compact time for the conversation list. */
export function formatListTime(iso) {
  const d = new Date(iso)
  const days = daysAgo(d)
  if (days === 0) return formatTime(iso)
  if (days === 1) return 'Yesterday'
  if (days > 1 && days < 7) return d.toLocaleDateString([], { weekday: 'short' })
  return d.toLocaleDateString([], { day: 'numeric', month: 'short' })
}

export function formatLastSeen(iso) {
  const seconds = Math.floor((Date.now() - new Date(iso)) / 1000)
  if (seconds < 60) return 'just now'
  if (seconds < 3600) return `${Math.floor(seconds / 60)} min ago`
  if (seconds < 86400) return `${Math.floor(seconds / 3600)}h ago`
  return new Date(iso).toLocaleDateString([], { day: 'numeric', month: 'short' })
}

export function formatSize(bytes) {
  if (!bytes) return ''
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

const TYPE_LABELS = { image: 'Photo', video: 'Video', file: 'File' }

/** One-line description of a message for previews and quotes. */
export function messagePreview(m) {
  if (m.is_deleted) return 'Message deleted'
  if (m.type && m.type !== 'text') return m.file_name && m.type === 'file' ? m.file_name : TYPE_LABELS[m.type]
  return m.body ?? ''
}
