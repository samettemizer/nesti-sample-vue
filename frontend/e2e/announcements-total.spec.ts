import { expect, test } from '@playwright/test';
import { signIn, stubApi } from './support/session';

const items = [1, 2, 3].map((n) => ({
  id: `00000000-0000-4000-8000-00000000000${n}`,
  apartmentId: 'a1111111-1111-4111-8111-111111111111',
  title: `Announcement ${n}`,
  content: `Content ${n}`,
  publishedOn: '2024-01-01',
  expiresOn: null,
  isActive: true,
  createdAt: '2024-01-01T10:00:00Z'
}));

test('shows the total announcement count next to the title', async ({ page }) => {
  await signIn(page);
  await stubApi(page, {
    'GET /announcements': { items, totalCount: 42, page: 1, pageSize: 25, totalPages: 2 }
  });

  await page.goto('/announcements');

  await expect(
    page.getByRole('heading', { level: 1, name: 'Announcements (42)', exact: true })
  ).toBeVisible();
  await expect(page.getByText('Announcement 1', { exact: true })).toBeVisible();
});
