<?php

namespace App\Http\Requests\Finance;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStatementImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'reference_month' => ['nullable', 'date_format:Y-m'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.account_ids' => [
                'required_without:items.*.existing_transaction_ids', 'nullable', 'array', 'min:1', 'max:10',
                fn (string $attribute, mixed $value, \Closure $fail) => is_array($value) && count($value) !== count(array_unique($value))
                    ? $fail('O mesmo dono foi escolhido mais de uma vez.')
                    : null,
            ],
            'items.*.account_ids.*' => [Rule::exists('accounts', 'id')->where('user_id', $userId)],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.date' => ['required', 'date'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01'],
            'items.*.type' => ['required', Rule::in(['income', 'expense'])],
            'items.*.transfer_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('user_id', $userId)],
            'items.*.category_id' => ['nullable', Rule::exists('categories', 'id')->where('user_id', $userId)],
            'items.*.existing_transaction_ids' => ['nullable', 'array'],
            'items.*.existing_transaction_ids.*' => [Rule::exists('transactions', 'id')->where('user_id', $userId)],
            'items.*.installment_number' => ['nullable', 'integer', 'min:1'],
            'items.*.installment_total' => ['nullable', 'integer', 'between:1,48'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference_month.date_format' => 'O mês da fatura é inválido.',
            'items.required' => 'Não há lançamentos para importar.',
            'items.*.account_ids.required_without' => 'Escolha o dono do lançamento.',
            'items.*.account_ids.min' => 'Escolha o dono do lançamento.',
            'items.*.account_ids.max' => 'Há donos demais neste lançamento.',
            'items.*.account_ids.*.exists' => 'O dono escolhido não existe.',
            'items.*.description.required' => 'Informe a descrição.',
            'items.*.description.max' => 'A descrição é longa demais.',
            'items.*.date.required' => 'Informe a data.',
            'items.*.date.date' => 'A data é inválida.',
            'items.*.amount.required' => 'Informe o valor.',
            'items.*.amount.numeric' => 'O valor é inválido.',
            'items.*.amount.min' => 'O valor deve ser maior que zero.',
            'items.*.type.required' => 'Informe o tipo do lançamento.',
            'items.*.type.in' => 'O tipo do lançamento é inválido.',
            'items.*.category_id.exists' => 'A categoria escolhida não existe.',
            'items.*.existing_transaction_ids.*.exists' => 'A parcela vinculada não existe mais.',
            'items.*.installment_number.*' => 'O número da parcela é inválido.',
            'items.*.installment_total.*' => 'O total de parcelas é inválido.',
        ];
    }
}
