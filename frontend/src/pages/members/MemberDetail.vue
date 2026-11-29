<script setup lang="ts">
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable, { type DataTablePageEvent } from 'primevue/datatable';
import Divider from 'primevue/divider';
import Message from 'primevue/message';
import Skeleton from 'primevue/skeleton';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { transactionService, memberService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import {
  formatPeriod,
  formatMoney,
  formatDate,
  toDateText,
  formatDateTime,
  formatPhone
} from '@/shared/format';
import { errorMessage } from '@/shared/errorMessage';
import {
  balanceStatusLabels,
  expenseTypeLabels,
  transactionDirectionLabels,
  residentTypeLabels,
  pageSizeOptions
} from '@/shared/constants';
import TransactionForm from '@/pages/transactions/TransactionForm.vue';
import type {
  BalanceStatus,
  ExpenseType,
  TransactionRow,
  TransactionDirection,
  ResidentType,
  MemberBalanceItem,
  MemberDetailResponse,
  MemberListRow
} from '@/types/api';

const DEFAULT_PAGE_SIZE = 25;

const route = useRoute();
const router = useRouter();
const apartmentStore = useApartmentStore();
const auth = useAuthStore();
const toast = useToast();

const member = ref<MemberDetailResponse | null>(null);
const loading = ref(false);
const errorText = ref<string | null>(null);
const transactionFormVisible = ref(false);

// Transaction history: loading, error, and empty states independent of the profile/balance state.
const transactions = ref<TransactionRow[]>([]);
const transactionTotal = ref(0);
const transactionPage = ref(1);
const transactionPageSize = ref(DEFAULT_PAGE_SIZE);
const transactionsLoading = ref(false);
const transactionError = ref<string | null>(null);

// Increasing request counters prevent old responses from overwriting the current context.
let detailRequest = 0;
let transactionRequest = 0;

const selectedMemberId = computed(() => String(route.params.memberId ?? ''));

const canWriteTransactions = computed(() => auth.isAuthorized('TransactionManagement'));

/** The transaction form expects a list row; the detail response has the same fields and maps directly. */
const transactionMember = computed<MemberListRow | null>(() => {
  const record = member.value;

  if (!record) {
    return null;
  }

  return {
    id: record.id,
    firstName: record.firstName,
    lastName: record.lastName,
    fullName: record.fullName,
    unitNumber: record.unitNumber,
    phoneNumber: record.phoneNumber,
    residentType: record.residentType,
    ownerFullName: record.ownerFullName ?? null,
    isActive: record.isActive,
    accrualTotal: record.accrualTotal,
    paymentTotal: record.paymentTotal,
    balance: record.balance,
    balanceStatus: record.balanceStatus,
    earliestDueDate: record.earliestDueDate ?? null,
    isOverdue: record.isOverdue
  };
});

function amountClass(status: BalanceStatus): string {
  if (status === 'InDebt') {
    return 'debt-amount';
  }

  return status === 'InCredit' ? 'credit-amount' : '';
}

function balanceItemClass(balance: number): string {
  if (balance > 0) {
    return 'bold debt-amount';
  }

  return balance < 0 ? 'bold credit-amount' : 'bold';
}

function balanceStatusColor(status: BalanceStatus): 'danger' | 'success' | 'secondary' {
  if (status === 'InDebt') {
    return 'danger';
  }

  return status === 'InCredit' ? 'success' : 'secondary';
}

function resetTransactions(): void {
  transactions.value = [];
  transactionTotal.value = 0;
  transactionError.value = null;
  transactionsLoading.value = false;
}

async function loadTransactions(): Promise<void> {
  const apartmentId = apartmentStore.selectedId;
  const memberId = selectedMemberId.value;

  if (!apartmentId || !memberId || !member.value) {
    return;
  }

  const requestNumber = ++transactionRequest;
  transactionsLoading.value = true;
  transactionError.value = null;

  try {
    const response = await transactionService.list({
      apartmentId,
      memberId,
      expenseType: null,
      direction: null,
      startDate: toDateText(null),
      endDate: toDateText(null),
      periodYear: null,
      periodMonth: null,
      page: transactionPage.value,
      pageSize: transactionPageSize.value
    });

    if (requestNumber !== transactionRequest) {
      return;
    }

    transactions.value = response.page.items;
    transactionTotal.value = response.page.totalCount;
  } catch (error) {
    if (requestNumber !== transactionRequest) {
      return;
    }

    transactions.value = [];
    transactionTotal.value = 0;
    transactionError.value = errorMessage(error, 'Could not load transaction history.');
  } finally {
    if (requestNumber === transactionRequest) {
      transactionsLoading.value = false;
    }
  }
}

async function loadDetail(): Promise<void> {
  const requestNumber = ++detailRequest;
  // Invalidate the running list request; reload the list after the detail request succeeds.
  transactionRequest++;
  transactionsLoading.value = false;

  const apartmentId = apartmentStore.selectedId;

  if (!apartmentId || !selectedMemberId.value) {
    member.value = null;
    loading.value = false;
    resetTransactions();
    return;
  }

  loading.value = true;
  errorText.value = null;
  let successful = false;

  try {
    const result = await memberService.detail(apartmentId, selectedMemberId.value);

    if (requestNumber === detailRequest) {
      member.value = result;
      successful = true;
    }
  } catch (error) {
    if (requestNumber === detailRequest) {
      member.value = null;
      errorText.value = errorMessage(error, 'Member record not found.');
      resetTransactions();
    }
  } finally {
    if (requestNumber === detailRequest) {
      loading.value = false;
    }
  }

  if (successful && requestNumber === detailRequest) {
    void loadTransactions();
  }
}

function transactionPageChanged(event: DataTablePageEvent): void {
  if (event.rows !== transactionPageSize.value) {
    transactionPageSize.value = event.rows;
    transactionPage.value = 1;
  } else {
    transactionPage.value = Math.floor(event.first / event.rows) + 1;
  }

  void loadTransactions();
}

// Clear the previous context's data immediately when the apartment or member changes.
watch([() => apartmentStore.selectedId, selectedMemberId], () => {
  detailRequest++;
  transactionRequest++;
  member.value = null;
  resetTransactions();
  transactionPage.value = 1;
  transactionPageSize.value = DEFAULT_PAGE_SIZE;
  transactionFormVisible.value = false;
  void loadDetail();
});

onMounted(() => {
  void loadDetail();
});

function returnToList(): void {
  void router.push({ name: 'members' });
}

function transactionSaved(): void {
  toast.add({
    severity: 'success',
    summary: 'Saved',
    detail: 'Transaction recorded.',
    life: 4000
  });
  transactionPage.value = 1;
  void loadDetail();
}
</script>

<template>
  <section class="column">
    <div class="page-title">
      <div>
        <h1>{{ member ? `${member.unitNumber} · ${member.fullName}` : 'Member Details' }}</h1>
        <p>{{ apartmentStore.selectedName }}</p>
      </div>

      <div class="row push-right">
        <Button label="Back" icon="pi pi-arrow-left" severity="secondary" outlined @click="returnToList" />

        <Button
          v-if="canWriteTransactions && member"
          label="Add Transaction"
          icon="pi pi-wallet"
          @click="transactionFormVisible = true"
        />
      </div>
    </div>

    <Message v-if="!apartmentStore.selectedId" severity="info">Select an apartment first.</Message>

    <div v-else-if="loading" class="column">
      <div class="card column">
        <Skeleton width="18rem" height="1.75rem" />
        <Skeleton width="12rem" />
      </div>
      <div class="summary-grid">
        <Skeleton height="5.5rem" />
        <Skeleton height="5.5rem" />
        <Skeleton height="5.5rem" />
        <Skeleton height="5.5rem" />
      </div>
      <Skeleton height="14rem" />
    </div>

    <template v-else-if="!member">
      <Message severity="error">{{ errorText ?? 'Member record not found.' }}</Message>
      <div class="row">
        <Button label="Back to member list" icon="pi pi-arrow-left" @click="returnToList" />
      </div>
    </template>

    <template v-else>
      <div class="card wrapping-row">
        <Tag
          :severity="member.residentType === 'Owner' ? 'info' : 'warn'"
          :value="residentTypeLabels[member.residentType as ResidentType]"
        />
        <Tag
          :severity="member.isActive ? 'success' : 'secondary'"
          :value="member.isActive ? 'Active' : 'Inactive'"
        />
        <Tag
          :severity="balanceStatusColor(member.balanceStatus)"
          :value="balanceStatusLabels[member.balanceStatus as BalanceStatus]"
        />
      </div>

      <div class="summary-grid">
        <div class="card summary-card">
          <span class="label">Total Accrual</span>
          <span class="value">{{ formatMoney(member.accrualTotal) }}</span>
        </div>

        <div class="card summary-card">
          <span class="label">Total Payments</span>
          <span class="value">{{ formatMoney(member.paymentTotal) }}</span>
        </div>

        <div class="card summary-card">
          <span class="label">Balance</span>
          <span class="value" :class="amountClass(member.balanceStatus)">
            {{ formatMoney(member.balance) }}
          </span>
        </div>

        <div class="card summary-card">
          <span class="label">Earliest Due Date</span>
          <span class="value">{{ formatDate(member.earliestDueDate) }}</span>
          <Tag
            v-if="member.isOverdue"
            severity="danger"
            icon="pi pi-exclamation-triangle"
            value="Overdue"
          />
        </div>
      </div>

      <div class="card column">
        <h2 style="margin: 0; font-size: 1.05rem">Personal Details</h2>
        <Divider />

        <div class="form-grid">
          <div class="form-field">
            <span class="label faded">Mobile Phone</span>
            <span class="bold">{{ formatPhone(member.phoneNumber) }}</span>
          </div>

          <div class="form-field">
            <span class="label faded">Unit Number</span>
            <span class="bold">{{ member.unitNumber }}</span>
          </div>

          <div class="form-field">
            <span class="label faded">Owner</span>
            <span>{{ member.ownerFullName || '-' }}</span>
          </div>

          <div class="form-field">
            <span class="label faded">Owner's Phone</span>
            <span>{{ formatPhone(member.ownerPhoneNumber) }}</span>
          </div>

          <div class="form-field">
            <span class="label faded">Email</span>
            <span>{{ member.email || '-' }}</span>
          </div>

          <div class="form-field">
            <span class="label faded">Created / Updated</span>
            <span>
              {{ formatDateTime(member.createdAt) }} ·
              {{ formatDateTime(member.updatedAt) }}
            </span>
          </div>

          <div class="form-field full-width">
            <span class="label faded">Notes</span>
            <span>{{ member.notes || '-' }}</span>
          </div>
        </div>
      </div>

      <div class="card column">
        <h2 style="margin: 0; font-size: 1.05rem">Balance Breakdown</h2>

        <DataTable :value="member.items" data-key="expenseType" size="small">
          <template #empty>
            <div class="centered faded" style="padding: 1rem">No records found.</div>
          </template>

          <Column header="Expense Type">
            <template #body="{ data }">
              {{ expenseTypeLabels[data.expenseType as ExpenseType] }}
            </template>
          </Column>

          <Column header="Accrual" header-class="right-aligned" style="width: 10rem">
            <template #body="{ data }">
              <div class="right-aligned">{{ formatMoney(data.accrualTotal) }}</div>
            </template>
          </Column>

          <Column header="Payment" header-class="right-aligned" style="width: 10rem">
            <template #body="{ data }">
              <div class="right-aligned">{{ formatMoney(data.paymentTotal) }}</div>
            </template>
          </Column>

          <Column header="Balance" header-class="right-aligned" style="width: 10rem">
            <template #body="{ data }">
              <div class="right-aligned" :class="balanceItemClass((data as MemberBalanceItem).balance)">
                {{ formatMoney(data.balance) }}
              </div>
            </template>
          </Column>
        </DataTable>
      </div>

      <div class="card column">
        <h2 style="margin: 0; font-size: 1.05rem">Transaction History</h2>

        <div v-if="transactionError" class="column">
          <Message severity="error" :closable="false">{{ transactionError }}</Message>
          <div class="row">
            <Button
              label="Try again"
              icon="pi pi-refresh"
              severity="secondary"
              outlined
              :loading="transactionsLoading"
              @click="loadTransactions()"
            />
          </div>
        </div>

        <DataTable
          v-else
          :value="transactions"
          lazy
          paginator
          :rows="transactionPageSize"
          :total-records="transactionTotal"
          :first="(transactionPage - 1) * transactionPageSize"
          :loading="transactionsLoading"
          :rows-per-page-options="pageSizeOptions"
          data-key="id"
          size="small"
          striped-rows
          @page="transactionPageChanged"
        >
          <template #empty>
            <div v-if="!transactionsLoading" class="centered faded" style="padding: 1rem">
              No transactions found for this member.
            </div>
          </template>

          <Column header="Transaction Date" style="width: 9rem">
            <template #body="{ data }">{{ formatDate(data.transactionDate) }}</template>
          </Column>

          <Column header="Expense Type" style="width: 9rem">
            <template #body="{ data }">
              {{ expenseTypeLabels[data.expenseType as ExpenseType] }}
            </template>
          </Column>

          <Column header="Direction" style="width: 9rem">
            <template #body="{ data }">
              <Tag
                :severity="data.direction === 'Accrual' ? 'danger' : 'success'"
                :value="transactionDirectionLabels[data.direction as TransactionDirection]"
              />
            </template>
          </Column>

          <Column header="Amount" header-class="right-aligned" style="width: 9rem">
            <template #body="{ data }">
              <div
                class="right-aligned bold"
                :class="(data as TransactionRow).direction === 'Accrual' ? 'debt-amount' : 'credit-amount'"
              >
                {{ formatMoney(data.amount) }}
              </div>
            </template>
          </Column>

          <Column header="Period" style="width: 7rem">
            <template #body="{ data }">{{ formatPeriod(data.periodYear, data.periodMonth) }}</template>
          </Column>

          <Column header="Due Date" style="width: 8rem">
            <template #body="{ data }">{{ formatDate(data.dueDate) }}</template>
          </Column>

          <Column header="Description">
            <template #body="{ data }">
              <span :class="{ faded: !data.description }">{{ data.description || '-' }}</span>
            </template>
          </Column>
        </DataTable>
      </div>

      <TransactionForm
        v-if="apartmentStore.selectedId"
        v-model:visible="transactionFormVisible"
        :apartment-id="apartmentStore.selectedId"
        :preselected-member="transactionMember"
        @saved="transactionSaved"
      />
    </template>
  </section>
</template>
