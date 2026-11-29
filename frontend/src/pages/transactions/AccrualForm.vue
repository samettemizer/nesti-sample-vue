<script setup lang="ts">
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import Divider from 'primevue/divider';
import InputNumber from 'primevue/inputnumber';
import Message from 'primevue/message';
import MultiSelect from 'primevue/multiselect';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { ref, watch } from 'vue';
import { transactionService } from '@/api/services';
import { formatPeriod, formatMoney, toDateText } from '@/shared/format';
import { fieldErrors, errorMessage } from '@/shared/errorMessage';
import { monthOptions, expenseTypeLabels, expenseTypeOptions } from '@/shared/constants';
import type { ExpenseType, AccrualItemSummary, CreateAccrualResponse } from '@/types/api';

/** Creates bulk accruals for all active apartment members for the selected period. */
const visible = defineModel<boolean>('visible', { required: true });

const { apartmentId } = defineProps<{
  apartmentId: string;
}>();

const emit = defineEmits<{
  (e: 'saved', response: CreateAccrualResponse): void;
}>();

const toast = useToast();

const today = new Date();

const year = ref<number | null>(today.getFullYear());
const month = ref<number | null>(today.getMonth() + 1);
const expenseTypes = ref<ExpenseType[]>([]);
const dueDate = ref<Date | null>(null);
const description = ref('');

const saving = ref(false);
const errors = ref<Record<string, string>>({});
const result = ref<CreateAccrualResponse | null>(null);

function prepareForm(): void {
  const now = new Date();
  year.value = now.getFullYear();
  month.value = now.getMonth() + 1;
  expenseTypes.value = [];
  dueDate.value = null;
  description.value = '';
  errors.value = {};
  result.value = null;
}

watch(visible, (open) => {
  if (open) {
    prepareForm();
  }
});

function validate(): boolean {
  const found: Record<string, string> = {};

  if (year.value === null || year.value < 2000 || year.value > 2100) {
    found.year = 'The period year must be between 2000 and 2100.';
  }

  if (month.value === null) {
    found.month = 'Select a period month.';
  }

  errors.value = found;
  return Object.keys(found).length === 0;
}

async function save(): Promise<void> {
  if (!validate()) {
    return;
  }

  saving.value = true;

  try {
    const response = await transactionService.createAccrual({
      apartmentId,
      year: year.value!,
      month: month.value!,
      expenseTypes: expenseTypes.value.length > 0 ? [...expenseTypes.value] : null,
      dueDate: toDateText(dueDate.value),
      description: description.value.trim() || null
    });

    result.value = response;

    toast.add({
      severity: 'success',
      summary: 'Accrual completed',
      detail: `${formatPeriod(response.year, response.month)} period: ${response.createdRecordCount} records created, ${response.skippedRecordCount} records skipped. Total ${formatMoney(response.totalAmount)}.`,
      life: 8000
    });

    emit('saved', response);
  } catch (error) {
    errors.value = fieldErrors(error);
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

function close(): void {
  visible.value = false;
}

function itemLabel(item: AccrualItemSummary): string {
  return expenseTypeLabels[item.expenseType];
}
</script>

<template>
  <Dialog
    v-model:visible="visible"
    modal
    header="Monthly Bulk Accrual"
    :style="{ width: '42rem' }"
    :breakpoints="{ '48rem': '95vw' }"
  >
    <Message severity="info" :closable="false">
      This operation is idempotent: member and expense item combinations already recorded for the period are skipped.
      If the building uses individual boilers, fuel is recorded as TRY 0. Tenants are not charged for building repairs.
    </Message>

    <div class="form-grid" style="margin-top: 1rem">
      <div class="form-field">
        <label class="required" for="accruals-year">Period Year</label>
        <InputNumber
          id="accruals-year"
          v-model="year"
          :use-grouping="false"
          :min="2000"
          :max="2100"
          :invalid="Boolean(errors.year)"
          class="full"
          input-class="full"
        />
        <Message v-if="errors.year" severity="error" size="small" variant="simple">
          {{ errors.year }}
        </Message>
      </div>

      <div class="form-field">
        <label class="required" for="accruals-month">Period Month</label>
        <Select
          id="accruals-month"
          v-model="month"
          :options="monthOptions"
          option-label="label"
          option-value="value"
          placeholder="Select a month"
          :invalid="Boolean(errors.month)"
          class="full"
        />
        <Message v-if="errors.month" severity="error" size="small" variant="simple">
          {{ errors.month }}
        </Message>
      </div>

      <div class="form-field full-width">
        <label for="accruals-expense-types">Expense Types</label>
        <MultiSelect
          id="accruals-expense-types"
          v-model="expenseTypes"
          :options="expenseTypeOptions"
          option-label="label"
          option-value="value"
          display="chip"
          placeholder="All"
          :invalid="Boolean(errors.expenseTypes)"
          class="full"
        />
        <span class="field-hint">
          Leave empty to create accruals for all active expense items in the apartment.
        </span>
        <Message v-if="errors.expenseTypes" severity="error" size="small" variant="simple">
          {{ errors.expenseTypes }}
        </Message>
      </div>

      <div class="form-field">
        <label for="accruals-dueDate">Due Date</label>
        <DatePicker
          id="accruals-dueDate"
          v-model="dueDate"
          date-format="mm/dd/yy"
          show-icon
          show-button-bar
          :invalid="Boolean(errors.dueDate)"
          class="full"
        />
        <span class="field-hint">Optional; if entered, it applies to all created records.</span>
        <Message v-if="errors.dueDate" severity="error" size="small" variant="simple">
          {{ errors.dueDate }}
        </Message>
      </div>

      <div class="form-field full-width">
        <label for="accruals-description">Description</label>
        <Textarea
          id="accruals-description"
          v-model="description"
          rows="2"
          :maxlength="500"
          auto-resize
          class="full-width full"
          :invalid="Boolean(errors.description)"
        />
        <Message v-if="errors.description" severity="error" size="small" variant="simple">
          {{ errors.description }}
        </Message>
      </div>
    </div>

    <template v-if="result">
      <Divider />

      <h3 style="margin: 0 0 0.75rem">Results for {{ formatPeriod(result.year, result.month) }}</h3>

      <div class="summary-grid">
        <div class="summary-card">
          <span class="label">Members Covered</span>
          <span class="value">{{ result.memberCount }}</span>
        </div>
        <div class="summary-card">
          <span class="label">Records Created</span>
          <span class="value">{{ result.createdRecordCount }}</span>
        </div>
        <div class="summary-card">
          <span class="label">Records Skipped</span>
          <span class="value faded">{{ result.skippedRecordCount }}</span>
        </div>
        <div class="summary-card">
          <span class="label">Total Amount</span>
          <span class="value debt-amount">{{ formatMoney(result.totalAmount) }}</span>
        </div>
      </div>

      <DataTable :value="result.items" data-key="expenseType" size="small" style="margin-top: 1rem">
        <template #empty>No new records were created for this period.</template>

        <Column header="Expense Type">
          <template #body="{ data }">{{ itemLabel(data) }}</template>
        </Column>

        <Column header="Record Count" header-class="right-aligned">
          <template #body="{ data }">
            <div class="right-aligned">{{ data.recordCount }}</div>
          </template>
        </Column>

        <Column header="Total Amount" header-class="right-aligned">
          <template #body="{ data }">
            <div class="right-aligned bold debt-amount">{{ formatMoney(data.totalAmount) }}</div>
          </template>
        </Column>
      </DataTable>
    </template>

    <template #footer>
      <Button
        :label="result ? 'Close' : 'Cancel'"
        severity="secondary"
        :text="!result"
        :disabled="saving"
        @click="close"
      />
      <Button
        v-if="!result"
        label="Create Accrual"
        icon="pi pi-calendar-plus"
        :loading="saving"
        @click="save"
      />
    </template>
  </Dialog>
</template>
