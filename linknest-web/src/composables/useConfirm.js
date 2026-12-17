import { shallowRef } from 'vue'

// One dialog, rendered once in App.vue by ConfirmDialog.
export const pendingConfirm = shallowRef(null)

/**
 * Promise-based replacement for window.confirm().
 * @param {{ title: string, message?: string, confirmText?: string, danger?: boolean }} options
 * @returns {Promise<boolean>}
 */
export function confirmAction(options) {
  pendingConfirm.value?.resolve(false)
  return new Promise(resolve => {
    pendingConfirm.value = {
      ...options,
      resolve: result => { pendingConfirm.value = null; resolve(result) },
    }
  })
}
