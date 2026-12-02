<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Comma-separated query filters, per contract §6.17.
 *
 * More than one value for the same filter arrives as `?semester=3,5`. The helpers
 * split on the comma, trim each entry, and drop empty ones, so `?semester=3,` means
 * the same as `?semester=3`. A list that ends up empty, or a value outside its
 * range, answers 422 with the parameter named — the caller must never receive an
 * unfiltered page that looks like a filtered one.
 */
final class QueryFilter
{
    /**
     * A filter that carries ids: one id, or several separated by commas.
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>|null
     */
    public static function ids(array $filters, string $key): ?array
    {
        if (! isset($filters[$key])) {
            return null;
        }

        $values = array_values(array_filter(
            array_map('trim', explode(',', (string) $filters[$key])),
            fn (string $value) => $value !== '',
        ));

        if ($values === []) {
            throw ValidationException::withMessages([
                $key => ["Parameter {$key} tidak boleh kosong."],
            ]);
        }

        return $values;
    }

    /**
     * A filter that carries names from one fixed set, separated by commas.
     *
     * The contract writes the values in upper case (`AKTIF`, `NON_AKTIF`), while the
     * campus tables hand them in lower case, so the comparison ignores case and the
     * list comes back canonicalised.
     *
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $allowed
     * @return list<string>|null
     */
    public static function enums(array $filters, string $key, array $allowed): ?array
    {
        $values = self::ids($filters, $key);

        if ($values === null) {
            return null;
        }

        $canonical = [];

        foreach ($values as $value) {
            $upper = strtoupper($value);

            if (! in_array($upper, $allowed, true)) {
                throw ValidationException::withMessages([
                    $key => ["Parameter {$key} berisi salah satu dari: ".implode(', ', $allowed).', dipisah koma bila lebih dari satu.'],
                ]);
            }

            $canonical[] = $upper;
        }

        return $canonical;
    }

    /**
     * A filter that carries whole numbers inside one range, separated by commas.
     *
     * The contract wants a 422 for a value outside the range, so the list is
     * checked value by value instead of being handed to the query as it came in.
     *
     * @param  array<string, mixed>  $filters
     * @return list<int>|null
     */
    public static function numbers(array $filters, string $key, int $min, int $max): ?array
    {
        $values = self::ids($filters, $key);

        if ($values === null) {
            return null;
        }

        $numbers = [];

        foreach ($values as $value) {
            if (! ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
                throw ValidationException::withMessages([
                    $key => ["Parameter {$key} berisi nilai {$min} sampai {$max}, dipisah koma bila lebih dari satu."],
                ]);
            }

            $numbers[] = (int) $value;
        }

        return $numbers;
    }
}
