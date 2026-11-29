import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { apartmentService } from '@/api/services';
import { storeKeys } from '@/api/client';
import type { ApartmentListRow } from '@/types/api';

/**
 * "Selected Apartment" state. If there is only one apartment, it is selected automatically;
 * if there are multiple apartments, the last selection is restored from localStorage.
 */
export const useApartmentStore = defineStore('apartment', () => {
  const apartments = ref<ApartmentListRow[]>([]);
  const selectedId = ref<string | null>(localStorage.getItem(storeKeys.selectedApartment));
  const loading = ref(false);
  const isLoaded = ref(false);

  const selected = computed(
    () => apartments.value.find((apartment) => apartment.id === selectedId.value) ?? null
  );

  const selectedName = computed(() => selected.value?.name ?? 'No apartment selected');

  function select(apartmentId: string | null): void {
    selectedId.value = apartmentId;

    if (apartmentId) {
      localStorage.setItem(storeKeys.selectedApartment, apartmentId);
      return;
    }

    localStorage.removeItem(storeKeys.selectedApartment);
  }

  /** Ensures that the selection is still valid after the list is refreshed. */
  function validateSelection(): void {
    if (apartments.value.length === 0) {
      select(null);
      return;
    }

    const isValid = apartments.value.some((apartment) => apartment.id === selectedId.value);
    if (isValid) {
      return;
    }

    // Select the only record, or fall back to the first record if the previous selection is invalid.
    select(apartments.value[0].id);
  }

  async function loadList(): Promise<void> {
    loading.value = true;

    try {
      apartments.value = await apartmentService.list();
      validateSelection();
      isLoaded.value = true;
    } finally {
      loading.value = false;
    }
  }

  /** Clears the list on sign-out; the selection preference is intentionally preserved. */
  function clear(): void {
    apartments.value = [];
    isLoaded.value = false;
  }

  return {
    apartments,
    selectedId,
    selected,
    selectedName,
    loading,
    isLoaded,
    select,
    loadList,
    clear
  };
});
