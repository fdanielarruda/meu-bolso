<script setup>
import Modal from '@/Components/Modal.vue';
import { formatMoney } from '@/finance';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    show: Boolean,
    field: { type: String, default: null }, // owner | date | type
    value: { type: [String, Number, Array, null], default: '' },
    owners: { type: Array, default: () => [] },
    isCredit: Boolean,
    transferAccounts: { type: Array, default: () => [] },
    ownerIds: { type: Array, default: () => [] },
    isTransfer: Boolean,
    transferTo: { type: [String, Number], default: '' },
});

const emit = defineEmits(['close', 'select']);

const search = ref('');
const date = ref('');
const picked = ref([]);
const dest = ref('');
const destBank = ref('');
const typeMode = ref('expense');

const destAccounts = computed(() => transferGroups.value.find((g) => g.bank === destBank.value)?.accounts ?? []);

const transferGroups = computed(() => {
    const groups = new Map();

    for (const a of props.transferAccounts) {
        if (props.ownerIds.includes(a.id)) continue;
        const bank = a.institution?.name ?? 'Dinheiro';
        if (!groups.has(bank)) groups.set(bank, []);
        groups.get(bank).push(a);
    }

    return [...groups.entries()].map(([bank, accounts]) => ({ bank, accounts })).sort((a, b) => a.bank.localeCompare(b.bank));
});

function toggleOwner(id) {
    picked.value = picked.value.includes(id) ? picked.value.filter((x) => x !== id) : [...picked.value, id];
}

watch(
    () => props.show,
    (open) => {
        if (open) {
            search.value = '';
            date.value = props.field === 'date' ? props.value : '';
            if (props.field === 'type') {
                typeMode.value = props.isTransfer ? 'transfer' : props.value;
                dest.value = props.transferTo ?? '';
                const chosen = props.transferAccounts.find((a) => a.id === dest.value);
                destBank.value = chosen?.institution?.name ?? transferGroups.value[0]?.bank ?? '';
            }
            picked.value = props.field === 'owner' && Array.isArray(props.value) ? [...props.value] : [];
        }
    },
);

const title = computed(() => ({ owner: 'Escolher dono', date: 'Escolher data', type: 'Tipo do lançamento' })[props.field]);

const filteredOwners = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.owners.filter((o) => !term || o.name.toLowerCase().includes(term) || o.person?.name?.toLowerCase().includes(term));
});

const types = computed(() => [
    { value: 'expense', label: 'Despesa', hint: 'Dinheiro que saiu', tone: 'red' },
    { value: 'income', label: props.isCredit ? 'Estorno' : 'Receita', hint: props.isCredit ? 'Crédito na fatura' : 'Dinheiro que entrou', tone: 'green' },
    ...(props.isCredit ? [] : [{ value: 'transfer', label: 'Transferência', hint: 'Entre suas contas', tone: 'indigo' }]),
]);

function shift(days) {
    const base = date.value ? new Date(`${date.value}T12:00:00`) : new Date();
    base.setDate(base.getDate() + days);
    date.value = base.toISOString().slice(0, 10);
}

function today() {
    const now = new Date();
    date.value = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}
</script>

<template>
    <Modal :show="show" max-width="md" @close="emit('close')">
        <div class="p-5">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900">{{ title }}</h3>
                <button type="button" class="rounded-full p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600" @click="emit('close')">
                    <svg viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                    </svg>
                </button>
            </div>

            <!-- Owner -->
            <template v-if="field === 'owner'">
                <input
                    v-model="search"
                    type="text"
                    placeholder="Buscar dono..."
                    class="mt-4 w-full rounded-xl border-gray-200 bg-gray-50 px-3 py-2.5 text-sm focus:border-green-600 focus:bg-white focus:ring-green-600"
                />
                <div class="mt-3 max-h-[50vh] space-y-1 overflow-y-auto pr-1">
                    <button
                        v-for="o in filteredOwners"
                        :key="o.id"
                        type="button"
                        class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition hover:bg-gray-50"
                        :class="picked.includes(o.id) ? 'bg-green-50 font-semibold text-green-800 ring-1 ring-green-200' : 'text-gray-800'"
                        @click="toggleOwner(o.id)"
                    >
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-green-100 text-xs font-bold uppercase text-green-800">
                            {{ o.name.slice(0, 1) }}
                        </span>
                        <span class="flex-1 truncate">{{ o.name }}</span>
                        <span v-if="o.transient" class="rounded-full bg-gray-100 px-2 py-0.5 text-[10px] uppercase tracking-wide text-gray-500">transeunte</span>
                        <svg v-if="picked.includes(o.id)" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-green-700">
                            <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                        </svg>
                    </button>
                    <p v-if="filteredOwners.length === 0" class="py-8 text-center text-sm text-gray-400">Nenhum dono encontrado</p>
                </div>
                <p v-if="picked.length > 1" class="mt-3 text-xs text-gray-500">O valor será dividido igualmente entre os {{ picked.length }} donos.</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-xl px-4 py-2 text-sm text-gray-600 hover:bg-gray-100" @click="emit('close')">Cancelar</button>
                    <button
                        type="button"
                        :disabled="!picked.length"
                        class="rounded-xl bg-green-800 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700 disabled:opacity-50"
                        @click="emit('select', picked)"
                    >Aplicar</button>
                </div>
            </template>

            <!-- Date -->
            <template v-else-if="field === 'date'">
                <input
                    v-model="date"
                    type="date"
                    class="mt-4 w-full rounded-xl border-gray-200 bg-gray-50 px-3 py-3 text-lg focus:border-green-600 focus:bg-white focus:ring-green-600"
                />
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" class="rounded-full border border-gray-200 px-3 py-1 text-xs text-gray-600 hover:border-green-600 hover:text-green-700" @click="shift(-1)">− 1 dia</button>
                    <button type="button" class="rounded-full border border-gray-200 px-3 py-1 text-xs text-gray-600 hover:border-green-600 hover:text-green-700" @click="today">Hoje</button>
                    <button type="button" class="rounded-full border border-gray-200 px-3 py-1 text-xs text-gray-600 hover:border-green-600 hover:text-green-700" @click="shift(1)">+ 1 dia</button>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl px-4 py-2 text-sm text-gray-600 hover:bg-gray-100" @click="emit('close')">Cancelar</button>
                    <button
                        type="button"
                        :disabled="!date"
                        class="rounded-xl bg-green-800 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700 disabled:opacity-50"
                        @click="emit('select', date)"
                    >Aplicar</button>
                </div>
            </template>

            <!-- Type -->
            <!-- Type -->
            <template v-else-if="field === 'type'">
                <div class="mt-4 grid gap-3" :class="types.length > 2 ? 'grid-cols-3' : 'grid-cols-2'">
                    <button
                        v-for="t in types"
                        :key="t.value"
                        type="button"
                        class="flex flex-col items-center gap-2 rounded-2xl border-2 p-5 transition"
                        :class="typeMode === t.value
                            ? (t.tone === 'red' ? 'border-red-500 bg-red-50 text-red-700' : t.tone === 'indigo' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-green-600 bg-green-50 text-green-700')
                            : 'border-gray-200 text-gray-600 hover:border-gray-300 hover:bg-gray-50'"
                        @click="t.value === 'transfer' ? (typeMode = 'transfer') : emit('select', { type: t.value, transfer: false })"
                    >
                        <svg viewBox="0 0 20 20" fill="currentColor" class="h-8 w-8">
                            <path v-if="t.value === 'transfer'" d="M4 7h11l-3-3M16 13H5l3 3" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" />
                            <path v-else-if="t.value === 'expense'" fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v10.638l3.96-4.158a.75.75 0 1 1 1.08 1.04l-5.25 5.5a.75.75 0 0 1-1.08 0l-5.25-5.5a.75.75 0 1 1 1.08-1.04l3.96 4.158V3.75A.75.75 0 0 1 10 3Z" clip-rule="evenodd" />
                            <path v-else fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
                        </svg>
                        <span class="font-semibold">{{ t.label }}</span>
                        <span class="text-xs opacity-70">{{ t.hint }}</span>
                    </button>
                </div>

                <template v-if="typeMode === 'transfer'">
                    <label class="mt-4 block text-xs font-medium uppercase text-gray-500">{{ value === 'income' ? 'Vem de' : 'Vai para' }}</label>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button
                            v-for="g in transferGroups"
                            :key="g.bank"
                            type="button"
                            class="rounded-md border px-3 py-1.5 text-sm font-medium"
                            :class="destBank === g.bank ? 'border-green-800 bg-green-800 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50'"
                            @click="destBank = g.bank"
                        >{{ g.bank }}</button>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <button
                            v-for="a in destAccounts"
                            :key="a.id"
                            type="button"
                            class="rounded-md border px-3 py-2 text-left text-sm"
                            :class="dest === a.id ? 'border-green-800 bg-green-50 ring-1 ring-green-800' : 'border-gray-300 hover:bg-gray-50'"
                            @click="dest = a.id"
                        >
                            <span class="block truncate font-medium text-gray-900">{{ a.person?.name && a.person.name !== a.name ? a.name : (a.person?.name ?? a.name) }}</span>
                            <span v-if="a.balance != null" class="block text-xs text-gray-500">saldo {{ formatMoney(a.balance) }}</span>
                        </button>
                    </div>
                    <div class="mt-5 flex justify-end gap-2">
                        <button type="button" class="rounded-xl px-4 py-2 text-sm text-gray-600 hover:bg-gray-100" @click="emit('close')">Cancelar</button>
                        <button
                            type="button"
                            :disabled="!dest"
                            class="rounded-xl bg-green-800 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700 disabled:opacity-50"
                            @click="emit('select', { type: value, transfer: true, to: dest })"
                        >Aplicar</button>
                    </div>
                </template>
            </template>
        </div>
    </Modal>
</template>
