<?php

namespace App\Http\Requests\Wallet;

use Illuminate\Foundation\Http\FormRequest;

class DepositRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:100', 'max:1000000000'], // R$ 1.00 to R$ 10,000,000.00
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'O valor do depósito é obrigatório',
            'amount.integer' => 'O valor deve ser um número inteiro em centavos',
            'amount.min' => 'O valor mínimo é R$ 1,00',
            'amount.max' => 'O valor máximo é R$ 10.000.000,00',
            'description.max' => 'A descrição deve ter no máximo 255 caracteres',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'amount' => 'valor',
            'description' => 'descrição',
        ];
    }
}