import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import AccrualForm from './AccrualForm.vue';

vi.mock('@/api/services', () => ({
  transactionService: { createAccrual: vi.fn() }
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

describe('Accrual form currency', () => {
  it('explains the fuel exemption in US dollars', async () => {
    wrapper = mount(AccrualForm, {
      props: { visible: true, apartmentId: 'a1' },
      attachTo: document.body,
      global: { plugins: [PrimeVue] }
    });
    await nextTick();
    await flushPromises();

    expect(document.body.textContent).toContain('fuel is recorded as $0');
    expect(document.body.textContent).not.toContain('TRY');
  });
});
