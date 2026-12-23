import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useLibraryStore } from '@/stores/library'

/** How long visitors' files are kept, in words ("2 h", "45 min"), from the server configuration. */
export function useGuestLimits() {
  const { locale } = useI18n()
  const library = useLibraryStore()
  const retention = computed(() => {
    const minutes = library.guestLimits?.ttl_minutes ?? 0
    const hours = minutes % 60 === 0
    return new Intl.NumberFormat(locale.value, { style: 'unit', unit: hours ? 'hour' : 'minute', unitDisplay: 'long' }).format(hours ? minutes / 60 : minutes)
  })
  return { retention }
}
