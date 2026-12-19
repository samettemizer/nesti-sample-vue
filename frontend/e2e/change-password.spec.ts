import { expect, test } from '@playwright/test';
import { signIn, stubApi } from './support/session';

async function fillForm(page: import('@playwright/test').Page, current: string): Promise<void> {
  await page.getByLabel('Current password', { exact: true }).fill(current);
  await page.getByLabel('New password', { exact: true }).fill('NewPassword456');
  await page.getByLabel('Confirm new password', { exact: true }).fill('NewPassword456');
}

test('auditor changes the password successfully', async ({ page }) => {
  await signIn(page, { roles: ['Auditor'] });
  await stubApi(page, { 'POST /auth/change-password': { status: 200, json: {} } });
  await page.goto('/account/password');

  await expect(page.getByLabel('Current password', { exact: true })).toBeVisible();
  await fillForm(page, 'OldPassword123');

  const saved = page.waitForResponse((response) => response.url().endsWith('/auth/change-password'));
  await page.getByLabel('Confirm new password', { exact: true }).press('Enter');
  await saved;

  await expect(page.getByText('Password changed', { exact: true })).toBeVisible();
});

test('wrong current password shows an inline error', async ({ page }) => {
  await signIn(page, { roles: ['Auditor'] });
  await stubApi(page, {
    'POST /auth/change-password': {
      status: 422,
      json: { status: 422, errors: { currentPassword: ['The current password is incorrect.'] } }
    }
  });
  await page.goto('/account/password');

  await fillForm(page, 'WrongPassword1');
  const saved = page.waitForResponse((response) => response.url().endsWith('/auth/change-password'));
  await page.getByLabel('Confirm new password', { exact: true }).press('Enter');
  await saved;

  await expect(page.getByText('The current password is incorrect.', { exact: true })).toBeVisible();
});

test('user menu entry opens the change password page', async ({ page }) => {
  await signIn(page);
  await stubApi(page, {});
  await page.goto('/');

  await page.getByRole('button', { name: 'User menu' }).click();
  await page.getByRole('menuitem', { name: 'Change Password' }).click();

  await expect(page).toHaveURL(/\/account\/password$/);
  await expect(page.getByLabel('Current password', { exact: true })).toBeVisible();
});
