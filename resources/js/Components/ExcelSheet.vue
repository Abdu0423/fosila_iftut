<template>
  <div ref="sheetEl" class="excel-sheet">
    <div class="d-flex flex-wrap align-center ga-3 mb-3">
      <v-text-field
        v-model="search"
        :label="searchPlaceholder"
        prepend-inner-icon="mdi-magnify"
        variant="outlined"
        density="comfortable"
        hide-details
        clearable
        class="excel-search flex-grow-1"
        @update:model-value="onSearch"
      />
      <slot name="toolbar" />
    </div>

    <div v-if="contextChips.length" class="d-flex flex-wrap ga-2 mb-3">
      <v-chip
        v-for="chip in contextChips"
        :key="chip.key"
        color="primary"
        variant="tonal"
        closable
        @click:close="clearContext(chip.key)"
      >
        {{ chip.title }}: {{ chip.label }}
      </v-chip>
    </div>

    <div class="excel-scroll">
      <table class="excel-grid">
        <thead>
          <tr>
            <th v-if="selectable" class="excel-check">
              <v-checkbox-btn
                :model-value="allFilteredSelected"
                :indeterminate="someFilteredSelected && !allFilteredSelected"
                :disabled="!selectableFiltered.length"
                density="compact"
                hide-details
                @click.stop
                @update:model-value="toggleAllFiltered"
              />
            </th>
            <th class="excel-index">#</th>
            <th
              v-for="column in sheetColumns"
              :key="column.key"
              :class="{ 'excel-actions': column.key === addActionKey }"
              :style="column.width ? { width: column.width } : undefined"
            >
              {{ column.title }}
            </th>
          </tr>
          <tr class="excel-filter-row">
            <th v-if="selectable" class="excel-check"></th>
            <th class="excel-index"></th>
            <th
              v-for="column in sheetColumns"
              :key="`filter-${column.key}`"
              :class="{ 'excel-actions': column.key === addActionKey }"
            >
              <v-menu
                v-if="isFilterable(column)"
                :model-value="filterMenuKey === column.key"
                :disabled="!(filteredChoiceMap[column.key] || []).length"
                :open-on-click="false"
                disable-initial-focus
                location="bottom start"
                :close-on-content-click="true"
                @update:model-value="(open) => setFilterMenu(column.key, open)"
              >
                <template #activator="{ props: menuProps }">
                  <input
                    v-bind="menuProps"
                    size="1"
                    class="excel-filter-input"
                    :class="{ 'has-value': columnFilters[column.key] }"
                    :value="columnFilters[column.key] || ''"
                    placeholder="Фильтр"
                    @focus="setFilterMenu(column.key, true)"
                    @click="setFilterMenu(column.key, true)"
                    @input="onColumnFilter(column.key, $event)"
                    @blur="restoreFilterDefault(column)"
                  />
                </template>
                <v-list density="compact" max-height="280" min-width="160">
                  <v-list-item
                    v-for="choice in filteredChoiceMap[column.key] || []"
                    :key="choice"
                    :title="choice"
                    :active="columnFilters[column.key] === choice"
                    @mousedown.prevent="pickColumnFilter(column.key, choice)"
                  />
                </v-list>
              </v-menu>
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-for="section in (addTop ? ['add', 'rows'] : ['rows', 'add'])" :key="section">
            <template v-if="section === 'rows'">
              <tr
                v-for="(row, index) in pageRows"
                :key="rowKey(row, index)"
                :class="{
                  'excel-selected': isRowSelected(row),
                  'excel-row-selectable': selectable && rowCanSelect(row),
                }"
                @click="onRowClick(row, $event)"
              >
                <td v-if="selectable" class="excel-check" @click.stop>
                  <v-checkbox-btn
                    :model-value="isRowSelected(row)"
                    :disabled="!rowCanSelect(row)"
                    :title="rowCanSelect(row) ? '' : 'Нет телефона'"
                    density="compact"
                    hide-details
                    @update:model-value="setRowSelected(row, $event)"
                  />
                </td>
                <td class="excel-index">{{ rowNumber(index) }}</td>
                <td
                  v-for="column in sheetColumns"
                  :key="column.key"
                  :class="{
                    'excel-editable': column.editable && column.editor !== 'slot',
                    'excel-actions': column.key === addActionKey,
                  }"
                  @click="beginEdit(row, column, index)"
                >
                  <template v-if="isEditing(row, column, index)">
                    <v-autocomplete
                      v-if="column.editor === 'select'"
                      :model-value="editValue"
                      :items="column.options || []"
                      item-title="title"
                      item-value="value"
                      density="compact"
                      variant="plain"
                      hide-details
                      autofocus
                      :custom-filter="filterOption"
                      @update:model-value="finishEdit(row, column, index, $event)"
                    />
                    <input
                      v-else
                      size="1"
                      class="excel-input"
                      :type="column.editor === 'number' ? 'number' : 'text'"
                      :step="column.editor === 'number' ? 'any' : undefined"
                      :value="editValue ?? ''"
                      autofocus
                      @click.stop
                      @keydown.enter="finishFromInput(row, column, index, $event)"
                      @blur="finishFromInput(row, column, index, $event)"
                    />
                  </template>
                  <slot
                    v-else
                    :name="`cell-${column.key}`"
                    :row="row"
                    :column="column"
                    :text="cellText(row, column)"
                  >
                    <span>{{ cellText(row, column) || '—' }}</span>
                  </slot>
                </td>
              </tr>
              <tr v-if="!pageRows.length" key="empty-row">
                <td :colspan="sheetColumns.length + (selectable ? 2 : 1)" class="excel-empty">{{ emptyText }}</td>
              </tr>
            </template>

            <tr v-else-if="canAdd" key="add-row" class="excel-add-row">
              <td v-if="selectable" class="excel-check"></td>
              <td class="excel-index">+</td>
              <td
                v-for="column in sheetColumns"
                :key="column.key"
                :class="{ 'excel-actions': column.key === addActionKey }"
              >
                <template v-if="column.editor === 'select'">
                  <v-autocomplete
                    v-model="draft[column.key]"
                    :items="column.options || []"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    variant="plain"
                    hide-details
                    :placeholder="column.placeholder || column.title"
                    :custom-filter="filterOption"
                    @update:model-value="markDirty(column.key)"
                  />
                </template>
                <template v-else-if="column.editor === 'text' || column.editor === 'number'">
                  <input
                    v-model="draft[column.key]"
                    size="1"
                    class="excel-input"
                    :type="column.editor === 'number' ? 'number' : 'text'"
                    :step="column.editor === 'number' ? 'any' : undefined"
                    :placeholder="column.placeholder || column.title"
                    @input="markDirty(column.key)"
                    @keydown.enter="submitAdd"
                  />
                </template>
                <v-btn
                  v-else-if="column.key === addActionKey"
                  size="small"
                  color="primary"
                  variant="flat"
                  :disabled="!canSubmit"
                  @click="submitAdd"
                >
                  {{ addLabel }}
                </v-btn>
                <span v-else class="excel-muted">{{ inheritedLabel(column) }}</span>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>

    <div v-if="totalPages > 1" class="d-flex justify-center pa-3">
      <v-pagination v-model="page" :length="totalPages" :total-visible="5" density="comfortable" />
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { filterOption, searchTokens } from '@/utils/filterOption'

type SheetOption = { title: string; value: string | number | boolean | null }
type SheetColumn = {
  key: string
  title: string
  width?: string
  placeholder?: string
  editable?: boolean
  editor?: 'text' | 'number' | 'select' | 'slot'
  options?: SheetOption[]
  inherit?: boolean
  preserveOnAdd?: boolean
  filter?: boolean
  filterDefault?: string
  filterChoices?: string[]
  required?: boolean
  text?: (row: Record<string, any>) => string
  get?: (row: Record<string, any>) => unknown
}

const props = withDefaults(defineProps<{
  columns?: SheetColumn[]
  headers?: { key?: string; title?: string; value?: string; text?: string }[]
  rows?: Record<string, any>[]
  canAdd?: boolean
  addTop?: boolean
  searchPlaceholder?: string
  emptyText?: string
  addLabel?: string
  pageSize?: number
  modelValue?: string
  selectable?: boolean
  selected?: Array<string | number>
  rowId?: string
  canSelect?: (row: Record<string, any>) => boolean
}>(), {
  columns: () => [],
  headers: () => [],
  rows: () => [],
  canAdd: false,
  addTop: false,
  searchPlaceholder: 'Поиск',
  emptyText: 'Ничего не найдено',
  addLabel: 'Добавить',
  pageSize: 25,
  modelValue: '',
  selectable: false,
  selected: () => [],
  rowId: 'id',
  canSelect: undefined,
})

const emit = defineEmits<{
  (event: 'update:modelValue', value: string): void
  (event: 'update:selected', value: Array<string | number>): void
  (event: 'create', draft: Record<string, unknown>): void
  (event: 'commit', payload: { row: Record<string, any>; column: SheetColumn; value: unknown }): void
  (event: 'column-filter', payload: { key: string; value: string }): void
}>()

const sheetEl = ref<HTMLElement | null>(null)
const search = ref(props.modelValue || '')
const page = ref(1)
const draft = reactive<Record<string, any>>({})
const dirty = ref<Record<string, boolean>>({})
const dismissed = ref<Record<string, boolean>>({})
const columnFilters = reactive<Record<string, string>>({})
const filterMenuKey = ref('')
const editing = ref<{ id: string | number; key: string } | null>(null)
const editValue = ref<unknown>(null)
let lastDraftSnapshot: Record<string, any> | null = null
const sheetColumns = computed<SheetColumn[]>(() => {
  if (props.columns?.length) {
    return props.columns
  }
  return (props.headers || []).map((header) => ({
    key: header.key || header.value,
    title: header.title || header.text,
    editor: 'slot' as const,
    text: (row: Record<string, any>) => {
      const value = row?.[header.key || header.value]
      if (value == null) {
        return ''
      }
      if (typeof value === 'object') {
        return value.name || value.title || value.label || ''
      }
      return String(value)
    },
  }))
})

const addActionKey = computed(() => {
  const actions = sheetColumns.value.find((column) => column.key === 'actions')
  if (actions) {
    return actions.key
  }
  const slotColumn = sheetColumns.value.find((column) => column.editor === 'slot')
  return slotColumn?.key || sheetColumns.value[sheetColumns.value.length - 1]?.key
})

watch(() => props.modelValue, (value) => {
  if (value !== search.value) {
    search.value = value || ''
  }
})

watch(sheetColumns, (columns) => {
  columns.forEach((column) => {
    if (column.filterDefault && columnFilters[column.key] == null) {
      columnFilters[column.key] = column.filterDefault
    }
  })
}, { immediate: true })

function cellValue(row: Record<string, any>, column: SheetColumn) {
  if (column.get) {
    return column.get(row)
  }
  return row?.[column.key]
}

function cellText(row: Record<string, any>, column: SheetColumn) {
  if (column.text) {
    return column.text(row) ?? ''
  }
  const value = cellValue(row, column)
  if (column.editor === 'select' && column.options) {
    const found = column.options.find((option) => option.value === value)
    if (found) {
      return found.title
    }
  }
  if (value == null || value === '') {
    return ''
  }
  return String(value)
}

function isFilterable(column: SheetColumn) {
  return column.filter !== false && column.key !== 'actions'
}

function setFilterMenu(key: string, open: boolean) {
  if (open) {
    if ((filteredChoiceMap.value[key] || []).length) {
      filterMenuKey.value = key
    }
    return
  }
  if (filterMenuKey.value === key) {
    filterMenuKey.value = ''
  }
}

function pickColumnFilter(key: string, choice: string) {
  columnFilters[key] = choice
  filterMenuKey.value = ''
  dismissed.value = { ...dismissed.value, [key]: false }
  dirty.value = { ...dirty.value, [key]: false }
  emit('column-filter', { key, value: choice })
}

const choiceMap = computed(() => {
  const map: Record<string, string[]> = {}
  sheetColumns.value.forEach((column) => {
    if (!isFilterable(column)) {
      return
    }
    if (column.filterChoices?.length) {
      map[column.key] = column.filterChoices
      return
    }
    const values = new Set<string>()
    ;(props.rows || []).forEach((row) => {
      const text = cellText(row, column).trim()
      if (text) {
        values.add(text)
      }
    })
    map[column.key] = [...values].sort((left, right) => left.localeCompare(right, 'ru', { numeric: true }))
  })
  return map
})

const filteredChoiceMap = computed(() => {
  const map: Record<string, string[]> = {}
  Object.entries(choiceMap.value).forEach(([key, choices]) => {
    const raw = (columnFilters[key] || '').trim()
    if (!raw) {
      map[key] = choices
      return
    }
    const lowered = raw.toLowerCase()
    if (choices.some((choice) => choice.toLowerCase() === lowered)) {
      map[key] = choices
      return
    }
    const tokens = searchTokens(raw)
    map[key] = choices.filter((choice) => {
      const text = choice.toLowerCase()
      return tokens.every((token) => text.includes(token))
    })
  })
  return map
})

function rowMatchesColumnFilter(row: Record<string, any>, column: SheetColumn, raw: string) {
  const query = raw.trim().toLowerCase()
  if (!query) {
    return true
  }
  const text = cellText(row, column).trim().toLowerCase()
  const known = (choiceMap.value[column.key] || []).some((choice) => choice.toLowerCase() === query)
  if (known) {
    return text === query
  }
  return searchTokens(query).every((token) => text.includes(token))
}

function rowHaystack(row: Record<string, any>) {
  return sheetColumns.value.map((column) => cellText(row, column)).join(' ').toLowerCase()
}

const filteredRows = computed(() => {
  const tokens = searchTokens(search.value || '')
  const active = sheetColumns.value
    .map((column) => ({ column, value: (columnFilters[column.key] || '').trim() }))
    .filter((item) => item.value)
  return (props.rows || []).filter((row) => {
    if (tokens.length) {
      const haystack = rowHaystack(row)
      if (!tokens.every((token) => haystack.includes(token))) {
        return false
      }
    }
    return active.every((item) => rowMatchesColumnFilter(row, item.column, item.value))
  })
})

function rowCanSelect(row: Record<string, any>) {
  return !props.canSelect || props.canSelect(row)
}

function rowSelectId(row: Record<string, any>) {
  return row?.[props.rowId]
}

const selectedSet = computed(() => new Set(props.selected || []))

function isRowSelected(row: Record<string, any>) {
  const id = rowSelectId(row)
  return id != null && selectedSet.value.has(id)
}

const selectableFiltered = computed(() => filteredRows.value.filter((row) => rowCanSelect(row)))

const allFilteredSelected = computed(() => {
  const rows = selectableFiltered.value
  return rows.length > 0 && rows.every((row) => isRowSelected(row))
})

const someFilteredSelected = computed(() => selectableFiltered.value.some((row) => isRowSelected(row)))

function emitSelected(next: Set<string | number>) {
  emit('update:selected', [...next])
}

function setRowSelected(row: Record<string, any>, checked: boolean | null) {
  if (!rowCanSelect(row)) {
    return
  }
  const id = rowSelectId(row)
  if (id == null) {
    return
  }
  const next = new Set(props.selected || [])
  if (checked) {
    next.add(id)
  } else {
    next.delete(id)
  }
  emitSelected(next)
}

function toggleAllFiltered(checked: boolean | null) {
  const next = new Set(props.selected || [])
  selectableFiltered.value.forEach((row) => {
    const id = rowSelectId(row)
    if (id == null) {
      return
    }
    if (checked) {
      next.add(id)
    } else {
      next.delete(id)
    }
  })
  emitSelected(next)
}

function onRowClick(row: Record<string, any>, event: MouseEvent) {
  if (!props.selectable || !rowCanSelect(row)) {
    return
  }
  const target = event.target as HTMLElement | null
  if (target?.closest('input, button, a, .v-selection-control, .v-checkbox')) {
    return
  }
  setRowSelected(row, !isRowSelected(row))
}

const totalPages = computed(() => Math.max(1, Math.ceil(filteredRows.value.length / props.pageSize)))

const pageRows = computed(() => {
  const start = (page.value - 1) * props.pageSize
  return filteredRows.value.slice(start, start + props.pageSize)
})

function uniqueOption(column: SheetColumn, query: string) {
  const options = column.options || []
  const exact = options.filter((option) => String(option.title).toLowerCase() === query)
  if (exact.length === 1) {
    return exact[0]
  }
  const partial = options.filter((option) => String(option.title).toLowerCase().includes(query))
  return partial.length === 1 ? partial[0] : null
}

const inherited = computed(() => {
  const query = search.value.trim().toLowerCase()
  const result: Record<string, SheetOption> = {}
  if (!query) {
    return result
  }

  sheetColumns.value.filter((column) => column.inherit && !dismissed.value[column.key]).forEach((column) => {
    const matched = uniqueOption(column, query)
    if (matched) {
      result[column.key] = matched
      return
    }

    const visible = filteredRows.value
    if (!visible.length) {
      return
    }
    const values = visible.map((row) => cellValue(row, column))
    const first = values[0]
    const same = values.every((value) => value === first)
    const shown = cellText(visible[0], column).toLowerCase()
    if (!same || first == null || first === '' || !shown.includes(query)) {
      return
    }
    const option = (column.options || []).find((item) => item.value === first)
    result[column.key] = option || { title: cellText(visible[0], column), value: first as SheetOption['value'] }
  })

  return result
})

function prefillFor(column: SheetColumn, label: string): SheetOption | null {
  if (column.editor === 'slot') {
    return null
  }
  if (column.editor === 'select') {
    const lowered = label.toLowerCase()
    return (column.options || []).find((item) => String(item.title).toLowerCase() === lowered || String(item.value) === label) || null
  }
  if (column.editor === 'number') {
    const numeric = Number(String(label).replace(',', '.'))
    if (Number.isNaN(numeric)) {
      return null
    }
    return { title: label, value: numeric }
  }
  return { title: label, value: label }
}

const activeFilters = computed(() => {
  const result: Record<string, { label: string; prefill: SheetOption | null }> = {}
  sheetColumns.value.forEach((column) => {
    const label = (columnFilters[column.key] || '').trim()
    if (!label) {
      return
    }
    result[column.key] = { label, prefill: prefillFor(column, label) }
  })
  return result
})

const draftContext = computed(() => {
  const map: Record<string, SheetOption> = { ...inherited.value }
  sheetColumns.value.forEach((column) => {
    const filter = activeFilters.value[column.key]
    if (filter?.prefill) {
      map[column.key] = filter.prefill
    }
  })
  return map
})

const contextChips = computed(() => sheetColumns.value.flatMap((column) => {
  const filter = activeFilters.value[column.key]
  if (filter) {
    return [{ key: column.key, title: column.title, label: filter.label }]
  }
  const auto = inherited.value[column.key]
  if (!auto) {
    return []
  }
  return [{ key: column.key, title: column.title, label: auto.title }]
}))

watch(draftContext, (map) => {
  sheetColumns.value.forEach((column) => {
    if (dirty.value[column.key]) {
      return
    }
    if (column.preserveOnAdd && !map[column.key] && draft[column.key] != null && draft[column.key] !== '') {
      return
    }
    draft[column.key] = map[column.key] ? map[column.key].value : null
  })
}, { immediate: true })

watch(search, () => {
  page.value = 1
  dismissed.value = {}
})

watch(totalPages, (length) => {
  if (page.value > length) {
    page.value = length
  }
})

const canSubmit = computed(() => sheetColumns.value
  .filter((column) => column.required)
  .every((column) => draft[column.key] !== undefined && draft[column.key] !== null && draft[column.key] !== ''))

function onSearch(value: string | null) {
  search.value = value || ''
  emit('update:modelValue', search.value)
}

function onColumnFilter(key: string, event: Event) {
  const value = (event.target as HTMLInputElement).value
  columnFilters[key] = value
  page.value = 1
  filterMenuKey.value = (filteredChoiceMap.value[key] || []).length ? key : ''
  const column = sheetColumns.value.find((item) => item.key === key)
  if (value.trim() && column && prefillFor(column, value.trim())) {
    dismissed.value = { ...dismissed.value, [key]: false }
    dirty.value = { ...dirty.value, [key]: false }
  }
  emit('column-filter', { key, value })
}

function restoreFilterDefault(column: SheetColumn) {
  if (column.filterDefault && !(columnFilters[column.key] || '').trim()) {
    columnFilters[column.key] = column.filterDefault
  }
}

function clearContext(key: string) {
  const column = sheetColumns.value.find((item) => item.key === key)
  dismissed.value = { ...dismissed.value, [key]: true }
  columnFilters[key] = column?.filterDefault || ''
  if (!column?.preserveOnAdd) {
    draft[key] = null
    dirty.value = { ...dirty.value, [key]: false }
  }
  emit('column-filter', { key, value: columnFilters[key] })
}

function markDirty(key: string) {
  dirty.value = { ...dirty.value, [key]: true }
}

function inheritedLabel(column: SheetColumn) {
  return activeFilters.value[column.key]?.label || inherited.value[column.key]?.title || ''
}

function rowKey(row: Record<string, any>, index: number) {
  return row?.id ?? `row-${index}`
}

function rowNumber(index: number) {
  return (page.value - 1) * props.pageSize + index + 1
}

function beginEdit(row: Record<string, any>, column: SheetColumn, index: number) {
  if (!column.editable || column.editor === 'slot') {
    return
  }
  editing.value = { id: rowKey(row, index), key: column.key }
  editValue.value = column.editor === 'select' ? cellValue(row, column) : cellText(row, column)
}

function isEditing(row: Record<string, any>, column: SheetColumn, index: number) {
  return editing.value?.id === rowKey(row, index) && editing.value?.key === column.key
}

function finishFromInput(row: Record<string, any>, column: SheetColumn, index: number, event: Event) {
  finishEdit(row, column, index, (event.target as HTMLInputElement).value)
}

function finishEdit(row: Record<string, any>, column: SheetColumn, index: number, value: unknown) {
  if (!isEditing(row, column, index)) {
    return
  }
  let next: unknown = value
  if (column.editor === 'number' && value !== '' && value != null) {
    const parsed = Number(String(value).replace(',', '.'))
    next = Number.isNaN(parsed) ? value : parsed
  }
  editing.value = null
  const previous = column.editor === 'select' ? cellValue(row, column) : cellText(row, column)
  if (next === previous || (next === '' && (previous == null || previous === ''))) {
    return
  }
  if (column.editor === 'number' && previous !== '' && previous != null && Number(next) === Number(previous)) {
    return
  }
  emit('commit', { row, column, value: next })
}

function submitAdd() {
  if (!canSubmit.value) {
    return
  }
  lastDraftSnapshot = { ...draft }
  emit('create', { ...draft })
  sheetColumns.value.forEach((column) => {
    const kept = draftContext.value[column.key]
    if (column.preserveOnAdd) {
      const current = draft[column.key]
      if (current !== null && current !== '' && current !== undefined) {
        dirty.value[column.key] = true
        return
      }
      draft[column.key] = kept ? kept.value : null
      dirty.value[column.key] = false
      return
    }
    if (kept && !dirty.value[column.key]) {
      draft[column.key] = kept.value
      return
    }
    if (!kept) {
      draft[column.key] = null
      dirty.value[column.key] = false
    }
  })
}

function showCreated(query: string) {
  Object.keys(columnFilters).forEach((key) => {
    columnFilters[key] = ''
  })
  dismissed.value = {}
  page.value = 1
  search.value = query
  emit('update:modelValue', query)
}

function restoreDraft() {
  if (!lastDraftSnapshot) {
    return
  }
  sheetColumns.value.forEach((column) => {
    const value = lastDraftSnapshot?.[column.key] ?? null
    draft[column.key] = value
    dirty.value[column.key] = value !== null && value !== ''
  })
}

function setDraftValues(values: Record<string, unknown>) {
  Object.entries(values).forEach(([key, value]) => {
    draft[key] = value ?? null
    dirty.value[key] = value !== null && value !== '' && value !== undefined
  })
}

function focusFirstAddInput() {
  const input = sheetEl.value?.querySelector('.excel-add-row input.excel-input') as HTMLInputElement | null
  input?.focus()
}

defineExpose({
  showCreated,
  restoreDraft,
  setDraftValues,
  focusFirstAddInput,
})
</script>

<style scoped>
.excel-scroll {
  overflow-x: auto;
  overflow-y: visible;
  border: 1px solid #d9d3c9;
  border-radius: 12px;
  background: #fff;
}

.excel-grid {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}

.excel-grid th,
.excel-grid td {
  border-right: 1px solid #e7e2da;
  border-bottom: 1px solid #e7e2da;
  padding: 6px 8px;
  font-size: 13.5px;
  line-height: 1.35;
  vertical-align: middle;
  background: #fff;
  white-space: normal;
  word-break: break-word;
  overflow-wrap: break-word;
}

.excel-grid th {
  position: sticky;
  top: 0;
  z-index: 3;
  background: #f7f4ef;
  font-weight: 600;
  text-align: left;
}

.excel-actions {
  white-space: nowrap !important;
  word-break: normal !important;
  overflow-wrap: normal !important;
  width: 1%;
}

.excel-filter-row th {
  top: 34px;
  z-index: 2;
  padding: 4px 6px;
  background: #fff;
  font-weight: 400;
}

.excel-filter-input {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  border: 1px solid transparent;
  border-radius: 6px;
  background: #f7f4ef;
  font: inherit;
  font-size: 12px;
  line-height: 1.2;
  padding: 4px 8px;
  outline: none;
  color: #12151c;
}

.excel-filter-input::placeholder {
  color: #8a8175;
}

.excel-filter-input:focus,
.excel-filter-input.has-value {
  border-color: #3d4fd8;
  background: #fff;
}

.excel-index {
  width: 42px;
  white-space: nowrap !important;
  text-align: center !important;
  color: #8a8175;
  background: #f7f4ef !important;
}

.excel-check {
  width: 40px;
  white-space: nowrap !important;
  text-align: center !important;
  padding: 0 4px !important;
}

.excel-row-selectable {
  cursor: pointer;
}

.excel-check .v-selection-control {
  min-height: 0;
  justify-content: center;
}

.excel-grid tr.excel-selected td {
  background: #e7ecff !important;
}

.excel-editable {
  cursor: cell;
}

.excel-add-row td {
  background: #fbfaf7;
}

.excel-scroll :deep(.v-field__input) {
  min-width: 0;
  padding-top: 0;
  padding-bottom: 0;
  min-height: 28px;
  font-size: 13.5px;
}

.excel-scroll :deep(.v-field__input input) {
  min-width: 0 !important;
  width: 100%;
}

.excel-input {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  border: 0;
  outline: none;
  background: transparent;
  font: inherit;
  padding: 0;
}

.excel-empty {
  text-align: center;
  padding: 28px !important;
  color: #8a8175;
}

.excel-muted {
  color: #8a8175;
}
</style>
