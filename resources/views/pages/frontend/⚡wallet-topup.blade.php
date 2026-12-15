<?php

use App\Actions\Topups\SubmitCustomerTopupRequest;
use App\Enums\TopupRequestStatus;
use App\Models\PaymentMethod;
use App\Models\TopupRequest;
use App\Models\WebsiteSetting;
use App\Support\PurchaseResumeIntent;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Masmerise\Toaster\Toastable;

new #[Layout('layouts::frontend')] class extends Component
{
    use Toastable;
    use WithFileUploads;

    #[Url(as: 'amount')]
    public ?string $topupAmount = null;

    public ?int $paymentMethodId = null;

    /** @var \Illuminate\Http\UploadedFile|null */
    public $proofFile = null;

    public bool $attachProof = false;

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);

        $firstMethodId = PaymentMethod::query()
            ->active()
            ->ordered()
            ->value('id');

        $this->paymentMethodId = $firstMethodId !== null ? (int) $firstMethodId : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'topupAmount' => ['required', 'numeric', 'min:0.01'],
            'paymentMethodId' => [
                'required',
                'integer',
                Rule::exists('payment_methods', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'attachProof' => ['boolean'],
        ];

        if ($this->attachProof) {
            $rules['proofFile'] = ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'];
        } else {
            $rules['proofFile'] = ['nullable'];
        }

        return $rules;
    }

    public function updatedAttachProof(bool $value): void
    {
        if (! $value) {
            $this->reset('proofFile');
        }
    }

    #[Computed]
    public function hasPendingTopup(): bool
    {
        return TopupRequest::query()
            ->where('user_id', auth()->id())
            ->where('status', TopupRequestStatus::Pending)
            ->exists();
    }

    /**
     * @return Collection<int, PaymentMethod>
     */
    #[Computed]
    public function activePaymentMethods(): Collection
    {
        return PaymentMethod::query()->active()->ordered()->get();
    }

    #[Computed]
    public function inputCurrency(): string
    {
        $rate = WebsiteSetting::getUsdTryRate();

        return strtoupper((string) auth()->user()?->preferred_currency) === 'TRY' && $rate !== null && $rate > 0
            ? 'TRY'
            : 'USD';
    }

    public function submitTopup(): void
    {
        $pendingReference = TopupRequest::query()
            ->where('user_id', auth()->id())
            ->where('status', TopupRequestStatus::Pending)
            ->value('public_ref');

        if ($pendingReference !== null) {
            $this->warning(__('messages.topup_request_pending'));
            $this->redirect(route('wallet.topups.show', ['topup' => $pendingReference]), navigate: true);

            return;
        }

        $validated = $this->validate();

        try {
            $topup = app(SubmitCustomerTopupRequest::class)->handle(
                auth()->user(),
                (string) $validated['topupAmount'],
                (int) $validated['paymentMethodId'],
                (bool) $validated['attachProof'],
                $this->attachProof ? $this->proofFile : null,
                $this->inputCurrency,
            );
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['amount'])) {
                throw ValidationException::withMessages(['topupAmount' => $exception->errors()['amount']]);
            }
            if (isset($exception->errors()['currency'])) {
                throw ValidationException::withMessages(['topupAmount' => $exception->errors()['currency']]);
            }

            throw $exception;
        }

        session()->flash('topup_submitted', true);
        $this->success(__('messages.topup_request_created'));

        $resumeUrl = PurchaseResumeIntent::resumeUrl();
        if ($resumeUrl !== null) {
            session()->flash('purchase_resume_ready', true);
            $this->redirect($resumeUrl, navigate: true);

            return;
        }

        $this->redirect(route('wallet.topups.show', ['topup' => $topup->public_ref]), navigate: true);
    }

    public function render(): View
    {
        return $this->view()->title(__('messages.wallet_add_funds'));
    }
};
?>

@php
    $topupDisplayCurrency = $this->inputCurrency;
    $topupCurrencySign = $topupDisplayCurrency === 'TRY' ? '₺' : '$';
@endphp

<main class="storefront-page storefront-page--browse customer-store customer-inner-page customer-wallet mx-auto w-full"
    data-test="wallet-topup-page"
    data-wallet-payment-root
    x-data="{
        methods: @js((object) $this->activePaymentMethods->pluck('name', 'id')->all()),
        get selectedId() { return $wire.paymentMethodId },
        set selectedId(value) { $wire.paymentMethodId = value },
        get amount() {
            const raw = String($wire.topupAmount ?? '').trim();
            const value = Number(raw);
            return raw && Number.isFinite(value) && value > 0
                ? value.toLocaleString(@js(app()->getLocale()), { minimumFractionDigits: 2, maximumFractionDigits: 20 })
                : '—';
        },
    }"
>
    <x-home.desktop-nav />
    <div class="customer-inner-content storefront-section-stack">
        <header class="space-y-1">
            <a href="{{ route('wallet') }}" wire:navigate class="customer-wallet-link">{{ __('messages.financial_overview_title') }}</a>
            <h1 class="customer-store-title text-2xl font-bold lg:text-3xl">{{ __('messages.wallet_add_funds') }}</h1>
            <p class="customer-page-muted text-sm">{{ __('messages.wallet_topup_intro') }}</p>
        </header>

        @if ($this->hasPendingTopup)
            <flux:callout variant="warning" icon="clock" data-test="wallet-topup-already-pending">
                {{ __('messages.wallet_topup_pending_banner') }}
            </flux:callout>
        @elseif ($this->activePaymentMethods->isEmpty())
            <flux:callout variant="warning" icon="information-circle" data-test="wallet-topup-no-methods">
                {{ __('messages.wallet_topup_no_methods') }}
            </flux:callout>
        @else
            <form class="customer-topup-form" wire:submit.prevent="submitTopup">
                <section class="storefront-card storefront-card--pad-md min-w-0 space-y-5">
                    <h2 class="text-lg font-bold">{{ __('messages.wallet_topup_form_heading') }}</h2>
                    <flux:input
                        name="topupAmount"
                        label="{{ __('messages.amount').' ('.$topupCurrencySign.')' }}"
                        wire:model="topupAmount"
                        inputmode="decimal"
                        dir="ltr"
                        placeholder="0.00"
                    />

                    <div class="flex flex-wrap gap-2">
                        @foreach ([10, 25, 50, 100] as $preset)
                            <flux:button
                                type="button"
                                variant="outline"
                                class="min-h-11"
                                wire:click="$set('topupAmount', '{{ $preset }}')"
                                x-bind:aria-pressed="Number($wire.topupAmount) === {{ $preset }} ? 'true' : 'false'"
                            >
                                {{ $topupCurrencySign }}{{ $preset }}
                            </flux:button>
                        @endforeach
                    </div>

                    <x-wallet.payment-methods :methods="$this->activePaymentMethods" />

                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-100 bg-zinc-50 px-3 py-3 dark:border-zinc-800 dark:bg-zinc-800/60">
                        <div class="min-w-0 flex-1 space-y-1 pe-2">
                            <flux:text id="topup-proof-toggle-label" class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('messages.topup_attach_proof_toggle') }}</flux:text>
                            <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.topup_attach_proof_hint') }}</flux:text>
                        </div>
                        <flux:switch
                            class="shrink-0" aria-labelledby="topup-proof-toggle-label"
                            wire:model.live="attachProof"
                        />
                    </div>

                    @if ($attachProof)
                        <flux:field>
                            <label for="wallet-topup-proof" class="text-sm font-semibold">{{ __('messages.proof_of_payment') }}</label>
                            <input
                                type="file"
                                id="wallet-topup-proof"
                                name="proofFile"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                wire:model.defer="proofFile"
                                class="block min-w-0 w-full text-sm text-zinc-600 file:me-2 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-zinc-800 hover:file:bg-zinc-200 dark:text-zinc-400 dark:file:bg-zinc-700 dark:file:text-zinc-200 dark:hover:file:bg-zinc-600"
                            />
                        </flux:field>
                        @error('proofFile')
                            <flux:text class="text-xs text-red-600">{{ $message }}</flux:text>
                        @enderror
                    @endif

                </section>

                <section class="storefront-card storefront-card--pad-md min-w-0 space-y-4" data-test="wallet-topup-summary">
                    <h2 class="text-lg font-bold">{{ __('messages.wallet_topup_summary') }}</h2>
                    <dl class="space-y-2 text-sm">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <dt class="customer-page-muted">{{ __('messages.amount') }}</dt>
                            <dd class="font-bold" dir="ltr">
                                <span data-test="wallet-topup-summary-amount" x-text="amount">—</span>
                                {{ $topupDisplayCurrency }}
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <dt class="customer-page-muted">{{ __('messages.transaction_payment_method') }}</dt>
                            <dd class="min-w-0 break-words font-bold" data-test="wallet-topup-summary-method" x-text="methods[selectedId] ?? '—'">—</dd>
                        </div>
                    </dl>
                    <flux:button
                        type="submit"
                        variant="primary"
                        class="min-h-11 w-full justify-center !bg-accent !text-accent-foreground hover:!bg-accent-hover"
                        wire:loading.attr="disabled"
                        data-test="wallet-topup-submit"
                    >
                        <span wire:loading.remove wire:target="submitTopup,proofFile">{{ __('messages.submit_topup') }}</span>
                        <span wire:loading wire:target="submitTopup,proofFile">{{ __('messages.please_wait') }}</span>
                    </flux:button>
                    <p class="customer-page-muted text-sm">{{ __('messages.wallet_topup_summary_hint') }}</p>
                </section>
            </form>
        @endif
    </div>
</main>
