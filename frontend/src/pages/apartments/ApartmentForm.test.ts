import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import Select from 'primevue/select';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { apartmentService } from '@/api/services';
import type { ApartmentListRow } from '@/types/api';
import type { WithCurrency } from '@/types/currency';
import ApartmentForm from './ApartmentForm.vue';

vi.mock('@/api/services', () => ({
  apartmentService: { create: vi.fn(), update: vi.fn() }
}));

vi.mock('@/stores/apartmentStore', () => ({
  useApartmentStore: () => ({ loadList: vi.fn(), select: vi.fn() })
}));

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }));

let wrapper: VueWrapper | null = null;

const euroApartment = {
  id: 'a2',
  name: 'Euro Residence',
  heatingType: 'CentralHeating',
  paymentDueDay: 10,
  isActive: true,
  memberCount: 0,
  totalDebt: 0,
  totalCredit: 0,
  currency: 'EUR'
} as unknown as WithCurrency<ApartmentListRow>;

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

async function mountForm(edited: WithCurrency<ApartmentListRow> | null = null): Promise<VueWrapper> {
  wrapper = mount(ApartmentForm, {
    props: { visible: true, edited },
    attachTo: document.body,
    global: { plugins: [PrimeVue] }
  });
  await nextTick();
  await flushPromises();
  return wrapper;
}

function currencySelect(mounted: VueWrapper) {
  const select = mounted
    .findAllComponents(Select)
    .find((component) => component.props('inputId') === 'apartment-currency');
  expect(select).toBeDefined();
  return select!;
}

function clickButton(label: string): void {
  const button = Array.from(document.body.querySelectorAll('button')).find(
    (item) => item.textContent?.trim() === label
  );
  expect(button).toBeDefined();
  button!.click();
}

describe('Apartment form currency', () => {
  it('shows expense amount inputs in US dollars when creating', async () => {
    await mountForm();

    const values = Array.from(document.body.querySelectorAll('input')).map((input) => input.value);
    expect(values).toContain('$0.00');
    expect(values.join(' ')).not.toContain('TRY');
    expect(document.body.textContent).toContain('Monthly Expense Amounts');
  });

  it('offers the four currencies and starts new apartments at USD', async () => {
    const mounted = await mountForm();
    const select = currencySelect(mounted);

    const options = select.props('options') as { code: string; flag: string }[];
    expect(options.map((option) => `${option.flag} ${option.code}`)).toEqual([
      '🇺🇸 USD',
      '🇪🇺 EUR',
      '🇹🇷 TRY',
      '🇬🇧 GBP'
    ]);
    expect(select.props('modelValue')).toBe('USD');
    expect(document.body.textContent).toContain('🇺🇸 USD');
  });

  it('renders the flag next to each code in the opened picker', async () => {
    const mounted = await mountForm();
    await currencySelect(mounted).trigger('click');
    await nextTick();
    await flushPromises();

    const optionTexts = Array.from(document.body.querySelectorAll('[role="option"]')).map(
      (option) => option.textContent?.trim()
    );
    expect(optionTexts).toContain('🇹🇷 TRY');
    expect(optionTexts).toContain('🇬🇧 GBP');
  });

  it('prefills the currency of an edited apartment', async () => {
    const mounted = await mountForm(euroApartment);

    expect(currencySelect(mounted).props('modelValue')).toBe('EUR');
    expect(document.body.textContent).toContain('🇪🇺 EUR');
  });

  it('sends the chosen currency when creating an apartment', async () => {
    vi.mocked(apartmentService.create).mockResolvedValue({ id: 'n1', name: 'Maple Apartments' } as never);
    const mounted = await mountForm();

    currencySelect(mounted).vm.$emit('update:modelValue', 'TRY');
    await nextTick();
    expect(document.body.textContent).toContain('🇹🇷 TRY');

    const name = document.body.querySelector('#apartment-label') as HTMLInputElement;
    name.value = 'Maple Apartments';
    name.dispatchEvent(new Event('input'));
    await nextTick();

    clickButton('Create');
    await nextTick();
    await flushPromises();

    expect(apartmentService.create).toHaveBeenCalledWith(
      expect.objectContaining({ name: 'Maple Apartments', currency: 'TRY' })
    );
  });

  it('sends the chosen currency when updating an apartment', async () => {
    vi.mocked(apartmentService.update).mockResolvedValue({
      name: 'Euro Residence',
      fuelAmountReset: false
    } as never);
    const mounted = await mountForm(euroApartment);

    currencySelect(mounted).vm.$emit('update:modelValue', 'TRY');
    await nextTick();

    clickButton('Save');
    await nextTick();
    await flushPromises();

    expect(apartmentService.update).toHaveBeenCalledWith(
      'a2',
      expect.objectContaining({ currency: 'TRY' })
    );
  });
});
