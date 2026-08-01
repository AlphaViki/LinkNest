<template>
  <div class="input-bar">
    <div v-if="disabled" class="unavailable-msg">This user is no longer available</div>
    <template v-else>
      <!-- Reply preview strip -->
      <ReplyPreview
        v-if="chatStore.replyTo"
        :message="chatStore.replyTo"
        @clear="chatStore.clearReplyTo()"
      />

      <!-- Upload progress strip -->
      <div v-if="uploading" class="upload-strip">
        <div class="upload-info">
          <span class="upload-name">{{ uploadFileName }}</span>
          <span class="upload-pct">{{ uploadPct }}%</span>
        </div>
        <div class="progress-bar"><div class="progress-fill" :style="{ width: uploadPct + '%' }" /></div>
        <button class="cancel-btn" @click="cancelUpload" title="Cancel">✕</button>
      </div>

      <div class="input-row">
        <!-- Media attachment buttons -->
        <div class="attach-group">
          <label class="attach-btn" title="Send image">
            🖼
            <input ref="imgInput" type="file" accept="image/jpeg,image/png,image/webp,image/gif"
                   class="hidden-input" @change="e => onFilePick(e, 'image')" />
          </label>
          <label class="attach-btn" title="Send video">
            🎬
            <input ref="vidInput" type="file" accept="video/mp4,video/webm,video/quicktime"
                   class="hidden-input" @change="e => onFilePick(e, 'video')" />
          </label>
          <label class="attach-btn" title="Send file">
            📎
            <input ref="fileInput" type="file"
                   accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.rar"
                   class="hidden-input" @change="e => onFilePick(e, 'file')" />
          </label>
        </div>

        <textarea
          ref="textareaRef"
          v-model="body"
          class="msg-input"
          placeholder="Type a message…"
          rows="1"
          maxlength="5000"
          :disabled="uploading"
          @keydown.enter.exact.prevent="send"
          @keydown="onKeydown"
          @input="resize"
        />
        <div v-if="body.length > 4800" class="char-count" :class="{ warn: body.length > 4950 }">
          {{ 5000 - body.length }}
        </div>
        <button class="send-btn" :disabled="(!body.trim() && !uploading) || sending || uploading" @click="send">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
        </button>
      </div>

      <p v-if="uploadError" class="upload-error">
        {{ uploadError }}
        <button class="retry-btn" @click="retryUpload">Retry</button>
      </p>
    </template>
  </div>
</template>

<script setup>
import { ref, nextTick } from 'vue'
import { useChatStore } from '../stores/chat'
import ReplyPreview from './ReplyPreview.vue'
import api from '../utils/api'

const props = defineProps({
  disabled: { type: Boolean, default: false },
  convId:   { type: Number,  default: null },
})
const emit = defineEmits(['send'])

const chatStore    = useChatStore()
const body         = ref('')
const sending      = ref(false)
const textareaRef  = ref(null)
const imgInput     = ref(null)
const vidInput     = ref(null)
const fileInput    = ref(null)

// Upload state
const uploading      = ref(false)
const uploadPct      = ref(0)
const uploadFileName = ref('')
const uploadError    = ref('')
let   abortController = null
let   pendingFile     = null
let   pendingType     = null

async function send() {
  const text = body.value.trim()
  if (!text || sending.value) return
  sending.value = true
  emit('send', text)
  body.value = ''
  await nextTick()
  resize()
  sending.value = false
}

function onKeydown() {
  if (!body.value.trim()) return
  if (props.convId) chatStore.sendTypingEvent(props.convId)
}

function resize() {
  const el = textareaRef.value
  if (!el) return
  el.style.height = 'auto'
  el.style.height = Math.min(el.scrollHeight, 120) + 'px'
}

function onFilePick(e, type) {
  const file = e.target.files[0]
  e.target.value = ''
  if (!file) return

  const MAX = 20 * 1024 * 1024
  if (file.size > MAX) {
    uploadError.value = `File is too large. Maximum size is 20 MB.`
    return
  }

  pendingFile = file
  pendingType = type
  uploadError.value = ''
  startUpload(file, type)
}

async function startUpload(file, type) {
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
      headers:  { 'Content-Type': 'multipart/form-data' },
      signal:   abortController.signal,
      onUploadProgress: e => {
        uploadPct.value = e.total ? Math.round((e.loaded / e.total) * 100) : 0
      },
    })

    if (res.data.success) {
      uploading.value = false
      emit('send-media', {
        type:      type,
        file_path: res.data.data.file_path,
        file_name: res.data.data.file_name,
        file_size: res.data.data.file_size,
        file_mime: res.data.data.file_mime,
      })
      pendingFile = null
      pendingType = null
    } else {
      throw new Error(res.data.message ?? 'Upload failed.')
    }
  } catch (err) {
    if (err.name === 'CanceledError' || err.name === 'AbortError') {
      uploading.value = false
      return
    }
    uploading.value   = false
    uploadError.value = err.response?.data?.message ?? err.message ?? 'Upload failed — tap to retry.'
  }
}

function cancelUpload() {
  abortController?.abort()
  uploading.value      = false
  uploadPct.value      = 0
  uploadFileName.value = ''
  pendingFile          = null
  pendingType          = null
}

function retryUpload() {
  if (!pendingFile || !pendingType) return
  startUpload(pendingFile, pendingType)
}
</script>

<style scoped>
.input-bar {
  border-top: 1px solid #e5e7eb;
  background: white;
}

.unavailable-msg {
  text-align: center; font-size: 0.875rem; color: #9ca3af;
  padding: 0.75rem 1rem;
}

.upload-strip {
  display: flex; align-items: center; gap: 0.5rem;
  padding: 0.5rem 1rem; background: #f0f7ff;
  border-top: 1px solid #bfdbfe; flex-wrap: wrap;
}
.upload-info { display: flex; gap: 0.5rem; align-items: baseline; flex: 1; min-width: 0; }
.upload-name { font-size: 0.8125rem; color: #374151; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.upload-pct  { font-size: 0.75rem; color: #6b7280; flex-shrink: 0; }
.progress-bar  { width: 100%; height: 4px; background: #e5e7eb; border-radius: 9999px; order: 1; }
.progress-fill { height: 100%; background: #0C447C; border-radius: 9999px; transition: width 0.15s; }
.cancel-btn {
  background: none; border: none; cursor: pointer;
  color: #9ca3af; font-size: 0.875rem; flex-shrink: 0;
}
.cancel-btn:hover { color: #ef4444; }

.upload-error {
  font-size: 0.8125rem; color: #dc2626;
  padding: 0.25rem 1rem 0.5rem; display: flex; align-items: center; gap: 0.5rem;
}
.retry-btn {
  background: none; border: 1px solid #dc2626; border-radius: 0.25rem;
  color: #dc2626; font-size: 0.75rem; padding: 0.125rem 0.375rem; cursor: pointer;
}

.input-row {
  display: flex; align-items: flex-end; gap: 0.375rem;
  padding: 0.625rem 0.75rem;
}

.attach-group { display: flex; gap: 0.125rem; align-items: flex-end; }
.attach-btn {
  width: 2rem; height: 2rem; display: flex; align-items: center; justify-content: center;
  font-size: 1rem; cursor: pointer; border-radius: 0.375rem;
  transition: background 0.1s;
}
.attach-btn:hover { background: #f3f4f6; }
.hidden-input { display: none; }

.msg-input {
  flex: 1; resize: none; overflow-y: auto;
  border: 1px solid #d1d5db; border-radius: 1.25rem;
  padding: 0.5rem 0.875rem; font-size: 0.9375rem;
  font-family: inherit; line-height: 1.5;
  max-height: 120px;
}
.msg-input:focus   { outline: none; border-color: #0C447C; }
.msg-input:disabled { background: #f9fafb; }

.char-count { font-size: 0.75rem; color: #9ca3af; align-self: flex-end; padding-bottom: 0.5rem; flex-shrink: 0; }
.char-count.warn { color: #ef4444; }

.send-btn {
  width: 2.5rem; height: 2.5rem; flex-shrink: 0;
  background: #0C447C; color: white; border: none;
  border-radius: 50%; cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  transition: background 0.15s;
}
.send-btn:hover:not(:disabled) { background: #0a3a6b; }
.send-btn:disabled { opacity: 0.5; cursor: not-allowed; }
</style>
