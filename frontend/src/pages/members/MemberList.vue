<script setup lang="ts">
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import Column from 'primevue/column';
import DataTable, {
  type DataTablePageEvent,
  type DataTableSortEvent
} from 'primevue/datatable';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import Toolbar from 'primevue/toolbar';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { memberService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import { formatMoney, formatDate, formatPhone } from '@/shared/format';
import { errorMessage } from '@/shared/errorMessage';
import {
  balanceStatusOptions,
  residentTypeLabels,
  residentTypeOptions,
  pageSizeOptions
} from '@/shared/constants';
import TransactionForm from '@/pages/transactions/TransactionForm.vue';
import MemberForm from '@/pages/members/MemberForm.vue';
import type {
  BalanceStatus,
  ExportFormat,
  ResidentType,
  SortDirection,
  MemberDetailResponse,
  MemberListRow,
  MemberListQuery,
  MemberSorting
} from '@/types/api';

const apartmentStore = useApartmentStore();
const auth = useAuthStore();
const toast = useToast();
const confirm = useConfirm();
const router = useRouter();

const records = ref<MemberListRow[]>([]);
const totalRecords = ref(0);
const totalDebt = ref(0);
const totalCredit = ref(0);
const debtorCount = ref(0);
const creditorCount = ref(0);

const loading = ref(false);
const page = ref(1);
const pageSize = ref(25);
const sorting = ref<MemberSorting>('unitNumber');
const direction = ref<SortDirection>('asc');

const search = ref('');
const residentType = ref<ResidentType | null>(null);
const balanceStatus = ref<BalanceStatus | null>(null);
const activeOnly = ref(true);

const memberFormVisible = ref(false);
const editedMember = ref<MemberDetailResponse | null>(null);
const preparingToEdit = ref<string | null>(null);

const transactionFormVisible = ref(false);
const transactionMember = ref<MemberListRow | null>(null);

const exportedFormat = ref<ExportFormat | null>(null);
const deactivated = ref<string | null>(null);

/** Sort fields supported by the API; other fields fall back to unit number. */
const sortableFields: MemberSorting[] = ['unitNumber', 'fullName', 'balance', 'createdAt'];

const sortOrder = computed(() => (direction.value === 'asc' ? 1 : -1));

const canWrite = computed(() => auth.isAuthorized('MemberManagement'));
const canWriteTransactions = computed(() => auth.isAuthorized('TransactionManagement'));

/** Filters shared by list and export requests. */
const activeFilters = computed<Omit<MemberListQuery, 'page' | 'pageSize'>>(() => ({
  apartmentId: apartmentStore.selectedId ?? '',
  search: search.value.trim() || null,
  residentType: residentType.value,
  balanceStatus: balanceStatus.value,
  activeOnly: activeOnly.value,
  sortBy: sorting.value,
  sortDirection: direction.value
}));

function clearList(): void {
  records.value = [];
  totalRecords.value = 0;
  totalDebt.value = 0;
  totalCredit.value = 0;
  debtorCount.value = 0;
  creditorCount.value = 0;
}

async function loadList(): Promise<void> {
  const apartmentId = apartmentStore.selectedId;

  if (!apartmentId) {
    clearList();
    return;
  }

  loading.value = true;

  try {
    const response = await memberService.list({
      ...activeFilters.value,
      apartmentId,
      page: page.value,
      pageSize: pageSize.value
    });

    records.value = response.page.items;
    totalRecords.value = response.page.totalCount;
    page.value = response.page.page;
    pageSize.value = response.page.pageSize;
    totalDebt.value = response.totalDebt;
    totalCredit.value = response.totalCredit;
    debtorCount.value = response.debtorCount;
    creditorCount.value = response.creditorCount;
  } catch (error) {
    clearList();
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  } finally {
    loading.value = false;
  }
}

function reload(): void {
  page.value = 1;
  void loadList();
}

let searchTimer: number | undefined;

watch(search, () => {
  window.clearTimeout(searchTimer);
  searchTimer = window.setTimeout(reload, 400);
});

watch([residentType, balanceStatus, activeOnly], reload);

watch(
  () => apartmentStore.selectedId,
  () => {
    memberFormVisible.value = false;
    transactionFormVisible.value = false;
    reload();
  }
);

onMounted(() => {
  void loadList();
});

onBeforeUnmount(() => {
  window.clearTimeout(searchTimer);
});

function pageChanged(event: DataTablePageEvent): void {
  pageSize.value = event.rows;
  page.value = Math.floor(event.first / event.rows) + 1;
  void loadList();
}

function sortingChanged(event: DataTableSortEvent): void {
  const field = typeof event.sortField === 'string' ? (event.sortField as MemberSorting) : 'unitNumber';

  sorting.value = sortableFields.includes(field) ? field : 'unitNumber';
  direction.value = event.sortOrder === -1 ? 'desc' : 'asc';
  reload();
}

function rowClass(row: MemberListRow): string {
  const classes: string[] = [];

  if (row.balanceStatus === 'InDebt') {
    classes.push('row-in-debt');
  } else if (row.balanceStatus === 'InCredit') {
    classes.push('row-in-credit');
  }

  if (!row.isActive) {
    classes.push('row-inactive');
  }

  return classes.join(' ');
}

function balanceClass(row: MemberListRow): string {
  if (row.balanceStatus === 'InDebt') {
    return 'bold debt-amount';
  }

  return row.balanceStatus === 'InCredit' ? 'bold credit-amount' : 'bold';
}

function goToDetail(row: MemberListRow): void {
  void router.push({ name: 'member-detail', params: { memberId: row.id } });
}

function newMember(): void {
  editedMember.value = null;
  memberFormVisible.value = true;
}

async function edit(row: MemberListRow): Promise<void> {
  const apartmentId = apartmentStore.selectedId;

  if (!apartmentId) {
    return;
  }

  preparingToEdit.value = row.id;

  try {
    editedMember.value = await memberService.detail(apartmentId, row.id);
    memberFormVisible.value = true;
  } catch (error) {
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  } finally {
    preparingToEdit.value = null;
  }
}

function addTransaction(row: MemberListRow): void {
  transactionMember.value = row;
  transactionFormVisible.value = true;
}

function deactivationConfirmation(row: MemberListRow): void {
  confirm.require({
    message: `Unit ${row.unitNumber} · The record for ${row.fullName} will be deactivated. Do you want to continue?`,
    header: 'Deactivate member',
    icon: 'pi pi-exclamation-triangle',
    acceptLabel: 'Yes',
    rejectLabel: 'No',
    acceptProps: { severity: 'danger' },
    accept: () => void deactivate(row)
  });
}

async function deactivate(row: MemberListRow): Promise<void> {
  const apartmentId = apartmentStore.selectedId;

  if (!apartmentId) {
    return;
  }

  deactivated.value = row.id;

  try {
    await memberService.deactivate(apartmentId, row.id);
    toast.add({
      severity: 'success',
      summary: 'Deactivated',
      detail: `The record for ${row.fullName} has been deactivated.`,
      life: 4000
    });
    await loadList();
  } catch (error) {
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  } finally {
    deactivated.value = null;
  }
}

async function exportData(format: ExportFormat): Promise<void> {
  if (!apartmentStore.selectedId) {
    return;
  }

  exportedFormat.value = format;

  try {
    await memberService.exportData(activeFilters.value, format);
  } catch (error) {
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  } finally {
    exportedFormat.value = null;
  }
}

function memberSaved(): void {
  toast.add({
    severity: 'success',
    summary: 'Saved',
    detail: 'Member record updated.',
    life: 4000
  });
  void loadList();
}

function transactionSaved(): void {
  toast.add({
    severity: 'success',
    summary: 'Saved',
    detail: 'Transaction recorded.',
    life: 4000
  });
  void loadList();
}
</script>

<template>
  <section class="column">
    <div class="page-title">
      <div>
        <h1>Members</h1>
        <p>{{ apartmentStore.selectedName }}</p>
      </div>
    </div>

    <Message v-if="!apartmentStore.selectedId" severity="info">Select an apartment first.</Message>

    <template v-else>
      <div class="summary-grid">
        <div class="card summary-card">
          <span class="label">Total Debt</span>
          <span class="value debt-amount">{{ formatMoney(totalDebt) }}</span>
        </div>

        <div class="card summary-card">
          <span class="label">Total Credit</span>
          <span class="value credit-amount">{{ formatMoney(totalCredit) }}</span>
        </div>

        <div class="card summary-card">
          <span class="label">Members in Debt</span>
          <span class="value">{{ debtorCount }}</span>
        </div>

        <div class="card summary-card">
          <span class="label">Members in Credit</span>
          <span class="value">{{ creditorCount }}</span>
        </div>
      </div>

      <Toolbar>
        <template #start>
          <div class="wrapping-row">
            <IconField>
              <InputIcon class="pi pi-search" />
              <InputText
                v-model="search"
                placeholder="Search by unit number, name or phone"
                style="min-width: 16rem"
              />
            </IconField>

            <Select
              v-model="residentType"
              :options="residentTypeOptions"
              option-label="label"
              option-value="value"
              placeholder="Resident type"
              show-clear
              style="min-width: 11rem"
            />

            <Select
              v-model="balanceStatus"
              :options="balanceStatusOptions"
              option-label="label"
              option-value="value"
              placeholder="Balance status"
              show-clear
              style="min-width: 11rem"
            />

            <div class="row">
              <Checkbox v-model="activeOnly" input-id="activeOnly" binary />
              <label for="activeOnly">Active members only</label>
            </div>
          </div>
        </template>

        <template #end>
          <div class="wrapping-row">
            <Button
              v-if="canWrite"
              label="New Member"
              icon="pi pi-plus"
              @click="newMember"
            />

            <Button
              label="Excel"
              icon="pi pi-file-excel"
              severity="success"
              outlined
              :loading="exportedFormat === 'xlsx'"
              :disabled="exportedFormat !== null"
              @click="exportData('xlsx')"
            />

            <Button
              label="PDF"
              icon="pi pi-file-pdf"
              severity="danger"
              outlined
              :loading="exportedFormat === 'pdf'"
              :disabled="exportedFormat !== null"
              @click="exportData('pdf')"
            />
          </div>
        </template>
      </Toolbar>

      <DataTable
        :value="records"
        lazy
        paginator
        :rows="pageSize"
        :total-records="totalRecords"
        :first="(page - 1) * pageSize"
        :loading="loading"
        :rows-per-page-options="pageSizeOptions"
        :sort-field="sorting"
        :sort-order="sortOrder"
        :row-class="rowClass"
        data-key="id"
        removable-sort
        size="small"
        @page="pageChanged"
        @sort="sortingChanged"
      >
        <template #empty>
          <div class="centered faded" style="padding: 1rem">No records found.</div>
        </template>

        <Column field="unitNumber" header="Unit Number" sortable style="width: 7rem" />

        <Column field="fullName" header="Full Name" sortable>
          <template #body="{ data }">
            <span class="bold">{{ data.fullName }}</span>
            <Tag v-if="!data.isActive" severity="secondary" value="Inactive" class="push-right" />
          </template>
        </Column>

        <Column header="Mobile Phone" style="width: 10rem">
          <template #body="{ data }">{{ formatPhone(data.phoneNumber) }}</template>
        </Column>

        <Column header="Resident Type" style="width: 8rem">
          <template #body="{ data }">
            <Tag
              :severity="data.residentType === 'Owner' ? 'info' : 'warn'"
              :value="residentTypeLabels[data.residentType as ResidentType]"
            />
          </template>
        </Column>

        <Column header="Owner">
          <template #body="{ data }">
            <span v-if="data.residentType === 'Tenant'">{{ data.ownerFullName || '-' }}</span>
            <span v-else class="faded">-</span>
          </template>
        </Column>

        <Column header="Accrual" header-class="right-aligned" style="width: 9rem">
          <template #body="{ data }">
            <div class="right-aligned">{{ formatMoney(data.accrualTotal) }}</div>
          </template>
        </Column>

        <Column header="Payment" header-class="right-aligned" style="width: 9rem">
          <template #body="{ data }">
            <div class="right-aligned">{{ formatMoney(data.paymentTotal) }}</div>
          </template>
        </Column>

        <Column field="balance" header="Balance" sortable header-class="right-aligned" style="width: 10rem">
          <template #body="{ data }">
            <div class="right-aligned" :class="balanceClass(data as MemberListRow)">
              {{ formatMoney(data.balance) }}
            </div>
          </template>
        </Column>

        <Column header="Due Date" style="width: 11rem">
          <template #body="{ data }">
            <div class="row">
              <span>{{ formatDate(data.earliestDueDate) }}</span>
              <Tag
                v-if="data.isOverdue"
                severity="danger"
                icon="pi pi-exclamation-triangle"
                value="Overdue"
              />
            </div>
          </template>
        </Column>

        <Column header="Actions" style="width: 10rem">
          <template #body="{ data }">
            <div class="row">
              <Button
                icon="pi pi-eye"
                text
                rounded
                size="small"
                v-tooltip.top="'Detail'"
                aria-label="Detail"
                @click="goToDetail(data as MemberListRow)"
              />

              <Button
                v-if="canWrite"
                icon="pi pi-pencil"
                text
                rounded
                size="small"
                :loading="preparingToEdit === data.id"
                v-tooltip.top="'Edit'"
                aria-label="Edit"
                @click="edit(data as MemberListRow)"
              />

              <Button
                v-if="canWriteTransactions"
                icon="pi pi-wallet"
                text
                rounded
                size="small"
                v-tooltip.top="'Add transaction'"
                aria-label="Add transaction"
                @click="addTransaction(data as MemberListRow)"
              />

              <Button
                v-if="canWrite && data.isActive"
                icon="pi pi-trash"
                severity="danger"
                text
                rounded
                size="small"
                :loading="deactivated === data.id"
                v-tooltip.top="'Deactivate'"
                aria-label="Deactivate"
                @click="deactivationConfirmation(data as MemberListRow)"
              />
            </div>
          </template>
        </Column>
      </DataTable>

      <MemberForm
        v-model:visible="memberFormVisible"
        :apartment-id="apartmentStore.selectedId"
        :edited="editedMember"
        @saved="memberSaved"
      />

      <TransactionForm
        v-model:visible="transactionFormVisible"
        :apartment-id="apartmentStore.selectedId"
        :preselected-member="transactionMember"
        @saved="transactionSaved"
      />
    </template>
  </section>
</template>
