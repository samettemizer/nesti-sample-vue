<script setup lang="ts">
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import ApartmentForm from '@/pages/apartments/ApartmentForm.vue';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import { errorMessage } from '@/shared/errorMessage';
import { heatingTypeLabels } from '@/shared/constants';
import { formatMoney, formatPhone } from '@/shared/format';
import type { ApartmentListRow, HeatingType } from '@/types/api';

/** List of managed buildings; an alternative way to change the selected apartment. */
const apartmentStore = useApartmentStore();
const auth = useAuthStore();
const toast = useToast();
const router = useRouter();

const formVisible = ref(false);
const edited = ref<ApartmentListRow | null>(null);

const canManage = computed(() => auth.isAuthorized('ApartmentManagement'));
const records = computed(() => apartmentStore.apartments);
const hasPagination = computed(() => records.value.length > 10);

onMounted(async () => {
  if (apartmentStore.isLoaded) {
    return;
  }

  await refreshList();
});

async function refreshList(): Promise<void> {
  try {
    await apartmentStore.loadList();
  } catch (error) {
    toast.add({
      severity: 'error',
      summary: 'Error',
      detail: errorMessage(error),
      life: 6000
    });
  }
}

function openCreationForm(): void {
  edited.value = null;
  formVisible.value = true;
}

function openEditor(row: ApartmentListRow): void {
  edited.value = row;
  formVisible.value = true;
}

function select(row: ApartmentListRow): void {
  apartmentStore.select(row.id);
  toast.add({
    severity: 'success',
    summary: 'Selected apartment changed',
    detail: row.name,
    life: 3000
  });
}

function goToExpenseSettings(row: ApartmentListRow): void {
  apartmentStore.select(row.id);
  void router.push('/apartments/expense-settings');
}

function rowClass(row: ApartmentListRow): Record<string, boolean> {
  return {
    bold: row.id === apartmentStore.selectedId,
    'row-inactive': !row.isActive
  };
}

function paymentDueText(day: number): string {
  return `Day ${day} of each month`;
}
</script>

<template>
  <section class="column">
    <div class="page-title">
      <div>
        <h1>Apartments</h1>
        <p>
          Buildings you manage. Use the "Selected Apartment" box above to choose the apartment
          you want to work with in the panel.
        </p>
      </div>
      <Button
        v-if="canManage"
        label="Create Apartment"
        icon="pi pi-plus"
        @click="openCreationForm"
      />
    </div>

    <div class="card">
      <DataTable
        :value="records"
        :loading="apartmentStore.loading"
        :paginator="hasPagination"
        :rows="10"
        data-key="id"
        :row-class="rowClass"
        removable-sort
      >
        <Column field="name" header="Label" sortable>
          <template #body="{ data }">
            <span class="bold">{{ data.name }}</span>
          </template>
        </Column>

        <Column field="address" header="Address">
          <template #body="{ data }">
            <span class="faded">{{ data.address || '-' }}</span>
          </template>
        </Column>

        <Column field="heatingType" header="Heating Type" sortable>
          <template #body="{ data }">
            <Tag
              :value="heatingTypeLabels[data.heatingType as HeatingType]"
              :severity="data.heatingType === 'CentralHeating' ? 'info' : 'warn'"
            />
          </template>
        </Column>

        <Column field="whatsAppNumber" header="WhatsApp Number">
          <template #body="{ data }">
            {{ formatPhone(data.whatsAppNumber) }}
          </template>
        </Column>

        <Column field="paymentDueDay" header="Payment Due Day" sortable>
          <template #body="{ data }">
            {{ paymentDueText(data.paymentDueDay) }}
          </template>
        </Column>

        <Column
          field="memberCount"
          header="Member Count"
          sortable
          body-class="right-aligned"
          header-class="right-aligned"
        >
          <template #body="{ data }">
            {{ data.memberCount }}
          </template>
        </Column>

        <Column
          field="totalDebt"
          header="Total Debt"
          sortable
          body-class="right-aligned"
          header-class="right-aligned"
        >
          <template #body="{ data }">
            <span class="debt-amount">{{ formatMoney(data.totalDebt) }}</span>
          </template>
        </Column>

        <Column
          field="totalCredit"
          header="Total Credit"
          sortable
          body-class="right-aligned"
          header-class="right-aligned"
        >
          <template #body="{ data }">
            <span class="credit-amount">{{ formatMoney(data.totalCredit) }}</span>
          </template>
        </Column>

        <Column field="isActive" header="Status" sortable>
          <template #body="{ data }">
            <Tag
              :value="data.isActive ? 'Active' : 'Inactive'"
              :severity="data.isActive ? 'success' : 'danger'"
            />
          </template>
        </Column>

        <Column header="Actions" style="width: 1%; white-space: nowrap">
          <template #body="{ data }">
            <div class="row" style="gap: 0.25rem">
              <Button
                label="Select"
                icon="pi pi-check-circle"
                size="small"
                severity="secondary"
                outlined
                :disabled="data.id === apartmentStore.selectedId"
                @click="select(data)"
              />
              <Button
                v-if="canManage"
                label="Edit"
                icon="pi pi-pencil"
                size="small"
                severity="secondary"
                text
                @click="openEditor(data)"
              />
              <Button
                v-if="canManage"
                label="Expense Settings"
                icon="pi pi-sliders-h"
                size="small"
                severity="secondary"
                text
                @click="goToExpenseSettings(data)"
              />
            </div>
          </template>
        </Column>

        <template #empty>
          <div class="centered faded" style="padding: 1.5rem 0">
            No apartments yet. Add your first building using "Create Apartment".
          </div>
        </template>
      </DataTable>
    </div>

    <ApartmentForm
      v-model:visible="formVisible"
      :edited="edited"
      @saved="refreshList"
    />
  </section>
</template>
