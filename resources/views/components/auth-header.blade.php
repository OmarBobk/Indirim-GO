@props([
    'title',
    'description',
])

<div {{ $attributes->class(['flex w-full flex-col gap-2 text-start']) }}>
    <h1 class="text-balance text-2xl font-bold leading-snug text-zinc-950 sm:text-3xl dark:text-zinc-50">
        {{ $title }}
    </h1>
    <p class="text-pretty text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">
        {{ $description }}
    </p>
</div>
