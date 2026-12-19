import { expect, test } from '@playwright/test';
import { signIn, stubApi } from './support/session';

const LIMIT_MESSAGE = 'The amount cannot exceed $1,000,000.';

test('transaction dialogs show amounts in US dollars', async ({ page }) => {
  await signIn(page, { roles: ['Admin'] });
  await stubApi(page, {
    'GET /transactions': {
      page: { items: [], totalCount: 0, page: 1, pageSize: 25 },
      totalAccrual: 0,
      totalPayment: 0
    },
    'GET /members': {
      page: {
        items: [
          {
            id: 'm1111111-1111-4111-8111-111111111111',
            fullName: 'Jane Doe',
            unitNumber: '1',
            phoneNumber: '5551112233',
            balance: 0,
            balanceStatus: 'Balanced'
          }
        ],
        totalCount: 1,
        page: 1,
        pageSize: 20
      }
    },
    'POST /transactions': {
      status: 400,
      json: { title: 'Validation failed', status: 400, errors: { Amount: [LIMIT_MESSAGE] } }
    }
  });

  await page.goto('/transactions');

  await page.getByRole('button', { name: 'Monthly Accrual', exact: true }).click();
  const accrual = page.getByRole('dialog', { name: 'Monthly Bulk Accrual' });
  await expect(accrual.getByText(/fuel is recorded as \$0\./)).toBeVisible();
  await expect(accrual).not.toContainText('TRY 0');
  await accrual.getByRole('button', { name: 'Cancel', exact: true }).click();
  await expect(accrual).toBeHidden();

  await page.getByRole('button', { name: 'Add Transaction', exact: true }).click();
  const entry = page.getByRole('dialog', { name: 'Transaction Entry' });
  await entry.getByPlaceholder('Search by unit number, name or phone').click();
  await page.getByRole('option', { name: /Jane Doe/ }).click();

  const amount = entry.locator('#transaction-amount input, input#transaction-amount').first();
  await amount.click();
  await amount.pressSequentially('1250');
  await amount.press('Tab');
  await expect(amount).toHaveValue('$1,250.00');

  const response = page.waitForResponse(
    (res) => res.request().method() === 'POST' && new URL(res.url()).pathname.endsWith('/transactions')
  );
  await entry.getByRole('button', { name: 'Save', exact: true }).click();
  await response;
  await expect(page.getByText(LIMIT_MESSAGE, { exact: true }).first()).toBeVisible();
});
