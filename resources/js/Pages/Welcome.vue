<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    canLogin: {
        type: Boolean,
    },
    canRegister: {
        type: Boolean,
    },
});
</script>

<template>
    <Head title="Organize sua vida financeira" />

    <div class="min-h-screen overflow-hidden bg-[#f7f8f4] text-[#172a23]">
        <header class="mx-auto flex max-w-7xl items-center justify-between px-6 py-5 lg:px-10">
            <Link href="/" class="flex items-center gap-3" aria-label="Meu Bolso, início">
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-[#163d30] text-[#d9f27e]">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H20v14H6.5A2.5 2.5 0 0 1 4 16.5v-9Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
                        <path d="M4.5 8H20M15.5 14h.01" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                </span>
                <span class="text-xl font-bold tracking-tight">meu<span class="text-[#66883d]">bolso</span></span>
            </Link>


            <div v-if="canLogin" class="flex items-center gap-3">
                <Link
                    v-if="$page.props.auth.user"
                    :href="route('dashboard')"
                    class="rounded-full px-4 py-2 text-sm font-semibold text-[#163d30] transition hover:bg-[#e9ede4]"
                >
                    Meu painel
                </Link>
                <template v-else>
                    <Link
                        :href="route('login')"
                        class="hidden rounded-full px-4 py-2 text-sm font-semibold text-[#163d30] transition hover:bg-[#e9ede4] sm:inline-flex"
                    >
                        Entrar
                    </Link>
                    <Link
                        v-if="canRegister"
                        :href="route('register')"
                        class="rounded-full bg-[#163d30] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#245442]"
                    >
                        Começar agora
                    </Link>
                </template>
            </div>
        </header>

        <main>
            <section class="mx-auto grid max-w-7xl items-center gap-14 px-6 pb-20 pt-12 lg:grid-cols-[1.05fr_0.95fr] lg:px-10 lg:pb-28 lg:pt-20">
                <div class="relative z-10">
                    <h1 class="mt-7 max-w-2xl text-5xl font-semibold leading-[1.08] tracking-[-0.045em] text-[#17372b] sm:text-6xl lg:text-7xl">
                        Mais clareza para cuidar do seu
                        <span class="relative inline-block text-[#769a4b]">
                            dinheiro.
                            <svg class="absolute -bottom-2 left-0 w-full" viewBox="0 0 238 12" fill="none" aria-hidden="true">
                                <path d="M3 8.5C65 2.5 167 1.5 235 7" stroke="#bfd58f" stroke-width="5" stroke-linecap="round" />
                            </svg>
                        </span>
                    </h1>
                    <p class="mt-7 max-w-lg text-lg leading-8 text-[#68756d]">
                        Reúna contas, cartões e despesas em um só lugar. Entenda para onde seu dinheiro vai e planeje o que vem pela frente.
                    </p>
                    <div class="mt-9 flex flex-wrap items-center gap-4">
                        <Link
                            v-if="canRegister && !$page.props.auth.user"
                            :href="route('register')"
                            class="inline-flex items-center gap-3 rounded-full bg-[#163d30] px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-[#163d30]/10 transition hover:-translate-y-0.5 hover:bg-[#245442]"
                        >
                            Organizar minhas finanças
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="M4 10h12m0 0-5-5m5 5-5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </Link>
                        <Link
                            v-else-if="$page.props.auth.user"
                            :href="route('dashboard')"
                            class="inline-flex items-center gap-3 rounded-full bg-[#163d30] px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-[#163d30]/10 transition hover:-translate-y-0.5 hover:bg-[#245442]"
                        >
                            Acessar meu painel
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="M4 10h12m0 0-5-5m5 5-5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </Link>
                        <Link
                            v-else-if="canLogin"
                            :href="route('login')"
                            class="inline-flex items-center gap-2 rounded-full border border-[#dce4d5] px-6 py-3.5 text-sm font-semibold text-[#244b39] transition hover:bg-white"
                        >
                            Entrar na minha conta
                        </Link>
                    </div>
                </div>

                <div class="relative mx-auto w-full max-w-xl lg:ml-auto">
                    <div class="absolute -right-8 -top-10 h-40 w-40 rounded-full bg-[#e6edda] blur-2xl"></div>
                    <div class="absolute -bottom-12 -left-10 h-48 w-48 rounded-full bg-[#e9e9d8] blur-3xl"></div>
                    <div class="relative rounded-[2rem] border border-white bg-white p-5 shadow-[0_30px_90px_-40px_rgba(27,58,43,0.3)] sm:p-7">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-[#879188]">Visão geral</p>
                                <p class="mt-1 text-lg font-semibold text-[#20372c]">Seu resumo financeiro</p>
                            </div>
                            <button type="button" class="rounded-full border border-[#edf0e9] px-3 py-1.5 text-xs font-medium text-[#68756d]">
                                Este mês
                                <span class="ml-1 text-[#9ba49a]">⌄</span>
                            </button>
                        </div>

                        <div class="mt-6 rounded-2xl bg-[#173d30] p-5 text-white sm:p-6">
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-sm text-white/65">Saldo total</p>
                                    <p class="mt-2 text-3xl font-semibold tracking-tight">R$ 8.450,00</p>
                                </div>
                                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-[#d9f27e]">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <path d="m4 16 5-5 4 3 7-8M14 6h6v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </span>
                            </div>
                            <div class="mt-7 flex h-16 items-end gap-2">
                                <span class="h-[38%] flex-1 rounded-t-md bg-white/20"></span>
                                <span class="h-[55%] flex-1 rounded-t-md bg-white/25"></span>
                                <span class="h-[44%] flex-1 rounded-t-md bg-white/20"></span>
                                <span class="h-[72%] flex-1 rounded-t-md bg-white/30"></span>
                                <span class="h-[60%] flex-1 rounded-t-md bg-white/25"></span>
                                <span class="h-[84%] flex-1 rounded-t-md bg-[#d9f27e]"></span>
                                <span class="h-[70%] flex-1 rounded-t-md bg-[#d9f27e]/70"></span>
                                <span class="h-full flex-1 rounded-t-md bg-[#d9f27e]"></span>
                                <span class="h-[79%] flex-1 rounded-t-md bg-[#d9f27e]/80"></span>
                                <span class="h-[92%] flex-1 rounded-t-md bg-[#d9f27e]"></span>
                                <span class="h-[83%] flex-1 rounded-t-md bg-[#d9f27e]/80"></span>
                                <span class="h-full flex-1 rounded-t-md bg-[#d9f27e]"></span>
                            </div>
                            <div class="mt-2 flex justify-between text-[10px] text-white/50">
                                <span>JAN</span><span>FEV</span><span>MAR</span><span>ABR</span><span>MAI</span><span>JUN</span>
                            </div>
                        </div>

                        <div class="mt-5 grid grid-cols-2 gap-3">
                            <div class="rounded-2xl border border-[#edf0e9] p-4">
                                <div class="flex items-center gap-2 text-sm text-[#879188]">
                                    <span class="h-2 w-2 rounded-full bg-[#83a85b]"></span>
                                    Entradas
                                </div>
                                <p class="mt-3 text-lg font-semibold text-[#20372c]">R$ 5.200</p>
                            </div>
                            <div class="rounded-2xl border border-[#edf0e9] p-4">
                                <div class="flex items-center gap-2 text-sm text-[#879188]">
                                    <span class="h-2 w-2 rounded-full bg-[#df9c76]"></span>
                                    Despesas
                                </div>
                                <p class="mt-3 text-lg font-semibold text-[#20372c]">R$ 2.840</p>
                            </div>
                        </div>

                        <div class="mt-5 flex items-center justify-between border-t border-[#edf0e9] pt-5">
                            <div class="flex items-center gap-3">
                                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#f4f3e8] text-[#8b8754]">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.6" />
                                        <path d="M3 10h18m-5 5h2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-sm font-semibold text-[#34483c]">Fatura do cartão</p>
                                    <p class="text-xs text-[#99a198]">Vence dia 12</p>
                                </div>
                            </div>
                            <span class="text-sm font-semibold text-[#34483c]">R$ 680,00</span>
                        </div>
                    </div>

                    <div class="absolute -left-8 top-1/3 hidden items-center gap-3 rounded-2xl border border-white bg-white px-4 py-3 shadow-xl shadow-[#1c3d2c]/10 sm:flex">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#eaf1dd] text-[#6b8c48]">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="m4 10 4 4 8-8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </span>
                        <span class="text-xs font-semibold text-[#34483c]">Tudo em ordem</span>
                    </div>
                </div>
            </section>

        </main>

        <footer class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-3 px-6 py-7 text-sm text-[#879188] sm:flex-row lg:px-10">
            <Link href="/" class="font-semibold text-[#355141]">meubolso</Link>
        </footer>
    </div>
</template>
