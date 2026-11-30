<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatDate, formatMoney } from '@/finance';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    balancesByPerson: Object,
    netWorth: String,
    openInvoices: Array,
});
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Dashboard</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-6xl space-y-6 sm:px-6 lg:px-8">
                <div class="rounded-2xl bg-white p-6 border border-gray-200">
                    <p class="text-sm text-gray-500">Saldo total (contas de débito/investimento)</p>
                    <p
                        class="text-3xl font-semibold"
                        :class="Number(netWorth) < 0 ? 'text-red-600' : 'text-gray-900'"
                    >
                        {{ formatMoney(netWorth) }}
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="(balance, person) in balancesByPerson"
                        :key="person"
                        class="rounded-2xl bg-white p-5 border border-gray-200"
                    >
                        <p class="text-sm text-gray-500">{{ person }}</p>
                        <p class="text-xl font-semibold" :class="Number(balance) < 0 ? 'text-red-600' : 'text-gray-900'">
                            {{ formatMoney(balance) }}
                        </p>
                    </div>
                </div>

                <div v-if="openInvoices.length > 0" class="overflow-hidden bg-white border border-gray-200 sm:rounded-2xl">
                    <h3 class="border-b px-4 py-3 font-medium text-gray-900 sm:px-6">Faturas abertas</h3>
                    <ul class="divide-y divide-gray-200">
                        <li
                            v-for="invoice in openInvoices"
                            :key="invoice.card.id"
                            class="flex items-center justify-between px-4 py-3 sm:px-6"
                        >
                            <Link
                                :href="route('finance.invoices.show', invoice.invoice_id)"
                                class="text-indigo-600 hover:text-indigo-900"
                            >
                                {{ invoice.card.name }}
                            </Link>
                            <span class="font-medium text-gray-900">{{ formatMoney(invoice.total) }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
