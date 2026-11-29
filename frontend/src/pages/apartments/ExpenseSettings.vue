<script setup lang="ts">
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import InputNumber from 'primevue/inputnumber';
import Message from 'primevue/message';
import Skeleton from 'primevue/skeleton';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, ref, watch } from 'vue';
import { apartmentService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import { errorMessage } from '@/shared/errorMessage';
import { expenseTypeLabels, heatingTypeLabels } from '@/shared/constants';
import { formatDateTime } from '@/shared/format';
import type { ExpenseItem, ExpenseType, HeatingType } from '@/types/api';

/** Default expense items for the apartment; bulk accruals use these amounts. */
interface EditedItem {
  expenseType: ExpenseType;
  defaultAmount: number | null;
  chargeTenant: boolean;
  isActive: boolean;
  updatedAt: string;
}

const ITEM_ORDER: Record<ExpenseType, number> = {
  Dues: 0,
  Fuel: 1,
  BuildingRepairs: 2,
  OtherExpenses: 3
};

const apartmentStore = useApartmentStore();
const auth = useAuthStore();
const toast = useToast();

const items = ref<EditedItem[]>([]);
const heatingType = ref<HeatingType | null>(null);
const loading = ref(false);
const saving = ref(false);

const canManage = computed(() => auth.isAuthorized('ApartmentManagement'));
const isIndividualBoiler = computed(() => heatingType.value === 'IndividualBoiler');
const skeletonRows = [0, 1, 2, 3];

function initializeItems(incoming: ExpenseItem[]): EditedItem[] {
  return [...incoming]
    .sort((a, b) => ITEM_ORDER[a.expenseType] - ITEM_ORDER[b.expenseType])
    .map((item) => ({
      expenseType: item.expenseType,
      defaultAmount: item.defaultAmount,
      chargeTenant: item.chargeTenant,
      isActive: item.isActive,
      updatedAt: item.updatedAt
    }));
}

async function load(): Promise<void> {
  const apartmentId = apartmentStore.selectedId;
  if (!apartmentId) {
    items.value = [];
    heatingType.value = null;
    return;
  }

  loading.value = true;

  try {
    const response = await apartmentService.expenseSettings(apartmentId);
    heatingType.value = response.heatingType;
    items.value = initializeItems(response.items);
  } catch (error) {
    items.value = [];
    toast.add({
      severity: 'error',
      summary: 'Error',
      detail: errorMessage(error),
      life: 6000
    });
  } finally {
    loading.value = false;
  }
}

onMounted(load);

watch(() => apartmentStore.selectedId, load);

async function save(): Promise<void> {
  const apartmentId = apartmentStore.selectedId;
  if (!apartmentId) {
    return;
  }

  saving.value = true;

  try {
    const response = await apartmentService.updateExpenseSettings(apartmentId, {
      items: items.value.map((item) => ({
        expenseType: item.expenseType,
        // With individual boilers, the fuel item always accrues TRY 0.
        defaultAmount:
          item.expenseType === 'Fuel' && isIndividualBoiler.value ? 0 : (item.defaultAmount ?? 0),
        chargeTenant: item.chargeTenant,
        isActive: item.isActive
      }))
    });

    heatingType.value = response.heatingType;
    items.value = initializeItems(response.items);

    toast.add({
      severity: 'success',
      summary: 'Saved',
      detail: 'Expense settings updated.',
      life: 4000
    });

    await apartmentStore.loadList();
  } catch (error) {
    toast.add({
      severity: 'error',
      summary: 'Error',
      detail: errorMessage(error),
      life: 6000
    });
  } finally {
    saving.value = false;
  }
}

function isAmountLocked(item: EditedItem): boolean {
  return !canManage.value || (item.expenseType === 'Fuel' && isIndividualBoiler.value);
}
</script>

<template>
  <section class="column">
    <div class="page-title">
      <div>
        <h1>Expense Settings</h1>
        <p>Default expense items for {{ apartmentStore.selectedName }}.</p>
      </div>
    </div>

    <Message v-if="!apartmentStore.selectedId" severity="info">Select an apartment first.</Message>

    <template v-else>
      <Message v-if="!canManage" severity="info" :closable="false">
        You have view-only access and cannot make changes.
      </Message>

      <div class="card column">
        <div class="row wrapping-row">
          <span class="faded">Heating type:</span>
          <Skeleton v-if="loading || !heatingType" width="8rem" height="1.5rem" />
          <Tag
            v-else
            :value="heatingTypeLabels[heatingType]"
            :severity="heatingType === 'CentralHeating' ? 'info' : 'warn'"
          />
        </div>

        <Message v-if="isIndividualBoiler" severity="warn" :closable="false">
          The building uses individual boilers: the fuel item accrues TRY 0 for each member.
        </Message>

        <div v-if="loading" class="column">
          <Skeleton v-for="row in skeletonRows" :key="row" height="3rem" />
        </div>

        <DataTable v-else :value="items" data-key="expenseType">
          <Column header="Expense Type">
            <template #body="{ data }">
              <span class="bold">{{ expenseTypeLabels[data.expenseType as ExpenseType] }}</span>
            </template>
          </Column>

          <Column header="Default Amount" style="width: 14rem">
            <template #body="{ data }">
              <InputNumber
                v-model="data.defaultAmount"
                mode="currency"
                currency="TRY"
                locale="en-US"
                :min="0"
                :max="1000000"
                :disabled="isAmountLocked(data)"
                class="full"
              />
            </template>
          </Column>

          <Column header="Charge tenant">
            <template #body="{ data }">
              <div class="column" style="gap: 0.25rem">
                <div class="row">
                  <Checkbox
                    v-model="data.chargeTenant"
                    :input-id="`tenant-${data.expenseType}`"
                    binary
                    :disabled="!canManage"
                  />
                  <label :for="`tenant-${data.expenseType}`" class="faded">
                    Charge tenant
                  </label>
                </div>
                <small v-if="data.expenseType === 'BuildingRepairs'" class="field-hint">
                  Building repairs are not charged to tenants.
                </small>
              </div>
            </template>
          </Column>

          <Column header="Item active">
            <template #body="{ data }">
              <ToggleSwitch v-model="data.isActive" :disabled="!canManage" />
            </template>
          </Column>

          <Column header="Last Updated">
            <template #body="{ data }">
              <span class="faded">{{ formatDateTime(data.updatedAt) }}</span>
            </template>
          </Column>

          <template #empty>
            <div class="centered faded" style="padding: 1.5rem 0">No expense items found.</div>
          </template>
        </DataTable>

        <div v-if="canManage" class="row">
          <span class="push-right"></span>
          <Button
            label="Undo Changes"
            icon="pi pi-undo"
            severity="secondary"
            text
            :disabled="saving || loading"
            @click="load"
          />
          <Button
            label="Save"
            icon="pi pi-check"
            :loading="saving"
            :disabled="loading"
            @click="save"
          />
        </div>
      </div>
    </template>
  </section>
</template>
