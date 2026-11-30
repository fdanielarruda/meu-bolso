<script setup>
import Modal from '@/Components/Modal.vue';
import { categoryTreeOptions } from '@/finance';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    show: Boolean,
    categories: Array,
    modelValue: { type: [Number, String, null], default: '' },
    type: { type: String, default: null },
});

const emit = defineEmits(['close', 'select']);

const search = ref('');
const onlyType = ref(true);

watch(
    () => props.show,
    (open) => {
        if (open) {
            search.value = '';
            onlyType.value = true;
        }
    },
);

const colors = computed(() => Object.fromEntries(props.categories.map((c) => [c.id, c.color])));

function normalize(text) {
    return text.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
}

const options = computed(() => {
    const term = normalize(search.value.trim());

    return categoryTreeOptions(props.categories).filter(
        (c) =>
            (!props.type || !onlyType.value || c.type === props.type) &&
            (!term || normalize(c.name).includes(term)),
    );
});

const typeLabel = computed(() => (props.type === 'income' ? 'receita' : 'despesa'));
</script>

<template>
    <Modal :show="show" max-width="lg" @close="emit('close')">
        <div class="p-5">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900">Escolher categoria</h3>
                <button type="button" class="rounded-full p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600" @click="emit('close')">
                    <svg viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                    </svg>
                </button>
            </div>

            <div class="relative mt-4">
                <svg viewBox="0 0 20 20" fill="currentColor" class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400">
                    <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd" />
                </svg>
                <input
                    v-model="search"
                    type="text"
                    autofocus
                    placeholder="Buscar categoria..."
                    class="w-full rounded-xl border-gray-200 bg-gray-50 py-2.5 pl-10 pr-3 text-sm focus:border-green-600 focus:bg-white focus:ring-green-600"
                />
            </div>

            <label v-if="type" class="mt-3 flex cursor-pointer items-center gap-2 text-xs text-gray-500">
                <input v-model="onlyType" type="checkbox" class="rounded border-gray-300 text-green-700 focus:ring-green-600" />
                Mostrar só categorias de {{ typeLabel }}
            </label>

            <div class="mt-4 max-h-[50vh] space-y-1 overflow-y-auto pr-1">
                <button
                    type="button"
                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition hover:bg-gray-50"
                    :class="!modelValue ? 'bg-green-50 font-semibold text-green-800 ring-1 ring-green-200' : 'text-gray-500'"
                    @click="emit('select', '')"
                >
                    <span class="h-3 w-3 rounded-full border border-dashed border-gray-400"></span>
                    Sem categoria
                </button>

                <button
                    v-for="c in options"
                    :key="c.id"
                    type="button"
                    class="flex w-full items-center gap-3 rounded-xl py-2.5 pr-3 text-left text-sm transition hover:bg-gray-50"
                    :class="[
                        c.depth > 0 ? 'pl-9' : 'pl-3',
                        c.id === modelValue ? 'bg-green-50 font-semibold text-green-800 ring-1 ring-green-200' : 'text-gray-800',
                    ]"
                    @click="emit('select', c.id)"
                >
                    <span class="h-3 w-3 shrink-0 rounded-full" :style="{ backgroundColor: colors[c.id] || '#9ca3af' }"></span>
                    <span class="flex-1 truncate">{{ c.name }}</span>
                    <span v-if="c.depth === 0" class="text-[10px] uppercase tracking-wide text-gray-400">
                        {{ c.type === 'income' ? 'Receita' : 'Despesa' }}
                    </span>
                    <svg v-if="c.id === modelValue" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-green-700">
                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                    </svg>
                </button>

                <p v-if="options.length === 0" class="py-8 text-center text-sm text-gray-400">Nenhuma categoria encontrada</p>
            </div>
        </div>
    </Modal>
</template>
