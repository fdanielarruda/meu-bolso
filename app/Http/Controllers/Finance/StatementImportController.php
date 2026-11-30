<?php

namespace App\Http\Controllers\Finance;

use App\Enums\AccountType;
use App\Enums\StatementImportStatus;
use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ExtractStatementRequest;
use App\Http\Requests\Finance\StoreStatementImportRequest;
use App\Models\Account;
use App\Models\Category;
use App\Models\CreditCard;
use App\Models\Institution;
use App\Models\StatementImport;
use App\Models\Transaction;
use App\Support\Money;
use App\Services\StatementImport\InstallmentMatcher;
use App\Services\StatementImport\StatementExtractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class StatementImportController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Finance/StatementImports/Create', [
            'institutions' => Institution::orderBy('name')->get(['id', 'name']),
            'creditCards' => CreditCard::orderBy('name')->get(['id', 'name', 'institution_id'])->map(fn (CreditCard $card) => [
                'id' => $card->id,
                'name' => $card->name,
                'institution_id' => $card->institution_id,
                // Next 3 open invoices, named by the month their charges accrued in.
                'invoices' => $card->invoices()
                    ->where('status', 'open')
                    ->whereDate('due_date', '>=', today())
                    ->orderBy('reference_month')
                    ->limit(3)
                    ->get()
                    ->map(function ($invoice) {
                        $period = $invoice->closing_date->copy()->subDay();

                        return ['value' => $period->format('Y-m'), 'label' => Str::ucfirst($period->locale('pt_BR')->translatedFormat('F \d\e Y'))];
                    })
                    ->values(),
            ]),
        ]);
    }

    /**
     * Store the uploaded PDF and run the first extraction. The import row is
     * always persisted, even when the AI read fails, so the user can retry
     * without uploading the file again.
     */
    public function upload(ExtractStatementRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $file = $request->file('file');

        $path = $file->storeAs(
            'statement-imports/'.$request->user()->id,
            Str::ulid().'.'.($file->getClientOriginalExtension() ?: 'pdf'),
        );

        $referenceMonth = null;

        if ($data['kind'] === 'credit') {
            $card = CreditCard::findOrFail($data['credit_card_id']);
            $referenceMonth = $card->referenceMonthForPeriod(Carbon::parse($data['period_month'].'-01'))->toDateString();
        }

        $import = StatementImport::create([
            'reference_month' => $referenceMonth,
            'user_id' => $request->user()->id,
            'kind' => $data['kind'],
            'institution_id' => $data['institution_id'],
            'credit_card_id' => $data['kind'] === 'credit' ? $data['credit_card_id'] : null,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'status' => StatementImportStatus::Processing,
        ]);

        $this->runExtraction($import);

        return Redirect::route('finance.statement-imports.show', $import);
    }

    public function show(StatementImport $statementImport): Response
    {
        $statementImport->load(['institution', 'creditCard']);

        $isReviewable = $statementImport->status === StatementImportStatus::Extracted;
        $owners = $this->ownerAccounts($statementImport);

        return Inertia::render('Finance/StatementImports/Review', [
            'statementImport' => [
                'id' => $statementImport->id,
                'kind' => $statementImport->kind,
                'status' => $statementImport->status->value,
                'status_label' => $statementImport->status->label(),
                'original_filename' => $statementImport->original_filename,
                'error_message' => $statementImport->error_message,
                'imported_at' => $statementImport->imported_at,
                'reference_month' => $statementImport->reference_month?->format('Y-m'),
                'institution' => $statementImport->institution?->only(['id', 'name']),
                'credit_card' => $statementImport->creditCard?->only(['id', 'name', 'payment_account_id']),
            ],
            'items' => $isReviewable
                ? $this->flagDuplicates($statementImport, $statementImport->items ?? [])
                : ($statementImport->items ?? []),
            'owners' => $owners,
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    /**
     * Re-run the AI extraction against the PDF already stored for this
     * import, discarding the previous reading.
     */
    public function reextract(StatementImport $statementImport): RedirectResponse
    {
        $this->abortIfAlreadyImported($statementImport);

        $this->runExtraction($statementImport);

        return Redirect::route('finance.statement-imports.show', $statementImport);
    }

    public function confirm(StoreStatementImportRequest $request, StatementImport $statementImport): RedirectResponse
    {
        $this->abortIfAlreadyImported($statementImport);

        $data = $request->validated();
        $userId = $request->user()->id;
        $isCredit = $statementImport->kind === 'credit';

        $invoice = null;

        if ($isCredit) {
            $card = $statementImport->creditCard;
            abort_unless($card, HttpResponse::HTTP_UNPROCESSABLE_ENTITY, 'Cartão não encontrado para esta importação.');

            $month = ! empty($data['reference_month'])
                ? Carbon::parse($data['reference_month'].'-01')
                : $card->resolveInvoiceFor(Carbon::parse(collect($data['items'])->max('date')))->reference_month;

            abort_if($card->isBeforeStartMonth($month), HttpResponse::HTTP_UNPROCESSABLE_ENTITY, 'Este mês é anterior ao início do cartão.');

            $invoice = $card->invoiceForMonth($month);
        }

        DB::transaction(function () use ($data, $userId, $statementImport, $invoice, $isCredit) {
            foreach ($data['items'] as $item) {
                if (! empty($item['existing_transaction_ids'])) {
                    // Installment already registered (created with its purchase):
                    // sync it with what the statement actually charged, keeping
                    // the proportion between shares when it is split.
                    $shares = Transaction::where('user_id', $userId)
                        ->whereKey($item['existing_transaction_ids'])
                        ->orderBy('id')
                        ->get();
                    $currentTotal = (float) $shares->sum('amount');
                    $remaining = (float) $item['amount'];

                    foreach ($shares as $position => $share) {
                        $amount = $position === $shares->count() - 1
                            ? $remaining
                            : round((float) $item['amount'] * ($currentTotal > 0 ? (float) $share->amount / $currentTotal : 1 / $shares->count()), 2);
                        $remaining = round($remaining - $amount, 2);

                        $share->update([
                            'date' => $item['date'],
                            'amount' => number_format($amount, 2, '.', ''),
                            // The statement decides which invoice the installment belongs to.
                            ...($invoice ? ['credit_card_invoice_id' => $invoice->id] : []),
                        ]);
                    }

                    continue;
                }

                $attributes = [
                    'user_id' => $userId,
                    'account_id' => $item['account_ids'][0],
                    'category_id' => $item['category_id'] ?? null,
                    'description' => $item['description'],
                    'amount' => $item['amount'],
                    'date' => $item['date'],
                ];

                // Several owners split the amount evenly between them.
                $accountIds = $item['account_ids'];
                $shares = count($accountIds) > 1
                    ? array_map(
                        fn ($accountId, $amount) => ['account_id' => $accountId, 'amount' => $amount],
                        $accountIds,
                        Money::splitEvenly((string) $item['amount'], count($accountIds)),
                    )
                    : null;

                if ($isCredit) {
                    // Cards only hold expenses; a statement credit is a reversed charge.
                    $creditAttributes = [
                        ...$attributes,
                        'type' => TransactionType::Expense,
                        'reversed' => $item['type'] === 'income',
                    ];
                    $number = $item['installment_number'] ?? 1;
                    $total = $item['installment_total'] ?? 1;

                    $shares
                        ? Transaction::createSplitInstallmentsForInvoice($shares, $creditAttributes, $invoice, $number, $total)
                        : Transaction::createInstallmentsForInvoice($creditAttributes, $invoice, $number, $total);
                } elseif ($shares) {
                    foreach ($shares as $share) {
                        Transaction::createPurchase([
                            ...$attributes,
                            'account_id' => $share['account_id'],
                            'amount' => $share['amount'],
                            'type' => $item['type'],
                        ]);
                    }
                } else {
                    Transaction::createPurchase([...$attributes, 'type' => $item['type']]);
                }
            }

            $statementImport->update([
                'status' => StatementImportStatus::Imported,
                'reference_month' => $invoice?->reference_month,
                'imported_at' => now(),
            ]);
        });

        $redirect = $invoice
            ? Redirect::route('finance.invoices.show', $invoice->id)
            : Redirect::route('finance.accounts.index');

        return $redirect->with('success', count($data['items']).' lançamento(s) importado(s).');
    }

    private function runExtraction(StatementImport $import): void
    {
        try {
            $contents = Storage::get($import->file_path);

            $result = (new StatementExtractor)->extract(
                pdfContents: $contents,
                filename: $import->original_filename,
                categories: Category::orderBy('name')->get(),
                kind: $import->kind,
            );

            $import->update([
                'status' => StatementImportStatus::Extracted,
                'items' => $result['items'],
                'reference_month' => $import->reference_month?->toDateString() ?? $this->alignReferenceMonth($import, $result),
                'error_message' => null,
                'extracted_at' => now(),
            ]);
        } catch (RuntimeException $exception) {
            $import->update([
                'status' => StatementImportStatus::Failed,
                'error_message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * The statement may report its closing month instead of its due month. The
     * card is the source of truth: when the extracted month or the one after
     * it is the month the card puts the statement's latest purchase in, use that.
     *
     * @param  array{reference_month: ?string, items: array<int, array<string, mixed>>}  $result
     */
    private function alignReferenceMonth(StatementImport $import, array $result): ?string
    {
        if (! $result['reference_month']) {
            return null;
        }

        $extracted = Carbon::parse($result['reference_month'].'-01');
        $card = $import->creditCard;
        $maxDate = collect($result['items'])->max('date');

        if ($card && $maxDate) {
            $expected = $card->referenceMonthFor(Carbon::parse($maxDate));

            if ($expected->isSameMonth($extracted->copy()->addMonthNoOverflow())) {
                return $expected->startOfMonth()->toDateString();
            }
        }

        return $extracted->toDateString();
    }

    private function abortIfAlreadyImported(StatementImport $statementImport): void
    {
        abort_if(
            $statementImport->status === StatementImportStatus::Imported,
            HttpResponse::HTTP_CONFLICT,
            'Esta fatura já foi importada.'
        );
    }

    /**
     * Accounts that can own an imported item: the bank's own accounts,
     * including transient (passerby) ones, so the user can attribute each
     * line to a person.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function ownerAccounts(StatementImport $import)
    {
        return Account::with('person')
            ->whereNotIn('type', [AccountType::CreditCard, AccountType::Investment])
            ->when($import->institution_id, fn ($query, $id) => $query->where('institution_id', $id))
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get()
            ->map(fn (Account $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'transient' => $account->transient,
                'person' => $account->person?->only(['id', 'name']),
            ]);
    }

    /**
     * Mark items that look like they've already been imported (same date,
     * amount and description in the target invoice / bank accounts), so the
     * review screen can warn before double-creating them.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function flagDuplicates(StatementImport $import, array $items): array
    {
        $query = Transaction::query();

        if ($import->kind === 'credit') {
            $invoiceIds = $import->creditCard?->invoices()
                ->when($import->reference_month, fn ($q, $month) => $q->whereDate('reference_month', $month))
                ->pluck('id') ?? collect();

            $query->whereIn('credit_card_invoice_id', $invoiceIds);
        } else {
            $query->whereNull('credit_card_invoice_id')
                ->whereIn('account_id', Account::where('institution_id', $import->institution_id)->select('id'));
        }

        $existing = $query
            ->get(['date', 'amount', 'description'])
            ->map(fn ($t) => mb_strtolower($t->date->toDateString().'|'.$t->amount.'|'.trim($t->description)))
            ->flip();

        $installments = $import->kind === 'credit' && $import->reference_month
            ? Transaction::query()
                ->with(['account:id,name', 'creditCardInvoice:id,reference_month'])
                // The installment may sit on a neighbouring invoice when the
                // bank and the system disagree on which month it belongs to.
                ->whereIn('credit_card_invoice_id', $import->creditCard?->invoices()
                    ->whereBetween('reference_month', [
                        $import->reference_month->copy()->subMonthNoOverflow()->startOfMonth(),
                        $import->reference_month->copy()->addMonthNoOverflow()->startOfMonth(),
                    ])->select('id') ?? [])
                ->whereNotNull('installment_total')
                ->get()
            : collect();

        $matcher = new InstallmentMatcher;
        $units = $matcher->units($installments);
        $matches = $matcher->match($units, $items, $import->reference_month?->format('Y-m'));

        return array_map(function (array $item, int $index) use ($existing, $matches, $units) {
            $key = mb_strtolower($item['statement_date'].'|'.$item['amount'].'|'.$item['description']);
            $match = $matches[$index] ?? null;
            $item['existing_transaction_id'] = $match['id'] ?? null;
            $item['installment_candidates'] = $units
                ->filter(fn ($u) => (int) $u['installment_total'] === (int) ($item['installment_total'] ?? 0))
                ->values()
                ->all();
            $item['possible_duplicate'] = ! $match && $existing->has($key);

            return $item;
        }, $items, array_keys($items));
    }
}
