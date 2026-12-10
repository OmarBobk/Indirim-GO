<ul class="auto-ops-list mt-2">
    @foreach ($section['items'] as $item)
        @php
            $iso = $recent ? $item->finishedAtIso : $item->lastHeartbeatAtIso;
            $stamp = $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone')) : null;
            $needsFocus = in_array($item->presentation, ['failed', 'needs_review'], true) || $item->actionRequired;
        @endphp
        <li class="auto-ops-item" wire:key="ops-item-{{ $section['key'] }}-{{ $item->runUuid ?? $item->fulfillmentId }}-{{ $item->kind }}">
            <div class="auto-ops-subject">
                <div class="font-semibold">{{ $item->packageName ?? $item->productName ?? '—' }}</div>
                @if ($item->productName && $item->productName !== $item->packageName)
                    <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $item->productName }}</p>
                @endif
                <p class="auto-refs text-xs">
                    @if ($item->orderNumber)<bdi class="auto-ref">{{ $item->orderNumber }}</bdi>@endif
                    @if ($item->fulfillmentId > 0 && $canViewFulfillments)
                        <a class="underline underline-offset-2" href="{{ route('fulfillments', ['fulfillment' => $item->fulfillmentId]) }}" wire:navigate>
                            {{ __('automation_workspace.open_fulfillment') }} <bdi class="auto-ref">{{ $item->fulfillmentReference }}</bdi>
                        </a>
                    @elseif ($item->fulfillmentId > 0)
                        <bdi class="auto-ref">{{ $item->fulfillmentReference }}</bdi>
                    @endif
                </p>
                @if ($item->customerId)
                    <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-300"><bdi>{{ $item->customerName }}</bdi> · <bdi>#{{ $item->customerId }}</bdi></p>
                @endif
            </div>
            <div class="auto-ops-result">
                <span @class(['auto-count', 'auto-warning' => $needsFocus])>{{ $this->presentationLabel($item->presentation) }}</span>
                @if ($item->failureReasonKey)
                    <p class="mt-1 text-sm font-semibold">{{ __($item->failureReasonKey) }}</p>
                @endif
                @if (! $recent)
                    <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-300">{{ $item->stepLabel }}</p>
                @endif
                @if ($stamp)
                    <time class="mt-1 block text-xs text-zinc-600 dark:text-zinc-300" datetime="{{ $stamp->toIso8601String() }}">
                        {{ __($recent ? 'automation_workspace.finished' : 'automation_workspace.last_signal') }}: <bdi>{{ $stamp->format('Y-m-d H:i') }}</bdi>
                    </time>
                @endif
                @if ($item->nextReconcileAtIso)
                    <time class="mt-1 block text-xs" datetime="{{ $item->nextReconcileAtIso }}">
                        {{ __('messages.automation_scheduled_reconciliation') }}: <bdi>{{ \Illuminate\Support\Carbon::parse($item->nextReconcileAtIso)->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</bdi>
                    </time>
                @endif
            </div>
            @if ($item->detailRunUuid)
                <button class="auto-touch auto-run-button" type="button" wire:click="selectRun({{ json_encode($item->detailRunUuid) }})">
                    {{ __('automation_workspace.attempt_details') }}
                </button>
            @endif
        </li>
    @endforeach
</ul>
