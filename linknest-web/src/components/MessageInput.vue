<template>
  <div class="composer" @keydown.esc="panel = ''">
    <div class="inner">
      <ReplyPreview v-if="chatStore.replyTo" :message="chatStore.replyTo" @clear="chatStore.clearReplyTo()" />

      <!-- Upload progress -->
      <div v-if="uploading" class="upload">
        <AppIcon name="file" :size="18" />
        <div class="upload-info">
          <div class="upload-name">{{ uploadFileName }}</div>
          <div class="track" role="progressbar" :aria-valuenow="uploadPct" aria-valuemin="0" aria-valuemax="100" :aria-label="`Uploading ${uploadFileName}`"><div class="fill" :style="{ width: uploadPct + '%' }" /></div>
        </div>
        <span class="upload-pct">{{ uploadPct }}%</span>
        <button type="button" class="icon-btn" aria-label="Cancel upload" @click="cancelUpload"><AppIcon name="close" :size="18" /></button>
      </div>
      <div v-if="uploadError" class="notice notice-error upload-error" role="alert">
        <span>{{ uploadError }}</span>
        <button v-if="pendingFile" type="button" class="btn btn-secondary" @click="startUpload(pendingFile, pendingType)">Retry</button>
        <button type="button" class="icon-btn" aria-label="Dismiss" @click="clearUpload"><AppIcon name="close" :size="18" /></button>
      </div>

      <div ref="rowRef" class="input-row">
        <div v-if="panel === 'attach'" class="menu popup" role="group" aria-label="Attach">
          <button v-for="t in ATTACH" :key="t.type" type="button" class="menu-item" @click="pick(t.type)"><AppIcon :name="t.icon" /> {{ t.label }}</button>
        </div>
        <div v-if="panel === 'emoji'" class="menu popup emoji-panel" role="group" aria-label="Emoji">
          <button v-for="e in EMOJIS" :key="e" type="button" @click="insertEmoji(e)">{{ e }}</button>
        </div>
        <input
          v-for="t in ATTACH" :key="t.type" :ref="el => { fileInputs[t.type] = el }" type="file" hidden
          :accept="t.accept" :data-type="t.type" @change="e => onFilePick(e, t.type)"
        />

        <button type="button" class="icon-btn" aria-label="Attach a file" :aria-expanded="panel === 'attach'" :disabled="uploading" @click="toggle('attach')"><AppIcon name="plus" :size="22" /></button>
        <div class="box">
          <textarea
            ref="textareaRef" v-model="body" rows="1" maxlength="5000"
            placeholder="Message" :aria-label="`Message ${otherName}`" :enterkeyhint="isTouch ? 'enter' : 'send'"
            @keydown.enter="onEnter" @input="onInput"
          />
          <button type="button" class="icon-btn" aria-label="Emoji" :aria-expanded="panel === 'emoji'" @click="toggle('emoji')"><AppIcon name="smile" :size="22" /></button>
        </div>
        <!-- pointerdown.prevent keeps the keyboard open between messages -->
        <button type="button" class="icon-btn send" aria-label="Send" :disabled="!body.trim()" @pointerdown.prevent @click="send"><AppIcon name="send" /></button>
      </div>
      <p v-if="body.length > 4800" class="chars" role="status">{{ 5000 - body.length }} characters left</p>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useChatStore } from '../stores/chat'
import { useToastStore } from '../stores/toast'
import ReplyPreview from './ReplyPreview.vue'
import AppIcon from './ui/AppIcon.vue'
import api from '../utils/api'

const props = defineProps({
  convId:    { type: Number, required: true },
  otherName: { type: String, default: '' },
})
const emit = defineEmits(['send'])

const ATTACH = [
  { type: 'image', label: 'Photo', icon: 'image', accept: 'image/jpeg,image/png,image/webp,image/gif' },
  { type: 'video', label: 'Video', icon: 'video', accept: 'video/mp4,video/webm,video/quicktime' },
  { type: 'file',  label: 'File',  icon: 'file',  accept: '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.rar' },
]
const EMOJIS = [...'😀😄😂😊😍😘😎🤔😅😭😢😡😴🤗🙄😇🥳🤩😬🤝👍👎👏🙏💪👋👌🎉🎂🎁🔥✨⭐💯💙💚💛💔🌸☕🍕⚽🚗🏠📅✅❌❓']

// Phones have no Shift+Enter, so there Enter adds a line and the button sends
const isTouch = window.matchMedia('(hover: none) and (pointer: coarse)').matches

const chatStore    = useChatStore()
const toastStore   = useToastStore()
const textareaRef  = ref(null)
const rowRef       = ref(null)
const fileInputs   = {}
const panel        = ref('') // '' | 'attach' | 'emoji'

// Drafts live in the store so each chat keeps its own
const body = computed({
  get: () => chatStore.drafts[props.convId] ?? '',
  set: text => { chatStore.drafts[props.convId] = text },
})

onMounted(() => {
  resize()
  // Opening the keyboard uninvited would cover half a phone screen
  if (!isTouch) textareaRef.value?.focus()
  document.addEventListener('pointerdown', onDocumentPointer)
})
onUnmounted(() => document.removeEventListener('pointerdown', onDocumentPointer))

watch(() => chatStore.replyTo, reply => { if (reply) nextTick(() => textareaRef.value?.focus()) })

function onDocumentPointer(e) {
  if (panel.value && !rowRef.value?.contains(e.target)) panel.value = ''
}
function toggle(name) { panel.value = panel.value === name ? '' : name }

// ── Text ───────────────────────────────────────────────────────────────────

async function send() {
  const text = body.value.trim()
  if (!text) return
  panel.value = ''
  body.value = ''
  emit('send', text)
  await nextTick()
  resize()
}

function onEnter(e) {
  if (isTouch || e.shiftKey || e.isComposing) return
  e.preventDefault()
  send()
}

function onInput() {
  resize()
  if (body.value.trim()) chatStore.sendTypingEvent(props.convId)
}

function resize() {
  const el = textareaRef.value
  if (!el) return
  el.style.height = 'auto'
  el.style.height = Math.min(el.scrollHeight, 140) + 'px'
}

async function insertEmoji(emoji) {
  const el = textareaRef.value
  const { selectionStart: start, selectionEnd: end } = el
  if (body.value.length + emoji.length > 5000) return
  body.value = body.value.slice(0, start) + emoji + body.value.slice(end)
  await nextTick()
  el.setSelectionRange(start + emoji.length, start + emoji.length)
  resize()
}

// ── Attachments ────────────────────────────────────────────────────────────

const uploading      = ref(false)
const uploadPct      = ref(0)
const uploadFileName = ref('')
const uploadError    = ref('')
const pendingFile    = ref(null)
const pendingType    = ref('')
let   abortController = null

function pick(type) {
  panel.value = ''
  fileInputs[type].click()
}

function onFilePick(e, type) {
  const file = e.target.files[0]
  e.target.value = ''
  if (!file) return

  clearUpload()
  if (file.size > 20 * 1024 * 1024) {
    uploadError.value = 'That file is too large. The limit is 20 MB.'
    return
  }
  startUpload(file, type)
}

async function startUpload(file, type) {
  // Fixed at the start: the user may open another chat before this finishes
  const convId    = props.convId
  const replyToId = chatStore.replyTo?.id ?? null

  pendingFile.value    = file
  pendingType.value    = type
  uploading.value      = true
  uploadPct.value      = 0
  uploadFileName.value = file.name
  uploadError.value    = ''
  abortController      = new AbortController()

  const form = new FormData()
  form.append('file', file)
  form.append('type', type)

  try {
    const res = await api.post('/api/media/upload', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
      signal:  abortController.signal,
      onUploadProgress: e => {
        uploadPct.value = e.total ? Math.round((e.loaded / e.total) * 100) : 0
      },
    })
    if (!res.data.success) throw new Error(res.data.message ?? 'Upload failed.')

    const { file_path, file_name, file_size, file_mime } = res.data.data
    await chatStore.sendMediaMessage(convId, { type, file_path, file_name, file_size, file_mime }, replyToId)
    clearUpload()
  } catch (err) {
    uploading.value = false
    if (err.name === 'CanceledError' || err.name === 'AbortError') return
    const message = err.response?.data?.message ?? 'Upload failed. Check your connection and try again.'
    uploadError.value = message
    // This composer is gone if the user has moved to another chat
    if (chatStore.activeConversationId !== convId) toastStore.error(`${file.name}: ${message}`)
  }
}

function clearUpload() {
  uploading.value   = false
  uploadError.value = ''
  pendingFile.value = null
}

function cancelUpload() {
  abortController?.abort()
  clearUpload()
}
</script>

<style scoped>
.composer { flex-shrink: 0; background: var(--surface); border-top: 1px solid var(--border); padding: var(--sp-2) var(--sp-2) calc(var(--sp-2) + var(--safe-bottom)); }
.inner { display: flex; flex-direction: column; gap: var(--sp-2); width: 100%; max-width: 60rem; margin: 0 auto; }
.input-row { position: relative; display: flex; align-items: flex-end; gap: var(--sp-1); }
.box { flex: 1; min-width: 0; display: flex; align-items: flex-end; border: 1px solid var(--border-strong); border-radius: 1.375rem; background: var(--surface); }
.box:focus-within { border-color: var(--brand); box-shadow: 0 0 0 1px var(--brand); }
textarea { flex: 1; min-width: 0; resize: none; border: 0; outline: 0; background: none; font-size: var(--control-text); line-height: 1.375rem; padding: calc((var(--tap) - 1.375rem) / 2) 0 calc((var(--tap) - 1.375rem) / 2) var(--sp-4); max-height: 140px; }
textarea::placeholder { color: var(--text-subtle); opacity: 1; }
.send { background: var(--brand); color: var(--on-brand); margin-left: var(--sp-1); }
.send:hover:not(:disabled) { background: var(--brand-hover); color: var(--on-brand); }
.send:disabled { opacity: 1; background: var(--surface-hover); color: var(--text-subtle); }

.popup { position: absolute; bottom: calc(100% + var(--sp-3)); left: 0; z-index: var(--z-menu); }
.emoji-panel { left: auto; right: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(2.5rem, 1fr)); width: min(22rem, 100%); max-height: min(15rem, 40vh); overflow-y: auto; }
.emoji-panel button { height: 2.5rem; font-size: 1.375rem; line-height: 1; border-radius: var(--radius-sm); }
.emoji-panel button:hover { background: var(--surface-hover); }

.upload { display: flex; align-items: center; gap: var(--sp-3); padding-left: var(--sp-3); border-radius: var(--radius-sm); background: var(--brand-soft); color: var(--brand); }
.upload-info { flex: 1; min-width: 0; }
.upload-name { font-size: var(--text-sm); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.upload-pct { font-size: var(--text-xs); font-variant-numeric: tabular-nums; }
.track { height: 4px; border-radius: 2px; background: var(--brand-soft-strong); overflow: hidden; }
.fill { height: 100%; background: var(--brand); transition: width 0.15s; }
.upload-error { display: flex; align-items: center; gap: var(--sp-2); padding: var(--sp-1) var(--sp-1) var(--sp-1) var(--sp-3); }
.upload-error span { flex: 1; }
.upload-error .icon-btn { color: inherit; }
.chars { text-align: right; font-size: var(--text-xs); color: var(--text-muted); padding-right: var(--sp-3); }
</style>
