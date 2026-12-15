<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Orders\CheckoutFromPayload;
use App\Actions\Orders\CheckoutResult;
use App\Domain\Pricing\PricingEngine;
use App\Enums\ProductAmountMode;
use App\Models\Package;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Models\WebsiteSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RetailTryPilot
{
    public static function allows(?User $user): bool
    {
        return $user !== null
            && $user->is_active
            && $user->blocked_at === null
            && $user->hasVerifiedEmail()
            && config('retail_try_pilot.enabled') === true
            && (int) config('retail_try_pilot.user_id') === (int) $user->id
            && (int) config('retail_try_pilot.product_id') > 0
            && (int) config('retail_try_pilot.payment_method_id') > 0
            && $user->hasRole('customer')
            && ! $user->hasAnyRole(['admin', 'supervisor', 'salesperson']);
    }

    public static function authorize(?User $user): void
    {
        abort_unless(self::allows($user), 404);
    }

    public static function paymentMethod(): PaymentMethod
    {
        $method = PaymentMethod::query()->active()->find((int) config('retail_try_pilot.payment_method_id'));
        if ($method === null) {
            self::unavailable();
        }

        return $method;
    }

    public static function product(bool $lock = false): Product
    {
        $query = Product::query()->where('is_active', true);
        $product = ($lock ? $query->lockForUpdate() : $query)->find((int) config('retail_try_pilot.product_id'));
        if ($product === null || ($product->amount_mode ?? ProductAmountMode::Fixed) !== ProductAmountMode::Fixed) {
            self::unavailable();
        }

        $packages = Package::query()->where('is_active', true)->where('fulfillment_provider', 'manual');
        $package = ($lock ? $packages->lockForUpdate() : $packages)->find($product->package_id);
        if ($package === null || $package->requirements()->exists()) {
            self::unavailable();
        }

        $product->setRelation('package', $package);

        return $product;
    }

    /** @return array{product_id: int, quantity: int, amount: string, rate: string} */
    public static function quote(User $user, int $quantity): array
    {
        self::authorize($user);
        $product = self::product();
        $rate = WebsiteSetting::instance()->fresh()?->usd_try_rate;
        if ($quantity < 1 || $quantity > 10
            || ! is_string($rate) || bccomp($rate, '0', 6) <= 0
            || ! LedgerMoney::equals((string) config('billing.checkout_fee_fixed', '0'), '0.00')
            || config('billing.currency', 'USD') !== 'USD') {
            self::unavailable();
        }

        $usd = number_format(app(PricingEngine::class)->quote($product, $quantity, null, $user)->finalTotal, 2, '.', '');
        $amount = bcadd(bcmul($usd, $rate, 8), '0.005', 2);
        if (! preg_match('/^\d{1,8}\.\d{2}$/D', $amount) || bccomp($amount, '0', 2) <= 0) {
            self::unavailable();
        }

        return ['product_id' => $product->id, 'quantity' => $quantity, 'amount' => $amount, 'rate' => $rate];
    }

    public static function pay(User $user, array $quote, string $attempt): CheckoutResult
    {
        self::authorize($user);

        return DB::transaction(function () use ($user, $quote, $attempt): CheckoutResult {
            $product = self::product(lock: true);
            if ($product->id !== $quote['product_id']) {
                self::unavailable();
            }

            return app(CheckoutFromPayload::class)->handleRetailTry($user, [[
                'id' => $product->id,
                'package_id' => $product->package_id,
                'quantity' => $quote['quantity'],
            ]], $quote['amount'], $quote['rate'], $attempt);
        }, 3);
    }

    private static function unavailable(): never
    {
        throw ValidationException::withMessages(['pilot' => __('wallet_settlement.pilot_unavailable')]);
    }
}
