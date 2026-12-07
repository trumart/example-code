<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { AlertTriangle, CreditCard, Download, Link2, Loader2, RefreshCw } from 'lucide-vue-next'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import AcquiringFilters from '@/Components/Finance/Acquiring/AcquiringFilters.vue'
import AcquiringChain from '@/Components/Finance/Acquiring/AcquiringChain.vue'
import AcquiringAgePanel from '@/Components/Finance/Acquiring/AcquiringAgePanel.vue'
import AcquiringAccountsPanel from '@/Components/Finance/Acquiring/AcquiringAccountsPanel.vue'
import AcquiringTriage from '@/Components/Finance/Acquiring/AcquiringTriage.vue'
import AcquiringToolbar from '@/Components/Finance/Acquiring/AcquiringToolbar.vue'
import AcquiringTable from '@/Components/Finance/Acquiring/AcquiringTable.vue'
import AcquiringBulkBar from '@/Components/Finance/Acquiring/AcquiringBulkBar.vue'
import AcquiringRowDrawer from '@/Components/Finance/Acquiring/AcquiringRowDrawer.vue'
import AcquiringReasonDialog from '@/Components/Finance/Acquiring/AcquiringReasonDialog.vue'
import AcquiringRulesDialog from '@/Components/Finance/Acquiring/AcquiringRulesDialog.vue'
import {
    DEFAULT_HIDDEN_COLUMNS,
    filterRows,
    formatDayShort,
    groupRows,
    isProblem,
    rowKey,
    rowRef,
    sortRows,
} from '@/Components/Finance/Acquiring/acquiringUi'
import { requestErrorMessage, toIsoDate } from '@/Components/Finance/financeReportsUi'
import { useFinanceReferences } from '@/composables/useFinanceReferences'
import '@/Components/Order/active-orders-design.css'
import '@/Pages/Panel/Orders/active.css'
import '@/Components/Panel/directory-design.css'
import './finance-subpages.css'

const STORAGE_KEY = 'example.acq.recon.v2'
const UNDO_MS = 7000
const TOAST_MS = 2600

const breadcrumbs = [
    { label: 'Главная', href: '/panel' },
    { label: 'Финансы', href: route('finances.index') },
    { label: 'Сверка эквайринга' },
]

const {
    organizationOptions,
    storeOptions,
    organizationTitle,
    storeTitle,
    loadReferences,
} = useFinanceReferences()

const page = usePage()
const author = computed(() => page.props?.auth?.user?.name ?? 'Пользователь')

/* ---------- Состояние ---------- */

const filters = reactive({
    period: '14',
    dateFrom: '',
    dateTo: '',
    organizationId: null,
    storeId: null,
    query: '',
    grouping: 'date',
    status: '',
    triage: '',
    age: '',
})

const sort = reactive({ key: '', dir: '' })
const hiddenColumns = ref([...DEFAULT_HIDDEN_COLUMNS])
const collapsed = ref(new Set())
const selection = ref(new Set())
const rows = ref([])
const accounts = ref([])
const loading = ref(false)
const error = ref('')
const syncedAt = ref(null)
const cursorKey = ref('')
const openRowKey = ref('')
const table = ref(null)
const toolbar = ref(null)

const reasonTargets = ref([])
const reasonOpen = ref(false)
const reasonSaving = ref(false)
const rulesOpen = ref(false)
const bulkBusy = ref(false)
const exporting = ref(false)

const toast = reactive({ message: '', undo: null })
let toastTimer = null

/* ---------- Период ---------- */

const periodRange = () => {
    if (filters.period === 'custom' && filters.dateFrom && filters.dateTo) {
        return { date_from: filters.dateFrom, date_to: filters.dateTo }
    }

    const to = new Date()
    const from = new Date()

    if (filters.period === 'month') from.setMonth(from.getMonth() - 1)
    else from.setDate(from.getDate() - (Number(filters.period) || 14))

    return { date_from: toIsoDate(from), date_to: toIsoDate(to) }
}

/* ---------- Загрузка ---------- */

const load = async () => {
    loading.value = true
    error.value = ''

    try {
        const range = periodRange()
        const response = await axios.get(route('api.finances.acquiring-reconciliation'), { params: range })

        rows.value = response.data?.data?.rows ?? []
        accounts.value = response.data?.data?.accounts ?? []
        syncedAt.value = new Date()
        pruneSelection()
    } catch (e) {
        error.value = requestErrorMessage(e, 'Не удалось загрузить сверку эквайринга. Попробуйте ещё раз.')
        rows.value = []
    } finally {
        loading.value = false
    }
}

const pruneSelection = () => {
    const keys = new Set(rows.value.map(rowKey))
    selection.value = new Set([...selection.value].filter((key) => keys.has(key)))
}

/* ---------- Отбор и группировка ---------- */

const labels = computed(() => ({ storeTitle, organizationTitle }))

const visibleRows = computed(() => sortRows(filterRows(rows.value, filters, labels.value), sort, labels.value))

const groups = computed(() => groupRows(visibleRows.value, filters.grouping, labels.value))

const problemsCount = computed(() => visibleRows.value.filter(isProblem).length)

const hasFilters = computed(() => Boolean(filters.organizationId || filters.storeId || filters.query
    || filters.status || filters.triage || filters.age))

const openRow = computed(() => rows.value.find((row) => rowKey(row) === openRowKey.value) ?? null)

/** Счета, по которым выписка отстала: сверять свежие дни по ним ещё нельзя. */
const staleAccounts = computed(() => accounts.value.filter((account) => account.is_stale))

const syncLabel = computed(() => (syncedAt.value
    ? `Выписки обновлены сегодня в ${syncedAt.value.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })}`
    : 'Выписки ещё не загружались'))

/* ---------- Взаимоисключающие фильтры ---------- */

const setStatus = (value) => {
    filters.status = value
    filters.triage = ''
    filters.age = ''
    cursorKey.value = ''
}

const setTriage = (value) => {
    filters.triage = value
    filters.status = ''
    filters.age = ''
    cursorKey.value = ''
}

const setAge = (value) => {
    filters.age = value
    filters.status = ''
    filters.triage = ''
    cursorKey.value = ''
}

const resetFilters = () => {
    filters.organizationId = null
    filters.storeId = null
    filters.query = ''
    filters.status = ''
    filters.triage = ''
    filters.age = ''
}

const toggleSort = (key) => {
    if (sort.key !== key) {
        sort.key = key
        sort.dir = 'asc'

        return
    }

    if (sort.dir === 'asc') sort.dir = 'desc'
    else {
        sort.key = ''
        sort.dir = ''
    }
}

const toggleColumn = (key) => {
    hiddenColumns.value = hiddenColumns.value.includes(key)
        ? hiddenColumns.value.filter((item) => item !== key)
        : [...hiddenColumns.value, key]
}

const toggleGroup = (key) => {
    const next = new Set(collapsed.value)
    next.has(key) ? next.delete(key) : next.add(key)
    collapsed.value = next
}

const collapseAll = () => { collapsed.value = new Set(groups.value.map((group) => group.key)) }
const expandAll = () => { collapsed.value = new Set() }

/* ---------- Выбор строк ---------- */

const toggleRow = (row) => {
    const next = new Set(selection.value)
    const key = rowKey(row)
    next.has(key) ? next.delete(key) : next.add(key)
    selection.value = next
}

const toggleAll = (checked) => {
    selection.value = checked ? new Set(visibleRows.value.map(rowKey)) : new Set()
}

const clearSelection = () => { selection.value = new Set() }

const selectedRows = computed(() => visibleRows.value.filter((row) => selection.value.has(rowKey(row))))

/* ---------- Тост с отменой ---------- */

const showToast = (message, undo = null) => {
    toast.message = message
    toast.undo = undo

    if (toastTimer) clearTimeout(toastTimer)

    toastTimer = setTimeout(() => {
        toast.message = ''
        toast.undo = null
    }, undo ? UNDO_MS : TOAST_MS)
}

const runUndo = async () => {
    const undo = toast.undo

    toast.message = ''
    toast.undo = null

    if (undo) await undo()
}

/* ---------- Разбор расхождений ---------- */

const openReason = (row) => {
    reasonTargets.value = row ? [row] : selectedRows.value

    if (!reasonTargets.value.length) return

    reasonOpen.value = true
}

const saveReason = async ({ reason, comment }) => {
    const targets = reasonTargets.value
    const previous = targets.map((row) => ({ row, resolution: row.resolution }))

    reasonSaving.value = true

    try {
        await axios.post(route('api.finances.acquiring-reconciliation.resolutions.store'), {
            rows: targets.map(rowRef),
            reason,
            comment,
        })

        reasonOpen.value = false
        clearSelection()
        await load()

        showToast(
            targets.length === 1 ? 'Расхождение объяснено' : `Объяснено строк: ${targets.length}`,
            () => undoResolution(previous),
        )
    } catch (e) {
        showToast(requestErrorMessage(e, 'Не удалось сохранить разбор.'))
    } finally {
        reasonSaving.value = false
    }
}

/** Отмена разбора: строки без прежней причины освобождаем, прежние — возвращаем как были. */
const undoResolution = async (previous) => {
    const toClear = previous.filter((item) => !item.resolution).map((item) => rowRef(item.row))
    const toRestore = previous.filter((item) => item.resolution)

    try {
        if (toClear.length) {
            await axios.delete(route('api.finances.acquiring-reconciliation.resolutions.destroy'), { data: { rows: toClear } })
        }

        for (const item of toRestore) {
            await axios.post(route('api.finances.acquiring-reconciliation.resolutions.store'), {
                rows: [rowRef(item.row)],
                reason: item.resolution.reason,
                comment: item.resolution.comment ?? '',
            })
        }

        await load()
        showToast('Действие отменено')
    } catch (e) {
        showToast(requestErrorMessage(e, 'Не удалось отменить действие.'))
    }
}

/* ---------- Действия шапки ---------- */

/** Выгрузка: с панели массовых действий — только выбранные строки, из шапки — весь отбор. */
const exportRows = async (selectedOnly = false) => {
    const range = periodRange()
    const keys = selectedOnly ? selectedRows.value.map(rowKey) : []

    if (selectedOnly && !keys.length) return

    exporting.value = true
    showToast('Готовим выгрузку…')

    try {
        const response = await axios.get(route('api.finances.acquiring-reconciliation.export'), {
            params: {
                ...range,
                ...(filters.organizationId ? { organization_id: filters.organizationId } : {}),
                ...(filters.storeId ? { store_id: filters.storeId } : {}),
                ...(keys.length ? { row_keys: keys } : {}),
            },
            responseType: 'blob',
        })

        const url = window.URL.createObjectURL(new Blob([response.data]))
        const link = document.createElement('a')

        link.href = url
        link.setAttribute('download', `acquiring-${range.date_from}-${range.date_to}.xlsx`)
        document.body.appendChild(link)
        link.click()
        link.remove()
        window.URL.revokeObjectURL(url)

        showToast(keys.length ? `Выгружено строк: ${keys.length}` : 'Выгрузка готова')
    } catch (e) {
        showToast(requestErrorMessage(e, 'Не удалось выгрузить сверку.'))
    } finally {
        exporting.value = false
    }
}

const createTask = async (row) => {
    const targets = row ? [row] : selectedRows.value

    if (!targets.length) return

    bulkBusy.value = true

    try {
        await axios.post(route('api.tasks.store'), {
            title: targets.length === 1
                ? `Сверка эквайринга: ${storeTitle(targets[0].store_id)} за ${formatDayShort(targets[0].date)}`
                : `Сверка эквайринга: разобрать ${targets.length} строк`,
            description: targets
                .map((item) => `${item.date} · ${storeTitle(item.store_id)} · расхождение ${item.diff}`)
                .join('\n'),
            priority: 'high',
        })

        clearSelection()
        showToast('Задача в финотдел создана')
    } catch (e) {
        showToast(requestErrorMessage(e, 'Не удалось создать задачу.'))
    } finally {
        bulkBusy.value = false
    }
}

/* ---------- Клавиатура ---------- */

const isTypingTarget = (target) => ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName)

const moveCursor = (step) => {
    const list = visibleRows.value

    if (!list.length) return

    const index = list.findIndex((row) => rowKey(row) === cursorKey.value)
    const next = Math.min(list.length - 1, Math.max(0, index === -1 ? 0 : index + step))

    cursorKey.value = rowKey(list[next])
}

const onKeydown = (event) => {
    if (isTypingTarget(event.target)) {
        if (event.key === 'Escape') event.target.blur()

        return
    }

    if (reasonOpen.value || rulesOpen.value) return

    // При открытой панели разбора работает только Esc: остальное относится к таблице под ней
    if (openRowKey.value && event.key !== 'Escape') return

    const cursorRow = visibleRows.value.find((row) => rowKey(row) === cursorKey.value) ?? null

    switch (event.key) {
        case 'j':
        case 'J':
        case 'ArrowDown':
            event.preventDefault()
            moveCursor(1)
            break
        case 'k':
        case 'K':
        case 'ArrowUp':
            event.preventDefault()
            moveCursor(-1)
            break
        case ' ':
            if (cursorRow) {
                event.preventDefault()
                toggleRow(cursorRow)
            }

            break
        case 'Enter':
            if (cursorRow) {
                event.preventDefault()
                openRowKey.value = rowKey(cursorRow)
            }

            break
        case 'e':
        case 'E':
            if (cursorRow && cursorRow.status !== 'ok') {
                event.preventDefault()
                openReason(cursorRow)
            }

            break
        case 'Escape':
            if (openRowKey.value) openRowKey.value = ''
            else if (selection.value.size) clearSelection()

            break
        default:
            break
    }
}

/* ---------- Сохранение состояния ---------- */

const persist = () => {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify({
            period: filters.period,
            dateFrom: filters.dateFrom,
            dateTo: filters.dateTo,
            organizationId: filters.organizationId,
            storeId: filters.storeId,
            query: filters.query,
            grouping: filters.grouping,
            status: filters.status,
            triage: filters.triage,
            age: filters.age,
            hiddenColumns: hiddenColumns.value,
            sort: { key: sort.key, dir: sort.dir },
        }))
    } catch {
        // Приватный режим браузера — состояние просто не переживёт перезагрузку
    }
}

const restore = () => {
    try {
        const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null')

        if (!saved) return

        Object.assign(filters, {
            period: saved.period ?? filters.period,
            dateFrom: saved.dateFrom ?? '',
            dateTo: saved.dateTo ?? '',
            organizationId: saved.organizationId ?? null,
            storeId: saved.storeId ?? null,
            query: saved.query ?? '',
            grouping: saved.grouping ?? 'date',
            status: saved.status ?? '',
            triage: saved.triage ?? '',
            age: saved.age ?? '',
        })

        hiddenColumns.value = Array.isArray(saved.hiddenColumns) ? saved.hiddenColumns : [...DEFAULT_HIDDEN_COLUMNS]
        sort.key = saved.sort?.key ?? ''
        sort.dir = saved.sort?.dir ?? ''
    } catch {
        // Битое сохранение — начинаем с умолчаний
    }
}

// Состояние восстанавливаем до подписок: иначе смена периода из localStorage
// тут же дёрнула бы второй запрос отчёта поверх первого.
restore()

watch([filters, hiddenColumns, sort], persist, { deep: true })

watch(() => [filters.period, filters.dateFrom, filters.dateTo], () => {
    if (filters.period !== 'custom' || (filters.dateFrom && filters.dateTo)) load()
})

onMounted(() => {
    loadReferences()
    load()
    document.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown)

    if (toastTimer) clearTimeout(toastTimer)
})
</script>

<template>
    <PanelLayout no-padding :breadcrumbs="breadcrumbs">
        <Head title="Сверка эквайринга" />

        <div class="acq-app acq-page aop-page dir-page fsp-page">
            <!-- Шапка по дизайн-коду -->
            <header class="fsp-head flex flex-wrap items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <div class="aop-head-ico" aria-hidden="true">
                        <CreditCard class="h-[22px] w-[22px]" />
                    </div>
                    <div class="min-w-0">
                        <h1 class="aop-head-title">Сверка эквайринга</h1>
                        <p class="aop-head-sub">
                            Оплаты картой в системе, закрытие смены и возмещения банка на расчётные счёта —
                            по дням продаж, магазинам и юрлицам.
                        </p>
                    </div>
                </div>

                <div class="dir-acts">
                    <span class="acq-sync">
                        <span class="acq-sync__dot" aria-hidden="true" />{{ syncLabel }}
                    </span>

                    <button type="button" class="aop-btn" :disabled="loading" @click="load">
                        <Loader2 v-if="loading" class="animate-spin" aria-hidden="true" />
                        <RefreshCw v-else aria-hidden="true" />
                        Обновить из банка
                    </button>

                    <button type="button" class="aop-btn" :disabled="exporting" @click="exportRows(false)">
                        <Download aria-hidden="true" />Экспорт
                    </button>

                    <button type="button" class="aop-btn" @click="rulesOpen = true">
                        <Link2 aria-hidden="true" />Правила привязки
                    </button>
                </div>
            </header>

            <div v-if="staleAccounts.length" class="acq-banner">
                <AlertTriangle class="w-4 h-4 flex-none" aria-hidden="true" />
                <div class="min-w-0">
                    <div class="acq-banner__t">Выписка загружена не до конца</div>
                    <div class="acq-banner__m">
                        {{ staleAccounts.map((account) => `${account.organization_short}, ${account.bank_name} — до ${formatDayShort(account.statement_until)}`).join('; ') }}
                    </div>
                </div>
                <div class="acq-head__spacer" />
                <a class="aop-btn sm" href="/organization-bank-accounts">Загрузить выписку</a>
            </div>

            <p v-if="error" class="acq-banner" role="alert">
                <AlertTriangle class="w-4 h-4 flex-none" aria-hidden="true" />{{ error }}
            </p>

            <AcquiringFilters
                v-model:period="filters.period"
                v-model:date-from="filters.dateFrom"
                v-model:date-to="filters.dateTo"
                v-model:organization-id="filters.organizationId"
                v-model:store-id="filters.storeId"
                v-model:query="filters.query"
                v-model:grouping="filters.grouping"
                :organizations="organizationOptions"
                :stores="storeOptions"
            />

            <AcquiringChain :rows="visibleRows" />

            <div class="acq-panels">
                <AcquiringAgePanel :rows="rows" :active="filters.age" @select="setAge" />
                <AcquiringAccountsPanel
                    :rows="rows"
                    :accounts="accounts"
                    :active-organization-id="filters.organizationId"
                    :organization-title="organizationTitle"
                    @select="filters.organizationId = $event"
                />
            </div>

            <AcquiringTriage :rows="rows" :active="filters.triage" @select="setTriage" />

            <div class="acq-card relative">
                <AcquiringToolbar
                    ref="toolbar"
                    :status="filters.status"
                    :hidden-columns="hiddenColumns"
                    :rows-count="visibleRows.length"
                    :problems-count="problemsCount"
                    :loading="loading"
                    :grouping-enabled="filters.grouping !== 'none'"
                    @update:status="setStatus"
                    @toggle-column="toggleColumn"
                    @reset-columns="hiddenColumns = [...DEFAULT_HIDDEN_COLUMNS]"
                    @collapse-all="collapseAll"
                    @expand-all="expandAll"
                />

                <AcquiringTable
                    ref="table"
                    :groups="groups"
                    :grouping="filters.grouping"
                    :hidden-columns="hiddenColumns"
                    :collapsed="collapsed"
                    :selection="selection"
                    :visible-rows="visibleRows"
                    :cursor-key="cursorKey"
                    :open-key="openRowKey"
                    :sort="sort"
                    :loading="loading"
                    :has-filters="hasFilters"
                    :store-title="storeTitle"
                    :organization-title="organizationTitle"
                    @sort="toggleSort"
                    @toggle-row="toggleRow"
                    @toggle-all="toggleAll"
                    @open-row="openRowKey = rowKey($event)"
                    @toggle-group="toggleGroup"
                    @reset-filters="resetFilters"
                    @reload="load"
                />
            </div>
        </div>

        <AcquiringBulkBar
            class="acq-app aop-page"
            :count="selection.size"
            :raised="Boolean(toast.message)"
            :busy="bulkBusy || exporting"
            @explain="openReason(null)"
            @task="createTask(null)"
            @export="exportRows(true)"
            @clear="clearSelection"
        />

        <div class="acq-app aop-page">
            <div class="acq-toast" :class="{ 'acq-toast--off': !toast.message }" role="status">
                <span>{{ toast.message }}</span>
                <button v-if="toast.undo" type="button" class="acq-toast__b" @click="runUndo">Отменить</button>
            </div>
        </div>

        <AcquiringRowDrawer
            :row="openRow"
            :store-title="storeTitle"
            :organization-title="organizationTitle"
            :accounts="accounts"
            @close="openRowKey = ''"
            @explain="openReason($event)"
            @task="createTask($event)"
            @rules="rulesOpen = true"
            @matched="showToast($event); load()"
            @error="showToast($event)"
        />

        <AcquiringReasonDialog
            v-model:show="reasonOpen"
            :rows="reasonTargets"
            :store-title="storeTitle"
            :author="author"
            :saving="reasonSaving"
            @save="saveReason"
        />

        <AcquiringRulesDialog
            v-model:show="rulesOpen"
            :date-from="periodRange().date_from"
            :date-to="periodRange().date_to"
            :stores="storeOptions"
            :organization-title="organizationTitle"
            @changed="showToast($event); load()"
            @error="showToast($event)"
        />
    </PanelLayout>
</template>
