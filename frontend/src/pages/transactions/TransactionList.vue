<script setup lang="ts">
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable, { type DataTablePageEvent } from 'primevue/datatable';
import DatePicker from 'primevue/datepicker';
import InputNumber from 'primevue/inputnumber';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, ref, watch } from 'vue';
import { transactionService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import {
  formatPeriod,
  formatMoney,
  formatDate,
  toDateText,
  formatDateTime,
  isOverdue
} from '@/shared/format';
import { errorMessage } from '@/shared/errorMessage';
import {
  monthOptions,
  balanceStatusLabels,
  expenseTypeLabels,
  expenseTypeOptions,
  transactionDirectionLabels,
  transactionDirectionOptions,
  pageSizeOptions
} from '@/shared/constants';
import MemberSelector from '@/shared/MemberSelector.vue';
import TransactionForm from '@/pages/transactions/TransactionForm.vue';
import AccrualForm from '@/pages/transactions/AccrualForm.vue';
import type { ExpenseType, TransactionRow, TransactionDirection, MemberListRow } from '@/types/api';

/** Apartment transaction ledger: filtered list, summary totals, and entry forms. */
const apartmentStore = useApartmentStore();
const auth = useAuthStore();
const toast = useToast();
const confirm = useConfirm();

const records = ref<TransactionRow[]>([]);
const totalRecords = ref(0);
const totalAccrual = ref(0);
const totalPayment = ref(0);
const page = ref(1);
const pageSize = ref(25);
const loading = ref(false);
const deletingId = ref<string | null>(null);

const memberFilter = ref<MemberListRow | null>(null);
const expenseTypeFilter = ref<ExpenseType | null>(null);
const directionFilter = ref<TransactionDirection | null>(null);
const startFilter = ref<Date | null>(null);
const endFilter = ref<Date | null>(null);
const periodYearFilter = ref<number | null>(null);
const periodMonthFilter = ref<number | null>(null);

const transactionFormOpen = ref(false);
const accrualFormOpen = ref(false);

const canWrite = computed(() => auth.isAuthorized('TransactionManagement'));
const netBalance = computed(() => totalAccrual.value - totalPayment.value);

const netBalanceDescription = computed(() => {
  if (netBalance.value > 0) {
    return 'Total accruals exceed payments; the filtered records show a net debt.';
  }

  return netBalance.value < 0
    ? 'Total payments exceed accruals; the filtered records show a net credit.'
    : 'Total accruals and payments are equal.';
});

async function load(): Promise<void> {
  const apartmentId = apartmentStore.selectedId;
  if (!apartmentId) {
    records.value = [];
    totalRecords.value = 0;
    totalAccrual.value = 0;
    totalPayment.value = 0;
    return;
  }

  loading.value = true;

  try {
    const response = await transactionService.list({
      apartmentId,
      memberId: memberFilter.value?.id ?? null,
      expenseType: expenseTypeFilter.value,
      direction: directionFilter.value,
      startDate: toDateText(startFilter.value),
      endDate: toDateText(endFilter.value),
      periodYear: periodYearFilter.value,
      periodMonth: periodMonthFilter.value,
      page: page.value,
      pageSize: pageSize.value
    });

    records.value = response.page.items;
    totalRecords.value = response.page.totalCount;
    page.value = response.page.page;
    pageSize.value = response.page.pageSize;
    totalAccrual.value = response.totalAccrual;
    totalPayment.value = response.totalPayment;
  } catch (error) {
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

function reload(): void {
  page.value = 1;
  void load();
}

function pageChanged(event: DataTablePageEvent): void {
  page.value = event.first / event.rows + 1;
  pageSize.value = event.rows;
  void load();
}

function clearFilters(): void {
  memberFilter.value = null;
  expenseTypeFilter.value = null;
  directionFilter.value = null;
  startFilter.value = null;
  endFilter.value = null;
  periodYearFilter.value = null;
  periodMonthFilter.value = null;
}

function remove(row: TransactionRow): void {
  const apartmentId = apartmentStore.selectedId;
  if (!apartmentId) {
    return;
  }

  confirm.require({
    header: 'Delete Transaction?',
    message: 'The transaction will be deleted and the member’s balance recalculated. Do you want to continue?',
    icon: 'pi pi-exclamation-triangle',
    acceptLabel: 'Yes',
    rejectLabel: 'No',
    acceptProps: { severity: 'danger' },
    accept: async () => {
      deletingId.value = row.id;

      try {
        const response = await transactionService.remove(apartmentId, row.id);

        toast.add({
          severity: 'success',
          summary: 'Transaction deleted',
          detail: `${row.unitNumber} · ${row.fullName} — new balance: ${formatMoney(response.newBalance)} (${balanceStatusLabels[response.balanceStatus]})`,
          life: 6000
        });

        await load();
      } catch (error) {
        toast.add({
          severity: 'error',
          summary: 'Error',
          detail: errorMessage(error),
          life: 6000
        });
      } finally {
        deletingId.value = null;
      }
    }
  });
}

function expenseTypeLabel(row: TransactionRow): string {
  return expenseTypeLabels[row.expenseType];
}

function directionLabel(row: TransactionRow): string {
  return transactionDirectionLabels[row.direction];
}

function shortenDescription(description: string | null | undefined): string {
  if (!description) {
    return '-';
  }

  return description.length > 40 ? `${description.slice(0, 40)}…` : description;
}

watch(
  [
    memberFilter,
    expenseTypeFilter,
    directionFilter,
    startFilter,
    endFilter,
    periodYearFilter,
    periodMonthFilter
  ],
  reload
);

// When the apartment changes, preserve filters and reload the list from the first page.
watch(() => apartmentStore.selectedId, reload);

onMounted(() => {
  void load();
});
</script>

<template>
  <section class="column">
    <header class="page-title">
      <div>
        <h1>Transactions</h1>
        <p>{{ apartmentStore.selectedName }}</p>
      </div>

      <div class="row push-right">
        <Button
          v-if="canWrite"
          label="Add Transaction"
          icon="pi pi-plus"
          :disabled="!apartmentStore.selectedId"
          @click="transactionFormOpen = true"
        />
        <Button
          v-if="canWrite"
          label="Monthly Accrual"
          icon="pi pi-calendar-plus"
          severity="secondary"
          :disabled="!apartmentStore.selectedId"
          @click="accrualFormOpen = true"
        />
      </div>
    </header>

    <Message v-if="!apartmentStore.selectedId" severity="info" :closable="false">
      Select an apartment first.
    </Message>

    <template v-else>
      <div class="summary-grid">
        <div class="summary-card">
          <span class="label">Total Accruals</span>
          <span class="value debt-amount">{{ formatMoney(totalAccrual) }}</span>
        </div>
        <div class="summary-card">
          <span class="label">Total Payments</span>
          <span class="value credit-amount">{{ formatMoney(totalPayment) }}</span>
        </div>
        <div class="summary-card">
          <span class="label">Net Balance</span>
          <span class="value" :class="netBalance > 0 ? 'debt-amount' : 'credit-amount'">
            {{ formatMoney(netBalance) }}
          </span>
          <span class="field-hint">{{ netBalanceDescription }}</span>
        </div>
      </div>

      <div class="card">
        <div class="form-grid">
          <div class="form-field">
            <label>Member</label>
            <div class="row">
              <MemberSelector v-model="memberFilter" :apartment-id="apartmentStore.selectedId" />
              <Button
                icon="pi pi-times"
                severity="secondary"
                outlined
                aria-label="Clear member filter"
                :disabled="!memberFilter"
                @click="memberFilter = null"
              />
            </div>
          </div>

          <div class="form-field">
            <label>Expense Type</label>
            <Select
              v-model="expenseTypeFilter"
              :options="expenseTypeOptions"
              option-label="label"
              option-value="value"
              placeholder="All"
              show-clear
              class="full"
            />
          </div>

          <div class="form-field">
            <label>Transaction Direction</label>
            <Select
              v-model="directionFilter"
              :options="transactionDirectionOptions"
              option-label="label"
              option-value="value"
              placeholder="All"
              show-clear
              class="full"
            />
          </div>

          <div class="form-field">
            <label>Start Date</label>
            <DatePicker
              v-model="startFilter"
              date-format="mm/dd/yy"
              show-icon
              show-button-bar
              class="full"
            />
          </div>

          <div class="form-field">
            <label>End Date</label>
            <DatePicker
              v-model="endFilter"
              date-format="mm/dd/yy"
              show-icon
              show-button-bar
              class="full"
            />
          </div>

          <div class="form-field">
            <label>Period Year</label>
            <InputNumber
              v-model="periodYearFilter"
              :use-grouping="false"
              :min="2000"
              :max="2100"
              placeholder="All"
              class="full"
              input-class="full"
            />
          </div>

          <div class="form-field">
            <label>Period Month</label>
            <Select
              v-model="periodMonthFilter"
              :options="monthOptions"
              option-label="label"
              option-value="value"
              placeholder="All"
              show-clear
              class="full"
            />
          </div>

          <div class="form-field">
            <label>&nbsp;</label>
            <Button
              label="Clear Filters"
              icon="pi pi-filter-slash"
              severity="secondary"
              outlined
              @click="clearFilters"
            />
          </div>
        </div>
      </div>

      <div class="card">
        <DataTable
          :value="records"
          lazy
          paginator
          :rows="pageSize"
          :total-records="totalRecords"
          :first="(page - 1) * pageSize"
          :loading="loading"
          :rows-per-page-options="pageSizeOptions"
          data-key="id"
          size="small"
          striped-rows
          @page="pageChanged"
        >
          <template #empty>No transactions match the selected filters.</template>

          <Column header="Transaction Date" style="min-width: 8rem">
            <template #body="{ data }">{{ formatDate(data.transactionDate) }}</template>
          </Column>

          <Column field="unitNumber" header="Unit Number" style="min-width: 6rem" />

          <Column field="fullName" header="Full Name" style="min-width: 11rem" />

          <Column header="Expense Type" style="min-width: 8rem">
            <template #body="{ data }">{{ expenseTypeLabel(data) }}</template>
          </Column>

          <Column header="Direction" style="min-width: 8rem">
            <template #body="{ data }">
              <Tag
                :severity="data.direction === 'Accrual' ? 'danger' : 'success'"
                :value="directionLabel(data)"
              />
            </template>
          </Column>

          <Column header="Amount" style="min-width: 8rem">
            <template #body="{ data }">
              <div
                class="right-aligned bold"
                :class="data.direction === 'Accrual' ? 'debt-amount' : 'credit-amount'"
              >
                {{ formatMoney(data.amount) }}
              </div>
            </template>
          </Column>

          <Column header="Period" style="min-width: 6rem">
            <template #body="{ data }">{{ formatPeriod(data.periodYear, data.periodMonth) }}</template>
          </Column>

          <Column header="Due Date" style="min-width: 7rem">
            <template #body="{ data }">
              <span
                data-testid="due-date"
                :class="{ 'overdue-date': isOverdue(data.dueDate, data.direction) }"
                :style="isOverdue(data.dueDate, data.direction) ? { color: 'var(--p-red-600)' } : undefined"
              >
                {{ formatDate(data.dueDate) }}
              </span>
              <Tag
                v-if="isOverdue(data.dueDate, data.direction)"
                severity="danger"
                value="Overdue"
                style="margin-left: 0.5rem"
              />
            </template>
          </Column>

          <Column header="Description" style="min-width: 12rem">
            <template #body="{ data }">
              <span v-tooltip.top="data.description ?? ''" class="faded">
                {{ shortenDescription(data.description) }}
              </span>
            </template>
          </Column>

          <Column header="Recorded At" style="min-width: 10rem">
            <template #body="{ data }">
              <span class="faded">{{ formatDateTime(data.recordedAt) }}</span>
            </template>
          </Column>

          <Column v-if="canWrite" header="Actions" style="width: 6rem">
            <template #body="{ data }">
              <Button
                icon="pi pi-trash"
                severity="danger"
                text
                rounded
                aria-label="Delete transaction"
                :loading="deletingId === data.id"
                @click="remove(data)"
              />
            </template>
          </Column>
        </DataTable>
      </div>

      <TransactionForm
        v-model:visible="transactionFormOpen"
        :apartment-id="apartmentStore.selectedId"
        :preselected-member="memberFilter"
        @saved="load"
      />

      <AccrualForm
        v-model:visible="accrualFormOpen"
        :apartment-id="apartmentStore.selectedId"
        @saved="load"
      />
    </template>
  </section>
</template>
