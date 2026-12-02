<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    heading: { type: String, required: true },
    subheading: { type: String, default: null },
});
</script>

<template>
    <div class="mx-auto max-w-5xl px-4 py-10">
        <header class="mb-8">
            <nav class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm font-medium text-slate-500">
                <Link href="/" class="transition hover:text-slate-900">Street Listings</Link>
                <Link href="/my_searches" class="transition hover:text-slate-900">Saved Searches</Link>
            </nav>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">{{ heading }}</h1>
            <p v-if="subheading" class="mt-1 text-slate-500">{{ subheading }}</p>
        </header>

        <main>
            <slot />
        </main>
    </div>
</template>
