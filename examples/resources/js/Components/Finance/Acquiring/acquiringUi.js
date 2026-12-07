/**
 * Представления экрана сверки эквайринга: статусы строк, чипы разбора,
 * возраст долга, причины разбора, а также чистые функции отбора,
 * сортировки и группировки — они же покрыты тестами.
 */
import {
    formatMoney,
    formatPercent,
    isZeroAmount,
    parseIsoDate,
    percentOf,
} from '@/Components/Finance/financeReportsUi'

export { formatMoney, formatPercent, isZeroAmount, percentOf }

const moneyKopFormatter = new Intl.NumberFormat('ru-RU', {
    style: 'currency',
    currency: 'RUB',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
})

/** Суммы, которые банк даёт с копейками: комиссия и зачисление. */
export const formatMoneyKop = (value) => moneyKopFormatter.format(Number(value) || 0)

export const formatSigned = (value) => {
    const amount = Number(value) || 0

    return isZeroAmount(amount) ? formatMoney(0) : `${amount > 0 ? '+' : '−'}${formatMoney(Math.abs(amount))}`
}

export const formatDayLong = (value) => (value
    ? parseIsoDate(value).toLocaleDateString('ru-RU', { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' })
    : '—')

export const formatDayShort = (value) => (value
    ? parseIsoDate(value).toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit', year: '2-digit' })
    : '—')

export const formatDayGroup = (value) => (value
    ? parseIsoDate(value).toLocaleDateString('ru-RU', { weekday: 'short', day: 'numeric', month: 'long' })
    : '—')

/** Склонение: 1 строка / 2 строки / 5 строк. */
export const plural = (count, one, few, many) => {
    const n = Math.abs(Number(count) || 0) % 100
    const n1 = n % 10

    if (n > 10 && n < 20) return many
    if (n1 > 1 && n1 < 5) return few
    if (n1 === 1) return one

    return many
}

/* ---------- Статусы строк ---------- */

export const STATUSES = {
    ok: { label: 'Сходится', tone: 'ok', color: 'var(--c-good)' },
    diff: { label: 'Сумма не совпадает', tone: 'warn', color: 'var(--c-warn)' },
    fee: { label: 'Комиссия выше тарифа', tone: 'warn', color: 'var(--c-warn)' },
    miss: { label: 'Нет возмещения', tone: 'bad', color: 'var(--c-bad)' },
    wait: { label: 'Ждём возмещения', tone: 'info', color: 'var(--c-info)' },
    orph: { label: 'Возмещение без продаж', tone: 'mute', color: 'var(--c-ink-3)' },
    link: { label: 'Мерчант без магазина', tone: 'warn', color: 'var(--c-warn)' },
}

export const statusLabel = (status) => STATUSES[status]?.label ?? status
export const statusTone = (status) => STATUSES[status]?.tone ?? 'mute'
export const statusColor = (status) => STATUSES[status]?.color ?? 'var(--c-ink-3)'

/** Строка требует внимания: всё, кроме сошедшихся и уже разобранных. */
export const isProblem = (row) => row.status !== 'ok' && !row.resolution

/* ---------- Чипы разбора ---------- */

export const TRIAGE_CHIPS = [
    { key: 'miss', title: 'Нет возмещения', sub: 'банк не прислал деньги' },
    { key: 'diff', title: 'Сумма не совпадает', sub: 'банк ≠ система' },
    { key: 'fee', title: 'Комиссия выше тарифа', sub: 'проверить условия' },
    { key: 'orph', title: 'Возмещение без продаж', sub: 'нет оплат в системе' },
    { key: 'link', title: 'Мерчант без магазина', sub: 'нет правила привязки' },
    { key: 'wait', title: 'Ждём возмещения', sub: 'срок Т+1 не наступил' },
]

/**
 * Сумма, которой чип «стоит» внимания: для сиротских строк — деньги банка,
 * иначе расхождение, а если его нет — оплаты в системе.
 */
export const chipAmount = (row) => {
    if (row.status === 'orph' || row.status === 'link') return Number(row.bank_sales) || 0

    const delta = Math.abs(Number(row.diff) || 0)

    return delta > 0 ? delta : Number(row.system_amount) || 0
}

export const triageCounts = (rows) => {
    const counts = { total: rows.length, ok: 0 }

    for (const chip of TRIAGE_CHIPS) counts[chip.key] = 0

    for (const row of rows) {
        if (row.status === 'ok') counts.ok += 1
        else if (counts[row.status] !== undefined) counts[row.status] += 1
    }

    return counts
}

export const triageSums = (rows) => {
    const sums = {}

    for (const chip of TRIAGE_CHIPS) sums[chip.key] = 0

    for (const row of rows) {
        if (sums[row.status] !== undefined) sums[row.status] += chipAmount(row)
    }

    return sums
}

/* ---------- Возраст долга ---------- */

export const AGE_BUCKETS = [
    { key: 'a1', label: '1–2 дня', sub: 'в норме по Т+1', color: 'var(--c-info)', ink: 'var(--c-info-ink)', min: 0, max: 2 },
    { key: 'a2', label: '3–5 дней', sub: 'выбивается из срока', color: 'var(--c-warn)', ink: 'var(--c-warn-ink)', min: 3, max: 5 },
    { key: 'a3', label: '6–10 дней', sub: 'риск потери денег', color: 'var(--c-bad)', ink: 'var(--c-bad-ink)', min: 6, max: 10 },
    { key: 'a4', label: 'более 10 дней', sub: 'деньги зависли, нужен разбор', color: 'var(--c-bad-ink)', ink: 'var(--c-bad-ink)', min: 11, max: Infinity },
]

export const ageBucket = (age) => AGE_BUCKETS.find((bucket) => age >= bucket.min && age <= bucket.max)?.key ?? 'a1'
export const ageColor = (age) => AGE_BUCKETS.find((bucket) => bucket.key === ageBucket(age))?.ink ?? 'var(--c-ink-3)'

/** Ждём от банка: непокрытые деньги по неразобранным строкам, по возрасту долга. */
export const ageTotals = (rows) => {
    const totals = { sum: 0 }

    for (const bucket of AGE_BUCKETS) {
        totals[bucket.key] = { sum: 0, rows: 0 }
    }

    for (const row of rows) {
        const expect = Number(row.expect) || 0

        if (expect <= 0 || row.resolution) continue

        const bucket = ageBucket(Number(row.age) || 0)
        totals[bucket].sum += expect
        totals[bucket].rows += 1
        totals.sum += expect
    }

    return totals
}

/* ---------- Причины разбора ---------- */

export const REASONS = [
    { key: 'next', title: 'Возмещение придёт следующим реестром', sub: 'банк задержал выплату, деньги ожидаются' },
    { key: 'refund', title: 'Возврат покупателю', sub: 'оплата отменена после закрытия смены' },
    { key: 'cb', title: 'Чарджбэк или спорная операция', sub: 'банк удержал сумму до разбора' },
    { key: 'hold', title: 'Удержание банка из возмещения', sub: 'комиссия, штраф, аренда терминала' },
    { key: 'kassa', title: 'Ошибка кассы или оплата вне ERP', sub: 'нужно исправить документ продажи' },
    { key: 'other', title: 'Другая причина', sub: 'обязательно опишите в комментарии' },
]

export const reasonTitle = (key) => REASONS.find((reason) => reason.key === key)?.title ?? key

/** Пояснение к статусу в панели разбора: с суммами конкретной строки. */
export const statusHint = (row) => {
    const delta = Math.abs(Number(row.diff) || 0)

    switch (row.status) {
        case 'miss':
            return 'Оплаты прошли в системе, но банк не прислал возмещение. Частая причина — терминал зарегистрирован на другое юрлицо или мерчант не привязан правилом. Проверьте привязку и запросите реестр в банке.'
        case 'diff':
            return `Банк возместил не столько, сколько прошло в системе: разница ${formatMoney(delta)}. Обычно это отложенная операция позднего вечера — она придёт следующим реестром, либо оплата была отменена после закрытия смены.`
        case 'fee':
            return `Фактическая комиссия ${formatPercent(row.fee_percent ?? 0, 2)} против тарифа ${formatPercent(row.tariff ?? 0, 2)} по договору. Переплата ${formatMoneyKop(row.fee_over)} — проверьте тариф по мерчанту.`
        case 'orph':
            return 'Банк прислал возмещение, но в системе нет карточных оплат за этот день. Возможна оплата вне ERP или продажа прошлого дня в чужом реестре.'
        case 'link':
            return 'Мерчант не привязан ни к одному магазину, поэтому строка не попадает в сверку по магазинам. Привяжите мерчанта правилом — сверка пересчитается автоматически.'
        case 'wait':
            return 'Возмещение по этому дню ожидается по схеме Т+1, деньги ещё не поступили. Строка сама перейдёт в «Сходится» после загрузки выписки.'
        default:
            return ''
    }
}

/* ---------- Отбор, сортировка, группировка ---------- */

export const STATUS_FILTERS = [
    { key: '', label: 'Все строки' },
    { key: 'problem', label: 'Требуют внимания' },
    { key: 'ok', label: 'Сходится' },
    { key: 'done', label: 'Объяснено' },
]

export const GROUPINGS = [
    { key: 'date', label: 'По дням продаж' },
    { key: 'shop', label: 'По магазинам' },
    { key: 'org', label: 'По юрлицам' },
    { key: 'none', label: 'Без группировки' },
]

export const COLUMNS = [
    { key: 'system', label: 'Система' },
    { key: 'shift', label: 'Смена' },
    { key: 'bank', label: 'Банк: продажи' },
    { key: 'fee', label: 'Комиссия' },
    { key: 'cred', label: 'Зачислено на р/с' },
    { key: 'diff', label: 'Расхождение' },
    { key: 'age', label: 'Возраст' },
    { key: 'status', label: 'Статус' },
]

export const DEFAULT_HIDDEN_COLUMNS = ['shift']

/**
 * Отбор строк. Юрлицо, магазин и поиск складываются, а сегмент статуса,
 * чип разбора и бакет возраста взаимоисключающие — включение одного
 * страница сбрасывает два других.
 */
export const filterRows = (rows, filters, labels = {}) => {
    const query = String(filters.query ?? '').trim().toLowerCase()
    const storeTitle = labels.storeTitle ?? (() => '')
    const organizationTitle = labels.organizationTitle ?? (() => '')

    return rows.filter((row) => {
        if (filters.organizationId && row.organization_id !== filters.organizationId) return false
        if (filters.storeId && row.store_id !== filters.storeId) return false

        if (query) {
            const haystack = [
                storeTitle(row.store_id),
                organizationTitle(row.organization_id),
                row.merchant ?? '',
                ...(row.merchants ?? []),
                ...(row.finance_ids ?? []).map(String),
            ].join(' ').toLowerCase()

            if (!haystack.includes(query)) return false
        }

        if (filters.status === 'problem' && !isProblem(row)) return false
        if (filters.status === 'ok' && row.status !== 'ok') return false
        if (filters.status === 'done' && !row.resolution) return false

        if (filters.triage && row.status !== filters.triage) return false

        if (filters.age) {
            const expect = Number(row.expect) || 0

            if (expect <= 0 || row.resolution || ageBucket(Number(row.age) || 0) !== filters.age) return false
        }

        return true
    })
}

const SORT_VALUES = {
    shop: (row, labels) => labels.storeTitle(row.store_id),
    system: (row) => Number(row.system_amount) || 0,
    shift: (row) => Number(row.shift_closing) || 0,
    bank: (row) => Number(row.bank_sales) || 0,
    fee: (row) => Number(row.bank_commission) || 0,
    cred: (row) => Number(row.bank_net) || 0,
    diff: (row) => Number(row.diff) || 0,
    status: (row) => statusLabel(row.status),
}

/**
 * Сортировка до группировки. Строки, от которых денег не ждут, при сортировке
 * по возрасту уходят в конец: иначе «свежие ноли» закрывают просроченный долг.
 */
export const sortRows = (rows, sort, labels = {}) => {
    if (!sort?.key || !sort?.dir) return [...rows]

    const storeTitle = labels.storeTitle ?? (() => '')
    const direction = sort.dir === 'desc' ? -1 : 1

    const value = sort.key === 'age'
        ? (row) => ((Number(row.expect) || 0) > 0 ? Number(row.age) || 0 : null)
        : (row) => SORT_VALUES[sort.key]?.(row, { storeTitle }) ?? 0

    return [...rows].sort((a, b) => {
        const left = value(a)
        const right = value(b)

        if (left === null && right === null) return 0
        if (left === null) return 1
        if (right === null) return -1

        if (typeof left === 'string' || typeof right === 'string') {
            return String(left).localeCompare(String(right), 'ru') * direction
        }

        return (left - right) * direction
    })
}

/**
 * Группировка строк. Ключ группы участвует в свёртке и остаётся стабильным
 * между перезагрузками отчёта.
 */
export const groupRows = (rows, grouping, labels = {}) => {
    const storeTitle = labels.storeTitle ?? (() => '—')
    const organizationTitle = labels.organizationTitle ?? (() => '—')

    if (grouping === 'none') {
        return [{ key: 'all', title: '', rows, ...groupTotals(rows) }]
    }

    const groups = new Map()

    for (const row of rows) {
        const key = grouping === 'shop'
            ? `s${row.store_id ?? 0}`
            : grouping === 'org' ? `o${row.organization_id ?? 0}` : row.date

        if (!groups.has(key)) {
            groups.set(key, {
                key,
                sortKey: grouping === 'date' ? row.date : '',
                title: grouping === 'shop'
                    ? (row.store_id ? storeTitle(row.store_id) : 'Без магазина')
                    : grouping === 'org' ? organizationTitle(row.organization_id) : formatDayGroup(row.date),
                rows: [],
            })
        }

        groups.get(key).rows.push(row)
    }

    const result = [...groups.values()].map((group) => ({ ...group, ...groupTotals(group.rows) }))

    return grouping === 'date'
        ? result.sort((a, b) => String(b.sortKey).localeCompare(String(a.sortKey)))
        : result.sort((a, b) => a.title.localeCompare(b.title, 'ru'))
}

const groupTotals = (rows) => ({
    system: rows.reduce((sum, row) => sum + (Number(row.system_amount) || 0), 0),
    bank: rows.reduce((sum, row) => sum + (Number(row.bank_sales) || 0), 0),
    diff: rows.reduce((sum, row) => sum + (Number(row.diff) || 0), 0),
    problems: rows.filter(isProblem).length,
})

/** Цифры цепочки из пяти узлов — по текущему отбору строк. */
export const chainTotals = (rows) => {
    const sum = (field) => rows.reduce((total, row) => total + (Number(row[field]) || 0), 0)

    const system = sum('system_amount')
    const bank = sum('bank_sales')
    const fee = sum('bank_commission')

    return {
        system,
        systemRows: rows.length,
        systemCount: rows.reduce((total, row) => total + (Number(row.system_count) || 0), 0),
        bank,
        coverage: system > 0 ? (bank / system) * 100 : null,
        fee,
        feePercent: bank > 0 ? (fee / bank) * 100 : null,
        feeOver: sum('fee_over'),
        credited: sum('bank_net'),
        accounts: new Set(rows.map((row) => row.bank_account_id).filter(Boolean)).size,
        delta: bank - system,
        problems: rows.filter(isProblem).length,
    }
}

/** Итоги по юрлицам: ожидается от банка, зачислено, переплата комиссии. */
export const organizationTotals = (rows) => {
    const totals = new Map()

    for (const row of rows) {
        const key = row.organization_id ?? 0
        const current = totals.get(key) ?? { organizationId: row.organization_id, expect: 0, expectRows: 0, credited: 0, creditedRows: 0, feeOver: 0 }
        const expect = Number(row.expect) || 0

        if (expect > 0 && !row.resolution) {
            current.expect += expect
            current.expectRows += 1
        }

        if (Number(row.bank_net)) {
            current.credited += Number(row.bank_net) || 0
            current.creditedRows += 1
        }

        current.feeOver += Number(row.fee_over) || 0
        totals.set(key, current)
    }

    return totals
}

/** Ключ строки сверки — тот же, что собирает бэкенд. */
export const rowKey = (row) => row.row_key
    ?? [row.date, row.store_id ?? '', row.organization_id ?? '', row.store_id === null ? (row.merchant ?? '') : ''].join('|')

/** Тело строки для запросов разбора и сопоставления. */
export const rowRef = (row) => ({
    date: row.date,
    store_id: row.store_id,
    organization_id: row.organization_id,
    merchant: row.store_id === null ? row.merchant : null,
})
