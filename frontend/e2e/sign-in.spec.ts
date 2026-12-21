import { expect, test } from '@playwright/test';
import { signIn } from './support/session';

test('panel sign-in button is displayed as Sign In', async ({ page }) => {
  await page.goto('/sign-in');

  const button = page.getByRole('button', { name: 'Sign In', exact: true });

  await expect(button).toBeVisible();
  await expect(button).toHaveText('Sign In');
  await expect(button).toHaveAttribute('type', 'submit');
  await expect(page.getByRole('button', { name: 'Log In', exact: true })).toHaveCount(0);
});

test('sign-in page shows the UncleFuat brand and title', async ({ page }) => {
  await page.goto('/sign-in');

  await expect(page).toHaveTitle('Sign In · UncleFuat');
  await expect(page.getByText('UncleFuat', { exact: true })).toBeVisible();
  await expect(page.getByText('FuatAmca')).toHaveCount(0);
});

test('dashboard shows the UncleFuat brand and title', async ({ page }) => {
  await signIn(page);
  await page.goto('/');

  await expect(page).toHaveTitle('Dashboard · UncleFuat');
  await expect(page.getByText('UncleFuat', { exact: true })).toBeVisible();
  await expect(page.getByText('FuatAmca')).toHaveCount(0);
});
