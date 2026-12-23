import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { foldersApi, tagsApi, toolsApi } from '@/api'
import type { Folder, PlanLimits, Tag, Tool, ToolCategory } from '@/types'

/**
 * Shared workspace data: folders, tags and the tool catalogue.
 * `revision` increases whenever documents change, so open views can refresh.
 */
export const useLibraryStore = defineStore('library', () => {
  const folders = ref<Folder[]>([])
  const tags = ref<Tag[]>([])
  const tools = ref<Tool[]>([])
  const categories = ref<ToolCategory[]>([])
  const favoriteTools = ref<string[]>([])
  const toolsLoaded = ref(false)
  const guestLimits = ref<(PlanLimits & { ttl_minutes: number }) | null>(null)
  const freeLimits = ref<PlanLimits | null>(null)
  const revision = ref(0)

  const folderById = computed(() => new Map(folders.value.map((f) => [f.id, f])))

  function childrenOf(parentId: string | null) {
    return folders.value.filter((f) => f.parent_id === parentId)
  }

  /** Folder path from the root, e.g. [Clients, ACME]. */
  function pathOf(folderId: string | null): Folder[] {
    const path: Folder[] = []
    let current = folderId ? folderById.value.get(folderId) : undefined
    while (current) {
      path.unshift(current)
      current = current.parent_id ? folderById.value.get(current.parent_id) : undefined
    }
    return path
  }

  async function loadFolders() {
    folders.value = await foldersApi.list()
  }

  async function loadTags() {
    tags.value = await tagsApi.list()
  }

  async function loadTools(force = false) {
    if (toolsLoaded.value && !force) return
    const data = await toolsApi.list()
    tools.value = data.tools
    categories.value = data.categories
    favoriteTools.value = data.favorites
    guestLimits.value = data.guest
    freeLimits.value = data.free
    toolsLoaded.value = true
  }

  async function toggleFavoriteTool(slug: string) {
    const isFavorite = await toolsApi.toggleFavorite(slug)
    favoriteTools.value = isFavorite
      ? [...favoriteTools.value, slug]
      : favoriteTools.value.filter((s) => s !== slug)
  }

  function documentsChanged() {
    revision.value++
    void loadFolders()
    void loadTags()
  }

  function reset() {
    folders.value = []
    tags.value = []
    tools.value = []
    favoriteTools.value = []
    toolsLoaded.value = false
  }

  return {
    folders, tags, tools, categories, favoriteTools, toolsLoaded, guestLimits, freeLimits, revision,
    folderById, childrenOf, pathOf,
    loadFolders, loadTags, loadTools, toggleFavoriteTool, documentsChanged, reset,
  }
})
