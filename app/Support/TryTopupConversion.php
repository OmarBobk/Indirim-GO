<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigRational;
use LogicException;

final class TryTopupConversion
{
    /**
     * The carry is an exact fraction of one USD cent, not TRY revalued at the next rate.
     *
     * @return array{base: string, credit: string, remainder: ?string}
     */
    public static function settle(string $try, string $tryPerUsd, ?string $carry): array
    {
        $previous = BigRational::of($carry ?? '0');
        if ($previous->isNegative() || $previous->isGreaterThanOrEqualTo(1)) {
            throw new LogicException('Top-up FX remainder is outside one USD cent.');
        }

        $newCents = BigRational::of($try)->multipliedBy(100)->dividedBy($tryPerUsd)->simplified();
        $total = $newCents->plus($previous);
        $whole = $total->quotient();
        $remaining = $total->minus($whole)->simplified();

        return [
            'base' => bcdiv((string) $newCents->quotient(), '100', 2),
            'credit' => bcdiv((string) $whole, '100', 2),
            'remainder' => $remaining->isZero() ? null : (string) $remaining,
        ];
    }
}
