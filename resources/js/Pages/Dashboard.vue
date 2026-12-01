<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatDate, formatMoney } from '@/finance';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    personName: String,
    balancesByPerson: Object,
    netWorth: String,
    openInvoices: Array,
    monthly: Array,
    topCategories: Array,
    recent: Array,
});

const current = computed(() => props.monthly[props.monthly.length - 1] ?? { income: 0, expense: 0 });
const previous = computed(() => props.monthly[props.monthly.length - 2] ?? { income: 0, expense: 0 });
const result = computed(() => current.value.income - current.value.expense);
const savingsRate = computed(() =>
    current.value.income > 0 ? Math.round((result.value / current.value.income) * 100) : null,
);
const maxBar = computed(() => Math.max(1, ...props.monthly.flatMap((m) => [m.income, m.expense])));
const axisMax = computed(() => {
    const raw = maxBar.value;
    const pow = Math.pow(10, Math.floor(Math.log10(raw / 4)));
    const step = ([1, 1.5, 2, 2.5, 3, 4, 5, 10].find((m) => m * pow * 4 >= raw * 1.02) ?? 10) * pow;
    return step * 4;
});
const ticks = computed(() => [0, 1, 2, 3, 4].map((i) => (axisMax.value / 4) * i));
const formatTick = (v) => (v >= 1000 ? (v / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mil' : String(v));
const maxCategory = computed(() => Math.max(1, ...props.topCategories.map((c) => c.total)));
const invoicesTotal = computed(() => props.openInvoices.filter((i) => !i.paid).reduce((sum, i) => sum + Number(i.total), 0));

const monthLabel = (key) =>
    new Date(key + '-01T00:00:00').toLocaleDateString('pt-BR', { month: 'short' }).replace('.', '');
const currentMonthName = new Date().toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });

function delta(now, before) {
    if (!before) return null;
    return Math.round(((now - before) / before) * 100);
}
const expenseDelta = computed(() => delta(current.value.expense, previous.value.expense));
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Dashboard<span v-if="personName" class="text-gray-500"> · {{ personName }}</span>
            </h2>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- KPIs -->
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <div class="rounded-2xl border border-gray-200 bg-white p-5">
                        <p class="text-sm text-gray-500">Saldo total</p>
                        <p class="mt-1 text-2xl font-semibold" :class="Number(netWorth) < 0 ? 'text-red-600' : 'text-gray-900'">
                            {{ formatMoney(netWorth) }}
                        </p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-white p-5">
                        <p class="text-sm text-gray-500">Receitas do mês</p>
                        <p class="mt-1 text-2xl font-semibold text-emerald-600">{{ formatMoney(current.income) }}</p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-white p-5">
                        <p class="text-sm text-gray-500">Despesas do mês</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900">{{ formatMoney(current.expense) }}</p>
                        <p v-if="expenseDelta !== null" class="mt-1 text-xs" :class="expenseDelta > 0 ? 'text-red-600' : 'text-emerald-600'">
                            {{ expenseDelta > 0 ? '▲' : '▼' }} {{ Math.abs(expenseDelta) }}% vs. mês anterior
                        </p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-white p-5">
                        <p class="text-sm text-gray-500">Resultado do mês</p>
                        <p class="mt-1 text-2xl font-semibold" :class="result < 0 ? 'text-red-600' : 'text-emerald-600'">
                            {{ formatMoney(result) }}
                        </p>
                        <p v-if="savingsRate !== null" class="mt-1 text-xs text-gray-500">
                            {{ savingsRate }}% da receita {{ result < 0 ? 'excedida' : 'poupada' }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <!-- Evolução -->
                    <div class="flex flex-col rounded-2xl border border-gray-200 bg-white p-5 lg:col-span-2">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="font-medium text-gray-900">Receitas x despesas</h3>
                            <div class="flex gap-3 text-xs text-gray-500">
                                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Receitas</span>
                                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-rose-400"></span>Despesas</span>
                            </div>
                        </div>
                        <div class="flex min-h-56 flex-1 gap-2">
                            <div class="relative w-12 shrink-0 pb-6">
                                <div class="relative h-full">
                                    <span
                                        v-for="t in ticks"
                                        :key="t"
                                        class="absolute right-0 -translate-y-1/2 text-[11px] leading-none text-gray-400"
                                        :style="{ bottom: (t / axisMax) * 100 + '%' }"
                                    >{{ formatTick(t) }}</span>
                                </div>
                            </div>
                            <div class="flex flex-1 flex-col">
                                <div class="relative flex-1 border-b border-l border-gray-300">
                                    <div
                                        v-for="t in ticks.filter((t) => t > 0)"
                                        :key="t"
                                        class="absolute inset-x-0 border-t border-dashed border-gray-200"
                                        :style="{ bottom: (t / axisMax) * 100 + '%' }"
                                    ></div>
                                    <div class="absolute inset-0 flex items-end">
                                        <div v-for="m in monthly" :key="m.month" class="flex h-full flex-1 items-end justify-center gap-1">
                                            <div
                                                class="group relative w-1/3 max-w-6 rounded-t bg-emerald-500 transition hover:brightness-90"
                                                :style="{ height: (m.income / axisMax) * 100 + '%' }"
                                            >
                                                <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs text-white shadow-lg group-hover:block">
                                                    <span class="capitalize text-gray-300">{{ monthLabel(m.month) }} · Receitas</span><br />
                                                    <span class="font-semibold">{{ formatMoney(m.income) }}</span>
                                                </div>
                                            </div>
                                            <div
                                                class="group relative w-1/3 max-w-6 rounded-t bg-rose-400 transition hover:brightness-90"
                                                :style="{ height: (m.expense / axisMax) * 100 + '%' }"
                                            >
                                                <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs text-white shadow-lg group-hover:block">
                                                    <span class="capitalize text-gray-300">{{ monthLabel(m.month) }} · Despesas</span><br />
                                                    <span class="font-semibold">{{ formatMoney(m.expense) }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="flex h-6 items-end">
                                    <span v-for="m in monthly" :key="m.month" class="flex-1 text-center text-xs capitalize text-gray-500">{{ monthLabel(m.month) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Categorias -->
                    <div class="rounded-2xl border border-gray-200 bg-white p-5">
                        <h3 class="font-medium text-gray-900">Onde você mais gastou</h3>
                        <p class="mb-4 text-xs capitalize text-gray-500">{{ currentMonthName }}</p>
                        <p v-if="topCategories.length === 0" class="text-sm text-gray-500">Sem despesas neste mês.</p>
                        <ul v-else class="space-y-3">
                            <li v-for="c in topCategories" :key="c.name">
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-700">{{ c.name }}</span>
                                    <span class="font-medium text-gray-900">{{ formatMoney(c.total) }}</span>
                                </div>
                                <div class="mt-1 h-2 rounded-full bg-gray-100">
                                    <div class="h-2 rounded-full" :style="{ width: (c.total / maxCategory) * 100 + '%', backgroundColor: c.color }"></div>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <!-- Últimas movimentações -->
                    <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white lg:col-span-2">
                        <div class="flex items-center justify-between border-b px-5 py-3">
                            <h3 class="font-medium text-gray-900">Últimas movimentações</h3>
                            <Link :href="route('finance.transactions.index')" class="text-sm text-emerald-700 hover:underline">Ver todas</Link>
                        </div>
                        <p v-if="recent.length === 0" class="px-5 py-6 text-sm text-gray-500">Nenhuma movimentação ainda.</p>
                        <ul class="divide-y divide-gray-100">
                            <li v-for="t in recent" :key="t.id" class="flex items-center justify-between gap-3 px-5 py-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm text-gray-900">{{ t.description }}</p>
                                    <p class="text-xs text-gray-500">{{ formatDate(t.date) }}<template v-if="t.category"> · {{ t.category }}</template></p>
                                </div>
                                <span
                                    class="shrink-0 text-sm font-medium"
                                    :class="(t.type === 'income') !== t.reversed ? 'text-emerald-600' : 'text-gray-900'"
                                >
                                    {{ (t.type === 'income') !== t.reversed ? '+' : '−' }}{{ formatMoney(t.amount) }}
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div class="space-y-6">
                        <!-- Faturas -->
                        <div v-if="openInvoices.length > 0" class="rounded-2xl border border-gray-200 bg-white p-5">
                            <div class="mb-3 flex items-baseline justify-between">
                                <h3 class="font-medium text-gray-900">Faturas abertas</h3>
                                <span class="text-sm font-semibold text-gray-900">{{ formatMoney(invoicesTotal) }}</span>
                            </div>
                            <ul class="space-y-2">
                                <li v-for="invoice in openInvoices" :key="invoice.card.id" class="flex justify-between text-sm">
                                    <Link :href="route('finance.invoices.show', invoice.invoice_id)" class="text-emerald-700 hover:underline">
                                        {{ invoice.card.name }}
                                    </Link>
                                    <span class="flex items-center gap-1.5 font-medium" :class="invoice.paid ? 'text-gray-400' : 'text-gray-900'">
                                        <svg v-if="invoice.paid" class="h-4 w-4 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" title="Paga">
                                            <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0L3.3 9.7a1 1 0 011.4-1.4l3.8 3.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd" />
                                        </svg>
                                        {{ formatMoney(invoice.total) }}
                                    </span>
                                </li>
                            </ul>
                        </div>

                        <!-- Saldo por pessoa -->
                        <div class="rounded-2xl border border-gray-200 bg-white p-5">
                            <h3 class="mb-3 font-medium text-gray-900">Saldo por pessoa</h3>
                            <ul class="space-y-2">
                                <li v-for="(balance, person) in balancesByPerson" :key="person" class="flex justify-between text-sm">
                                    <span class="text-gray-600">{{ person }}</span>
                                    <span class="font-medium" :class="Number(balance) < 0 ? 'text-red-600' : 'text-gray-900'">{{ formatMoney(balance) }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
