<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../components/AppLayout.vue';
import ListingCard from '../../components/ListingCard.vue';
import ListingFilters from '../../components/ListingFilters.vue';
import Pagination from '../../components/Pagination.vue';

const props = defineProps({
    listings: { type: Object, required: true },
    branches: { type: Array, required: true },
    propertyTypes: { type: Array, required: true },
    alertFrequencies: { type: Array, required: true },
    saveSearchUrl: { type: String, required: true },
    filters: { type: Object, required: true },
});

const processing = ref(false);
const saveDialog = ref(null);
const searchName = ref('');
const alertFrequency = ref('');
const saving = ref(false);
const saveError = ref('');
const saveStatus = ref('');
const regions = computed(() => [...new Set(props.branches.map((branch) => branch.region))].sort());

// Seeded from the server so the filter form survives a refresh, a shared link
// or the back button — the query string is the single source of truth.
const form = ref({
    property_type: props.filters.property_type ?? '',
    region: props.filters.region ?? '',
    min_bedrooms: props.filters.min_bedrooms ?? '',
    max_price: props.filters.max_price ?? '',
});

function selectedCriteria() {
    return Object.fromEntries(
        Object.entries(form.value).filter(([, value]) => value !== '' && value !== null),
    );
}

function search() {
    router.get('/', selectedCriteria(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        // Inertia cancels the in-flight visit when a new one starts, so rapid
        // searches can't land out of order.
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
    });
}

function reset() {
    form.value = { property_type: '', region: '', min_bedrooms: '', max_price: '' };
    search();
}

function saveFilters() {
    searchName.value = '';
    alertFrequency.value = props.alertFrequencies[0]?.value ?? '';
    saveError.value = '';
    saveStatus.value = '';
    saveDialog.value.showModal();
}

async function submitSavedSearch() {
    if (saving.value) return;

    saving.value = true;
    saveError.value = '';

    try {
        const response = await fetch(props.saveSearchUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({
                name: searchName.value.trim(),
                criteria: selectedCriteria(),
                alert_frequency: alertFrequency.value,
            }),
        });

        if (response.status === 422) {
            const { message } = await response.json();
            saveError.value = message;
        } else if (response.ok) {
            saveDialog.value.close();
            saveStatus.value = 'Search saved.';
        } else {
            saveError.value = 'Could not save the search. Please try again.';
        }
    } catch {
        saveError.value = 'Could not save the search. Please try again.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Head title="Properties for sale" />

    <AppLayout heading="Properties for sale" subheading="Across our branches.">
        <ListingFilters
            v-model="form"
            :regions="regions"
            :property-types="propertyTypes"
            :processing="processing"
            @submit="search"
            @reset="reset"
            @save-filters="saveFilters"
        />

        <p role="status" :class="saveStatus && 'mb-4 text-sm text-green-700'">{{ saveStatus }}</p>

        <dialog
            ref="saveDialog"
            aria-labelledby="save-search-title"
            class="m-auto w-[calc(100%-2rem)] max-w-md rounded-xl bg-white p-6 shadow-xl backdrop:bg-slate-950/50"
            @cancel="saving && $event.preventDefault()"
        >
            <h2 id="save-search-title" class="mb-4 text-lg font-semibold">Save search</h2>

            <form class="space-y-4" @submit.prevent="submitSavedSearch">
                <div>
                    <label for="search-name" class="mb-1 block text-sm font-medium">Search name</label>
                    <input
                        id="search-name"
                        v-model.trim="searchName"
                        type="text"
                        required
                        maxlength="255"
                        autofocus
                        :disabled="saving"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div>
                    <label for="alert-frequency" class="mb-1 block text-sm font-medium">Alert frequency</label>
                    <select
                        id="alert-frequency"
                        v-model="alertFrequency"
                        required
                        :disabled="saving"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option v-for="frequency in alertFrequencies" :key="frequency.value" :value="frequency.value">
                            {{ frequency.label }}
                        </option>
                    </select>
                </div>

                <p v-if="saveError" role="alert" class="text-sm text-red-700">{{ saveError }}</p>

                <div class="flex justify-end gap-3">
                    <button type="button" :disabled="saving" class="px-3 py-2 text-sm" @click="saveDialog.close()">
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="saving || !searchName"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white disabled:opacity-50"
                    >
                        {{ saving ? 'Saving…' : 'Save' }}
                    </button>
                </div>
            </form>
        </dialog>

        <p class="mb-4 text-sm text-slate-500" aria-live="polite">
            <span v-if="processing">Loading…</span>
            <span v-else>{{ listings.meta.total }} listing(s) found</span>
        </p>

        <div
            v-if="listings.data.length"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
            :class="processing && 'opacity-50 transition'"
        >
            <ListingCard
                v-for="listing in listings.data"
                :key="listing.id"
                :listing="listing"
            />
        </div>

        <p
            v-else
            class="rounded-xl border border-dashed border-slate-300 p-10 text-center text-slate-500"
        >
            No listings match those filters.
        </p>

        <Pagination :meta="listings.meta" :links="listings.links" />
    </AppLayout>
</template>
