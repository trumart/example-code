<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { X } from 'lucide-vue-next'
import { useDialogA11y } from '@/composables/useDialogA11y'
import { REASONS, formatMoney, plural } from './acquiringUi'

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    /** Строки, к которым применяется разбор. */
    rows: {
        type: Array,
        default: () => [],
    },
    storeTitle: {
        type: Function,
        required: true,
    },
    author: {
        type: String,
        default: '',
    },
    saving: {
        type: Boolean,
        default: false,
    },
})

const emit = defineEmits(['update:show', 'save'])

const panel = ref(null)
const comment = ref('')
const commentField = ref(null)
const reason = ref('')
const error = ref('')

const single = computed(() => (props.rows.length === 1 ? props.rows[0] : null))

const subtitle = computed(() => {
    if (single.value) {
        const row = single.value
        const title = row.store_id ? props.storeTitle(row.store_id) : `Мерчант ${row.merchant ?? '—'}`

        return `${title} · ${row.date} · ${formatMoney(row.diff)}`
    }

    const total = props.rows.reduce((sum, row) => sum + (Number(row.diff) || 0), 0)

    return `${props.rows.length} ${plural(props.rows.length, 'строка', 'строки', 'строк')} · общее расхождение ${formatMoney(total)}`
})

const initials = computed(() => props.author
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join(''))

const close = () => emit('update:show', false)

watch(() => props.show, (open) => {
    if (!open) return

    reason.value = single.value?.resolution?.reason ?? ''
    comment.value = single.value?.resolution?.comment ?? ''
    error.value = ''
})

const save = async () => {
    if (!reason.value) return

    if (reason.value === 'other' && !comment.value.trim()) {
        error.value = 'Для причины «Другая» нужен комментарий'
        await nextTick()
        commentField.value?.focus()

        return
    }

    emit('save', { reason: reason.value, comment: comment.value.trim() })
}

useDialogA11y({
    show: computed(() => props.show),
    panel,
    onClose: close,
})
</script>

<template>
    <teleport to="body">
        <div v-if="show" class="acq-app aop-page">
            <div class="acq-scrim" @click="close" />

            <div ref="panel" class="acq-modal" role="dialog" aria-modal="true" aria-labelledby="acq-reason-title">
                <div class="acq-modal__h">
                    <div class="min-w-0">
                        <div id="acq-reason-title" class="acq-modal__t">Объяснить расхождение</div>
                        <div class="acq-modal__m">{{ subtitle }}</div>
                    </div>
                    <div class="acq-head__spacer" />
                    <button type="button" class="acq-btn acq-btn--icon" aria-label="Закрыть" @click="close">
                        <X class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>

                <div class="acq-modal__b">
                    <div class="flex flex-col gap-[7px]">
                        <button
                            v-for="item in REASONS"
                            :key="item.key"
                            type="button"
                            class="acq-reason"
                            :class="{ 'acq-reason--on': reason === item.key }"
                            :aria-pressed="reason === item.key"
                            @click="reason = item.key; error = ''"
                        >
                            <span class="acq-radio"><span v-if="reason === item.key" class="acq-radio__d" /></span>
                            <span>
                                <span class="acq-reason__t block">{{ item.title }}</span>
                                <span class="acq-reason__m block">{{ item.sub }}</span>
                            </span>
                        </button>
                    </div>

                    <label class="acq-lbl mt-4" for="acq-reason-comment">
                        {{ reason === 'other' ? 'Комментарий — обязателен' : 'Комментарий для аудита' }}
                    </label>
                    <textarea
                        id="acq-reason-comment"
                        ref="commentField"
                        v-model="comment"
                        class="acq-ta"
                        placeholder="Что выяснили, с кем говорили, когда ждать деньги"
                        data-testid="acq-reason-comment"
                    />
                    <p v-if="error" class="acq-bad text-xs mt-1" role="alert">{{ error }}</p>

                    <div class="flex items-center gap-2 mt-3">
                        <span
                            class="inline-flex items-center justify-center w-6 h-6 rounded-full text-[10.5px] font-bold"
                            style="background: var(--c-brand-soft); color: var(--c-brand-3)"
                            aria-hidden="true"
                        >{{ initials }}</span>
                        <span class="acq-muted text-xs">Разбор от имени <b>{{ author }}</b></span>
                    </div>
                </div>

                <div class="acq-modal__f">
                    <span class="acq-modal__note">Причина и комментарий попадут в историю строки и в отчёт по сверке.</span>
                    <div class="acq-head__spacer" />
                    <button type="button" class="acq-btn" @click="close">Отмена</button>
                    <button
                        type="button"
                        class="acq-btn acq-btn--brand"
                        :disabled="!reason || saving"
                        data-testid="acq-reason-save"
                        @click="save"
                    >{{ saving ? 'Сохраняем…' : 'Сохранить разбор' }}</button>
                </div>
            </div>
        </div>
    </teleport>
</template>
