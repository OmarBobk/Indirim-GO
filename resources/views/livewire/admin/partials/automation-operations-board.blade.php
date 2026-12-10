@php
    $ops = $this->operationsDashboard;
    $sections = [
        ['key' => 'attention', 'title' => __('automation_workspace.attention'), 'items' => $ops->needsAttention],
        ['key' => 'working', 'title' => __('messages.automation_working_now'), 'items' => $ops->workingNow],
        ['key' => 'recovery', 'title' => __('messages.automation_waiting_for_automation_recovery'), 'items' => $ops->waitingRecovery],
        ['key' => 'supplier', 'title' => __('messages.automation_waiting_for_supplier'), 'items' => $ops->waitingSupplier],
        ['key' => 'reconcile', 'title' => __('messages.automation_scheduled_reconciliation'), 'items' => $ops->scheduledReconcile],
    ];
    $canViewFulfillments = auth()->user()?->can('viewAny', \App\Models\Fulfillment::class);
@endphp

@if ($view === 'queues')
    <section class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" wire:key="automation-work-queues">
        <div class="flex items-center gap-2">
            <flux:heading size="sm">{{ __('automation_workspace.attention') }}</flux:heading>
            <flux:badge size="sm" :color="$ops->needsAttention === [] ? 'zinc' : 'amber'">{{ count($ops->needsAttention) }}</flux:badge>
        </div>
        @if ($ops->needsAttention === [])
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">{{ __('automation_workspace.no_attention') }}</p>
        @endif
        @foreach ($sections as $section)
            @continue($section['items'] === [])
            @if ($section['key'] === 'attention')
                @include('livewire.admin.partials.automation-operation-list', ['section' => $section, 'recent' => false])
            @else
                <details class="mt-3 border-t border-zinc-200 pt-2 dark:border-zinc-700" wire:key="automation-queue-{{ $section['key'] }}">
                    <summary class="auto-summary">{{ $section['title'] }} <span class="auto-count">{{ count($section['items']) }}</span></summary>
                    @include('livewire.admin.partials.automation-operation-list', ['section' => $section, 'recent' => false])
                </details>
            @endif
        @endforeach
    </section>
@else
    <div class="auto-secondary" wire:key="automation-secondary">
        <details class="auto-panel rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <summary class="auto-summary">{{ __('automation_workspace.recent_attempts') }} <span class="auto-count">{{ count($ops->recentOutcomes) }}</span></summary>
            @if ($ops->recentOutcomes === [])
                <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.automation_ops_section_empty') }}</p>
            @else
                @include('livewire.admin.partials.automation-operation-list', [
                    'section' => ['key' => 'recent', 'items' => $ops->recentOutcomes],
                    'recent' => true,
                ])
            @endif
        </details>

        @php
            $alerts = ['disabled', 'unavailable', 'paused_manual', 'paused_auto', 'probe_required', 'degraded', 'attention'];
            $alertCount = collect($ops->healthCards)->whereIn('state', $alerts)->count();
        @endphp
        <details class="auto-panel rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <summary class="auto-summary">
                {{ __('messages.automation_ops_health_heading') }}
                @if ($alertCount > 0)
                    <span class="auto-count auto-warning">{{ __('automation_workspace.health_alerts', ['count' => $alertCount]) }}</span>
                @endif
            </summary>
            <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-300">{{ __('automation_workspace.health_help') }}</p>
            <ul class="mt-3 divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($ops->healthCards as $card)
                    <li class="py-2" wire:key="health-{{ $card->key }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <span class="text-sm font-medium">{{ $card->label }}</span>
                            <span @class(['auto-count', 'auto-warning' => in_array($card->state, $alerts, true)])>
                                {{ trans()->has('automation_workspace.health_state.'.$card->state) ? __('automation_workspace.health_state.'.$card->state) : \Illuminate\Support\Str::headline($card->state) }}
                            </span>
                        </div>
                        @if ($card->reason)
                            <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $card->reason }}</p>
                        @endif
                        @if ($card->meta !== [])
                            <details class="mt-1">
                                <summary class="auto-summary text-xs">{{ __('automation_workspace.technical') }}</summary>
                                <dl class="space-y-1 text-xs text-zinc-600 dark:text-zinc-300">
                                    @foreach ($card->meta as $key => $value)
                                        @if ($value !== null && $value !== '')
                                            <div class="auto-tech-row"><dt>{{ $key }}</dt><dd dir="ltr">{{ is_bool($value) ? ($value ? __('messages.yes') : __('messages.no')) : $value }}</dd></div>
                                        @endif
                                    @endforeach
                                </dl>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    </div>
@endif
