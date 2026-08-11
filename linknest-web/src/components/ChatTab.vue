<template>
  <div class="chat-mod" :class="{ 'has-selection': selectedId }">
    <div class="conv-panel">
      <div class="panel-header">
        <input v-model="search" type="search" class="search-input" placeholder="Search conversations…" />
      </div>
      <div v-if="loading" class="muted-msg">Loading…</div>
      <div v-else-if="filtered.length === 0" class="muted-msg">No conversations yet.</div>
      <div v-else class="conv-list">
        <button
          v-for="conv in filtered"
          :key="conv.id"
          class="conv-row"
          :class="{ active: selectedId === conv.id }"
          @click="selectConv(conv.id)"
        >
          <div class="conv-users">{{ conv.user1.name }} ↔ {{ conv.user2.name }}</div>
          <div v-if="conv.latest_message" class="conv-preview">
            {{ conv.latest_message.body ?? 'Message deleted' }}
          </div>
          <div class="conv-time">{{ conv.latest_message ? formatDate(conv.latest_message.created_at) : '' }}</div>
        </button>
      </div>
      <div v-if="meta.last_page > 1" class="pagination">
        <button :disabled="page <= 1" @click="loadPage(page - 1)">‹</button>
        <span>{{ page }} / {{ meta.last_page }}</span>
        <button :disabled="page >= meta.last_page" @click="loadPage(page + 1)">›</button>
      </div>
    </div>

    <div class="msg-panel">
      <div v-if="!selectedId" class="muted-msg" style="padding:2rem;">Select a conversation to view messages.</div>
      <template v-else>
        <div class="msg-back-bar">
          <button class="back-btn" @click="selectedId = null">‹ Conversations</button>
        </div>
        <div class="msg-list" ref="msgListRef">
          <div v-if="msgMeta.has_more" style="text-align:center;padding:0.5rem;">
            <button class="load-more-btn" :disabled="loadingMore" @click="loadMore">
              {{ loadingMore ? 'Loading…' : 'Load older messages' }}
            </button>
          </div>
          <MessageBubble
            v-for="(msg, i) in selectedMessages"
            :key="msg.id"
            :msg="msg"
            :prev-msg="i > 0 ? selectedMessages[i - 1] : null"
          />
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import api from '../utils/api'
import MessageBubble from './MessageBubble.vue'

const loading     = ref(true)
const convList    = ref([])
const meta        = ref({ total: 0, page: 1, per_page: 25, last_page: 1 })
const page        = ref(1)
const search      = ref('')
const selectedId  = ref(null)
const selectedMessages = ref([])
const msgMeta     = ref({ has_more: false, next_cursor: null })
const loadingMore = ref(false)
const msgListRef  = ref(null)

async function loadPage(p) {
  page.value = p
  loading.value = true
  const res = await api.get('/api/admin/conversations', { params: { page: p } })
  if (res.data.success) {
    convList.value = res.data.data
    meta.value     = res.data.meta
  }
  loading.value = false
}

loadPage(1)

const filtered = computed(() => {
  const q = search.value.toLowerCase()
  if (!q) return convList.value
  return convList.value.filter(c =>
    c.user1.name.toLowerCase().includes(q) || c.user2.name.toLowerCase().includes(q)
  )
})

async function selectConv(id) {
  selectedId.value      = id
  selectedMessages.value = []
  const res = await api.get(`/api/admin/conversations/${id}/messages`)
  if (res.data.success) {
    selectedMessages.value = res.data.data
    msgMeta.value          = res.data.meta
  }
  await nextTick()
  scrollToBottom()
}

async function loadMore() {
  if (!msgMeta.value.next_cursor) return
  loadingMore.value = true
  const res = await api.get(`/api/admin/conversations/${selectedId.value}/messages`, {
    params: { before: msgMeta.value.next_cursor },
  })
  if (res.data.success) {
    selectedMessages.value = [...res.data.data, ...selectedMessages.value]
    msgMeta.value          = res.data.meta
  }
  loadingMore.value = false
}

function scrollToBottom() {
  if (msgListRef.value) msgListRef.value.scrollTop = msgListRef.value.scrollHeight
}

watch(selectedMessages, async () => {
  await nextTick()
  scrollToBottom()
})

function formatDate(iso) {
  return new Date(iso).toLocaleDateString([], { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}
</script>

<style scoped>
.chat-mod { display: flex; height: 100%; min-height: 0; gap: 0; }

.conv-panel {
  width: 280px; flex-shrink: 0;
  border-right: 1px solid #e5e7eb;
  display: flex; flex-direction: column; overflow: hidden;
}
.panel-header { padding: 0.75rem; border-bottom: 1px solid #e5e7eb; }
.search-input {
  width: 100%; padding: 0.375rem 0.625rem;
  border: 1px solid #d1d5db; border-radius: 0.375rem; font-size: 0.875rem;
}
.conv-list { flex: 1; overflow-y: auto; }
.conv-row {
  display: block; width: 100%; padding: 0.625rem 0.75rem;
  border: none; background: none; text-align: left; cursor: pointer;
  border-bottom: 1px solid #f3f4f6;
}
.conv-row:hover { background: #f9fafb; }
.conv-row.active { background: #eff6ff; }
.conv-users { font-size: 0.875rem; font-weight: 500; }
.conv-preview { font-size: 0.75rem; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.conv-time { font-size: 0.6875rem; color: #9ca3af; margin-top: 0.125rem; }
.pagination { display: flex; align-items: center; justify-content: center; gap: 0.75rem; padding: 0.5rem; border-top: 1px solid #e5e7eb; font-size: 0.875rem; }
.pagination button { background: none; border: 1px solid #d1d5db; border-radius: 0.25rem; padding: 0.125rem 0.5rem; cursor: pointer; }
.pagination button:disabled { opacity: 0.4; cursor: default; }

.msg-panel { flex: 1; display: flex; flex-direction: column; overflow: hidden; }
.msg-list { flex: 1; overflow-y: auto; padding: 1rem; display: flex; flex-direction: column; gap: 0.25rem; }

.muted-msg { color: #9ca3af; font-size: 0.875rem; }
.load-more-btn { background: none; border: 1px solid #d1d5db; border-radius: 0.375rem; padding: 0.25rem 0.75rem; font-size: 0.8125rem; cursor: pointer; }

/* Mobile back bar — hidden on desktop where both panels are always visible. */
.msg-back-bar { display: none; }
.back-btn {
  background: none; border: none; cursor: pointer;
  color: #0C447C; font-size: 0.875rem; font-weight: 600; padding: 0.25rem 0;
}

/* Below 640px the two panels can't sit side-by-side (the message pane collapses
   to a few px and text wraps one letter per line). Switch to a master-detail:
   show the list full-width, and the messages full-width once one is selected. */
@media (max-width: 640px) {
  .conv-panel { width: 100%; border-right: none; }
  .msg-panel  { display: none; }
  .chat-mod.has-selection .conv-panel { display: none; }
  .chat-mod.has-selection .msg-panel  { display: flex; }
  .msg-back-bar {
    display: flex; align-items: center;
    padding: 0.5rem 0.75rem; border-bottom: 1px solid #e5e7eb;
    flex-shrink: 0;
  }
}
</style>
