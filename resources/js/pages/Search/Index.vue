<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../components/AppLayout.vue';
import Pagination from '../../components/Pagination.vue';

defineProps({
    savedSearches: { type: [Array, Object], required: true },
});
</script>

<template>
    <Head title="Saved searches" />

    <AppLayout heading="Saved searches">
        <ul v-if="savedSearches.data?.length" class="space-y-3">
            <li v-for="search in savedSearches.data" :key="search.id" class="rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="font-semibold">{{ search.name }}</h2>
                <p class="text-sm text-slate-500">{{ search.alert_frequency_label }} alerts</p>
            </li>
        </ul>

        <div v-else class="rounded-xl border border-dashed border-slate-300 p-10 text-center">
            <p class="text-slate-600">You have no saved searches.</p>
            <Link href="/" class="mt-3 inline-block text-sm font-medium underline underline-offset-2">
                Browse listings
            </Link>
        </div>

        <Pagination v-if="savedSearches.meta" :meta="savedSearches.meta" :links="savedSearches.links" />
    </AppLayout>
</template>
