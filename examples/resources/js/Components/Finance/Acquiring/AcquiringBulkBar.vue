<script setup>
import { Download, ListChecks, X } from 'lucide-vue-next'
import { plural } from './acquiringUi'

defineProps({
    count: {
        type: Number,
        default: 0,
    },
    /** Тост занимает нижнюю строку — панель поднимается над ним. */
    raised: {
        type: Boolean,
        default: false,
    },
    busy: {
        type: Boolean,
        default: false,
    },
})

const emit = defineEmits(['explain', 'task', 'export', 'clear'])
</script>

<template>
    <div
        class="acq-bulk"
        :class="{ 'acq-bulk--off': !count, 'acq-bulk--with-toast': raised }"
        role="region"
        aria-label="Действия над выбранными строками"
        :aria-hidden="!count"
    >
        <span class="text-xs font-semibold">Выбрано {{ count }} {{ plural(count, 'строка', 'строки', 'строк') }}</span>

        <button type="button" class="acq-bulk__b" :disabled="busy" @click="emit('explain')">
            <ListChecks class="w-3.5 h-3.5 inline mr-1" aria-hidden="true" />Объяснить расхождение
        </button>

        <button type="button" class="acq-bulk__b" :disabled="busy" @click="emit('task')">Задача в финотдел</button>

        <button type="button" class="acq-bulk__b" :disabled="busy" @click="emit('export')">
            <Download class="w-3.5 h-3.5 inline mr-1" aria-hidden="true" />Экспорт
        </button>

        <button type="button" class="acq-bulk__b" aria-label="Снять выделение" @click="emit('clear')">
            <X class="w-3.5 h-3.5" aria-hidden="true" />
        </button>
    </div>
</template>
