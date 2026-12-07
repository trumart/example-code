import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import axios from 'axios'
import Acquiring from '@/Pages/Panel/Finances/Acquiring.vue'

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', template: '<div />', props: ['title'] },
    Link: { name: 'Link', template: '<a :href="href"><slot /></a>', props: ['href'] },
    usePage: () => ({ props: { auth: { user: { name: 'Тестовый пользователь' } } } }),
}))

vi.mock('@/Layouts/PanelLayout.vue', () => ({
    default: { name: 'PanelLayout', template: '<div><slot /></div>', props: ['noPadding', 'breadcrumbs'] },
}))

const mockedAxios = vi.mocked(axios, true)

const REPORT_URL = '/__route__/api.finances.acquiring-reconciliation'
const ORGANIZATIONS_URL = '/__route__/api.organizations.for-select'
const STORES_URL = '/__route__/api.stores.by-type/own'
const RESOLUTIONS_URL = '/__route__/api.finances.acquiring-reconciliation.resolutions.store'

const makeRow = (overrides: Record<string, unknown> = {}) => ({
    row_key: '2026-09-16|108|1|',
    date: '2026-09-16',
    store_id: 108,
    organization_id: 1,
    bank_account_id: 5,
    merchant: '900000000001',
    merchants: ['900000000001'],
    system_sales: 1000,
    system_refunds: 0,
    system_amount: 1000,
    system_count: 4,
    system_refunds_count: 0,
    shift_closing: 1000,
    bank_gross: 1000,
    bank_commission: 20,
    bank_refund: 0,
    bank_net: 980,
    bank_sales: 1000,
    bank_operations: 4,
    credited_at: '2026-09-17',
    tariff: 2,
    fee_percent: 2,
    fee_over: 0,
    finance_ids: [501],
    sales_diff: 0,
    refund_diff: 0,
    diff: 0,
    expect: 0,
    age: 2,
    status: 'ok',
    resolution: null,
    match: null,
    ...overrides,
})

const makeReport = (overrides: Record<string, unknown> = {}) => ({
    rows: [
        makeRow(),
        makeRow({
            row_key: '2026-09-17|109|1|',
            date: '2026-09-17',
            store_id: 109,
            bank_gross: 0,
            bank_sales: 0,
            bank_net: 0,
            bank_commission: 0,
            bank_operations: 0,
            finance_ids: [],
            diff: -700,
            expect: 700,
            age: 6,
            status: 'miss',
        }),
    ],
    shifts: [],
    accounts: [
        {
            bank_account_id: 5,
            organization_id: 1,
            organization: 'ООО «Пример»',
            organization_short: 'Пример',
            bank_name: 'Сбербанк',
            masked_account_number: '0000****0000',
            alias: null,
            tariff: 2,
            statement_until: '2026-09-17',
            is_stale: false,
        },
    ],
    unmapped: [],
    summary: { diff: -700, rows_with_diff: 1 },
    ...overrides,
})

const mockApi = (report: unknown = makeReport(), reportError: unknown = null) => {
    mockedAxios.get.mockImplementation((url: string) => {
        if (url === ORGANIZATIONS_URL) {
            return Promise.resolve({ data: { status: 'success', data: [{ id: 1, title: 'ООО «Пример»', title_short: 'Пример' }] } })
        }

        if (url === STORES_URL) {
            return Promise.resolve({ data: { status: 'success', data: [
                { id: 108, title: 'Магазин Север' },
                { id: 109, title: 'Магазин Юг' },
            ] } })
        }

        if (url === REPORT_URL) {
            return reportError ? Promise.reject(reportError) : Promise.resolve({ data: { status: 'success', data: report } })
        }

        return Promise.resolve({ data: { status: 'success', data: { payments: [], operations: [] } } })
    })

    mockedAxios.post.mockResolvedValue({ data: { status: 'success', data: {} } })
    mockedAxios.delete.mockResolvedValue({ data: { status: 'success', data: {} } })
}

const mountPage = async () => {
    const wrapper = mount(Acquiring)
    await flushPromises()

    return wrapper
}

describe('Finances/Acquiring', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        localStorage.clear()
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('грузит сверку и показывает строки', async () => {
        mockApi()
        const wrapper = await mountPage()

        expect(mockedAxios.get.mock.calls.some(([url]) => url === REPORT_URL)).toBe(true)
        expect(wrapper.findAll('tbody tr.acq-row')).toHaveLength(2)
        expect(wrapper.text()).toContain('Магазин Север')
        expect(wrapper.text()).toContain('Нет возмещения')
    })

    it('считает цепочку и счётчик строк по отбору', async () => {
        mockApi()
        const wrapper = await mountPage()

        expect(wrapper.find('[data-testid="acq-counter"]').text()).toContain('2 строки')
        expect(wrapper.text()).toContain('Оплаты картой в системе')
    })

    it('чип разбора оставляет только свои строки', async () => {
        mockApi()
        const wrapper = await mountPage()

        const chip = wrapper.findAll('.acq-chip').find((item) => item.text().includes('Нет возмещения'))
        await chip!.trigger('click')

        expect(wrapper.findAll('tbody tr.acq-row')).toHaveLength(1)
        expect(wrapper.find('[data-testid="acq-counter"]').text()).toContain('1 строка')
    })

    it('поиск отбирает строки по мерчанту', async () => {
        mockApi()
        const wrapper = await mountPage()

        await wrapper.find('[data-testid="acq-query"]').setValue('Юг')

        expect(wrapper.findAll('tbody tr.acq-row')).toHaveLength(1)
    })

    it('выбор строк открывает панель массовых действий', async () => {
        mockApi()
        const wrapper = await mountPage()

        await wrapper.find('[data-testid="acq-select-all"]').setValue(true)

        expect(wrapper.find('.acq-bulk').classes()).not.toContain('acq-bulk--off')
        expect(wrapper.find('.acq-bulk').text()).toContain('Выбрано 2')
    })

    it('разбор расхождения уходит на бэкенд с причиной и строками', async () => {
        mockApi()
        const wrapper = await mountPage()

        await wrapper.find('[data-testid="acq-select-all"]').setValue(true)
        await wrapper.find('.acq-bulk__b').trigger('click')
        await flushPromises()

        const reason = document.querySelectorAll('.acq-reason')[0] as HTMLElement
        reason.click()
        await flushPromises()

        const save = document.querySelector('[data-testid="acq-reason-save"]') as HTMLButtonElement
        save.click()
        await flushPromises()

        const call = mockedAxios.post.mock.calls.find(([url]) => url === RESOLUTIONS_URL)

        expect(call).toBeTruthy()
        expect(call![1].reason).toBe('next')
        expect(call![1].rows).toHaveLength(2)
    })

    it('ошибка загрузки показывается баннером', async () => {
        mockApi(makeReport(), new Error('boom'))
        const wrapper = await mountPage()

        expect(wrapper.text()).toContain('Не удалось загрузить сверку эквайринга')
        expect(wrapper.findAll('tbody tr.acq-row')).toHaveLength(0)
    })

    it('баннер о незагруженной выписке показывается по отставшему счёту', async () => {
        mockApi(makeReport({
            accounts: [{
                bank_account_id: 5,
                organization_id: 1,
                organization: 'ООО «Пример»',
                organization_short: 'Пример',
                bank_name: 'ТБанк',
                masked_account_number: '4080****6288',
                alias: null,
                tariff: 1.95,
                statement_until: '2026-09-10',
                is_stale: true,
            }],
        }))
        const wrapper = await mountPage()

        expect(wrapper.text()).toContain('Выписка загружена не до конца')
        expect(wrapper.text()).toContain('ТБанк')
        expect(wrapper.text()).toContain('4080****6288')
    })
})
