<?php

declare(strict_types=1);

namespace App\Actions\Topups;

use App\Enums\CustomerActivityInvalidationReason;
use App\Enums\CustomerFinancialInvalidationReason;
use App\Enums\TopupRequestStatus;
use App\Events\TopupRequestsChanged;
use App\Models\TopupProof;
use App\Models\TopupRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WebsiteSetting;
use App\Notifications\TopupRequestedNotification;
use App\Services\NotificationRecipientService;
use App\Support\CustomerActivityBroadcaster;
use App\Support\CustomerFinancialBroadcaster;
use App\Support\LedgerMoney;
use App\Support\TryTopupConversion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SubmitCustomerTopupRequest
{
    public function __construct(
        private readonly CreateTopupRequestAction $createTopupRequest,
    ) {}

    public function handle(
        User $user,
        string|float|int $enteredAmount,
        int $paymentMethodId,
        bool $attachProof,
        ?UploadedFile $proofFile = null,
        ?string $inputCurrency = null,
    ): TopupRequest {
        return DB::transaction(function () use ($user, $enteredAmount, $paymentMethodId, $attachProof, $proofFile, $inputCurrency): TopupRequest {
            $wallet = Wallet::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($wallet === null) {
                $wallet = Wallet::forUser($user);
                $wallet = Wallet::query()
                    ->whereKey($wallet->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $hasPending = TopupRequest::query()
                ->where('user_id', $user->id)
                ->where('status', TopupRequestStatus::Pending)
                ->lockForUpdate()
                ->exists();

            if ($hasPending) {
                throw ValidationException::withMessages([
                    'topupAmount' => __('messages.topup_request_pending'),
                ]);
            }

            [$requestAmount, $normalizedEntered, $enteredCurrency, $fxRate] = $this->normalizeAmountForWalletCurrency(
                $enteredAmount,
                $user,
                $wallet,
                $inputCurrency,
            );

            $topupRequest = $this->createTopupRequest->handle([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'payment_method_id' => $paymentMethodId,
                'amount' => $requestAmount,
                'currency' => $wallet->currency,
                'status' => TopupRequestStatus::Pending,
                'entered_amount' => $normalizedEntered,
                'entered_currency' => $enteredCurrency,
                'fx_try_per_usd' => $fxRate,
            ]);

            if ($attachProof && $proofFile !== null) {
                $this->storeProof($topupRequest, $proofFile);
            }

            activity()
                ->inLog('payments')
                ->event('topup.requested')
                ->performedOn($topupRequest)
                ->causedBy($user)
                ->withProperties([
                    'topup_request_id' => $topupRequest->id,
                    'wallet_id' => $wallet->id,
                    'user_id' => $user->id,
                    'amount' => $topupRequest->amount,
                    'currency' => $wallet->currency,
                    'payment_method_id' => $topupRequest->payment_method_id,
                    'payment_method' => $topupRequest->paymentMethod?->name,
                ])
                ->log('Topup requested');

            CustomerActivityBroadcaster::dispatch(
                (int) $user->id,
                CustomerActivityInvalidationReason::TopupStateChanged,
            );
            CustomerFinancialBroadcaster::dispatch(
                (int) $user->id,
                CustomerFinancialInvalidationReason::TopupStateChanged,
            );

            $topupRequestId = $topupRequest->id;

            DB::afterCommit(function () use ($topupRequestId): void {
                $request = TopupRequest::query()->find($topupRequestId);

                if ($request === null) {
                    return;
                }

                event(new TopupRequestsChanged($request->id, 'created'));

                $notification = TopupRequestedNotification::fromTopupRequest($request);
                app(NotificationRecipientService::class)
                    ->adminUsers()
                    ->each(fn ($admin) => $admin->notify($notification));
            });

            return $topupRequest->refresh();
        });
    }

    private function storeProof(TopupRequest $topupRequest, UploadedFile $proofFile): void
    {
        $ext = $proofFile->getClientOriginalExtension() ?: $proofFile->guessExtension() ?? 'bin';
        $filename = Str::uuid()->toString().'.'.$ext;
        $dir = 'topups/proofs/'.$topupRequest->id;

        $path = $proofFile->storeAs($dir, $filename, 'local');

        if ($path === false) {
            throw new RuntimeException('Failed to store top-up proof file.');
        }

        TopupProof::create([
            'topup_request_id' => $topupRequest->id,
            'file_path' => $path,
            'file_original_name' => $proofFile->getClientOriginalName(),
            'mime_type' => $proofFile->getMimeType(),
            'size_bytes' => $proofFile->getSize(),
        ]);
    }

    /**
     * @return array{string, string, string, ?string} Wallet amount, entered amount, entered currency, locked FX rate
     */
    private function normalizeAmountForWalletCurrency(
        string|float|int $enteredAmount,
        User $user,
        Wallet $wallet,
        ?string $inputCurrency,
    ): array {
        $normalizedEntered = LedgerMoney::normalizePositive((string) $enteredAmount);
        $explicit = $inputCurrency !== null && trim($inputCurrency) !== '';
        $enteredCurrency = $explicit
            ? strtoupper(trim($inputCurrency))
            : strtoupper((string) ($user->preferred_currency ?: $wallet->currency));

        if (! in_array($enteredCurrency, ['USD', 'TRY'], true)) {
            $enteredCurrency = strtoupper((string) ($wallet->currency ?: 'USD'));
        }

        $shouldConvertTry = $enteredCurrency === 'TRY'
            && strtoupper((string) $wallet->currency) === 'USD';

        if ($shouldConvertTry) {
            $rate = WebsiteSetting::instance()->usd_try_rate;
            if ($rate === null || bccomp($rate, '0', 6) !== 1) {
                throw ValidationException::withMessages([
                    'currency' => __('messages.mobile_api.topup_conversion_unavailable'),
                ]);
            }

            if (preg_match('/\.\d{2}\d*[1-9]/', trim((string) $enteredAmount)) === 1) {
                throw ValidationException::withMessages(['amount' => __('messages.topup_fx_minor_units')]);
            }

            $conversion = TryTopupConversion::settle($normalizedEntered, $rate, $wallet->topup_fx_remainder);
            if ($conversion['base'] === '0.00') {
                throw ValidationException::withMessages(['amount' => __('messages.topup_fx_too_small')]);
            }

            return [LedgerMoney::normalizePositive($conversion['credit']), $normalizedEntered, 'TRY', $rate];
        }

        return [$normalizedEntered, $normalizedEntered, $enteredCurrency, null];
    }
}
