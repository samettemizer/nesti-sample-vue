import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import PrimeVue from 'primevue/config';
import ConfirmationService from 'primevue/confirmationservice';
import ToastService from 'primevue/toastservice';
import Tooltip from 'primevue/tooltip';
import TransactionList from '@/pages/transactions/TransactionList.vue';

const { listMock } = vi.hoisted(() => ({ listMock: vi.fn() }));

vi.mock('@/api/services', async (importOriginal) => ({
  ...(await importOriginal<Record<string, unknown>>()),
  transactionService: { list: listMock, remove: vi.fn() }
}));

vi.mock('@/stores/apartmentStore', () => ({
  useApartmentStore: () => ({ selectedId: 'apt-1', selectedName: 'Test Apartment' })
}));

vi.mock('@/stores/authStore', () => ({
  useAuthStore: () => ({ isAuthorized: () => false })
}));

function row(id: string, fullName: string, direction: 'Accrual' | 'Payment', dueDate: string | null) {
  return {
    id,
    memberId: `m-${id}`,
    fullName,
    unitNumber: '4',
    expenseType: 'Dues',
    direction,
    amount: 100,
    transactionDate: '2026-02-01',
    periodYear: 2026,
    periodMonth: 2,
    dueDate,
    description: null,
    recordedAt: '2026-02-01T10:00:00Z'
  };
}

const items = [
  row('t1', 'Late Accrual', 'Accrual', '2026-03-09'),
  row('t2', 'Future Accrual', 'Accrual', '2026-03-20'),
  row('t3', 'Past Payment', 'Payment', '2026-03-01')
];

describe('TransactionList overdue highlighting', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(2026, 2, 10, 12, 0, 0));
    listMock.mockResolvedValue({
      page: { items, totalCount: items.length, page: 1, pageSize: 25, totalPages: 1 },
      totalAccrual: 200,
      totalPayment: 100
    });
  });

  afterEach(() => {
    vi.useRealTimers();
    listMock.mockReset();
  });

  it('tags only the overdue accrual and colours only its due date', async () => {
    const wrapper = mount(TransactionList, {
      global: {
        plugins: [createPinia(), PrimeVue, ToastService, ConfirmationService],
        directives: { tooltip: Tooltip },
        stubs: { MemberSelector: true, TransactionForm: true, AccrualForm: true }
      }
    });
    await flushPromises();

    const rowFor = (name: string) => wrapper.findAll('tbody tr').find((tr) => tr.text().includes(name))!;
    const overdueTags = (name: string) =>
      rowFor(name).findAll('.p-tag').filter((tag) => tag.text() === 'Overdue');

    expect(wrapper.findAll('.p-tag').filter((tag) => tag.text() === 'Overdue')).toHaveLength(1);
    expect(overdueTags('Late Accrual')).toHaveLength(1);
    expect(overdueTags('Future Accrual')).toHaveLength(0);
    expect(overdueTags('Past Payment')).toHaveLength(0);

    expect(rowFor('Late Accrual').get('[data-testid="due-date"]').classes()).toContain('overdue-date');
    expect(rowFor('Future Accrual').get('[data-testid="due-date"]').classes()).not.toContain('overdue-date');
    expect(rowFor('Past Payment').get('[data-testid="due-date"]').classes()).not.toContain('overdue-date');
  });
});
