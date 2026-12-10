<div
    class="auto-workspace flex h-full w-full flex-1 flex-col gap-4"
    x-data="{
        panelOpen: false,
        focusScreenshots: false,
        lightbox: { open: false, items: [], index: 0, src: '', alt: '' },
        openPanel(focus = false) {
            this.focusScreenshots = focus;
            this.panelOpen = true;
            this.$nextTick(() => {
                if (focus) {
                    this.$refs.screenshotsSection?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        },
        closePanel() {
            this.panelOpen = false;
            this.focusScreenshots = false;
        },
        openLightbox(items, index = 0) {
            if (!items.length) return;
            const i = Math.max(0, Math.min(index, items.length - 1));
            this.lightbox = {
                open: true,
                items,
                index: i,
                src: items[i].src,
                alt: items[i].alt,
            };
        },
        closeLightbox() {
            this.lightbox.open = false;
        },
        nextImage() {
            if (!this.lightbox.items.length) return;
            const next = (this.lightbox.index + 1) % this.lightbox.items.length;
            this.lightbox.index = next;
            this.lightbox.src = this.lightbox.items[next].src;
            this.lightbox.alt = this.lightbox.items[next].alt;
        },
        prevImage() {
            if (!this.lightbox.items.length) return;
            const prev = (this.lightbox.index - 1 + this.lightbox.items.length) % this.lightbox.items.length;
            this.lightbox.index = prev;
            this.lightbox.src = this.lightbox.items[prev].src;
            this.lightbox.alt = this.lightbox.items[prev].alt;
        },
        expandedGroups: {},
        toggleGroup(fulfillmentId) {
            this.expandedGroups[fulfillmentId] = !this.expandedGroups[fulfillmentId];
        },
        isGroupExpanded(fulfillmentId) {
            return !!this.expandedGroups[fulfillmentId];
        },
    }"
    x-on:open-panel.window="openPanel($event.detail.focusScreenshots ?? false)"
    x-on:close-panel.window="closePanel()"
    x-on:keydown.escape.window="lightbox.open ? closeLightbox() : (panelOpen ? (closePanel(), $wire.closePanel()) : null)"
    x-on:keydown.arrow-right.window="lightbox.open && nextImage()"
    x-on:keydown.arrow-left.window="lightbox.open && prevImage()"
>
    @include('livewire.admin.partials.automation-workspace-style')
    @php
        $stats = $this->stats;
        $health = $stats['worker_health'];
        $metrics = [
            ['tab' => 'needs_review', 'label' => __('automation_workspace.review_runs'), 'count' => $stats['needs_review_count'], 'tone' => 'warn'],
            ['tab' => 'running', 'label' => __('messages.automation_kpi_running'), 'count' => $stats['running_count'], 'tone' => 'info'],
            ['tab' => null, 'label' => __('automation_workspace.failed_today'), 'count' => $stats['failed_today_count'], 'tone' => 'danger'],
        ];
    @endphp

    <section class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <flux:heading size="lg">{{ __('messages.automation_admin') }}</flux:heading>
                <flux:text>{{ __('automation_workspace.intro') }}</flux:text>
            </div>
            <a class="auto-touch underline underline-offset-2" href="#automation-run-history">{{ __('automation_workspace.jump_to_runs') }}</a>
        </div>

        <div class="auto-metrics mt-4">
            @foreach ($metrics as $metric)
                @if ($metric['tab'])
                    <button type="button" wire:click="$set('statusFilter', '{{ $metric['tab'] }}')" class="auto-metric text-start" data-tone="{{ $metric['count'] > 0 ? $metric['tone'] : 'neutral' }}">
                        <span class="auto-number">{{ $metric['count'] }}</span>
                        <span>{{ $metric['label'] }}</span>
                    </button>
                @else
                    <div class="auto-metric" data-tone="{{ $metric['count'] > 0 ? $metric['tone'] : 'neutral' }}">
                        <span class="auto-number">{{ $metric['count'] }}</span>
                        <span>{{ $metric['label'] }}</span>
                    </div>
                @endif
            @endforeach
            <div class="auto-metric">
                <span class="font-semibold">{{ $health['label'] }}</span>
                <span>{{ __('automation_workspace.heartbeat') }}</span>
            </div>
        </div>
    </section>

    @if (! $automationEnabled)
        <flux:callout variant="danger" icon="exclamation-triangle">
            {{ __('messages.automation_disabled_banner') }}
        </flux:callout>
    @endif

    @include('livewire.admin.partials.automation-operations-board', ['view' => 'queues'])

    @include('livewire.admin.partials.automation-operations-board', ['view' => 'secondary'])

    {{-- Zone 2: Runs table --}}
    <section id="automation-run-history" class="relative rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="space-y-3 border-b border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="sm">{{ __('automation_workspace.history') }}</flux:heading>
            <flux:input
                wire:model.live.debounce.400ms="search"
                icon="magnifying-glass"
                aria-label="{{ __('automation_workspace.search') }}"
                placeholder="{{ __('messages.automation_search_placeholder') }}"
            />
            <div class="auto-filters" role="group" aria-label="{{ __('messages.status') }}">
                @foreach (['all', 'running', 'needs_review', 'failed', 'succeeded', 'cancelled'] as $tab)
                    <button
                        type="button"
                        class="auto-touch auto-filter"
                        wire:click="$set('statusFilter', '{{ $tab }}')"
                        aria-pressed="{{ $statusFilter === $tab ? 'true' : 'false' }}"
                    >
                        {{ $tab === 'all' ? __('messages.all') : __('messages.automation_status_'.$tab) }}
                    </button>
                @endforeach
            </div>
        </div>
        <div
            wire:loading.delay
            wire:target="toggleAutomation, saveWasimCredentials, clearWasimBrowserSession, runWasimHealthProbe, pauseWasimCircuit, resumeWasimCircuit, retryRun, cancelRun, markReviewSucceeded, markReviewFailed"
            class="absolute inset-0 z-10 bg-white/60 dark:bg-zinc-900/60"
        >
            <div class="p-6 space-y-2">
                @for ($i = 0; $i < 6; $i++)
                    <flux:skeleton class="h-12 w-full" />
                @endfor
            </div>
        </div>

        <div
            class="overflow-x-auto"
            wire:loading.remove.delay
            wire:target="toggleAutomation, saveWasimCredentials, clearWasimBrowserSession, runWasimHealthProbe, pauseWasimCircuit, resumeWasimCircuit, retryRun, cancelRun, markReviewSucceeded, markReviewFailed"
        >
            @if ($this->runs->count() === 0)
                <div class="flex flex-col items-center gap-3 p-12 text-center">
                    <div class="flex size-14 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800">
                        <flux:icon icon="cpu-chip" class="size-6" />
                    </div>
                    <flux:heading size="sm">{{ __('messages.automation_no_runs') }}</flux:heading>
                </div>
            @else
                <table class="auto-history-table min-w-full divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                    <thead class="sticky top-0 z-10 bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500 shadow-sm dark:bg-zinc-800/95 dark:text-zinc-400 dark:shadow-zinc-900/50">
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ __('messages.id') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ __('messages.status') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ __('messages.order') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ __('messages.username') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ __('messages.started') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ __('messages.duration') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ __('messages.automation_run_details') }}</th>
                            <th class="px-4 py-3 text-end font-semibold">{{ __('messages.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->runGroups as $group)
                            @php($primary = $group->primary)
                            @if ($group->count > 1)
                                <tr
                                    wire:key="automation-group-{{ $group->fulfillment_id }}"
                                    class="bg-zinc-50/80 dark:bg-zinc-800/40"
                                >
                                    <td colspan="8" class="px-4 py-2">
                                        <button
                                            type="button"
                                            class="auto-touch inline-flex w-full items-center gap-2 text-start text-sm font-medium text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-200"
                                            x-on:click.stop="toggleGroup({{ $group->fulfillment_id }})"
                                            x-bind:aria-expanded="isGroupExpanded({{ $group->fulfillment_id }})"
                                        >
                                            <flux:icon
                                                icon="chevron-down"
                                                class="size-4 shrink-0 transition-transform duration-150"
                                                x-bind:class="isGroupExpanded({{ $group->fulfillment_id }}) ? 'rotate-180' : ''"
                                            />
                                            <span>
                                                {{ $primary->fulfillment?->order?->order_number ?? __('messages.automation_fulfillment_group') }}
                                                ·
                                                {{ trans_choice('messages.automation_attempts_count', $group->count, ['count' => $group->count]) }}
                                            </span>
                                            @if (! $this->isGlobalLatestRun($primary, $group->global_latest_uuid))
                                                <span class="rounded-full bg-zinc-200 px-2 py-0.5 text-[10px] font-normal text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300">
                                                    {{ __('messages.automation_older_attempts_on_page') }}
                                                </span>
                                            @endif
                                        </button>
                                    </td>
                                </tr>
                            @endif

                            @include('livewire.admin.partials.automation-run-row', [
                                'run' => $primary,
                                'globalLatestUuid' => $group->global_latest_uuid,
                                'isChild' => false,
                                'showAttemptLabel' => $group->count > 1,
                            ])

                            @foreach ($group->others as $run)
                                @include('livewire.admin.partials.automation-run-row', [
                                    'run' => $run,
                                    'globalLatestUuid' => $group->global_latest_uuid,
                                    'isChild' => true,
                                    'showAttemptLabel' => true,
                                    'expandGroupId' => $group->fulfillment_id,
                                ])
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if ($this->runs->hasPages())
            <div class="auto-pagination border-t border-zinc-100 px-4 py-3 dark:border-zinc-800">
                {{ $this->runs->links() }}
            </div>
        @endif
    </section>

    {{-- Operational controls, separate from investigation filters. --}}
    <details class="auto-panel group rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
        <summary class="auto-summary">{{ __('automation_workspace.controls') }}</summary>
        <div class="mt-3">
            <div class="flex items-center gap-3">
                <flux:label class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ __('messages.automation_kill_switch') }}</flux:label>
                <flux:switch
                    wire:click="toggleAutomation"
                    :checked="$automationEnabled"
                    wire:loading.attr="disabled"
                    wire:target="toggleAutomation"
                />
                <span @class([
                    'text-xs font-semibold uppercase tracking-wide',
                    'text-emerald-600 dark:text-emerald-400' => $automationEnabled,
                    'text-red-600 dark:text-red-400' => ! $automationEnabled,
                ])>
                    {{ $automationEnabled ? __('messages.on') : __('messages.off') }}
                </span>
            </div>

        </div>

        <details class="group mt-4 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <summary class="cursor-pointer list-none text-sm font-semibold text-zinc-900 marker:content-none dark:text-zinc-100 [&::-webkit-details-marker]:hidden">
                <span class="inline-flex items-center gap-2">
                    <flux:icon icon="chevron-down" class="size-4 text-zinc-500 transition-transform group-open:rotate-180" />
                    {{ __('messages.automation_wasim_credentials_heading') }}
                </span>
            </summary>

            <flux:text class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('messages.automation_wasim_credentials_hint') }}
            </flux:text>

            <form wire:submit="saveWasimCredentials" class="mt-4 grid max-w-xl gap-4">
                <flux:field>
                    <flux:label>{{ __('messages.automation_wasim_username') }}</flux:label>
                    <flux:input wire:model="wasimUsername" autocomplete="off" />
                    <flux:error name="wasimUsername" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('messages.automation_wasim_password') }}</flux:label>
                    <flux:input
                        type="password"
                        wire:model="wasimPassword"
                        placeholder="{{ __('messages.automation_wasim_password_placeholder') }}"
                        autocomplete="new-password"
                    />
                    <flux:error name="wasimPassword" />
                    <flux:description>
                        @if ($wasimPasswordDecryptFailed)
                            {{ __('messages.automation_wasim_password_decrypt_failed') }}
                        @elseif ($wasimPasswordConfigured)
                            {{ __('messages.automation_wasim_password_configured') }}
                        @elseif ($wasimCredentialsFromEnv)
                            {{ __('messages.automation_wasim_password_from_env') }}
                        @else
                            {{ __('messages.automation_wasim_password_missing') }}
                        @endif
                    </flux:description>
                </flux:field>

                <div class="flex flex-wrap gap-3">
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveWasimCredentials">
                        {{ __('messages.save') }}
                    </flux:button>
                    <flux:button
                        type="button"
                        variant="ghost"
                        wire:click="clearWasimBrowserSession"
                        wire:loading.attr="disabled"
                        wire:target="clearWasimBrowserSession"
                    >
                        {{ __('messages.automation_wasim_clear_session') }}
                    </flux:button>
                    <flux:button
                        type="button"
                        variant="ghost"
                        wire:click="runWasimHealthProbe"
                        wire:loading.attr="disabled"
                        wire:target="runWasimHealthProbe"
                    >
                        {{ __('messages.automation_wasim_run_probe') }}
                    </flux:button>
                </div>
                <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('messages.automation_wasim_clear_session_hint') }}
                </flux:text>
                <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('messages.automation_wasim_run_probe_hint') }}
                </flux:text>

                <div class="mt-4 space-y-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                    <flux:heading size="sm">{{ __('messages.automation_circuit_controls_heading') }}</flux:heading>
                    <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('messages.automation_circuit_controls_hint') }}
                    </flux:text>
                    @foreach (['purchase', 'reconcile', 'price_scan'] as $capability)
                        <div class="flex flex-wrap items-center gap-2" wire:key="circuit-controls-{{ $capability }}">
                            <span class="min-w-[9rem] text-sm font-medium text-zinc-800 dark:text-zinc-200">
                                {{ __('messages.automation_circuit_capability_'.$capability) }}
                            </span>
                            <flux:button
                                type="button"
                                size="sm"
                                variant="ghost"
                                wire:click="pauseWasimCircuit('{{ $capability }}', 'investigation')"
                                wire:loading.attr="disabled"
                                wire:target="pauseWasimCircuit"
                                wire:confirm="{{ __('messages.automation_circuit_pause_confirm') }}"
                            >
                                {{ __('messages.automation_circuit_pause') }}
                            </flux:button>
                            <flux:button
                                type="button"
                                size="sm"
                                variant="primary"
                                wire:click="resumeWasimCircuit('{{ $capability }}')"
                                wire:loading.attr="disabled"
                                wire:target="resumeWasimCircuit"
                                wire:confirm="{{ __('messages.automation_circuit_resume_confirm') }}"
                            >
                                {{ __('messages.automation_circuit_resume') }}
                            </flux:button>
                        </div>
                    @endforeach
                </div>
            </form>
        </details>
    </details>

    @include('livewire.admin.partials.automation-flow-guide')

    {{-- Zone 3: Slide-over panel --}}
    <div
        x-show="panelOpen"
        x-cloak
        class="fixed inset-0 z-[80] flex justify-end"
        aria-modal="true"
        role="dialog"
    >
        <div
            class="absolute inset-0 bg-black/20 transition-opacity duration-150 ease-out"
            x-on:click="closePanel(); $wire.closePanel()"
        ></div>

        <div
            class="relative flex h-full w-full max-w-[480px] flex-col border-s border-zinc-200 bg-white shadow-xl transition-transform duration-150 ease-out dark:border-zinc-700 dark:bg-zinc-900"
            x-show="panelOpen"
            x-transition:enter="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="translate-x-0"
            x-transition:leave-end="translate-x-full"
        >
            @if ($this->selectedRun)
                @php($panelRun = $this->selectedRun)
                @php($artifactItems = $this->artifactItemsForRun($panelRun))
                @php($panelReason = \App\Support\Automation\AutomationOperationsPresenter::failureReasonKey($panelRun))
                @php($panelCustomer = $panelRun->fulfillment?->order?->user)
                @php($panelItem = $panelRun->fulfillment?->orderItem)
                <div class="flex items-start justify-between gap-3 border-b border-zinc-100 p-4 dark:border-zinc-800">
                    <div class="min-w-0 space-y-1">
                        <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ Str::limit($panelRun->uuid, 20, '…') }}</div>
                        <span class="inline-flex rounded-full border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-xs font-semibold dark:border-zinc-700 dark:bg-zinc-800">
                            {{ __('messages.automation_status_'.$panelRun->status->value) }}
                        </span>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                        x-on:click="closePanel(); $wire.closePanel()"
                        aria-label="{{ __('messages.close') }}"
                    >
                        <flux:icon icon="x-mark" class="size-5" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto p-4 space-y-5">
                    @if ($panelReason)
                        <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                            <div class="font-semibold">{{ __('messages.failure_reason') }}</div>
                            <div>{{ __($panelReason) }}</div>
                        </div>
                    @endif
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.id') }}</dt>
                            <dd class="font-mono tabular-nums text-zinc-900 dark:text-zinc-100">{{ $panelRun->id }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.fulfillment') }}</dt>
                            <dd>
                                @can('viewAny', \App\Models\Fulfillment::class)
                                    <a class="underline underline-offset-2" href="{{ route('fulfillments', ['fulfillment' => $panelRun->fulfillment_id]) }}" wire:navigate>
                                        {{ __('operations_diag.open_fulfillment') }} #{{ $panelRun->fulfillment_id }}
                                    </a>
                                @else
                                    #{{ $panelRun->fulfillment_id }}
                                @endcan
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.customer') }}</dt>
                            <dd>{{ $panelCustomer ? ($panelCustomer->name ?: $panelCustomer->username).' · #'.$panelCustomer->id : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.item') }}</dt>
                            <dd>
                                {{ $panelItem?->name ?? '—' }}
                                @if ($panelItem)
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                        @if ($panelItem->amount_mode === \App\Enums\ProductAmountMode::Custom && $panelItem->requested_amount !== null)
                                            {{ number_format((float) $panelItem->requested_amount) }} {{ $panelItem->amount_unit_label }}
                                        @else
                                            {{ __('messages.quantity') }}: {{ $panelItem->quantity }}
                                        @endif
                                    </div>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.order') }}</dt>
                            <dd class="text-zinc-900 dark:text-zinc-100">{{ $panelRun->fulfillment?->order?->order_number ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.automation_supplier') }}</dt>
                            <dd>{{ $this->supplierLabel($panelRun) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.started') }}</dt>
                            <dd>{{ $this->runStartedAt($panelRun)?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.duration') }}</dt>
                            <dd class="font-mono">{{ $this->runDurationLabel($panelRun) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.ended') }}</dt>
                            <dd>{{ $panelRun->finished_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.automation_dispatched_at') }}</dt>
                            <dd>{{ $panelRun->dispatched_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.automation_webhook_at') }}</dt>
                            <dd>{{ $panelRun->callback_received_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('operations_diag.last_step') }}</dt>
                            <dd>{{ $this->progressStepLabel($panelRun->currentProgressStep()) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.automation_last_heartbeat') }}</dt>
                            <dd>{{ $panelRun->last_heartbeat_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.automation_worker_instance') }}</dt>
                            <dd class="break-all font-mono text-xs">{{ data_get($panelRun->progress_snapshot, 'worker_instance_id') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('messages.automation_driver_version') }}</dt>
                            <dd class="font-mono text-xs">{{ data_get($panelRun->progress_snapshot, 'driver_version') ?? '—' }}</dd>
                        </div>
                    </dl>

                    @php($progressEvents = $panelRun->progressEvents ?? collect())
                    <div>
                        <div class="mb-2 flex items-center gap-2">
                            <flux:heading size="sm">{{ __('messages.automation_progress_timeline') }}</flux:heading>
                            <flux:badge size="sm">{{ $progressEvents->count() }}</flux:badge>
                        </div>
                        @if ($progressEvents->isEmpty())
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('messages.automation_progress_timeline_empty') }}</p>
                        @else
                            <ol class="space-y-2 border-s border-zinc-200 ps-3 dark:border-zinc-700">
                                @foreach ($progressEvents as $event)
                                    <li wire:key="progress-event-{{ $event->id }}" class="relative text-sm">
                                        <span class="absolute -start-[0.4rem] top-1.5 size-2 rounded-full bg-cyan-500" aria-hidden="true"></span>
                                        <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $this->progressStepLabel($event->step) }}</div>
                                        <div class="font-mono text-[10px] text-zinc-400">#{{ $event->sequence }} · {{ $event->phase }} · {{ $event->step }}</div>
                                        <div class="text-xs text-zinc-500">{{ $event->occurred_at?->format('Y-m-d H:i:s') }}</div>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>

                    <div x-ref="screenshotsSection">
                        <div class="mb-2 flex items-center gap-2">
                            <flux:heading size="sm">{{ __('messages.automation_screenshots') }}</flux:heading>
                            <flux:badge size="sm">{{ count($artifactItems) }}</flux:badge>
                        </div>

                        @if ($artifactItems === [])
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('messages.automation_no_screenshots') }}</p>
                        @else
                            <div class="grid grid-cols-3 gap-2" data-artifacts='@json($artifactItems)'>
                                @foreach ($artifactItems as $index => $artifact)
                                    <button
                                        type="button"
                                        class="group text-start"
                                        x-on:click.stop="openLightbox(JSON.parse($el.parentElement.dataset.artifacts), {{ $index }})"
                                    >
                                        <img
                                            src="{{ $artifact['src'] }}"
                                            alt="{{ $artifact['alt'] }}"
                                            loading="lazy"
                                            class="aspect-video w-full cursor-zoom-in rounded-lg border border-zinc-200 object-cover transition group-hover:ring-2 group-hover:ring-cyan-500 dark:border-zinc-700"
                                        />
                                        <span class="mt-1 block truncate text-[11px] text-zinc-500 dark:text-zinc-400">{{ $artifact['label'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @if (in_array($panelRun->status, [\App\Enums\FulfillmentAutomationRunStatus::Failed, \App\Enums\FulfillmentAutomationRunStatus::NeedsReview], true) && $panelRun->error_message)
                        <flux:callout variant="danger" icon="exclamation-triangle">
                            <span class="font-mono text-xs">{{ $panelRun->error_code }}</span>
                            <p class="mt-1 text-sm">{{ $panelRun->error_message }}</p>
                        </flux:callout>
                    @endif

                    @php($logExcerpt = $this->formattedLogExcerpt($panelRun))
                    @if ($logExcerpt !== [])
                        <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
                            <div class="border-b border-zinc-200 bg-zinc-50 px-3 py-2 text-sm font-medium text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-300">
                                {{ __('messages.automation_raw_log') }}
                            </div>
                            <ol class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @foreach ($logExcerpt as $line)
                                    <li class="flex gap-3 px-3 py-2.5" wire:key="panel-log-{{ $panelRun->id }}-{{ $line['id'] }}">
                                        <span class="shrink-0 pt-0.5 font-mono text-xs tabular-nums text-zinc-400 dark:text-zinc-500">
                                            {{ $line['id'] }}
                                        </span>
                                        <div class="min-w-0 flex-1 space-y-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span @class([
                                                    'rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide',
                                                    'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' => $line['step'] === 'purchase_parsed',
                                                    'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => $line['step'] !== 'purchase_parsed',
                                                ])>
                                                    {{ $line['step'] }}
                                                </span>
                                                @if ($line['level'] !== 'info')
                                                    <span class="text-[10px] font-semibold uppercase text-amber-600 dark:text-amber-400">
                                                        {{ $line['level'] }}
                                                    </span>
                                                @endif
                                                @if ($line['ms'] !== null)
                                                    <span class="font-mono text-[10px] text-zinc-400 dark:text-zinc-500">{{ $line['ms'] }}ms</span>
                                                @endif
                                            </div>
                                            <p @class([
                                                'break-words text-sm leading-relaxed text-zinc-700 dark:text-zinc-300',
                                                'font-semibold text-emerald-800 dark:text-emerald-300' => $line['step'] === 'purchase_parsed',
                                            ])>
                                                {{ $line['message'] }}
                                            </p>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap gap-2 border-t border-zinc-100 bg-zinc-50/80 p-4 dark:border-zinc-800 dark:bg-zinc-950/50">
                    @if (! $this->selectedRunIsGlobalLatest)
                        <flux:callout variant="warning" icon="information-circle" class="w-full">
                            {{ __('messages.automation_viewing_older_attempt') }}
                        </flux:callout>
                        @php($latestUuid = $this->latestRunUuidForFulfillment($panelRun->fulfillment_id))
                        @if ($latestUuid !== null && $latestUuid !== $panelRun->uuid)
                            <flux:button variant="ghost" wire:click="selectRun('{{ $latestUuid }}')">
                                {{ __('messages.automation_open_latest_attempt') }}
                            </flux:button>
                        @endif
                    @elseif ($panelRun->status === \App\Enums\FulfillmentAutomationRunStatus::NeedsReview)
                        <flux:button variant="primary" wire:click="markReviewSucceeded('{{ $panelRun->uuid }}')" wire:loading.attr="disabled">
                            {{ __('messages.automation_mark_review_succeeded') }}
                        </flux:button>
                        <flux:button variant="danger" wire:click="markReviewFailed('{{ $panelRun->uuid }}')" wire:loading.attr="disabled">
                            {{ __('messages.automation_mark_review_failed') }}
                        </flux:button>
                    @elseif ($panelRun->status === \App\Enums\FulfillmentAutomationRunStatus::Failed)
                        <flux:button variant="primary" wire:click="retryRun('{{ $panelRun->uuid }}')" wire:loading.attr="disabled">
                            {{ __('messages.retry_automation') }}
                        </flux:button>
                    @elseif ($panelRun->isActive())
                        <flux:button variant="danger" wire:click="cancelRun('{{ $panelRun->uuid }}')" wire:loading.attr="disabled">
                            {{ __('messages.automation_cancel_run') }}
                        </flux:button>
                    @endif
                </div>
            @else
                <div class="flex flex-1 items-center justify-center p-8 text-sm text-zinc-500">
                    {{ __('messages.automation_select_run') }}
                </div>
            @endif
        </div>
    </div>

    {{-- Lightbox --}}
    <div
        x-show="lightbox.open"
        x-cloak
        class="fixed inset-0 z-[90] flex items-center justify-center bg-black/90 p-4 transition-opacity duration-100"
        x-on:click.self="closeLightbox()"
    >
        <button type="button" class="absolute end-4 top-4 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" x-on:click="closeLightbox()">
            <flux:icon icon="x-mark" class="size-6" />
        </button>

        <template x-if="lightbox.items.length > 1">
            <button type="button" class="absolute start-4 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 text-white hover:bg-white/20" x-on:click.stop="prevImage()">
                <flux:icon icon="chevron-left" class="size-6" />
            </button>
        </template>

        <img
            :src="lightbox.src"
            :alt="lightbox.alt"
            class="max-h-[90vh] max-w-[90vw] object-contain"
        />

        <template x-if="lightbox.items.length > 1">
            <button type="button" class="absolute end-4 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 text-white hover:bg-white/20" x-on:click.stop="nextImage()">
                <flux:icon icon="chevron-right" class="size-6" />
            </button>
        </template>

        <p class="absolute bottom-4 left-1/2 -translate-x-1/2 text-sm text-white/90" x-text="(lightbox.index + 1) + ' / ' + lightbox.items.length + ' — ' + lightbox.alt"></p>
    </div>
</div>
