<script setup lang="ts">
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Message from 'primevue/message';
import Skeleton from 'primevue/skeleton';
import Tag from 'primevue/tag';
import { ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import {
  apartmentService,
  announcementService,
  transactionService,
  memberService
} from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import { formatMoney, formatDate } from '@/shared/format';
import { errorMessage } from '@/shared/errorMessage';
import { expenseTypeLabels, transactionDirectionLabels, heatingTypeLabels } from '@/shared/constants';
import type {
  ApartmentDetailResponse,
  AnnouncementRow,
  OverdueBalance,
  ExpenseType,
  TransactionRow,
  TransactionDirection,
  MemberListRow,
  MemberListResponse
} from '@/types/api';

/**
 * Summary screen for the selected apartment. The due date warning is displayed
 * as a toast in PanelLayout; here it is repeated only as a list.
 */
const apartmentStore = useApartmentStore();
const auth = useAuthStore();
const router = useRouter();

const loading = ref(false);
const error = ref<string | null>(null);

const detail = ref<ApartmentDetailResponse | null>(null);
const memberSummary = ref<MemberListResponse | null>(null);
const debtors = ref<MemberListRow[]>([]);
const overdueItems = ref<OverdueBalance[]>([]);
const recentTransactions = ref<TransactionRow[]>([]);
const announcements = ref<AnnouncementRow[]>([]);

function clearData(): void {
  detail.value = null;
  memberSummary.value = null;
  debtors.value = [];
  overdueItems.value = [];
  recentTransactions.value = [];
  announcements.value = [];
}

async function loadData(apartmentId: string): Promise<void> {
  loading.value = true;
  error.value = null;

  try {
    const [apartment, members, overdueRecords, transactions, announcementPage] = await Promise.all([
      apartmentService.detail(apartmentId),
      memberService.list({
        apartmentId,
        activeOnly: true,
        page: 1,
        pageSize: 5,
        sortBy: 'balance',
        sortDirection: 'desc'
      }),
      transactionService.getOverdueBalances(apartmentId),
      transactionService.list({ apartmentId, page: 1, pageSize: 5 }),
      announcementService.list({ apartmentId, activeOnly: true, page: 1, pageSize: 3 })
    ]);

    detail.value = apartment;
    memberSummary.value = members;
    debtors.value = members.page.items;
    overdueItems.value = overdueRecords;
    recentTransactions.value = transactions.page.items;
    announcements.value = announcementPage.items;
  } catch (caught) {
    clearData();
    error.value = errorMessage(caught, 'Unable to load dashboard data.');
  } finally {
    loading.value = false;
  }
}

function summaryText(content: string): string {
  return content.length > 140 ? `${content.slice(0, 140)}…` : content;
}

function goToMemberDetail(memberId: string): void {
  void router.push(`/members/${memberId}`);
}

// Reload all cards when the apartment changes (and on initial load).
watch(
  () => apartmentStore.selectedId,
  async (apartmentId) => {
    if (!apartmentId) {
      clearData();
      error.value = null;
      return;
    }

    await loadData(apartmentId);
  },
  { immediate: true }
);
</script>

<template>
  <section>
    <Message v-if="!apartmentStore.selectedId" severity="info" class="full">
      <div class="column" style="gap: 0.75rem; align-items: flex-start">
        <span>
          Select an apartment to get started, or create a new apartment
          on the Apartments page.
        </span>
        <RouterLink to="/apartments">
          <Button label="Apartments" icon="pi pi-building" size="small" outlined />
        </RouterLink>
      </div>
    </Message>

    <template v-else>
      <div class="page-title">
        <div>
          <h1>Dashboard</h1>
          <p>{{ apartmentStore.selectedName }}</p>
        </div>

        <div class="wrapping-row">
          <RouterLink v-if="auth.isAuthorized('MemberManagement')" to="/members">
            <Button label="New Member" icon="pi pi-user-plus" />
          </RouterLink>
          <RouterLink v-if="auth.isAuthorized('TransactionManagement')" to="/transactions">
            <Button label="Add Transaction" icon="pi pi-wallet" outlined />
          </RouterLink>
          <RouterLink v-if="auth.isAuthorized('TransactionManagement')" to="/transactions">
            <Button label="Monthly Accrual" icon="pi pi-calendar-plus" outlined />
          </RouterLink>
        </div>
      </div>

      <Message v-if="error" severity="error" class="full" style="margin-bottom: 1rem">
        {{ error }}
      </Message>

      <div v-if="loading" class="column" style="gap: 1rem">
        <div class="summary-grid">
          <div v-for="order in 6" :key="order" class="card summary-card">
            <Skeleton width="6rem" height="0.75rem" />
            <Skeleton width="9rem" height="1.5rem" />
          </div>
        </div>

        <div v-for="order in 3" :key="`card-${order}`" class="card column" style="gap: 0.5rem">
          <Skeleton width="12rem" height="1.125rem" />
          <Skeleton height="8rem" />
        </div>
      </div>

      <div v-else class="column" style="gap: 1rem">
        <div class="summary-grid">
          <div class="card summary-card">
            <span class="label"><i class="pi pi-users" /> Member Count</span>
            <span class="value">{{ detail?.memberCount ?? 0 }}</span>
          </div>

          <div class="card summary-card">
            <span class="label">Total Debt</span>
            <span class="value debt-amount">{{ formatMoney(memberSummary?.totalDebt) }}</span>
          </div>

          <div class="card summary-card">
            <span class="label">Total Credit</span>
            <span class="value credit-amount">{{ formatMoney(memberSummary?.totalCredit) }}</span>
          </div>

          <div class="card summary-card">
            <span class="label">Members in Debt</span>
            <span class="value">{{ memberSummary?.debtorCount ?? 0 }}</span>
          </div>

          <div class="card summary-card">
            <span class="label">Payment Due Day</span>
            <span class="value">{{ detail ? `Day ${detail.paymentDueDay} of each month` : '-' }}</span>
          </div>

          <div class="card summary-card">
            <span class="label">Heating Type</span>
            <span class="value">
              <Tag
                v-if="detail"
                :value="heatingTypeLabels[detail.heatingType]"
                :severity="detail.heatingType === 'CentralHeating' ? 'info' : 'secondary'"
              />
              <span v-else>-</span>
            </span>
          </div>
        </div>

        <div class="card">
          <div class="row" style="margin-bottom: 0.75rem">
            <span class="bold">Overdue Payments</span>
            <Tag v-if="overdueItems.length > 0" severity="danger" :value="`${overdueItems.length} records`" />
          </div>

          <Message v-if="overdueItems.length === 0" severity="success" class="full">
            No overdue payments.
          </Message>

          <DataTable v-else :value="overdueItems" data-key="memberId" size="small">
            <Column field="unitNumber" header="Unit Number" />
            <Column field="fullName" header="Full Name" />
            <Column header="Due Date">
              <template #body="{ data }">{{ formatDate(data.dueDate) }}</template>
            </Column>
            <Column header="Days Overdue" class="right-aligned">
              <template #body="{ data }">{{ data.daysOverdue }}</template>
            </Column>
            <Column header="Balance" class="right-aligned">
              <template #body="{ data }">
                <span class="debt-amount bold">{{ formatMoney(data.balance) }}</span>
              </template>
            </Column>
            <Column style="width: 3.5rem">
              <template #body="{ data }">
                <Button
                  icon="pi pi-eye"
                  severity="secondary"
                  text
                  rounded
                  aria-label="Member details"
                  v-tooltip.top="'Member details'"
                  @click="goToMemberDetail(data.memberId)"
                />
              </template>
            </Column>
          </DataTable>
        </div>

        <div class="card">
          <div class="row" style="margin-bottom: 0.75rem">
            <span class="bold">Members with the Highest Debt</span>
            <RouterLink class="push-right" to="/members">View all</RouterLink>
          </div>

          <DataTable v-if="debtors.length > 0" :value="debtors" data-key="id" size="small">
            <Column field="unitNumber" header="Unit Number" />
            <Column field="fullName" header="Full Name" />
            <Column header="Balance" class="right-aligned">
              <template #body="{ data }">
                <span
                  class="bold"
                  :class="{
                    'debt-amount': data.balance > 0,
                    'credit-amount': data.balance < 0
                  }"
                >
                  {{ formatMoney(data.balance) }}
                </span>
              </template>
            </Column>
          </DataTable>

          <span v-else class="faded">No registered members.</span>
        </div>

        <div class="card">
          <div class="row" style="margin-bottom: 0.75rem">
            <span class="bold">Recent Transactions</span>
            <RouterLink class="push-right" to="/transactions">View all</RouterLink>
          </div>

          <DataTable v-if="recentTransactions.length > 0" :value="recentTransactions" data-key="id" size="small">
            <Column header="Transaction Date">
              <template #body="{ data }">{{ formatDate(data.transactionDate) }}</template>
            </Column>
            <Column header="Member">
              <template #body="{ data }">{{ data.unitNumber }} · {{ data.fullName }}</template>
            </Column>
            <Column header="Expense Type">
              <template #body="{ data }">{{ expenseTypeLabels[data.expenseType as ExpenseType] }}</template>
            </Column>
            <Column header="Direction">
              <template #body="{ data }">
                <Tag
                  :value="transactionDirectionLabels[data.direction as TransactionDirection]"
                  :severity="data.direction === 'Payment' ? 'success' : 'warn'"
                />
              </template>
            </Column>
            <Column header="Amount" class="right-aligned">
              <template #body="{ data }">
                <span class="bold" :class="data.direction === 'Payment' ? 'credit-amount' : 'debt-amount'">
                  {{ formatMoney(data.amount) }}
                </span>
              </template>
            </Column>
          </DataTable>

          <span v-else class="faded">No transactions recorded.</span>
        </div>

        <div class="card">
          <div class="row" style="margin-bottom: 0.75rem">
            <span class="bold">Published Announcements</span>
            <RouterLink class="push-right" to="/announcements">View all</RouterLink>
          </div>

          <div v-if="announcements.length > 0" class="column" style="gap: 0.75rem">
            <div v-for="announcement in announcements" :key="announcement.id" class="column" style="gap: 0.25rem">
              <span class="bold">{{ announcement.title }}</span>
              <span class="field-hint">Published: {{ formatDate(announcement.publishedOn) }}</span>
              <span class="faded">{{ summaryText(announcement.content) }}</span>
            </div>
          </div>

          <span v-else class="faded">No published announcements.</span>
        </div>
      </div>
    </template>
  </section>
</template>
