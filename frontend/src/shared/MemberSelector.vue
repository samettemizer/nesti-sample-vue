<script setup lang="ts">
import AutoComplete, { type AutoCompleteCompleteEvent } from 'primevue/autocomplete';
import { ref } from 'vue';
import { memberService } from '@/api/services';
import type { MemberListRow } from '@/types/api';

/**
 * Member search box (unit number / name / phone). Used by the transaction form and filters.
 * v-model carries the member row directly; the caller reads the id itself.
 */
const selected = defineModel<MemberListRow | null>({ required: true });

const { apartmentId, isInvalid = false } = defineProps<{
  apartmentId: string | null;
  isInvalid?: boolean;
}>();

const suggestions = ref<MemberListRow[]>([]);
const searching = ref(false);

async function search(event: AutoCompleteCompleteEvent): Promise<void> {
  if (!apartmentId) {
    suggestions.value = [];
    return;
  }

  searching.value = true;

  try {
    const response = await memberService.list({
      apartmentId,
      search: event.query,
      activeOnly: true,
      sortBy: 'unitNumber',
      sortDirection: 'asc',
      page: 1,
      pageSize: 20
    });

    suggestions.value = response.page.items;
  } catch {
    suggestions.value = [];
  } finally {
    searching.value = false;
  }
}
</script>

<template>
  <AutoComplete
    v-model="selected"
    :suggestions="suggestions"
    :loading="searching"
    :invalid="isInvalid"
    :disabled="!apartmentId"
    option-label="fullName"
    placeholder="Search by unit number, name or phone"
    dropdown
    force-selection
    complete-on-focus
    class="full"
    @complete="search"
  >
    <template #option="{ option }">
      <div class="column" style="gap: 0.125rem">
        <span class="bold">{{ option.unitNumber }} · {{ option.fullName }}</span>
        <span class="field-hint">{{ option.phoneNumber }}</span>
      </div>
    </template>
  </AutoComplete>
</template>
