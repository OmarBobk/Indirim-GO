<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\PaymentFailedNotification;
use App\Support\RetailTryPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CheckoutFromPayload
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $meta
     */
    public function handle(User $user, array $items, array $meta = [], bool $useTransaction = true): CheckoutResult
    {
        return $this->checkout($user, $items, $meta, $useTransaction);
    }

    /** Internal pilot entry point; do not expose before currency-aware storefront review. */
    public function handleRetailTry(User $user, array $items, string $amount, string $rate, string $attemptKey): CheckoutResult
    {
        RetailTryPayment::authorize($user);
        if (! preg_match('/^[a-zA-Z0-9_-]{16,128}$/D', $attemptKey)) {
            throw ValidationException::withMessages(['wallet' => __('wallet_settlement.try_quote_changed')]);
        }

        return $this->checkout($user, $items, [], true, [
            'amount' => $amount,
            'rate' => $rate,
            'attempt' => hash('sha256', $attemptKey),
        ]);
    }

    private function checkout(User $user, array $items, array $meta, bool $useTransaction, ?array $try = null): CheckoutResult
    {
        unset($meta['retail_try_checkout']);

        if ($items === [] || array_is_list($items) === false) {
            throw ValidationException::withMessages([
                'items' => 'Cart payload is empty.',
            ]);
        }

        $wallet = $try === null ? Wallet::forUser($user) : Wallet::forRetailTry($user);
        $cartHash = $this->cartHash($items, $meta);

        $operation = function () use ($user, $wallet, $items, $meta, $cartHash, $try): CheckoutResult {
            $lockedWallet = Wallet::query()
                ->whereKey($wallet->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingOrder = $try === null
                ? $this->findReusableOrder($user, $cartHash)
                : Order::query()->where('user_id', $user->id)
                    ->where('meta->retail_try_checkout->attempt', $try['attempt'])->first();

            if ($try !== null && $existingOrder !== null && (
                data_get($existingOrder->meta, 'retail_try_checkout.amount') !== $try['amount']
                || data_get($existingOrder->meta, 'retail_try_checkout.rate') !== $try['rate']
                || data_get($existingOrder->meta, 'cart_hash') !== $cartHash
            )) {
                throw ValidationException::withMessages(['wallet' => __('wallet_settlement.try_quote_changed')]);
            }

            if ($existingOrder !== null) {
                if ($existingOrder->status === OrderStatus::Paid || $try !== null) {
                    return new CheckoutResult($existingOrder, true);
                }

                $paidOrder = app(PayOrderWithWallet::class)->handle($existingOrder, $lockedWallet, false);

                return new CheckoutResult($paidOrder, true);
            }

            $metaForCreate = array_merge($meta, ['cart_hash' => $cartHash]);
            if ($try !== null) {
                $metaForCreate['retail_try_checkout'] = $try;
            }
            $referralPayload = $this->referralPayloadFromCookie($user)
                ?? $this->referralPayloadFromReferredByUser($user);
            if ($referralPayload !== null) {
                $metaForCreate['referral'] = $referralPayload;
            }

            $order = app(CreateOrderFromCartPayload::class)->handle(
                $user,
                $items,
                $metaForCreate,
                false
            );

            $pay = app(PayOrderWithWallet::class);
            $paidOrder = $try === null
                ? $pay->handle($order, $lockedWallet, false)
                : $pay->handleRetailTry($order, $lockedWallet, $try['amount'], $try['rate']);

            return new CheckoutResult($paidOrder, false);
        };

        try {
            return $useTransaction
                ? DB::transaction($operation)
                : $operation();
        } catch (ValidationException $e) {
            if (Schema::hasTable('activity_log')) {
                activity()
                    ->inLog('orders')
                    ->event('payment.failed')
                    ->performedOn($user)
                    ->causedBy($user)
                    ->withProperties([
                        'user_id' => $user->id,
                        'reason' => $e->getMessage(),
                    ])
                    ->log('Payment failed');
            }
            $user->notify(PaymentFailedNotification::forUser($user, $e->getMessage(), null));
            throw $e;
        }
    }

    private function findReusableOrder(User $user, string $cartHash): ?Order
    {
        $idempotencyMinutes = max(1, (int) config('billing.checkout_paid_idempotency_minutes', 5));
        $paidCutoff = now()->subMinutes($idempotencyMinutes);

        return Order::query()
            ->where('user_id', $user->id)
            ->whereNull('meta->retail_try_checkout')
            ->where(function ($query) use ($paidCutoff): void {
                $query->where('status', OrderStatus::PendingPayment)
                    ->orWhere(function ($query) use ($paidCutoff): void {
                        $query->where('status', OrderStatus::Paid)
                            ->where('paid_at', '>=', $paidCutoff);
                    });
            })
            ->latest('id')
            ->get()
            ->first(fn (Order $order) => data_get($order->meta, 'cart_hash') === $cartHash);
    }

    /**
     * Server-side referral from cookie (never trust client meta). Cookie wins when present.
     *
     * @return array{code: string, salesperson_id: int}|null
     */
    private function referralPayloadFromCookie(User $buyer): ?array
    {
        $cookieName = (string) config('referral.cookie_name', 'karman_ref');
        $raw = request()->cookie($cookieName);

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $code = strtoupper(trim($raw));

        if ($code === '' || strlen($code) > 16) {
            return null;
        }

        $referrer = User::findByReferralCode($code);

        if ($referrer === null) {
            return null;
        }

        if ($referrer->id === $buyer->id) {
            return null;
        }

        return [
            'code' => $code,
            'salesperson_id' => $referrer->id,
        ];
    }

    /**
     * When the buyer has no referral cookie, attribute to their permanent referrer (e.g. salesperson-created account).
     * Only users who may earn referral commissions (`view_referrals`) are used.
     *
     * @return array{code: string, salesperson_id: int}|null
     */
    private function referralPayloadFromReferredByUser(User $buyer): ?array
    {
        $referrerId = $buyer->referred_by_user_id;
        if ($referrerId === null || (int) $referrerId <= 0) {
            return null;
        }

        $referrer = User::query()->select(['id', 'referral_code'])->find((int) $referrerId);
        if ($referrer === null || (int) $referrer->id === (int) $buyer->id) {
            return null;
        }

        if (! $referrer->can('view_referrals')) {
            return null;
        }

        $code = strtoupper(trim((string) $referrer->referral_code));
        if ($code === '' || strlen($code) > 16) {
            return null;
        }

        return [
            'code' => $code,
            'salesperson_id' => (int) $referrer->id,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $meta
     */
    private function cartHash(array $items, array $meta = []): string
    {
        $normalized = collect($items)
            ->filter(fn (mixed $item) => is_array($item))
            ->map(function (array $item): array {
                return [
                    'product_id' => $item['product_id'] ?? $item['id'] ?? null,
                    'package_id' => $item['package_id'] ?? null,
                    'quantity' => $item['quantity'] ?? null,
                    'requested_amount' => $item['requested_amount'] ?? null,
                    'requirements' => $item['requirements'] ?? $item['requirements_payload'] ?? null,
                ];
            })
            ->sortBy(fn (array $item) => [$item['product_id'], $item['package_id']])
            ->values()
            ->all();

        // Distinct mobile Idempotency-Keys must not silently coalesce through the
        // short-lived web paid-order reuse window. Only the key hash is included —
        // never the raw Idempotency-Key.
        if (($meta['source'] ?? null) === 'mobile_api') {
            $attemptKeyHash = $meta['mobile_attempt_key_hash'] ?? null;
            if (! is_string($attemptKeyHash) || $attemptKeyHash === '' || strlen($attemptKeyHash) !== 64) {
                throw ValidationException::withMessages([
                    'items' => 'Mobile checkout attempt identity is required.',
                ]);
            }

            $normalized = [
                'mobile_attempt_key_hash' => $attemptKeyHash,
                'items' => $normalized,
            ];
        }

        return hash('sha256', json_encode($normalized));
    }
}
