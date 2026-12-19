import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import DataTable from 'primevue/datatable';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { useApartmentStore } from '@/stores/apartmentStore';
import MemberDetail from './MemberDetail.vue';

const mocks = vi.hoisted(() => ({
  detail: vi.fn(),
  list: vi.fn()
}));

vi.mock('@/api/services', () => ({
  memberService: { detail: mocks.detail },
  transactionService: { list: mocks.list }
}));

vi.mock('@/stores/apartmentStore', async () => {
  const { reactive } = await import('vue');
  const store = reactive({ selectedId: 'a1' as string | null, selectedName: 'Test Apartment' });
  return { useApartmentStore: () => store };
});

vi.mock('@/stores/authStore', () => ({
  useAuthStore: () => ({ isAuthorized: () => true })
}));

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }));

vi.mock('@/pages/transactions/TransactionForm.vue', () => ({
  default: { name: 'TransactionForm', inheritAttrs: false, render: () => null }
}));

const store = useApartmentStore();

function memberResponse(id: string) {
  return {
    id,
    firstName: 'Ayşe',
    lastName: id,
    fullName: `Ayşe ${id}`,
    unitNumber: '4',
    phoneNumber: '5550000000',
    residentType: 'Owner',
    ownerFullName: null,
    ownerPhoneNumber: null,
    email: null,
    notes: null,
    createdAt: '2026-01-01T10:00:00Z',
    updatedAt: '2026-01-01T10:00:00Z',
    isActive: true,
    accrualTotal: 100,
    paymentTotal: 40,
    balance: 60,
    balanceStatus: 'InDebt',
    earliestDueDate: null,
    isOverdue: false,
    items: [],
    recentTransactions: []
  };
}

function row(label: string, n: number) {
  return {
    id: `${label}-${n}`,
    transactionDate: '2026-01-15',
    expenseType: 'Dues',
    direction: 'Payment',
    amount: 10,
    periodYear: 2026,
    periodMonth: 1,
    dueDate: null,
    description: `${label}-${String(n).padStart(2, '0')}`
  };
}

function response(items: unknown[], total = items.length, page = 1, pageSize = 25) {
  return {
    page: { items, totalCount: total, page, pageSize },
    totalAccrual: 0,
    totalPayment: 0
  };
}

const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/members', name: 'members', component: { render: () => null } },
    { path: '/members/:memberId', name: 'member-detail', component: { render: () => null } }
  ]
});

let wrapper: VueWrapper | null = null;

async function openPage(memberId = 'm1'): Promise<VueWrapper> {
  await router.push(`/members/${memberId}`);
  await router.isReady();
  wrapper = mount(MemberDetail, { global: { plugins: [PrimeVue, router] } });
  await flushPromises();
  return wrapper;
}

function historyTable(root: VueWrapper) {
  return root.findAllComponents(DataTable).at(-1)!;
}

beforeEach(() => {
  if (typeof globalThis.matchMedia !== 'function') {
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener() {},
      removeEventListener() {},
      addListener() {},
      removeListener() {}
    }));
  }
  if (!('ResizeObserver' in globalThis)) {
    vi.stubGlobal(
      'ResizeObserver',
      class {
        observe() {}
        unobserve() {}
        disconnect() {}
      }
    );
  }

  store.selectedId = 'a1';
  mocks.detail.mockReset();
  mocks.list.mockReset();
  mocks.detail.mockImplementation(async (_apartmentId: string, id: string) => memberResponse(id));
  mocks.list.mockResolvedValue(response([]));
});

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

describe('Member detail transaction history', () => {
  it('displays 25 of 31 records on the first page and the remaining 6 on the second page', async () => {
    const data = Array.from({ length: 31 }, (_, i) => row('Record', i + 1));
    mocks.list.mockImplementation(
      async ({ page, pageSize }: { page: number; pageSize: number }) =>
        response(data.slice((page - 1) * pageSize, page * pageSize), data.length, page, pageSize)
    );

    const root = await openPage();

    expect(mocks.list).toHaveBeenCalledWith(
      expect.objectContaining({ apartmentId: 'a1', memberId: 'm1', page: 1, pageSize: 25 })
    );
    expect(root.text()).toContain('Record-01');
    expect(root.text()).toContain('Record-25');
    expect(root.text()).not.toContain('Record-26');

    historyTable(root).vm.$emit('page', { first: 25, rows: 25, page: 1, pageCount: 2 });
    await flushPromises();

    expect(root.text()).toContain('Record-26');
    expect(root.text()).toContain('Record-31');
    expect(root.text()).not.toContain('Record-25');
  });

  it('returns to page 1 and sends the correct query when the page size changes', async () => {
    mocks.list.mockResolvedValue(response([row('Record', 1)], 80));
    const root = await openPage();

    historyTable(root).vm.$emit('page', { first: 25, rows: 50, page: 1, pageCount: 2 });
    await flushPromises();

    expect(mocks.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ apartmentId: 'a1', memberId: 'm1', page: 1, pageSize: 50 })
    );
  });

  it('does not let a slow response for the previous member overwrite the new member data', async () => {
    let resolveOld: () => void = () => undefined;
    mocks.list.mockImplementation(({ memberId }: { memberId: string }) =>
      memberId === 'm1'
        ? new Promise((resolve) => {
            resolveOld = () => resolve(response([row('Old', 1)]));
          })
        : Promise.resolve(response([row('New', 1)]))
    );

    const root = await openPage('m1');
    await router.push('/members/m2');
    await flushPromises();
    resolveOld();
    await flushPromises();

    expect(root.text()).toContain('New-01');
    expect(root.text()).not.toContain('Old-01');
    expect(root.text()).not.toContain('Try again');
    expect(mocks.list).toHaveBeenLastCalledWith(expect.objectContaining({ memberId: 'm2' }));
  });

  it('does not request the transaction list when no apartment is selected', async () => {
    store.selectedId = null;
    const root = await openPage();

    expect(mocks.detail).not.toHaveBeenCalled();
    expect(mocks.list).not.toHaveBeenCalled();
    expect(root.text()).toContain('Select an apartment first.');
  });

  it('does not request the transaction list when member details fail to load', async () => {
    mocks.detail.mockRejectedValue(new Error('absent'));
    const root = await openPage();

    expect(mocks.list).not.toHaveBeenCalled();
    expect(root.text()).toContain('Back to member list');
  });

  it('preserves the profile and balance on a list error and distinguishes the error from an empty result', async () => {
    mocks.list.mockRejectedValue(new Error('boom'));
    const root = await openPage();

    expect(root.text()).toContain('Try again');
    expect(root.text()).toContain('Total Accrual');
    expect(root.text()).toContain('Ayşe m1');
    expect(root.text()).not.toContain('No transactions found for this member.');
  });

  it('displays balance and transaction amounts in US dollars', async () => {
    mocks.list.mockResolvedValue(response([{ ...row('Record', 1), amount: 1250 }]));
    const root = await openPage();

    expect(root.text()).toContain('$100.00');
    expect(root.text()).toContain('$60.00');
    expect(root.text()).toContain('$1,250.00');
    expect(root.text()).not.toMatch(/TRY\s?\d/);
    expect(root.text()).not.toContain('₺');
  });

  it('displays the empty message without an error for a genuinely empty result', async () => {
    const root = await openPage();

    expect(root.text()).toContain('No transactions found for this member.');
    expect(root.text()).not.toContain('Try again');
  });

  it('refreshes the profile and loads the list from page 1 when a transaction is saved', async () => {
    mocks.list.mockResolvedValue(response([row('Record', 1)], 60));
    const root = await openPage();

    historyTable(root).vm.$emit('page', { first: 25, rows: 25, page: 1, pageCount: 3 });
    await flushPromises();
    expect(mocks.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }));

    root.findComponent({ name: 'TransactionForm' }).vm.$emit('saved');
    await flushPromises();

    expect(mocks.detail).toHaveBeenCalledTimes(2);
    expect(mocks.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ memberId: 'm1', page: 1, pageSize: 25 })
    );
  });
});
