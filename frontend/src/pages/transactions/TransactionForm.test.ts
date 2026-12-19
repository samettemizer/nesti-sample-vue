import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import InputNumber from 'primevue/inputnumber';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { transactionService } from '@/api/services';
import type { MemberListRow } from '@/types/api';
import TransactionForm from './TransactionForm.vue';

vi.mock('@/api/services', () => ({
  transactionService: { create: vi.fn() },
  memberService: { list: vi.fn().mockResolvedValue({ page: { items: [] } }) }
}));

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }));

const member = {
  id: 'm1',
  fullName: 'Jane Doe',
  unitNumber: '1',
  phoneNumber: '5551112233',
  balance: 0,
  balanceStatus: 'Balanced'
} as unknown as MemberListRow;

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
});

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
  vi.clearAllMocks();
});

describe('Transaction form currency', () => {
  it('edits the amount in US dollars and shows the dollar limit message', async () => {
    wrapper = mount(TransactionForm, {
      props: { visible: false, apartmentId: 'a1', preselectedMember: member },
      attachTo: document.body,
      global: { plugins: [PrimeVue] }
    });
    // Opening triggers prepareForm, which applies the preselected member.
    await wrapper.setProps({ visible: true });
    await nextTick();
    await flushPromises();

    const amountInput = wrapper
      .findAllComponents(InputNumber)
      .find((input) => input.props('mode') === 'currency');
    expect(amountInput).toBeDefined();
    expect(amountInput!.props('currency')).toBe('USD');

    amountInput!.vm.$emit('update:modelValue', 1000001);
    await nextTick();

    const save = Array.from(document.body.querySelectorAll('button')).find((button) =>
      button.textContent?.includes('Save')
    );
    expect(save).toBeDefined();
    save!.click();
    await nextTick();
    await flushPromises();

    expect(document.body.textContent).toContain('The amount cannot exceed $1,000,000.');
    expect(transactionService.create).not.toHaveBeenCalled();
    expect(document.body.textContent).not.toContain('TRY');
    const values = Array.from(document.body.querySelectorAll('input')).map((input) => input.value);
    expect(values.join(' ')).not.toContain('TRY');
  });
});
