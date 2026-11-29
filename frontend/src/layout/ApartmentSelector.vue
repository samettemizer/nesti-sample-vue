<script setup lang="ts">
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { computed } from 'vue';
import { useApartmentStore } from '@/stores/apartmentStore';
import { formatMoney } from '@/shared/format';

const apartmentStore = useApartmentStore();

const selection = computed({
  get: () => apartmentStore.selectedId,
  set: (value: string | null) => apartmentStore.select(value)
});

// Disable the selector when there is only one apartment; there are no other options.
const isSingleApartment = computed(() => apartmentStore.apartments.length <= 1);
</script>

<template>
  <div class="row">
    <span class="faded">Selected Apartment:</span>

    <Select
      v-model="selection"
      :options="apartmentStore.apartments"
      option-label="name"
      option-value="id"
      :loading="apartmentStore.loading"
      :disabled="isSingleApartment"
      placeholder="Select an apartment"
      empty-message="No registered apartments"
      style="min-width: 15rem"
    >
      <template #option="{ option }">
        <div class="column" style="gap: 0.125rem">
          <span class="bold">{{ option.name }}</span>
          <span class="field-hint">
            {{ option.memberCount }} members · debt {{ formatMoney(option.totalDebt) }}
          </span>
        </div>
      </template>
    </Select>

    <Tag v-if="apartmentStore.selected && !apartmentStore.selected.isActive" severity="warn" value="Inactive" />
  </div>
</template>
