import { expect, test } from '@playwright/test';

test('panel sign-in button is displayed as Sign In', async ({ page }) => {
  await page.goto('/sign-in');

  const button = page.getByRole('button', { name: 'Sign In', exact: true });

  await expect(button).toBeVisible();
  await expect(button).toHaveText('Sign In');
  await expect(button).toHaveAttribute('type', 'submit');
  await expect(page.getByRole('button', { name: 'Log In', exact: true })).toHaveCount(0);
});
