<script setup>
import { confirmDialog } from '@/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import CategoryPickerModal from '@/Components/CategoryPickerModal.vue';
import RowFieldModal from '@/Components/RowFieldModal.vue';
import Modal from '@/Components/Modal.vue';
import InstallmentLinkModal from '@/Components/InstallmentLinkModal.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import SelectInput from '@/Components/SelectInput.vue';
import TextInput from '@/Components/TextInput.vue';
import { formatMoney } from '@/finance';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

const props = defineProps({
    statementImport: Object,
    owners: Array,
    items: Array,
    categories: Array,
    draft: { type: Object, default: null },
    transferAccounts: { type: Array, default: () => [] },
});

const categoryById = computed(() => Object.fromEntries(props.categories.map((c) => [c.id, c])));
const pickerRow = ref(null);
const linkRow = ref(null);

const linkedCandidate = (row) => row.installment_candidates.find((c) => c.id === row.existing_transaction_id);
const takenIds = computed(() => rows.filter((r) => r !== linkRow.value && r.existing_transaction_id).map((r) => r.existing_transaction_id));
const isAccepted = (row) => !!row.existing_transaction_id && row.link_status === 'accepted';
const isPending = (row) => !!row.existing_transaction_id && row.link_status === 'pending';
const linkedIds = (row) => (isAccepted(row) ? (linkedCandidate(row)?.ids ?? null) : null);

function rejectLink(row) {
    row.existing_transaction_id = null;
    row.link_status = null;
}

function selectLink(id) {
    if (linkRow.value) {
        linkRow.value.existing_transaction_id = id;
        linkRow.value.link_status = id ? 'accepted' : null;
    }
    linkRow.value = null;
}
const fieldPicker = ref(null);
const transferCheckRow = ref(null);

const ownerList = (ids) => ids.map((id) => props.owners.find((o) => o.id === id)?.name).filter(Boolean);
const ownerNames = (ids) => ownerList(ids).join(' + ');
const formatDate = (iso) => (iso ? iso.split('-').reverse().join('/') : '');
const fieldKey = { owner: 'account_ids', date: 'date', type: 'type' };

function selectField(value) {
    const { row, field } = fieldPicker.value;

    if (field === 'type') {
        row.type = value.type;
        row.is_transfer = value.transfer;
        row.to_account_id = value.transfer ? value.to : '';
        if (value.transfer) row.category_id = '';
        fieldPicker.value = null;
        return;
    }

    row[fieldKey[field]] = value;
    fieldPicker.value = null;
}

function moveRow(row, direction) {
    // Day tables swap with the nearest row of the same date; a card statement is one list.
    const index = rows.indexOf(row);
    for (let i = index + direction; i >= 0 && i < rows.length; i += direction) {
        if (isCredit.value || rows[i].date === row.date) {
            [rows[index], rows[i]] = [rows[i], rows[index]];
            return;
        }
    }
}

const normalizeText = (value) =>
    String(value ?? '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/\b\d{1,2}\s*\/\s*\d{1,2}\b/g, '')
        .replace(/[^a-z0-9]/g, '');

function sameDescription(a, b) {
    const x = normalizeText(a);
    const y = normalizeText(b);
    return x !== '' && y !== '' && (x === y || x.includes(y) || y.includes(x));
}

/* Existing entries that look like this line, using its description as edited now. */
function relevantCandidates(row) {
    return row.installment_candidates.filter((c) => {
        if (c.is_recurring) return sameDescription(c.description, row.description) || Number(c.amount) === Number(row.amount);
        return !!row.installment_total && (Number(c.installment_number) === Number(row.installment_number) || Number(c.amount) === Number(row.amount));
    });
}

function makeSingle(row) {
    row.installment_number = null;
    row.installment_total = null;
    row.installment_suspect = false;
    row.existing_transaction_id = null;
    row.link_status = null;
}

function selectCategory(id) {
    if (pickerRow.value) pickerRow.value.category_id = id;
    pickerRow.value = null;
}

function buildRows() {
    const defaultOwner = props.statementImport.credit_card?.payment_account_id;
    const defaultAccountId = props.owners.some((o) => o.id === defaultOwner) ? defaultOwner : '';

    return props.items.map((item, index) => ({
        uid: `i${index}`,
        include: true,
        account_ids: defaultAccountId ? [defaultAccountId] : [],
        description: item.description,
        date: item.statement_date,
        amount: item.amount,
        type: item.type,
        is_transfer: false,
        to_account_id: '',
        category_id: item.category_id ?? '',
        installment_number: item.installment_number,
        installment_total: item.installment_total,
        installment_suspect: item.installment_suspect ?? false,
        amount_suspect: item.amount_suspect ?? false,
        possible_duplicate: item.possible_duplicate,
        existing_transaction_id: item.existing_transaction_id ?? null,
        link_status: item.existing_transaction_id ? 'pending' : null,
        installment_candidates: item.installment_candidates ?? [],
        transfer_matches: item.transfer_matches ?? [],
    }));
}

/* ---------- Rascunho (salvo por dia) ---------- */

function loadRows() {
    const base = buildRows();
    const draft = props.draft;
    if (!draft) return base;

    // Legacy drafts stored the whole list.
    if (Array.isArray(draft.rows)) return draft.rows.map((r, i) => ({ uid: `l${i}`, ...r }));

    const saved = draft.rows ?? {};
    const deleted = new Set(draft.deleted ?? []);
    const merged = base.filter((r) => !deleted.has(r.uid)).map((r) => saved[r.uid] ?? r);
    const order = draft.order ?? [];
    const position = (uid) => (order.indexOf(uid) === -1 ? Number.MAX_SAFE_INTEGER : order.indexOf(uid));

    return merged.sort((a, b) => position(a.uid) - position(b.uid));
}

const rows = reactive(loadRows());
const referenceMonth = ref(props.draft?.reference_month ?? props.statementImport.reference_month ?? '');

const draftData = ref({
    rows: Array.isArray(props.draft?.rows) ? {} : { ...(props.draft?.rows ?? {}) },
    deleted: [...(props.draft?.deleted ?? [])],
});
const baseline = ref(makeBaseline());
const savingDay = ref(null);
const draftError = ref(false);
const savedDays = ref([]);

function makeBaseline() {
    return {
        json: Object.fromEntries(rows.map((r) => [r.uid, JSON.stringify(r)])),
        date: Object.fromEntries(rows.map((r) => [r.uid, r.date])),
        order: rows.map((r) => r.uid),
    };
}

/* Days whose rows, date, removals or order differ from what is saved. */
const dirtyDays = computed(() => {
    const dirty = new Set();
    const b = baseline.value;
    const current = new Map(rows.map((r) => [r.uid, r]));

    for (const row of rows) {
        if (b.json[row.uid] !== JSON.stringify(row)) {
            dirty.add(row.date);
            if (b.date[row.uid]) dirty.add(b.date[row.uid]);
        }
    }

    for (const uid of Object.keys(b.json)) {
        if (!current.has(uid)) dirty.add(b.date[uid]);
    }

    const dates = new Set(rows.map((r) => r.date));

    if (isCredit.value) {
        const now = rows.map((r) => r.uid);
        const before = b.order.filter((uid) => current.has(uid));
        if (now.join() !== before.join()) dates.forEach((d) => dirty.add(d));
        return dirty;
    }

    for (const date of dates) {
        const now = rows.filter((r) => r.date === date && b.date[r.uid] === date).map((r) => r.uid);
        const before = b.order.filter((uid) => current.get(uid)?.date === date && b.date[uid] === date);
        if (now.join() !== before.join()) dirty.add(date);
    }

    return dirty;
});

async function saveDay(dates) {
    const b = baseline.value;
    const current = new Map(rows.map((r) => [r.uid, r]));
    const touched = rows.filter((r) => dates.includes(r.date) || dates.includes(b.date[r.uid]));
    const touchedIds = new Set(touched.map((r) => r.uid));
    const removed = Object.keys(b.json).filter((uid) => !current.has(uid) && dates.includes(b.date[uid]));

    const savedRows = { ...draftData.value.rows };
    for (const r of touched) savedRows[r.uid] = JSON.parse(JSON.stringify(r));
    const deleted = [...new Set([...draftData.value.deleted, ...removed])].filter((uid) => !current.has(uid));

    savingDay.value = dates.join();
    draftError.value = false;

    try {
        await window.axios.post(route('finance.statement-imports.draft', props.statementImport.id), {
            rows: savedRows,
            deleted,
            order: rows.map((r) => r.uid),
            reference_month: referenceMonth.value || null,
        });

        draftData.value = { rows: savedRows, deleted };

        const next = { json: { ...b.json }, date: { ...b.date }, order: b.order.filter((uid) => !touchedIds.has(uid) && !removed.includes(uid)) };
        for (const r of touched) {
            next.json[r.uid] = JSON.stringify(r);
            next.date[r.uid] = r.date;
        }
        for (const uid of removed) {
            delete next.json[uid];
            delete next.date[uid];
        }
        next.order.push(...rows.filter((r) => touchedIds.has(r.uid)).map((r) => r.uid));
        baseline.value = next;

        savedDays.value = [...savedDays.value, ...dates];
        setTimeout(() => (savedDays.value = savedDays.value.filter((d) => !dates.includes(d))), 2500);
    } catch {
        draftError.value = true;
    } finally {
        savingDay.value = null;
    }
}

function warnUnsaved(event) {
    if (dirtyDays.value.size && !isImported.value) {
        event.preventDefault();
        event.returnValue = '';
    }
}

onMounted(() => window.addEventListener('beforeunload', warnUnsaved));
onBeforeUnmount(() => window.removeEventListener('beforeunload', warnUnsaved));
const bulkOwner = ref('');
const showTransient = ref(true);

const bankBalance = computed(() => props.owners.reduce((sum, o) => sum + Number(o.balance ?? 0), 0));
const ownerIds = computed(() => new Set(props.owners.map((o) => o.id)));
/* A transfer only changes the bank's total when the other side is outside this bank. */
const movesBankBalance = (r) => r.include && (!r.is_transfer || !ownerIds.value.has(r.to_account_id));
const signed = (r) => (r.type === 'income' ? 1 : -1) * Number(r.amount || 0);

/* One table per day, oldest first, each closing with the running bank total. */
const dayGroups = computed(() => {
    if (isCredit.value) {
        const net = rows.filter(movesBankBalance).reduce((sum, r) => sum + signed(r), 0);
        return rows.length ? [{ date: null, dates: [...new Set(rows.map((r) => r.date))], rows: [...rows], net, balance: 0 }] : [];
    }

    const byDate = new Map();
    for (const row of rows) {
        if (!byDate.has(row.date)) byDate.set(row.date, []);
        byDate.get(row.date).push(row);
    }

    let running = bankBalance.value;

    return [...byDate.entries()]
        .sort(([a], [b]) => String(a).localeCompare(String(b)))
        .map(([date, dayRows]) => {
            const net = dayRows.filter(movesBankBalance).reduce((sum, r) => sum + signed(r), 0);
            running += net;
            return { date, dates: [date], rows: dayRows, net, balance: running };
        });
});

const isImported = computed(() => props.statementImport.status === 'imported');
const isCredit = computed(() => props.statementImport.kind === 'credit');

const visibleOwners = computed(() => props.owners.filter((o) => showTransient.value || !o.transient));

function ownerLabel(owner) {
    return owner.name;
}

function applyBulkOwner(onlyEmpty) {
    if (!bulkOwner.value) return;

    for (const row of rows) {
        if (row.include && (!onlyEmpty || !row.account_ids.length)) row.account_ids = [bulkOwner.value];
    }
}

const categorizing = ref(false);
const categorizeMessage = ref('');

async function categorizeWithAi(onlyEmpty) {
    const targets = rows.filter((r) => r.include && !r.is_transfer && (!onlyEmpty || !r.category_id));
    if (!targets.length) {
        categorizeMessage.value = 'Nenhum lançamento para categorizar.';
        return;
    }

    categorizing.value = true;
    categorizeMessage.value = '';

    try {
        const { data } = await window.axios.post(route('finance.statement-imports.categorize', props.statementImport.id), {
            rows: targets.map((r) => ({ description: r.description, type: r.type, amount: r.amount, date: r.date })),
        });

        let applied = 0;
        targets.forEach((row, position) => {
            const id = data.categories[position];
            if (id) {
                row.category_id = id;
                applied++;
            }
        });
        categorizeMessage.value = `${applied} de ${targets.length} categorizado(s).`;
    } catch (error) {
        categorizeMessage.value = error.response?.data?.message ?? 'Não foi possível categorizar com a IA.';
    } finally {
        categorizing.value = false;
    }
}

async function restoreOriginal() {
    if (await confirmDialog({ title: 'Voltar ao original', message: 'Descartar os ajustes feitos e voltar à extração original?', confirmLabel: 'Descartar', danger: true })) {
        rows.splice(0, rows.length, ...buildRows());
    }
}

const isFailed = computed(() => props.statementImport.status === 'failed');

const missingOwnerCount = computed(() => rows.filter((r) => r.include && !r.account_ids.length && !isAccepted(r)).length);
const missingDestCount = computed(() => rows.filter((r) => r.include && r.is_transfer && !r.to_account_id).length);
const transferLabel = (row) => {
    const a = props.transferAccounts.find((x) => x.id === row.to_account_id);
    if (!a) return 'escolher conta';
    return `${row.type === 'income' ? 'de' : 'para'} ${a.name}${a.institution ? ' · ' + a.institution.name : ''}`;
};
const pendingLinkCount = computed(() => rows.filter((r) => r.include && isPending(r)).length);

const includedCount = computed(() => rows.filter((r) => r.include).length);
const includedTotal = computed(() =>
    rows
        .filter((r) => r.include)
        .reduce((sum, r) => sum + (r.type === 'income' ? -1 : 1) * Number(r.amount || 0), 0)
        .toFixed(2),
);

const confirmForm = useForm({ reference_month: '', items: [] });

function submit() {
    confirmForm.reference_month = isCredit.value ? referenceMonth.value : '';
    confirmForm.items = rows
        .filter((r) => r.include)
        .map((r) => ({
            account_ids: isAccepted(r) ? null : r.account_ids,
            description: r.description,
            date: r.date,
            amount: r.amount,
            type: r.type,
            transfer_account_id: r.is_transfer ? r.to_account_id || null : null,
            category_id: r.category_id || null,
            installment_number: r.installment_number,
            installment_total: r.installment_total,
            existing_transaction_ids: linkedIds(r),
        }));

    confirmForm.post(route('finance.statement-imports.confirm', props.statementImport.id), { preserveScroll: true });
}

const errorList = computed(() => {
    const included = rows.filter((r) => r.include);
    const seen = new Set();

    return Object.entries(confirmForm.errors).flatMap(([key, message]) => {
        const match = key.match(/^items\.(\d+)\./);
        const row = match ? Number(match[1]) : null;
        const id = `${row}|${message}`;

        if (seen.has(id)) return [];
        seen.add(id);

        return [{ row: row === null ? null : row + 1, description: row === null ? null : included[row]?.description, message }];
    });
});

const reextractForm = useForm({});

async function reextract() {
    if (await confirmDialog({ title: 'Reler PDF', message: 'Descartar esta leitura e pedir para a IA ler o PDF novamente?', confirmLabel: 'Reler' })) {
        reextractForm.post(route('finance.statement-imports.reextract', props.statementImport.id));
    }
}
</script>

<template>
    <Head title="Revisar importação" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Revisar lançamentos — {{ statementImport.institution?.name }}
                <span v-if="statementImport.credit_card">· {{ statementImport.credit_card.name }}</span>
                <span v-else-if="!isCredit">· Débito</span>
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-[110rem] space-y-6 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between rounded-2xl bg-white p-4 border border-gray-200">
                    <div class="text-sm text-gray-600">
                        <span class="font-medium text-gray-900">{{ statementImport.original_filename }}</span>
                        ·
                        <span
                            :class="{
                                'text-amber-600': !isImported && !isFailed,
                                'text-green-600': isImported,
                                'text-red-600': isFailed,
                            }"
                        >
                            {{ statementImport.status_label }}
                        </span>
                        <span v-if="isImported && statementImport.imported_at">
                            em {{ new Date(statementImport.imported_at).toLocaleString('pt-BR') }}
                        </span>
                    </div>
                    <div class="flex gap-3">
                        <Link :href="route('finance.statement-imports.create')">
                            <SecondaryButton type="button">Nova importação</SecondaryButton>
                        </Link>
                        <SecondaryButton v-if="!isImported" type="button" :disabled="reextractForm.processing" @click="reextract">
                            {{ reextractForm.processing ? 'Lendo novamente...' : 'Pedir para a IA ler novamente' }}
                        </SecondaryButton>
                    </div>
                </div>

                <div v-if="isFailed" class="rounded-2xl bg-red-50 p-6 border border-gray-200">
                    <p class="font-medium text-red-800">Não foi possível ler esta fatura.</p>
                    <p class="mt-1 text-sm text-red-700">{{ statementImport.error_message }}</p>
                    <div class="mt-4">
                        <DangerButton :disabled="reextractForm.processing" @click="reextract">
                            {{ reextractForm.processing ? 'Tentando novamente...' : 'Tentar novamente' }}
                        </DangerButton>
                    </div>
                </div>

                <template v-else>
                    <p class="text-sm text-gray-600">
                        Confira tudo o que foi extraído do PDF e escolha o dono de cada lançamento. Nada é gravado
                        até você confirmar.
                        <template v-if="isCredit">
                            Compras parceladas têm as parcelas seguintes criadas automaticamente nas próximas faturas.
                        </template>
                        Ajuste o que não estiver correto.
                    </p>

                    <div v-if="!isImported" class="flex flex-wrap items-end gap-4 rounded-2xl bg-white p-4 border border-gray-200">
                        <div>
                            <label class="block text-xs font-medium uppercase text-gray-500">Definir dono em lote</label>
                            <div class="mt-1 flex gap-2">
                                <SelectInput v-model="bulkOwner" class="block">
                                    <option value="">Dono</option>
                                    <option v-for="o in visibleOwners" :key="o.id" :value="o.id">{{ ownerLabel(o) }}</option>
                                </SelectInput>
                                <SecondaryButton type="button" :disabled="!bulkOwner" @click="applyBulkOwner(true)">
                                    Preencher vazios
                                </SecondaryButton>
                                <SecondaryButton type="button" :disabled="!bulkOwner" @click="applyBulkOwner(false)">
                                    Aplicar a todos
                                </SecondaryButton>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium uppercase text-gray-500">Categorizar com IA (pela descrição atual)</label>
                            <div class="mt-1 flex items-center gap-2">
                                <SecondaryButton type="button" :disabled="categorizing" @click="categorizeWithAi(true)">
                                    {{ categorizing ? 'Categorizando…' : 'Preencher sem categoria' }}
                                </SecondaryButton>
                                <SecondaryButton type="button" :disabled="categorizing" @click="categorizeWithAi(false)">Refazer todas</SecondaryButton>
                                <span v-if="categorizeMessage" class="text-xs text-gray-500">{{ categorizeMessage }}</span>
                            </div>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-gray-600">
                            <input v-model="showTransient" type="checkbox" class="rounded border-gray-300 text-indigo-600" />
                            Mostrar transeuntes
                        </label>
                    </div>

                    <InputError :message="confirmForm.errors.items" />
                    <div v-if="errorList.length" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                        <p class="font-semibold">Não foi possível importar. Corrija {{ errorList.length === 1 ? 'este ponto' : 'estes pontos' }}:</p>
                        <ul class="mt-2 space-y-1">
                            <li v-for="(error, index) in errorList" :key="index">
                                <span v-if="error.row" class="font-medium">Linha {{ error.row }}<template v-if="error.description"> · {{ error.description }}</template>:</span>
                                {{ error.message }}
                            </li>
                        </ul>
                    </div>

                    <div v-if="rows.length === 0" class="rounded-2xl bg-white p-6 text-sm text-gray-500 border border-gray-200">
                        Nenhum lançamento foi identificado neste PDF.
                    </div>

                    <div v-else v-for="group in dayGroups" :key="group.date ?? 'all'" class="rounded-2xl bg-white border border-gray-200">
                        <div class="flex items-center justify-between rounded-t-2xl border-b border-gray-200 bg-gray-50 px-4 py-2 text-sm font-semibold text-gray-700">
                            <span>{{ group.date ? formatDate(group.date) : 'Lançamentos da fatura' }}</span>
                            <span class="text-xs font-normal text-gray-500">{{ group.rows.length }} lançamento(s)</span>
                        </div>
                        <table class="w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs text-gray-500">
                                <tr>
                                    <th v-if="!isImported" class="px-1 py-3"></th>
                                    <th class="px-2 py-3">Valor</th>
                                    <th class="w-full px-2 py-3">Descrição</th>
                                    <th class="px-2 py-3">Dono</th>
                                    <th class="px-2 py-3">Data</th>
                                    <th class="px-2 py-3">Tipo</th>
                                    <th class="px-2 py-3">Categoria</th>
                                    <th class="px-1 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr
                                    v-for="row in group.rows"
                                    :key="row"
                                    :class="row.possible_duplicate ? 'bg-amber-50' : ''"
                                >
                                    <td v-if="!isImported" class="px-1 py-2 align-top">
                                        <div class="mt-0.5 flex flex-col">
                                            <button type="button" title="Subir" aria-label="Subir" class="rounded p-0.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-25" :disabled="group.rows[0] === row" @click="moveRow(row, -1)">
                                                <svg viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 0 1-1.06-.02L10 8.83l-3.71 3.94a.75.75 0 1 1-1.08-1.04l4.25-4.5a.75.75 0 0 1 1.08 0l4.25 4.5a.75.75 0 0 1-.02 1.06Z" clip-rule="evenodd" /></svg>
                                            </button>
                                            <button type="button" title="Descer" aria-label="Descer" class="rounded p-0.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-25" :disabled="group.rows[group.rows.length - 1] === row" @click="moveRow(row, 1)">
                                                <svg viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="px-2 py-2 align-top">
                                        <TextInput
                                            v-model="row.amount"
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            class="block w-28"
                                            :disabled="!row.include || isImported"
                                        />
                                    </td>
                                    <td class="w-full min-w-[8rem] px-2 py-2 align-top">
                                        <TextInput v-model="row.description" class="block w-full" :disabled="!row.include || isImported" />
                                        <div v-if="row.installment_total || relevantCandidates(row).length || row.possible_duplicate || row.amount_suspect" class="mt-2 space-y-1.5">
                                            <div
                                                v-if="linkedCandidate(row)"
                                                class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border px-3 py-2 text-xs"
                                                :class="isPending(row) ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-green-200 bg-green-50 text-green-900'"
                                            >
                                                <svg viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 shrink-0 opacity-70">
                                                    <path d="M12.232 4.232a2.5 2.5 0 0 1 3.536 3.536l-1.225 1.224a.75.75 0 0 0 1.061 1.06l1.224-1.224a4 4 0 0 0-5.656-5.656l-3 3a4 4 0 0 0 .225 5.865.75.75 0 0 0 .977-1.138 2.5 2.5 0 0 1-.142-3.667l3-3Z" />
                                                    <path d="M11.603 7.963a.75.75 0 0 0-.977 1.138 2.5 2.5 0 0 1 .142 3.667l-3 3a2.5 2.5 0 0 1-3.536-3.536l1.225-1.224a.75.75 0 0 0-1.061-1.06l-1.224 1.224a4 4 0 1 0 5.656 5.656l3-3a4 4 0 0 0-.225-5.865Z" />
                                                </svg>
                                                <span class="min-w-0 flex-1 truncate">
                                                    <span class="font-semibold">{{ linkedCandidate(row).description }}</span>
                                                    · <template v-if="linkedCandidate(row).is_recurring">recorrente</template><template v-else>{{ linkedCandidate(row).installment_number }}/{{ linkedCandidate(row).installment_total }}</template>
                                                    · {{ formatMoney(linkedCandidate(row).amount) }}
                                                    <span v-for="name in linkedCandidate(row).accounts" :key="name" class="ml-1 rounded-full bg-white/70 px-2 py-0.5 ring-1 ring-black/5">{{ name }}</span>
                                                    <span v-if="linkedCandidate(row).invoice_month && linkedCandidate(row).invoice_month !== referenceMonth" class="ml-1 text-amber-700">· estava na fatura {{ linkedCandidate(row).invoice_month.split('-').reverse().join('/') }}</span>
                                                    <span v-if="Number(linkedCandidate(row).amount) !== Number(row.amount)" class="font-medium text-amber-700">· valor difere — ao importar, esta e as próximas parcelas passam a {{ formatMoney(row.amount) }}</span>
                                                </span>
                                                <span class="flex shrink-0 items-center gap-1">
                                                    <template v-if="isPending(row) && !isImported">
                                                        <button type="button" title="Aceitar vínculo" aria-label="Aceitar vínculo" class="flex h-6 w-6 items-center justify-center rounded-md bg-green-600 text-white hover:bg-green-700" @click="row.link_status = 'accepted'">
                                                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l4 4 8-9" /></svg>
                                                        </button>
                                                        <button type="button" title="Rejeitar vínculo" aria-label="Rejeitar vínculo" class="flex h-6 w-6 items-center justify-center rounded-md bg-white text-red-700 ring-1 ring-red-200 hover:bg-red-50" @click="rejectLink(row)">
                                                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 5l10 10M15 5L5 15" /></svg>
                                                        </button>
                                                    </template>
                                                    <span v-else-if="isAccepted(row)" class="rounded-md bg-green-600/10 px-2 py-1 font-semibold">Vínculo aceito</span>
                                                    <button type="button" title="Trocar vínculo" aria-label="Trocar vínculo" class="flex h-6 w-6 items-center justify-center rounded-md hover:bg-black/5 disabled:opacity-50" :disabled="isImported" @click="linkRow = row">
                                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h11l-3-3M16 13H5l3 3" /></svg>
                                                </button>
                                                </span>
                                            </div>
                                            <div v-else-if="relevantCandidates(row).length" class="text-xs text-gray-500">
                                                <button type="button" class="rounded-md border border-dashed border-gray-300 px-2.5 py-1 hover:border-green-600 hover:text-green-700" :disabled="isImported" @click="linkRow = row">
                                                    + Vincular a lançamento existente
                                                </button>
                                            </div>
                                            <p v-if="row.installment_total && !linkedCandidate(row)" class="text-xs text-gray-400">
                                                Parcela {{ row.installment_number }}/{{ row.installment_total }}
                                                <button v-if="!isImported" type="button" class="ml-2 text-green-700 hover:underline" @click="makeSingle(row)">Transformar em compra única</button>
                                            </p>
                                            <p v-if="row.amount_suspect" class="text-xs font-medium text-amber-700">
                                                ⚠ O valor {{ row.amount }} não aparece no documento — confira.
                                            </p>
                                            <p v-if="row.installment_suspect" class="text-xs font-medium text-amber-700">
                                                ⚠ A parcela {{ row.installment_number }}/{{ row.installment_total }} não aparece no documento — a IA pode ter lido errado. Confira no PDF antes de importar.
                                            </p>
                                            <p v-if="row.possible_duplicate" class="text-xs font-medium text-amber-700">
                                                Possível duplicata de um lançamento já existente
                                            </p>
                                        </div>
                                    </td>
                                    <td class="px-2 py-2 align-top">
                                        <div v-if="isAccepted(row)" class="mt-1 flex flex-wrap gap-1" title="Dono reaproveitado da parcela vinculada">
                                            <span
                                                v-for="name in linkedCandidate(row).accounts"
                                                :key="name"
                                                class="inline-flex items-center rounded-full border border-green-200 bg-green-50 px-3 py-1.5 text-sm text-green-800"
                                            >{{ name }}</span>
                                        </div>
                                        <button
                                            v-else
                                            type="button"
                                            :disabled="!row.include || isImported"
                                            title="Escolher dono"
                                            class="mt-1 flex flex-wrap gap-1 text-left disabled:cursor-default"
                                            @click="fieldPicker = { row, field: 'owner' }"
                                        >
                                            <span
                                                v-for="name in ownerList(row.account_ids)"
                                                :key="name"
                                                class="inline-flex items-center gap-2 rounded-full border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-800 transition hover:border-green-600"
                                            >
                                                <span class="flex h-5 w-5 items-center justify-center rounded-full bg-green-100 text-[10px] font-bold uppercase text-green-800">{{ name.slice(0, 1) }}</span>
                                                {{ name }}
                                            </span>
                                            <span
                                                v-if="!row.account_ids.length"
                                                class="inline-flex items-center rounded-full border px-3 py-1.5 text-sm"
                                                :class="row.include ? 'border-amber-400 bg-amber-50 text-amber-700' : 'border-dashed border-gray-300 text-gray-400'"
                                            >Dono</span>
                                        </button>
                                    </td>
                                    <td class="px-2 py-2 align-top">
                                        <button
                                            type="button"
                                            :disabled="!row.include || isImported"
                                            title="Escolher data"
                                            class="mt-1 inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-left text-sm transition disabled:cursor-default"
                                            :class="'border-gray-200 bg-white text-gray-800 hover:border-green-600'"
                                            @click="fieldPicker = { row, field: 'date' }"
                                        >
                                            <svg viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-gray-400"><path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd" /></svg>
                                            {{ formatDate(row.date) }}
                                        </button>
                                    </td>
                                    <td class="px-2 py-2 align-top">
                                        <button
                                            type="button"
                                            :disabled="!row.include || isImported"
                                            title="Alterar tipo"
                                            class="mt-1 inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-left text-sm transition disabled:cursor-default"
                                            :class="row.is_transfer ? 'border-indigo-200 bg-indigo-50 text-indigo-700 hover:border-indigo-500' : row.type === 'income' ? 'border-green-200 bg-green-50 text-green-700 hover:border-green-600' : 'border-red-200 bg-red-50 text-red-700 hover:border-red-500'"
                                            @click="fieldPicker = { row, field: 'type' }"
                                        >
                                            <svg viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                                <path v-if="row.is_transfer" d="M4 7h11l-3-3M16 13H5l3 3" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" />
                                                <path v-else-if="row.type === 'income'" fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
                                                <path v-else fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v10.638l3.96-4.158a.75.75 0 1 1 1.08 1.04l-5.25 5.5a.75.75 0 0 1-1.08 0l-5.25-5.5a.75.75 0 1 1 1.08-1.04l3.96 4.158V3.75A.75.75 0 0 1 10 3Z" clip-rule="evenodd" />
                                            </svg>
                                            {{ row.is_transfer ? 'Transferência' : row.type === 'income' ? (isCredit ? 'Estorno' : 'Receita') : 'Despesa' }}
                                        </button>
                                        <button
                                            v-if="row.is_transfer"
                                            type="button"
                                            :disabled="!row.include || isImported"
                                            class="mt-1 block text-xs hover:underline"
                                            :class="row.to_account_id ? 'text-indigo-700' : 'text-red-600'"
                                            @click="fieldPicker = { row, field: 'type' }"
                                        >{{ transferLabel(row) }}</button>
                                    </td>
                                    <td class="px-2 py-2 align-top">
                                        <button
                                            type="button"
                                            :disabled="isImported || row.is_transfer"
                                            :title="categoryById[row.category_id]?.name || 'Escolher categoria'"
                                            class="mt-1 inline-flex w-36 items-center gap-2 rounded-full border px-3 py-1.5 text-left text-sm transition disabled:cursor-default"
                                            :class="row.category_id
                                                ? 'border-gray-200 bg-white text-gray-800 hover:border-green-600'
                                                : 'border-dashed border-gray-300 text-gray-400 hover:border-green-600 hover:text-green-700'"
                                            @click="pickerRow = row"
                                        >
                                            <span
                                                class="h-2.5 w-2.5 shrink-0 rounded-full"
                                                :style="{ backgroundColor: categoryById[row.category_id]?.color || '#d1d5db' }"
                                            ></span>
                                            <span class="truncate">{{ categoryById[row.category_id]?.name || 'Sem categoria' }}</span>
                                        </button>
                                    </td>
                                    <td class="whitespace-nowrap px-1  py-2 align-top">
                                        <button
                                            v-if="!isCredit"
                                            type="button"
                                            :disabled="!row.transfer_matches.length"
                                            :title="row.transfer_matches.length ? `${row.transfer_matches.length} lançamento(s) de mesmo valor (±3 dias)` : 'Nenhum lançamento de mesmo valor (±3 dias)'"
                                            class="relative mt-1 rounded p-1.5 text-gray-300 disabled:cursor-default enabled:bg-indigo-50 enabled:text-indigo-600 enabled:hover:bg-indigo-100"
                                            @click="transferCheckRow = row"
                                        >
                                            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5"><path d="M4 7h11l-3-3M16 13H5l3 3" /></svg>
                                            <span v-if="row.transfer_matches.length" class="absolute -right-1 -top-1 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-indigo-600 px-1 text-[10px] font-bold text-white">{{ row.transfer_matches.length }}</span>
                                        </button>
                                        <button
                                            v-if="!isImported"
                                            type="button"
                                            class="mt-1 rounded p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600"
                                            title="Remover lançamento"
                                            @click="rows.splice(rows.indexOf(row), 1)"
                                        >
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                                                <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="flex flex-wrap items-center justify-end gap-x-6 gap-y-1 border-t border-gray-200 bg-gray-50 px-4 py-2 text-sm">
                            <span v-if="draftError && group.dates.some((d) => dirtyDays.has(d))" class="text-xs text-red-600">Falha ao salvar</span>
                            <span v-else-if="group.dates.some((d) => savedDays.includes(d))" class="text-xs text-green-700">✓ {{ group.date ? 'Dia salvo' : 'Salvo' }}</span>
                            <SecondaryButton v-if="!isImported && group.dates.some((d) => dirtyDays.has(d))" type="button" :disabled="savingDay === group.dates.join()" @click="saveDay(group.dates)">
                                {{ savingDay === group.dates.join() ? 'Salvando…' : group.date ? 'Salvar dia' : 'Salvar' }}
                            </SecondaryButton>
                            <span class="text-gray-500">Movimento do dia: <span class="font-semibold tabular-nums" :class="group.net < 0 ? 'text-red-600' : 'text-green-700'">{{ formatMoney(group.net.toFixed(2)) }}</span></span>
                            <span v-if="!isCredit" class="text-gray-700">Saldo ao final do dia: <span class="font-semibold tabular-nums" :class="group.balance < 0 ? 'text-red-600' : 'text-gray-900'">{{ formatMoney(group.balance.toFixed(2)) }}</span></span>
                        </div>
                    </div>

                    <div v-if="!isImported" class="flex items-center justify-between rounded-2xl bg-white p-4 border border-gray-200">
                        <div class="text-sm text-gray-600">
                            {{ includedCount }} lançamento(s) · total líquido
                            {{ formatMoney(includedTotal) }}
                            <span v-if="pendingLinkCount > 0" class="ml-2 font-medium text-amber-600">
                                · {{ pendingLinkCount }} vínculo(s) a aceitar ou rejeitar
                            </span>
                            <span v-if="missingDestCount > 0" class="ml-2 font-medium text-red-600">
                                · {{ missingDestCount }} transferência(s) sem conta
                            </span>
                            <span v-if="missingOwnerCount > 0" class="ml-2 font-medium text-amber-600">
                                · {{ missingOwnerCount }} sem dono
                            </span>
                        </div>
                        <div class="flex gap-3">
                            <SecondaryButton type="button" @click="restoreOriginal">Restaurar extração original</SecondaryButton>
                            <PrimaryButton :disabled="confirmForm.processing || includedCount === 0 || missingOwnerCount > 0 || missingDestCount > 0 || pendingLinkCount > 0" @click="submit">
                                Importar lançamentos ({{ includedCount }})
                            </PrimaryButton>
                        </div>
                    </div>
                </template>
            </div>
        </div>
        <Modal :show="transferCheckRow !== null" max-width="md" @close="transferCheckRow = null">
            <div v-if="transferCheckRow" class="p-5">
                <h3 class="text-lg font-semibold text-gray-900">Lançamentos parecidos</h3>
                <p class="mt-1 text-sm text-gray-500">
                    Mesmo valor ({{ formatMoney(transferCheckRow.amount) }}) em até 3 dias de {{ formatDate(transferCheckRow.date) }}. Se for a mesma movimentação, remova esta linha.
                </p>
                <ul class="mt-4 divide-y divide-gray-100">
                    <li v-for="t in transferCheckRow.transfer_matches" :key="t.id" class="py-2 text-sm">
                        <p class="font-medium text-gray-900">{{ t.description }}</p>
                        <p class="text-xs text-gray-500">{{ formatDate(t.date) }} · <template v-if="t.from">{{ t.from }} → {{ t.to }}</template><template v-else>{{ t.account }}</template> · {{ t.type === 'income' ? 'entrada' : 'saída' }}</p>
                    </li>
                </ul>
                <div class="mt-4 flex justify-end">
                    <SecondaryButton type="button" @click="transferCheckRow = null">Fechar</SecondaryButton>
                </div>
            </div>
        </Modal>
        <InstallmentLinkModal
            :show="linkRow !== null"
            :row="linkRow"
            :relevant="linkRow ? relevantCandidates(linkRow) : []"
            :taken-ids="takenIds"
            @close="linkRow = null"
            @select="selectLink"
        />
        <RowFieldModal
            :show="fieldPicker !== null"
            :field="fieldPicker?.field"
            :value="fieldPicker ? fieldPicker.row[fieldKey[fieldPicker.field]] : ''"
            :is-transfer="fieldPicker?.row.is_transfer ?? false"
            :transfer-to="fieldPicker?.row.to_account_id ?? ''"
            :transfer-accounts="transferAccounts"
            :owner-ids="fieldPicker?.row.account_ids ?? []"
            :owners="visibleOwners"
            :is-credit="isCredit"
            @close="fieldPicker = null"
            @select="selectField"
        />
        <CategoryPickerModal
            :show="pickerRow !== null"
            :categories="categories"
            :model-value="pickerRow?.category_id ?? ''"
            :type="pickerRow?.type"
            @close="pickerRow = null"
            @select="selectCategory"
        />
    </AuthenticatedLayout>
</template>
