<?php

namespace Tests\Feature\Finance;

use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\CreditCard;
use App\Models\Person;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CreditCardPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private function setUpCard(int $closingDay, int $dueDay): array
    {
        $user = User::factory()->create();
        $person = Person::factory()->for($user)->create();
        $account = Account::factory()->for($user)->for($person)->create();
        $creditCard = CreditCard::factory()->for($user)->create(['closing_day' => $closingDay, 'due_day' => $dueDay]);

        return [$user, $account, $creditCard];
    }

    public function test_installment_purchase_splits_across_the_correct_future_invoices(): void
    {
        [$user, $account, $creditCard] = $this->setUpCard(10, 17);

        // Purchased on the 15th with a closing day of 10 => rolls to next month's invoice.
        $invoice = $creditCard->resolveInvoiceFor(Carbon::parse('2026-07-15'));

        $transactions = Transaction::createInstallmentsForInvoice([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'type' => TransactionType::Expense,
            'description' => 'Notebook',
            'amount' => 100,
            'date' => Carbon::parse('2026-07-15'),
        ], $invoice, 1, 3);

        $this->assertCount(3, $transactions);
        $this->assertTrue($transactions->every(fn (Transaction $t) => $t->amount === '100.00'));
        $this->assertSame([1, 2, 3], $transactions->pluck('installment_number')->all());
        $this->assertSame(1, $transactions->pluck('installment_group_id')->unique()->count());

        $referenceMonths = $transactions
            ->map(fn (Transaction $t) => $t->creditCardInvoice->reference_month->format('Y-m'))
            ->all();

        $this->assertSame(['2026-08', '2026-09', '2026-10'], $referenceMonths);
    }

    public function test_installments_keep_the_amount_as_typed_when_anchored_mid_series(): void
    {
        [$user, $account, $creditCard] = $this->setUpCard(10, 17);
        $invoice = $creditCard->resolveInvoiceFor(Carbon::parse('2026-07-05'));

        // Looking at installment 2/3 on July's invoice: 1/3 lands on June's.
        $transactions = Transaction::createInstallmentsForInvoice([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'type' => TransactionType::Expense,
            'description' => 'Presente',
            'amount' => '33.33',
            'date' => Carbon::parse('2026-07-05'),
        ], $invoice, 2, 3);

        $this->assertSame(['33.33', '33.33', '33.33'], $transactions->pluck('amount')->all());
        $this->assertSame(
            ['2026-06', '2026-07', '2026-08'],
            $transactions->map(fn (Transaction $t) => $t->creditCardInvoice->reference_month->format('Y-m'))->all()
        );
    }

    public function test_single_credit_card_purchase_attaches_to_the_open_invoice(): void
    {
        [$user, $account, $creditCard] = $this->setUpCard(20, 27);
        $invoice = $creditCard->resolveInvoiceFor(Carbon::parse('2026-07-05'));

        $transactions = Transaction::createInstallmentsForInvoice([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'type' => TransactionType::Expense,
            'description' => 'Cinema',
            'amount' => 45,
            'date' => Carbon::parse('2026-07-05'),
        ], $invoice, 1, 1);

        $this->assertCount(1, $transactions);
        $this->assertNull($transactions->first()->installment_group_id);
        $this->assertSame('2026-07', $transactions->first()->creditCardInvoice->reference_month->format('Y-m'));
    }
}
