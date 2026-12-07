<?php

namespace App\Http\Requests;

use App\Support\PaymentChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The PaymentRequest shape from docs/openapi.yaml.
 *
 * `channelCode` is one of the four official channels (BR-T1-029). `useDeposit` is required
 * by the contract but has no ledger behind it yet, so it is accepted and the payment
 * records `depositUsed` as 0 rather than inventing a balance.
 */
class PaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:payments.record`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'billId' => ['required', 'string', 'max:64'],
            'channelCode' => ['required', 'string', Rule::in(PaymentChannel::codes())],
            'voucherCode' => ['nullable', 'string', 'max:64'],
            'useDeposit' => ['required', 'boolean'],
        ];
    }
}
