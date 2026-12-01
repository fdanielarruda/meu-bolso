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

class OwedReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_split_purchases_report_the_whole_purchase_total_and_others_do_not(): void
    {
        $user = User::factory()->create();
        $me = Person::factory()->for($user)->create();
        $other = Person::factory()->for($user)->create();
        $mine = Account::factory()->for($user)->for($me)->create();
        $theirs = Account::factory()->for($user)->for($other)->create();
        $card = CreditCard::factory()->for($user)->create(['closing_day' => 20, 'due_day' => 27]);
        $invoice = $card->resolveInvoiceFor(Carbon::parse('2026-12-05'));

        Transaction::createSplitInstallmentsForInvoice(
            [['account_id' => $mine->id, 'amount' => '60.00'], ['account_id' => $theirs->id, 'amount' => '40.00']],
            ['user_id' => $user->id, 'type' => TransactionType::Expense, 'description' => 'Livros', 'date' => '2026-12-05'],
            $invoice, 1, 1
        );
        Transaction::createInstallmentsForInvoice([
            'user_id' => $user->id, 'account_id' => $theirs->id, 'type' => TransactionType::Expense,
            'description' => 'Netflix', 'amount' => 20, 'date' => '2026-12-05',
        ], $invoice, 1, 1);

        $items = collect($this->actingAs($user)
            ->getJson(route('finance.owed.receipt', ['month' => $invoice->reference_month->format('Y-m'), 'person_id' => $other->id]))
            ->assertOk()
            ->json('items'))->keyBy('description');

        $this->assertSame('40.00', $items['Livros']['amount']);
        $this->assertSame('100.00', $items['Livros']['split_total']);
        $this->assertNull($items['Netflix']['split_total']);
    }

    public function test_already_paid_excludes_payments_of_listed_invoices_but_keeps_others(): void
    {
        $user = User::factory()->create();
        $person = Person::factory()->for($user)->create();
        $account = Account::factory()->for($user)->for($person)->create(['initial_balance' => 0]);
        $card = CreditCard::factory()->for($user)->create(['closing_day' => 20, 'due_day' => 27]);

        $attrs = fn (string $desc, $amount) => [
            'user_id' => $user->id, 'account_id' => $account->id, 'type' => TransactionType::Expense,
            'description' => $desc, 'amount' => $amount, 'date' => '2026-11-05',
        ];

        // November invoice (paid earlier, still owed to me): stays in "already paid".
        $november = $card->resolveInvoiceFor(Carbon::parse('2026-11-05'));
        Transaction::createInstallmentsForInvoice($attrs('Mercado', 100), $november, 1, 1);
        $november->pay(Carbon::parse('2026-11-28'));

        // December invoice (also paid): its payment must not be counted twice.
        $december = $card->resolveInvoiceFor(Carbon::parse('2026-12-05'));
        Transaction::createInstallmentsForInvoice($attrs('Farmácia', 50), $december, 1, 1);
        $december->pay(Carbon::parse('2026-12-28'));

        $response = $this->actingAs($user)
            ->getJson(route('finance.owed.receipt', ['month' => '2026-12', 'person_id' => $person->id]))
            ->assertOk();

        $this->assertSame('50.00', $response->json('invoices_total'));
        $this->assertSame('100.00', $response->json('already_paid'));
        $this->assertSame('150.00', $response->json('total'));
    }
}
