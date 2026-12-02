<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import ListingFilters from '../../components/ListingFilters.vue';
import Pagination from '../../components/Pagination.vue';
import { formatPrice } from '../../format';

const props = defineProps({
    savedSearches: { type: Object, required: true },
    propertyTypes: { type: Array, required: true },
    regions: { type: Array, required: true },
    alertFrequencies: { type: Array, required: true },
    updateSearchUrl: { type: String, required: true },
});

const deletingId = ref(null);
const editDialog = ref(null);
const editForm = useForm({ id: null, criteria: {}, alert_frequency: '' });

function editSearch(search) {
    editForm.clearErrors();
    editForm.id = search.id;
    editForm.criteria = {
        property_type: search.criteria.property_type ?? '',
        region: search.criteria.region ?? '',
        min_bedrooms: search.criteria.min_bedrooms ?? '',
        max_price: search.criteria.max_price ?? '',
    };
    editForm.alert_frequency = search.alert_frequency;
    editDialog.value.showModal();
}

function updateSearch() {
    if (editForm.processing) return;

    editForm.transform((data) => ({
        ...data,
        criteria: Object.fromEntries(selectedCriteria(data.criteria).map(({ key, value }) => [key, value])),
    })).patch(props.updateSearchUrl, {
        preserveScroll: true,
        onSuccess: () => editDialog.value.close(),
    });
}

function deleteSearch(search) {
    if (deletingId.value !== null || !window.confirm(`Delete “${search.name}”?`)) return;

    deletingId.value = search.id;
    router.delete(`/search/delete/${search.id}`, {
        preserveScroll: true,
        onFinish: () => (deletingId.value = null),
    });
}

function selectedCriteria(criteria) {
    return [
        {
            key: 'property_type',
            label: 'Property type',
            format: (type) => props.propertyTypes.find(({ value }) => value === type)?.label ?? type,
        },
        { key: 'region', label: 'Area' },
        { key: 'min_bedrooms', label: 'Minimum bedrooms' },
        { key: 'max_price', label: 'Maximum price', format: formatPrice },
    ].map((criterion) => ({ ...criterion, value: criteria[criterion.key] }))
        .filter(({ value }) => value != null && value !== '');
}

function resultsUrl(criteria) {
    const query = new URLSearchParams(selectedCriteria(criteria).map(({ key, value }) => [key, value]));

    return query.size ? `/?${query}` : '/';
}
</script>

<template>
    <Head title="Saved searches" />

    <AppLayout heading="Saved searches">
        <ul v-if="savedSearches.data.length" class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <li v-for="search in savedSearches.data" :key="search.id" class="rounded-xl border border-slate-200 bg-white p-4">
                <div class="flex items-start justify-between gap-4">
                    <h2 class="font-semibold">{{ search.name }}</h2>
                    <div class="flex shrink-0 gap-3">
                        <button
                            type="button"
                            :disabled="deletingId !== null"
                            :aria-label="`Edit ${search.name}`"
                            class="text-sm font-medium hover:underline disabled:opacity-50"
                            @click="editSearch(search)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            :disabled="deletingId !== null"
                            :aria-label="`Delete ${search.name}`"
                            class="text-sm font-medium text-red-700 hover:underline disabled:opacity-50"
                            @click="deleteSearch(search)"
                        >
                            {{ deletingId === search.id ? 'Deleting…' : 'Delete' }}
                        </button>
                    </div>
                </div>
                <p class="text-sm text-slate-500">{{ search.alert_frequency_label }} alerts</p>
                <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                    <div v-for="criterion in selectedCriteria(search.criteria)" :key="criterion.label">
                        <dt class="text-slate-500">{{ criterion.label }}</dt>
                        <dd class="font-medium">{{ criterion.format ? criterion.format(criterion.value) : criterion.value }}</dd>
                    </div>
                </dl>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <Link
                        :href="resultsUrl(search.criteria)"
                        class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-700"
                    >
                        View Results
                    </Link>
                    <span v-if="search.alerts_available" class="rounded-full bg-emerald-100 px-2 py-1 text-xs font-medium text-emerald-800">
                        New Listings
                    </span>
                </div>
            </li>
        </ul>

        <div v-else class="rounded-xl border border-dashed border-slate-300 p-10 text-center">
            <p class="text-slate-600">{{ savedSearches.links.prev ? 'No saved searches on this page.' : 'You have no saved searches.' }}</p>
            <Link href="/" class="mt-3 inline-block text-sm font-medium underline underline-offset-2">
                Browse listings
            </Link>
        </div>

        <Pagination :meta="savedSearches.meta" :links="savedSearches.links" />

        <dialog
            ref="editDialog"
            aria-labelledby="edit-search-title"
            class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-xl bg-white p-6 shadow-xl backdrop:bg-slate-950/50"
            @cancel="editForm.processing && $event.preventDefault()"
        >
            <h2 id="edit-search-title" class="mb-4 text-lg font-semibold">Edit saved search</h2>

            <ListingFilters
                v-model="editForm.criteria"
                :regions="regions"
                :property-types="propertyTypes"
                :processing="editForm.processing"
                @submit="updateSearch"
            >
                <template #actions>
                    <div class="flex w-full flex-col gap-1">
                        <label for="edit-alert-frequency" class="text-xs font-medium text-slate-600">Alert frequency</label>
                        <select
                            id="edit-alert-frequency"
                            v-model="editForm.alert_frequency"
                            required
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option v-for="frequency in alertFrequencies" :key="frequency.value" :value="frequency.value">
                                {{ frequency.label }}
                            </option>
                        </select>
                    </div>

                    <ul v-if="editForm.hasErrors" role="alert" class="w-full space-y-1 text-sm text-red-700">
                        <li v-for="(message, field) in editForm.errors" :key="field">{{ message }}</li>
                    </ul>

                    <div class="mt-2 flex w-full justify-end gap-3">
                        <button type="button" :disabled="editForm.processing" class="px-3 py-2 text-sm" @click="editDialog.close()">
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white disabled:opacity-50"
                        >
                            {{ editForm.processing ? 'Saving…' : 'Save' }}
                        </button>
                    </div>
                </template>
            </ListingFilters>
        </dialog>
    </AppLayout>
</template>
