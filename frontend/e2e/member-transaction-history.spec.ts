import { expect, test, type Page } from '@playwright/test';
import { signIn, stubApi } from './support/session';

// Refreshing after saving requires TransactionForm; covered in MemberDetail.test.ts.

function member(id: string) {
  return {
    id,
    firstName: 'Ayşe',
    lastName: id,
    fullName: `Ayşe ${id}`,
    unitNumber: '4',
    phoneNumber: '5550000000',
    residentType: 'Owner',
    ownerFullName: null,
    ownerPhoneNumber: null,
    email: null,
    notes: null,
    createdAt: '2026-01-01T10:00:00Z',
    updatedAt: '2026-01-01T10:00:00Z',
    isActive: true,
    accrualTotal: 100,
    paymentTotal: 40,
    balance: 60,
    balanceStatus: 'InDebt',
    earliestDueDate: null,
    isOverdue: false,
    items: [],
    recentTransactions: []
  };
}

function row(label: string, n: number) {
  return {
    id: `${label}-${n}`,
    transactionDate: '2026-01-15',
    unitNumber: '4',
    fullName: 'Ayşe Demir',
    expenseType: 'Dues',
    direction: n % 2 ? 'Accrual' : 'Payment',
    amount: 100 + n,
    periodYear: 2026,
    periodMonth: 1,
    dueDate: null,
    description: `${label}-${String(n).padStart(2, '0')}`,
    recordedAt: '2026-01-15T10:00:00Z'
  };
}

function pageResponse(items: unknown[], total: number, page: number, pageSize: number) {
  return { page: { items, totalCount: total, page, pageSize }, totalAccrual: 0, totalPayment: 0 };
}

interface ListResult {
  status?: number;
  body: unknown;
  delayMs?: number;
}

async function stubList(
  page: Page,
  respond: (url: URL) => ListResult
): Promise<URL[]> {
  const requests: URL[] = [];

  await page.route(
    (url) => url.pathname.endsWith('/transactions'),
    async (route) => {
      const request = route.request();

      if (request.method() !== 'GET') {
        return route.fallback();
      }

      const url = new URL(request.url());
      requests.push(url);
      const result = respond(url);

      if (result.delayMs) {
        await new Promise((resolve) => setTimeout(resolve, result.delayMs));
      }

      return route.fulfill({
        status: result.status ?? 200,
        headers: { 'access-control-allow-origin': '*' },
        contentType: 'application/json',
        body: JSON.stringify(result.body)
      });
    }
  );

  return requests;
}

function historySection(page: Page) {
  return page.locator('.card', { has: page.getByRole('heading', { name: 'Transaction History' }) });
}

const data = Array.from({ length: 31 }, (_, i) => row('Record', i + 1));

function responseFromData(url: URL): ListResult {
  const page = Number(url.searchParams.get('page') ?? 1);
  const size = Number(url.searchParams.get('pageSize') ?? 25);
  return {
    body: pageResponse(data.slice((page - 1) * size, page * size), data.length, page, size)
  };
}

test('31 records are displayed across two pages, and changing the page size returns to page 1', async ({ page }) => {
  await signIn(page);
  await stubApi(page, { 'GET /members/m1': member('m1') });
  const requests = await stubList(page, responseFromData);

  await page.goto('/members/m1');

  const section = historySection(page);
  const rows = section.locator('tbody tr');

  await expect(rows).toHaveCount(25);
  await expect(rows.first()).toContainText('Record-01');
  await expect(rows.last()).toContainText('Record-25');
  expect(requests[0].searchParams.get('memberId')).toBe('m1');
  expect(requests[0].searchParams.get('page')).toBe('1');
  expect(requests[0].searchParams.get('pageSize')).toBe('25');

  await section.locator('.p-paginator-next').click();
  await expect(rows).toHaveCount(6);
  await expect(rows.first()).toContainText('Record-26');
  await expect(rows.last()).toContainText('Record-31');

  await section.locator('.p-paginator .p-select').click();
  await page.getByRole('option', { name: '50', exact: true }).click();

  await expect(rows).toHaveCount(31);
  await expect
    .poll(() => {
      const last = requests.at(-1);
      return `${last?.searchParams.get('memberId')}|${last?.searchParams.get('page')}|${last?.searchParams.get('pageSize')}`;
    })
    .toBe('m1|1|50');
});

test('the profile remains visible when the list fails to load, and retry works', async ({ page }) => {
  await signIn(page);
  await stubApi(page, { 'GET /members/m1': member('m1') });
  let failed = true;
  await stubList(page, (url) =>
    failed
      ? { status: 500, body: { title: 'Error', status: 500 } }
      : responseFromData(url)
  );

  await page.goto('/members/m1');

  const section = historySection(page);
  const repeat = section.getByRole('button', { name: 'Try again' });

  await expect(repeat).toBeVisible();
  await expect(page.getByText('Total Accrual', { exact: true })).toBeVisible();
  await expect(page.getByText('No transactions found for this member.')).toHaveCount(0);

  failed = false;
  await repeat.click();

  await expect(section.locator('tbody tr')).toHaveCount(25);
  await expect(repeat).toHaveCount(0);
});

test('an empty list displays the empty-state message', async ({ page }) => {
  await signIn(page);
  await stubApi(page, { 'GET /members/m1': member('m1') });
  await stubList(page, () => ({ body: pageResponse([], 0, 1, 25) }));

  await page.goto('/members/m1');

  await expect(page.getByText('No transactions found for this member.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Try again' })).toHaveCount(0);
});

test('the transaction list is not requested if member details return 404', async ({ page }) => {
  await signIn(page);
  await stubApi(page, {
    'GET /members/m1': { status: 404, json: { title: 'Not Found', status: 404 } }
  });
  const requests = await stubList(page, responseFromData);

  await page.goto('/members/m1');

  await expect(page.getByRole('button', { name: 'Back to member list' })).toBeVisible();
  expect(requests).toHaveLength(0);
});

test('a delayed response for member A does not overwrite member B’s data', async ({ page }) => {
  await signIn(page);
  await stubApi(page, { 'GET /members/mA': member('mA'), 'GET /members/mB': member('mB') });
  await stubList(page, (url) =>
    url.searchParams.get('memberId') === 'mA'
      ? { body: pageResponse([row('Old', 1)], 1, 1, 25), delayMs: 1500 }
      : { body: pageResponse([row('New', 1)], 1, 1, 25) }
  );

  const aResponse = page.waitForResponse((r) => r.url().includes('memberId=mA'));
  await page.goto('/members/mA');
  await expect(page.getByRole('heading', { name: /Ayşe mA/ })).toBeVisible();

  await page.evaluate(() => {
    window.history.pushState(null, '', '/members/mB');
    window.dispatchEvent(new PopStateEvent('popstate'));
  });

  await expect(page.getByText('New-01')).toBeVisible();
  await aResponse;
  await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => resolve(null))));

  await expect(page.getByText('New-01')).toBeVisible();
  await expect(page.getByText('Old-01')).toHaveCount(0);
});

test('the Add Transaction button is absent in an auditor session', async ({ page }) => {
  await signIn(page, { roles: ['Auditor'] });
  await stubApi(page, { 'GET /members/m1': member('m1') });
  await stubList(page, responseFromData);

  await page.goto('/members/m1');

  await expect(page.getByRole('heading', { name: 'Transaction History' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Add Transaction' })).toHaveCount(0);
});
