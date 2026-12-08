<x-layouts::auth>
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('messages.auth_verify_email_title')"
            :description="__('messages.auth_verify_email_description')"
        />

        @if (session('status') === 'verification-link-sent')
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                {{ __('messages.auth_verify_email_sent') }}
            </p>
        @endif

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <flux:button type="submit" variant="primary" class="min-h-11 w-full font-bold">
                {{ __('messages.auth_resend_verification_link') }}
            </flux:button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <flux:button variant="ghost" type="submit" class="min-h-11 w-full" data-test="logout-button">
                {{ __('messages.auth_sign_out') }}
            </flux:button>
        </form>
    </div>
</x-layouts::auth>
