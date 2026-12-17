<template>
  <svg
    :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor"
    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"
  >
    <path v-for="d in PATHS[name]" :key="d" :d="d" />
  </svg>
</template>

<script setup>
defineProps({
  name: { type: String, required: true },
  size: { type: [Number, String], default: 20 },
})

const PATHS = {
  alert:    ['M12 8v5', 'M12 16.5v.01', 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z'],
  back:     ['M19 12H5', 'm12 19-7-7 7-7'],
  ban:      ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z', 'm5.6 5.6 12.8 12.8'],
  chat:     ['M21 12a8 8 0 0 1-8 8H4l1.8-3.2A8 8 0 1 1 21 12Z'],
  check:    ['m5 12.5 4.5 4.5L19 7.5'],
  checks:   ['m2 12.5 4.5 4.5L16 7.5', 'm12.5 16 .9 1L22 7.5'],
  chevron:  ['m6 9 6 6 6-6'],
  clock:    ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z', 'M12 7v5l3 2'],
  close:    ['M6 6l12 12', 'M18 6 6 18'],
  copy:     ['M9 9h11v11H9z', 'M5 15H4V4h11v1'],
  download: ['M12 4v11', 'm7 11 5 5 5-5', 'M5 20h14'],
  eye:      ['M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z', 'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z'],
  eyeOff:   ['m3 3 18 18', 'M10.7 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-2.2 3', 'M6.6 6.6A16 16 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 5.4-1.6', 'M9.9 9.9a3 3 0 0 0 4.2 4.2'],
  file:     ['M14 3H6v18h12V7Z', 'M14 3v4h4'],
  image:    ['M4 4h16v16H4z', 'm4 16 4.5-4.5L17 20', 'M15 8.5v.01'],
  logout:   ['M9 4H5v16h4', 'M15 8l4 4-4 4', 'M19 12H9'],
  mail:     ['M3 6h18v12H3z', 'm3 7 9 6 9-6'],
  more:     ['M4 12a1 1 0 1 0 2 0a1 1 0 1 0-2 0', 'M11 12a1 1 0 1 0 2 0a1 1 0 1 0-2 0', 'M18 12a1 1 0 1 0 2 0a1 1 0 1 0-2 0'],
  plus:     ['M12 5v14', 'M5 12h14'],
  reply:    ['m9 7-5 5 5 5', 'M4 12h10a6 6 0 0 1 6 6'],
  search:   ['M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14Z', 'm20 20-4-4'],
  send:     ['M4 12 20 4l-5 16-3-7Z', 'm12 13 8-9'],
  share:    ['M12 3v12', 'm8 7 4-4 4 4', 'M6 11H5v10h14V11h-1'],
  shield:   ['M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6Z'],
  smile:    ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z', 'M8.5 14a4.5 4.5 0 0 0 7 0', 'M9 9.5v.01', 'M15 9.5v.01'],
  trash:    ['M4 7h16', 'M9 7V4h6v3', 'm6 7 1 13h10l1-13'],
  unlink:   ['M9 12h6', 'M9 17H7A5 5 0 0 1 7 7h1', 'M16 7h1a5 5 0 0 1 2 9.6', 'm4 3 16 18'],
  user:     ['M12 4a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z', 'M4 21a8 8 0 0 1 16 0'],
  users:    ['M9 5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z', 'M2.5 20a6.5 6.5 0 0 1 13 0', 'M16 5.2a3.5 3.5 0 0 1 0 6.6', 'M18 14.5a6.5 6.5 0 0 1 3.5 5.5'],
  video:    ['M3 6h12v12H3z', 'm15 10.5 6-3.5v10l-6-3.5'],
}
</script>

<style scoped>
svg { flex-shrink: 0; }
</style>
