<?php

namespace Tests\Feature\Finance;

use App\Enums\AccountType;
use App\Enums\InvoiceStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\CreditCard;
use App\Models\Person;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CreditCardInvoicePaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_paying_an_invoice_debits_each_account_that_funded_a_purchase(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->for($user)->create();
        $checking = Account::factory()->for($user)->for($person)->create([
            'type' => AccountType::Checking,
            'initial_balance' => 1000,
        ]);
        $savings = Account::factory()->for($user)->for($person)->create([
            'type' => AccountType::Savings,
            'initial_balance' => 500,
        ]);
        $creditCard = CreditCard::factory()->for($user)->create(['closing_day' => 20, 'due_day' => 27]);

        $invoice = $creditCard->resolveInvoiceFor(Carbon::parse('2026-07-05'));

        Transaction::createInstallmentsForInvoice([
            'user_id' => $user->id,
            'account_id' => $checking->id,
            'type' => TransactionType::Expense,
            'description' => 'Supermercado',
            'amount' => 250,
            'date' => Carbon::parse('2026-07-05'),
        ], $invoice, 1, 1);

        Transaction::createInstallmentsForInvoice([
            'user_id' => $user->id,
            'account_id' => $savings->id,
            'type' => TransactionType::Expense,
            'description' => 'Presente',
            'amount' => 100,
            'date' => Carbon::parse('2026-07-06'),
        ], $invoice, 1, 1);

        $this->assertSame('1000.00', $checking->balance());
        $this->assertSame('500.00', $savings->balance());

        $payments = $invoice->pay(Carbon::parse('2026-07-21'));

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertCount(2, $payments);
        $this->assertTrue($payments->every(fn (Transaction $t) => $t->description === 'Pagamento de Fatura'));

        $this->assertSame('750.00', $checking->balance());
        $this->assertSame('400.00', $savings->balance());
    }

    public function test_paying_an_already_paid_invoice_throws(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->for($user)->create();
        $account = Account::factory()->for($user)->for($person)->create(['initial_balance' => 500]);
        $creditCard = CreditCard::factory()->for($user)->create(['closing_day' => 20, 'due_day' => 27]);
        $invoice = $creditCard->resolveInvoiceFor(Carbon::parse('2026-07-05'));

        Transaction::createInstallmentsForInvoice([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'type' => TransactionType::Expense,
            'description' => 'Cinema',
            'amount' => 45,
            'date' => Carbon::parse('2026-07-05'),
        ], $invoice, 1, 1);

        $invoice->pay();

        $this->expectException(\RuntimeException::class);
        $invoice->pay();
    }

    private function makePaidInvoice(User $user, string $purchaseDate = '2026-07-05'): array
    {
        $person = Person::factory()->for($user)->create();
        $account = Account::factory()->for($user)->for($person)->create(['initial_balance' => 500]);
        $creditCard = CreditCard::factory()->for($user)->create(['closing_day' => 20, 'due_day' => 27]);
        $invoice = $creditCard->resolveInvoiceFor(Carbon::parse($purchaseDate));

        Transaction::createInstallmentsForInvoice([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'type' => TransactionType::Expense,
            'description' => 'Cinema',
            'amount' => 45,
            'date' => Carbon::parse($purchaseDate),
        ], $invoice, 1, 1);

        $invoice->pay(Carbon::parse($purchaseDate)->addDays(16));

        return [$invoice->refresh(), $account];
    }

    public function test_unpaying_an_invoice_removes_payments_and_restores_balance(): void
    {
        $user = User::factory()->create();
        [$invoice, $account] = $this->makePaidInvoice($user);

        $this->assertSame('455.00', $account->balance());

        $invoice->unpay();

        $invoice->refresh();
        $this->assertNotSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertNull($invoice->paid_at);
        $this->assertNull($invoice->paid_transaction_id);
        $this->assertSame(0, $invoice->paymentTransactions()->count());
        $this->assertSame('500.00', $account->balance());
        $this->assertSame(1, $invoice->transactions()->count());
    }

    public function test_unpaying_returns_to_closed_when_closing_date_passed_and_open_otherwise(): void
    {
        $user = User::factory()->create();

        [$past] = $this->makePaidInvoice($user, '2020-01-05');
        $past->unpay();
        $this->assertSame(InvoiceStatus::Closed, $past->refresh()->status);

        [$future] = $this->makePaidInvoice($user, Carbon::today()->addMonths(3)->toDateString());
        $future->unpay();
        $this->assertSame(InvoiceStatus::Open, $future->refresh()->status);
    }

    public function test_unpaying_an_unpaid_invoice_throws(): void
    {
        $user = User::factory()->create();
        [$invoice] = $this->makePaidInvoice($user);
        $invoice->unpay();

        $this->expectException(\RuntimeException::class);
        $invoice->unpay();
    }

    public function test_unpay_endpoint_reverts_payment_and_blocks_other_users(): void
    {
        $user = User::factory()->create();
        [$invoice] = $this->makePaidInvoice($user);

        $this->actingAs(User::factory()->create())
            ->post(route('finance.invoices.unpay', $invoice->id))
            ->assertForbidden();
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        $this->actingAs($user)
            ->post(route('finance.invoices.unpay', $invoice->id))
            ->assertRedirect();
        $this->assertNotSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        $this->actingAs($user)
            ->post(route('finance.invoices.unpay', $invoice->id))
            ->assertStatus(422);
    }
}
