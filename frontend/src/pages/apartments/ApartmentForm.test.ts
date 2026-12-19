import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import ApartmentForm from './ApartmentForm.vue';

vi.mock('@/api/services', () => ({
  apartmentService: { create: vi.fn(), update: vi.fn() }
}));

vi.mock('@/stores/apartmentStore', () => ({
  useApartmentStore: () => ({ loadList: vi.fn(), select: vi.fn() })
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
});

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

describe('Apartment form currency', () => {
  it('shows expense amount inputs in US dollars when creating', async () => {
    wrapper = mount(ApartmentForm, {
      props: { visible: true },
      attachTo: document.body,
      global: { plugins: [PrimeVue] }
    });
    await nextTick();
    await flushPromises();

    const values = Array.from(document.body.querySelectorAll('input')).map((input) => input.value);
    expect(values).toContain('$0.00');
    expect(values.join(' ')).not.toContain('TRY');
    expect(document.body.textContent).toContain('Monthly Expense Amounts');
  });
});
