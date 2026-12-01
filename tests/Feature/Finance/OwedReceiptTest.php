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
}
