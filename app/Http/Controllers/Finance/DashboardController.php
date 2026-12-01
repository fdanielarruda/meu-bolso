<?php

namespace App\Http\Controllers\Finance;

use App\Enums\AccountType;
use App\Enums\InvoiceStatus;
use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\CreditCard;
use App\Models\Person;
use App\Models\Transaction;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        // The dashboard is centred on Daniel's own money; other people's
        // accounts/shares (e.g. split card purchases) are left out.
        $person = Person::where('user_id', Auth::id())->where('name', 'like', 'Daniel%')->first();

        $accounts = Account::with('person')
            ->whereNull('archived_at')
            ->orderBy('name')->get();

        $balancesByPerson = $accounts
            ->filter(fn (Account $account) => $account->type !== AccountType::CreditCard)
            ->groupBy(fn (Account $account) => $account->person->name)
            ->map(fn ($group) => $group->reduce(fn ($carry, Account $account) => Money::add($carry, $account->balance()), '0.00'))
            ->sortByDesc(fn ($balance) => (float) $balance);

        $myBalance = $person ? ($balancesByPerson[$person->name] ?? '0.00') : null;

        $openInvoices = CreditCard::where('user_id', Auth::id())
            ->get()
            ->map(function (CreditCard $card) use ($person) {
                $invoice = $card->currentInvoice();
                $total = $card->openInvoiceTotal();

                // Show only Daniel's share of the invoice.
                if ($person && $invoice) {
                    $total = $invoice->transactions()
                        ->whereHas('account', fn ($q) => $q->where('person_id', $person->id))
                        ->get()
                        ->reduce(fn (string $carry, $t) => $t->reversed
                            ? Money::sub($carry, $t->amount)
                            : Money::add($carry, $t->amount), '0.00');
                }

                return [
                    'card' => ['id' => $card->id, 'name' => $card->name],
                    'invoice_id' => $invoice?->id,
                    'total' => $total,
                    'paid' => $invoice?->status === InvoiceStatus::Paid,
                ];
            })
            ->filter(fn ($invoice) => Money::compare($invoice['total'], '0.00') === 1)
            ->values();

        // Same rules as the "overview" report: no investments, no card-payment
        // rows, no movement-only transfers, and card items count on the month of
        // the invoice they were billed on.
        $start = now()->startOfMonth()->subMonths(5);
        $end = now()->endOfMonth();

        $transactions = Transaction::query()
            ->where('user_id', Auth::id())
            ->where('exclude_from_reports', false)
            ->whereNull('invoice_payment_id')
            ->whereHas('account', fn ($q) => $q->where('type', '!=', AccountType::Investment)
                ->when($person, fn ($q2) => $q2->where('person_id', $person->id)))
            ->where(fn ($q) => $q->whereNull('transfer_id')
                ->orWhereHas('transfer', fn ($tq) => $tq->where('is_movement_only', false)))
            ->where(fn ($q) => $q
                ->where(fn ($q2) => $q2->whereNull('credit_card_invoice_id')->whereBetween('date', [$start, $end]))
                ->orWhereHas('creditCardInvoice', fn ($iq) => $iq->whereBetween('reference_month', [$start, $end])))
            ->with(['category', 'creditCardInvoice', 'account.person'])
            ->get();

        $monthOf = fn (Transaction $t) => $t->credit_card_invoice_id
            ? $t->creditCardInvoice->reference_month->format('Y-m')
            : $t->date->format('Y-m');

        $signed = fn (Transaction $t) => (float) $t->amount * ($t->reversed ? -1 : 1);

        $months = collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'));
        $grouped = $transactions->groupBy($monthOf);

        $monthly = $months->map(function ($month) use ($grouped, $signed) {
            $items = $grouped->get($month, collect());

            return [
                'month' => $month,
                'income' => round($items->where('type', TransactionType::Income)->sum($signed), 2),
                'expense' => round($items->where('type', TransactionType::Expense)->sum($signed), 2),
            ];
        })->values();

        $currentKey = now()->format('Y-m');
        $current = $grouped->get($currentKey, collect());

        $topCategories = $current
            ->where('type', TransactionType::Expense)
            ->groupBy(fn (Transaction $t) => $t->category?->name ?? 'Sem categoria')
            ->map(fn ($items, $name) => [
                'name' => $name,
                'color' => $items->first()->category?->color ?? '#94a3b8',
                'total' => round($items->sum($signed), 2),
            ])
            ->filter(fn ($c) => $c['total'] > 0)
            ->sortByDesc('total')
            ->values()
            ->take(6);

        $recent = Transaction::query()
            ->where('user_id', Auth::id())
            ->whereNull('invoice_payment_id')
            ->whereNull('credit_card_invoice_id')
            ->whereNull('transfer_id')
            ->whereDate('date', '<=', now())
            ->when($person, fn ($q) => $q->whereHas('account', fn ($a) => $a->where('person_id', $person->id)))
            ->with('category')
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (Transaction $t) => [
                'id' => $t->id,
                'date' => $t->date->toDateString(),
                'description' => $t->description,
                'type' => $t->type->value,
                'amount' => (string) $t->amount,
                'reversed' => (bool) $t->reversed,
                'category' => $t->category?->name,
            ]);

        return Inertia::render('Dashboard', [
            'personName' => $person?->name,
            'balancesByPerson' => $balancesByPerson->filter(fn ($balance) => Money::compare($balance, '0.00') !== 0),
            'netWorth' => $myBalance ?? $balancesByPerson->reduce(fn ($carry, $balance) => Money::add($carry, $balance), '0.00'),
            'openInvoices' => $openInvoices,
            'monthly' => $monthly,
            'topCategories' => $topCategories,
            'recent' => $recent,
        ]);
    }
}
