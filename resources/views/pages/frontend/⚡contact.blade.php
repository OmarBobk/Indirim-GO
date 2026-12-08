<?php

use App\Mail\ContactFormMail;
use App\Models\WebsiteSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::frontend')] class extends Component
{
    public bool $sent = false;

    public string $name = '';

    public string $email = '';

    public string $subject = '';

    public string $message = '';

    public function submit(): void
    {
        $this->sent = false;

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $to = WebsiteSetting::getContactEmail();
        if ($to === null || $to === '') {
            $this->addError('form', __('messages.contact_form_unavailable'));

            return;
        }

        Mail::to($to)->send(new ContactFormMail(
            $this->name,
            $this->email,
            $this->subject,
            $this->message
        ));

        $this->sent = true;
        $this->reset('name', 'email', 'subject', 'message');
    }

    public function render(): View
    {
        return $this->view()
            ->title(__('messages.contact_us_page_title'))
            ->with([
                'contactEmail' => WebsiteSetting::getContactEmail(),
                'primaryPhone' => WebsiteSetting::getPrimaryPhone(),
                'secondaryPhone' => WebsiteSetting::getSecondaryPhone(),
            ]);
    }
};
?>

<x-storefront.customer-workspace
    :title="__('main.contact_us')"
    :description="__('messages.contact_page_intro')"
    :parent-href="auth()->check() ? route('account') : route('home')"
    :parent-label="auth()->check() ? __('main.account') : __('main.storefront_store')"
    active-nav="contact"
    data-test="contact-page"
>
    <div class="customer-contact-panels">
        <x-storefront.card class="min-w-0" aria-labelledby="contact-form-title">
            <h2 id="contact-form-title" class="mb-2 text-lg font-bold">{{ __('messages.send_us_a_message') }}</h2>

            @if (! filled($contactEmail))
                <p class="customer-page-muted mt-2 text-sm" data-test="contact-unavailable">
                    {{ $primaryPhone || $secondaryPhone ? __('messages.contact_form_unavailable_alt') : __('messages.contact_form_unavailable_retry') }}
                </p>
            @else
                <div role="status" aria-atomic="true">
                    @if ($sent)
                        <p data-test="contact-sent" class="mb-4 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100">
                            {{ __('messages.contact_success') }}
                        </p>
                    @endif
                </div>

                <form wire:submit="submit" class="customer-workspace-form space-y-4" data-test="contact-form">
                    <p class="customer-page-muted text-sm">{{ __('messages.contact_privacy_hint') }}</p>
                    <flux:error name="form" />

                    <flux:field>
                        <flux:label>{{ __('messages.name') }}</flux:label>
                        <flux:input wire:model="name" type="text" required autocomplete="name" maxlength="255" />
                        <flux:error name="name" />
                    </flux:field>
                    <flux:field>
                        <flux:label>{{ __('messages.email') }}</flux:label>
                        <flux:input wire:model="email" type="email" dir="ltr" required autocomplete="email" maxlength="255" />
                        <flux:error name="email" />
                    </flux:field>
                    <flux:field>
                        <flux:label>{{ __('messages.subject') }}</flux:label>
                        <flux:input wire:model="subject" type="text" required maxlength="255" />
                        <flux:error name="subject" />
                    </flux:field>
                    <flux:field>
                        <flux:label>{{ __('messages.message') }}</flux:label>
                        <flux:textarea wire:model="message" required rows="5" maxlength="5000" />
                        <flux:error name="message" />
                    </flux:field>

                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="submit" class="min-h-11 w-full sm:w-auto" data-test="contact-submit">
                        <span wire:loading.remove wire:target="submit">{{ __('messages.send_message') }}</span>
                        <span wire:loading wire:target="submit">{{ __('messages.please_wait') }}</span>
                    </flux:button>
                </form>
            @endif
        </x-storefront.card>

        <aside class="min-w-0 space-y-4">
            <x-storefront.card>
                <h2 class="mb-2 text-lg font-bold">{{ __('messages.contact_before_sending') }}</h2>
                <p class="customer-page-muted text-sm">{{ __('messages.contact_order_hint') }}</p>
                @auth
                    <a href="{{ route('orders.index') }}" wire:navigate class="customer-account-control mt-3" data-test="contact-orders">
                        {{ __('main.my_orders') }}
                        <flux:icon icon="chevron-right" class="size-4 rtl:rotate-180" aria-hidden="true" />
                    </a>
                @endauth
            </x-storefront.card>

            @if ($contactEmail || $primaryPhone || $secondaryPhone)
                <x-storefront.card data-test="contact-methods">
                    <h2 class="mb-2 text-lg font-bold">{{ __('messages.contact_info') }}</h2>
                    @foreach ([
                        ['icon' => 'envelope', 'prefix' => 'mailto:', 'value' => $contactEmail],
                        ['icon' => 'phone', 'prefix' => 'tel:', 'value' => $primaryPhone],
                        ['icon' => 'device-phone-mobile', 'prefix' => 'tel:', 'value' => $secondaryPhone],
                    ] as $method)
                        @if (filled($method['value']))
                            <a href="{{ $method['prefix'].preg_replace('/\s+/', '', $method['value']) }}" class="customer-account-row customer-contact-method">
                                <flux:icon :icon="$method['icon']" class="size-5 shrink-0" aria-hidden="true" />
                                <bdi class="min-w-0 break-all" dir="ltr">{{ $method['value'] }}</bdi>
                            </a>
                        @endif
                    @endforeach
                </x-storefront.card>
            @endif
        </aside>
    </div>
</x-storefront.customer-workspace>
