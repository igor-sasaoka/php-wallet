<?php

namespace App\Http\Requests\Wallet;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TransferRequest extends FormRequest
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
            'recipient_account' => ['required', 'string', 'exists:accounts,account_number'],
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
            'recipient_account.required' => 'A conta de destino é obrigatória',
            'recipient_account.exists' => 'A conta de destino não existe',
            'amount.required' => 'O valor da transferência é obrigatório',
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
            'recipient_account' => 'conta de destino',
            'amount' => 'valor',
            'description' => 'descrição',
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @param  \Illuminate\Validation\Validator  $validator
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Check if user is trying to transfer to their own account
            $recipientAccount = Account::where('account_number', $this->recipient_account)->first();
            
            if ($recipientAccount && $recipientAccount->user_id === $this->user()->id) {
                $validator->errors()->add(
                    'recipient_account',
                    'Não é possível transferir para sua própria conta'
                );
            }

            // Check if user has sufficient balance
            $userAccount = $this->user()->account;
            if ($userAccount && $userAccount->balance < $this->amount) {
                $validator->errors()->add(
                    'amount',
                    'Saldo insuficiente para esta transferência'
                );
            }
        });
    }
}