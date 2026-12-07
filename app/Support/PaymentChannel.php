<?php

namespace App\Support;

/**
 * The four official payment channels (BR-T1-029, contract 6.2).
 *
 * The contract fixes the catalogue: BNI, Tokopedia/OVO, Shopee, and Cicilan Terjangkau,
 * with "Cicilan Terjangkau" the one that carries installments. The ERD keeps no table for
 * these rows (T22/T23 are bills and payments only), so the list lives in code — it is
 * reference data, not something an administrator edits.
 *
 * The names are the ones the contract example prints, so `GET /payment-channels` answers
 * them verbatim.
 */
final class PaymentChannel
{
    /**
     * @var list<array{code: string, name: string, installment: bool}>
     */
    private const CHANNELS = [
        ['code' => 'BNI', 'name' => 'Bank BNI', 'installment' => false],
        ['code' => 'TOKOPEDIA_OVO', 'name' => 'Tokopedia / OVO', 'installment' => false],
        ['code' => 'SHOPEE', 'name' => 'Shopee', 'installment' => false],
        ['code' => 'INSTALLMENT', 'name' => 'Cicilan Terjangkau', 'installment' => true],
    ];

    /**
     * The channel codes, as the validator and the filter need them.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_column(self::CHANNELS, 'code');
    }

    /**
     * Whether a code is one of the four.
     */
    public static function isKnown(string $code): bool
    {
        return in_array($code, self::codes(), true);
    }

    /**
     * The catalogue in the contract's PaymentChannel shape.
     *
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        return array_map(
            fn (array $channel) => [
                'channelCode' => $channel['code'],
                'channelName' => $channel['name'],
                'installment' => $channel['installment'],
            ],
            self::CHANNELS,
        );
    }
}
