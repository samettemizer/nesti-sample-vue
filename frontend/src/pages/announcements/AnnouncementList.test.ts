import { flushPromises, mount } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import ConfirmationService from 'primevue/confirmationservice';
import ToastService from 'primevue/toastservice';
import Tooltip from 'primevue/tooltip';
import { nextTick } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { AnnouncementRow, PaginatedResult } from '@/types/api';
import AnnouncementList from '@/pages/announcements/AnnouncementList.vue';

const list = vi.hoisted(() => vi.fn());

vi.mock('@/api/services', async (importOriginal) => ({
  ...(await importOriginal<Record<string, unknown>>()),
  announcementService: { list, remove: vi.fn() }
}));

vi.mock('@/stores/apartmentStore', async (importOriginal) => ({
  ...(await importOriginal<Record<string, unknown>>()),
  useApartmentStore: () => ({ selectedId: 'a1', selectedName: 'Test Apartment' })
}));

vi.mock('@/stores/authStore', async (importOriginal) => ({
  ...(await importOriginal<Record<string, unknown>>()),
  useAuthStore: () => ({ isAuthorized: () => false })
}));

vi.mock('@/pages/announcements/AnnouncementForm.vue', () => ({
  default: { name: 'AnnouncementForm', render: () => null }
}));

const row: AnnouncementRow = {
  id: 'n1',
  apartmentId: 'a1',
  title: 'Water outage',
  content: 'Water will be off on Monday.',
  publishedOn: '2024-01-01',
  expiresOn: null,
  isActive: true,
  createdAt: '2024-01-01T10:00:00Z'
};

function pageOf(total: number): PaginatedResult<AnnouncementRow> {
  return {
    items: total > 0 ? [row] : [],
    totalCount: total,
    page: 1,
    pageSize: 25,
    totalPages: Math.ceil(total / 25)
  };
}

function deferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>((res) => {
    resolve = res;
  });
  return { promise, resolve };
}

function mountPage() {
  return mount(AnnouncementList, {
    global: {
      plugins: [PrimeVue, ToastService, ConfirmationService],
      directives: { tooltip: Tooltip }
    }
  });
}

describe('AnnouncementList heading count', () => {
  beforeEach(() => {
    list.mockReset();
  });

  it('hides the count while loading and shows the total afterwards', async () => {
    const first = deferred<PaginatedResult<AnnouncementRow>>();
    list.mockReturnValueOnce(first.promise);

    const wrapper = mountPage();
    await nextTick();

    expect(wrapper.get('h1').text()).toBe('Announcements');
    expect(wrapper.get('h1').text()).not.toContain('(');

    first.resolve(pageOf(42));
    await flushPromises();

    expect(wrapper.get('h1').text()).toBe('Announcements (42)');
    expect(wrapper.text()).toContain('Water outage');
  });

  it('updates the count when the filter changes', async () => {
    list.mockResolvedValueOnce(pageOf(42));
    const wrapper = mountPage();
    await flushPromises();
    expect(wrapper.get('h1').text()).toBe('Announcements (42)');

    const second = deferred<PaginatedResult<AnnouncementRow>>();
    list.mockReturnValueOnce(second.promise);

    await wrapper.get('#announcement-only-active').setValue(true);
    await nextTick();

    expect(wrapper.get('h1').text()).toBe('Announcements');

    second.resolve(pageOf(3));
    await flushPromises();

    expect(wrapper.get('h1').text()).toBe('Announcements (3)');
    expect(list).toHaveBeenLastCalledWith(
      expect.objectContaining({ apartmentId: 'a1', activeOnly: true, page: 1 })
    );
  });

  it('shows a zero total', async () => {
    list.mockResolvedValueOnce(pageOf(0));
    const wrapper = mountPage();
    await flushPromises();

    expect(wrapper.get('h1').text()).toBe('Announcements (0)');
    expect(wrapper.text()).toContain('No announcements found.');
  });

  it('shows no count after a failed request', async () => {
    list.mockRejectedValueOnce(new Error('Network down'));
    const wrapper = mountPage();
    await flushPromises();

    expect(wrapper.get('h1').text()).toBe('Announcements');
  });

  it('drops a previous count when a later request fails', async () => {
    list.mockResolvedValueOnce(pageOf(42));
    const wrapper = mountPage();
    await flushPromises();
    expect(wrapper.get('h1').text()).toBe('Announcements (42)');

    list.mockRejectedValueOnce(new Error('Network down'));
    await wrapper.get('#announcement-only-active').setValue(true);
    await flushPromises();

    expect(wrapper.get('h1').text()).toBe('Announcements');
  });
});
