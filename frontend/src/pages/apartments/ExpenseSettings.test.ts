import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ExpenseSettings from './ExpenseSettings.vue';

const mocks = vi.hoisted(() => ({ expenseSettings: vi.fn() }));

vi.mock('@/api/services', () => ({
  apartmentService: { expenseSettings: mocks.expenseSettings, updateExpenseSettings: vi.fn() }
}));

vi.mock('@/stores/apartmentStore', () => ({
  useApartmentStore: () => ({ selectedId: 'a1', selectedName: 'Test Apartment', loadList: vi.fn() })
}));

vi.mock('@/stores/authStore', () => ({
  useAuthStore: () => ({ isAuthorized: () => true })
}));

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }));

let wrapper: VueWrapper | null = null;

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
  mocks.expenseSettings.mockReset();
  mocks.expenseSettings.mockResolvedValue({
    heatingType: 'CentralHeating',
    items: [
      {
        expenseType: 'Dues',
        defaultAmount: 1250,
        chargeTenant: true,
        isActive: true,
        updatedAt: '2026-01-01T10:00:00Z'
      }
    ]
  });
});

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

describe('Expense settings currency', () => {
  it('shows default amounts in US dollars', async () => {
    wrapper = mount(ExpenseSettings, { global: { plugins: [PrimeVue] } });
    await flushPromises();

    const values = wrapper.findAll('input').map((input) => (input.element as HTMLInputElement).value);
    expect(values).toContain('$1,250.00');
    expect(values.join(' ')).not.toContain('TRY');
    expect(wrapper.text()).toContain('Dues');
  });
});
