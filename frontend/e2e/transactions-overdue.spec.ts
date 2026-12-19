import { expect, test } from '@playwright/test';
import { signIn, stubApi } from './support/session';

function row(id: string, fullName: string, direction: 'Accrual' | 'Payment', dueDate: string | null) {
  return {
    id,
    memberId: `m-${id}`,
    transactionDate: '2026-02-01',
    unitNumber: '4',
    fullName,
    expenseType: 'Dues',
    direction,
    amount: 100,
    periodYear: 2026,
    periodMonth: 2,
    dueDate,
    description: null,
    recordedAt: '2026-02-01T10:00:00Z'
  };
}

const items = [
  row('t1', 'Late Accrual', 'Accrual', '2026-03-09'),
  row('t2', 'Today Accrual', 'Accrual', '2026-03-10'),
  row('t3', 'Past Payment', 'Payment', '2026-03-01')
];

test('only the overdue accrual shows the Overdue tag', async ({ page }) => {
  await page.clock.setFixedTime(new Date(2026, 2, 10, 12, 0, 0));
  await signIn(page);
  await stubApi(page, {
    'GET /transactions': {
      page: { items, totalCount: items.length, page: 1, pageSize: 25, totalPages: 1 },
      totalAccrual: 200,
      totalPayment: 100
    },
    'GET /members': {
      page: { items: [], totalCount: 0, page: 1, pageSize: 25, totalPages: 0 },
      totalDebt: 0,
      totalCredit: 0,
      debtorCount: 0,
      creditorCount: 0
    }
  });

  await page.goto('/transactions');

  const rowFor = (name: string) => page.locator('tbody tr', { hasText: name });

  await expect(rowFor('Late Accrual').getByText('Overdue', { exact: true })).toBeVisible();
  await expect(rowFor('Today Accrual').getByText('Overdue', { exact: true })).toHaveCount(0);
  await expect(rowFor('Past Payment').getByText('Overdue', { exact: true })).toHaveCount(0);
});
