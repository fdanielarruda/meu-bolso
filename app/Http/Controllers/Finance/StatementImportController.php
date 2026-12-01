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
use App\Models\Transfer;
use Illuminate\Http\Request;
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
            'inProgress' => StatementImport::with(['institution:id,name', 'creditCard:id,name'])
                ->where('status', '!=', StatementImportStatus::Imported)
                ->latest()
                ->get()
                ->map(fn (StatementImport $import) => [
                    'id' => $import->id,
                    'filename' => $import->original_filename,
                    'status' => $import->status->value,
                    'status_label' => $import->status->label(),
                    'institution' => $import->institution?->name,
                    'card' => $import->creditCard?->name,
                    'kind' => $import->kind,
                    'items_count' => count($import->items ?? []),
                    'has_draft' => $import->draft !== null,
                    'created_at' => $import->created_at->toIso8601String(),
                ]),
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
            'draft' => $isReviewable ? $statementImport->draft : null,
            'owners' => $owners,
            'transferAccounts' => $statementImport->kind === 'credit' ? [] : Account::with(['institution:id,name', 'person:id,name'])
                ->where('type', '!=', AccountType::CreditCard)
                ->whereNull('archived_at')
                ->orderBy('name')
                ->get()->map(fn (Account $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'institution' => $a->institution?->only(['id', 'name']),
                    'person' => $a->person?->only(['id', 'name']),
                    'balance' => $a->balance(),
                ]),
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

    /**
     * Keep the review work in progress (edited rows, order, reference month)
     * so a reload doesn't lose it. Nothing is created from a draft.
     */
    public function saveDraft(Request $request, StatementImport $statementImport): \Illuminate\Http\JsonResponse
    {
        $this->abortIfAlreadyImported($statementImport);

        $data = $request->validate([
            'rows' => ['present', 'array', 'max:2000'],
            'deleted' => ['nullable', 'array', 'max:2000'],
            'order' => ['nullable', 'array', 'max:2000'],
            'reference_month' => ['nullable', 'string', 'max:7'],
        ]);

        $statementImport->update(['draft' => $data]);

        return response()->json(['saved_at' => now()->toIso8601String()]);
    }

    /**
     * Suggest categories from the descriptions as currently edited on the
     * review screen. Returns category ids keyed by the row's position in the
     * request; nothing is saved.
     */
    public function categorize(Request $request, StatementImport $statementImport): \Illuminate\Http\JsonResponse
    {
        $this->abortIfAlreadyImported($statementImport);

        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.description' => ['required', 'string', 'max:255'],
            'rows.*.type' => ['required', 'in:income,expense'],
            'rows.*.amount' => ['required', 'numeric'],
            'rows.*.date' => ['required', 'date'],
        ]);

        $transactions = collect($data['rows'])->values()->map(function (array $row, int $position) {
            $transaction = new Transaction([
                'description' => $row['description'],
                'type' => $row['type'],
                'amount' => $row['amount'],
                'date' => $row['date'],
            ]);
            $transaction->id = $position;

            return $transaction;
        });

        try {
            $suggestions = (new \App\Services\TransactionClassification\TransactionClassifier)
                ->classify($transactions, Category::orderBy('name')->get());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'categories' => collect($suggestions)->pluck('category_id', 'transaction_id'),
        ]);
    }

    /**
     * Discard an import that was never confirmed, along with its stored file.
     * Imported ones are kept: they back the transactions they created.
     */
    public function destroy(StatementImport $statementImport): RedirectResponse
    {
        $this->abortIfAlreadyImported($statementImport);

        if ($statementImport->file_path) {
            Storage::delete($statementImport->file_path);
        }

        $statementImport->delete();

        return Redirect::route('finance.statement-imports.create');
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

                        $newAmount = number_format($amount, 2, '.', '');

                        // The charged value is the new price: the installments
                        // still to come in this plan follow it.
                        if ($share->installment_group_id && $share->installment_number) {
                            Transaction::where('user_id', $userId)
                                ->where('installment_group_id', $share->installment_group_id)
                                ->where('installment_number', '>', $share->installment_number)
                                ->update(['amount' => $newAmount]);
                        }

                        $share->update([
                            'date' => $item['date'],
                            'amount' => $newAmount,
                            // The statement decides which invoice the installment belongs to.
                            ...($invoice ? ['credit_card_invoice_id' => $invoice->id] : []),
                        ]);
                    }

                    continue;
                }

                if (! $isCredit && ! empty($item['transfer_account_id'])) {
                    $ownerId = $item['account_ids'][0];
                    $otherId = (int) $item['transfer_account_id'];
                    abort_if($otherId === (int) $ownerId, HttpResponse::HTTP_UNPROCESSABLE_ENTITY, 'A transferência precisa ser entre contas diferentes.');
                    $outgoing = $item['type'] === 'expense';

                    Transfer::createBetween([
                        'user_id' => $userId,
                        'from_account_id' => $outgoing ? $ownerId : $otherId,
                        'to_account_id' => $outgoing ? $otherId : $ownerId,
                        'amount' => $item['amount'],
                        'date' => $item['date'],
                        'description' => $item['description'],
                        'is_movement_only' => true,
                    ]);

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

            $result['items'] = $this->flagSuspectInstallments($result['items'], $contents, $import->original_filename);

            $import->update([
                'status' => StatementImportStatus::Extracted,
                'items' => $result['items'],
                // A fresh reading replaces any saved review work.
                'draft' => null,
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
     * The AI can misread an installment (e.g. "03/03" read as "03/10"). When the
     * document text is available, flag items whose "n/total" doesn't appear in it.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function flagSuspectInstallments(array $items, string $contents, string $filename): array
    {
        $text = (new StatementExtractor)->documentText($contents, $filename);

        if ($text === null) {
            return $items;
        }

        return array_map(function (array $item) use ($text) {
            // Brazilian formats: 1.056,30 or 1056,30.
            $amount = (float) $item['amount'];
            $item['amount_suspect'] = ! str_contains($text, number_format($amount, 2, ',', '.'))
                && ! str_contains($text, number_format($amount, 2, ',', ''))
                && ! str_contains($text, number_format($amount, 2, '.', ''));

            if (! empty($item['installment_total'])) {
                $pattern = '/(?<!\d)0*'.(int) $item['installment_number'].'\s*\/\s*0*'.(int) $item['installment_total'].'(?!\d)/';
                $item['installment_suspect'] = ! preg_match($pattern, $text);
            }

            return $item;
        }, $items);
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
                'balance' => $account->balance(),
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
                // Only the invoice chosen for this import: its installments are the ones to link.
                ->whereIn('credit_card_invoice_id', $import->creditCard?->invoices()
                    ->whereDate('reference_month', $import->reference_month)
                    ->select('id') ?? [])
                ->where(fn ($q) => $q->whereNotNull('installment_total')->orWhere('is_recurring', true))
                ->get()
            : collect();

        $matcher = new InstallmentMatcher;
        $units = $matcher->units($installments);
        $matches = $matcher->match($units, $items, $import->reference_month?->format('Y-m'));

        // Transactions already registered on this bank's accounts, to flag a line
        // that may be the same movement (same amount, within 3 days).
        $transfers = $import->kind === 'credit' || ! $items
            ? collect()
            : Transaction::query()
                ->with(['account:id,name', 'transfer.fromAccount:id,name', 'transfer.toAccount:id,name'])
                ->whereNull('credit_card_invoice_id')
                ->whereIn('account_id', Account::where('institution_id', $import->institution_id)->select('id'))
                ->whereBetween('date', [
                    Carbon::parse(min(array_column($items, 'statement_date')))->subDays(3)->toDateString(),
                    Carbon::parse(max(array_column($items, 'statement_date')))->addDays(3)->toDateString(),
                ])
                ->get();

        return array_map(function (array $item, int $index) use ($existing, $matches, $units, $transfers) {
            $item['transfer_matches'] = $transfers
                ->filter(fn ($t) => abs((float) $t->amount - (float) $item['amount']) < 0.005
                    && abs($t->date->diffInDays(Carbon::parse($item['statement_date']), false)) <= 3)
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'date' => $t->date->toDateString(),
                    'amount' => $t->amount,
                    'description' => $t->description,
                    'type' => $t->type->value ?? $t->type,
                    'account' => $t->account?->name,
                    'from' => $t->transfer?->fromAccount?->name,
                    'to' => $t->transfer?->toAccount?->name,
                ])
                ->values()
                ->all();

            $key = mb_strtolower($item['statement_date'].'|'.$item['amount'].'|'.$item['description']);
            $match = $matches[$index] ?? null;
            $item['existing_transaction_id'] = $match['id'] ?? null;
            $hasInstallment = ! empty($item['installment_total']) && ! empty($item['installment_number']);
            $item['installment_candidates'] = $units
                ->filter(fn ($u) => ($u['is_recurring'] ?? false)
                    || ($hasInstallment && (
                        (int) $u['installment_total'] === (int) $item['installment_total']
                        || (int) $u['installment_number'] === (int) $item['installment_number']
                        || abs((float) $u['amount'] - (float) $item['amount']) < 0.005)))
                ->values()
                ->all();
            $item['possible_duplicate'] = ! $match && $existing->has($key);

            return $item;
        }, $items, array_keys($items));
    }
}
