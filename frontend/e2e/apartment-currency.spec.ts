import { expect, test } from '@playwright/test';
import { signIn, stubApi } from './support/session';

const USD_APARTMENT = {
  id: 'a1111111-1111-4111-8111-111111111111',
  name: 'Test Apartment',
  heatingType: 'CentralHeating',
  paymentDueDay: 10,
  isActive: true,
  memberCount: 0,
  totalDebt: 0,
  totalCredit: 0,
  currency: 'USD'
};

const EUR_APARTMENT = {
  id: 'b2222222-2222-4222-8222-222222222222',
  name: 'Euro Residence',
  heatingType: 'CentralHeating',
  paymentDueDay: 15,
  isActive: true,
  memberCount: 0,
  totalDebt: 0,
  totalCredit: 0,
  currency: 'EUR'
};

const FLAGS: [string, string][] = [
  ['USD', '🇺🇸'],
  ['EUR', '🇪🇺'],
  ['TRY', '🇹🇷'],
  ['GBP', '🇬🇧']
];

test('creates an apartment with a chosen currency', async ({ page }) => {
  await signIn(page);
  await stubApi(page, {
    'GET /apartments': [USD_APARTMENT, EUR_APARTMENT],
    'POST /apartments': {
      status: 201,
      json: {
        id: 'c3333333-3333-4333-8333-333333333333',
        name: 'Pound Apartment',
        heatingType: 'CentralHeating',
        paymentDueDay: 10,
        createdAt: '2026-10-25T10:00:00Z',
        currency: 'GBP'
      }
    }
  });
  await page.goto('/apartments');

  await page.getByRole('button', { name: 'Create Apartment', exact: true }).click();
  const picker = page.getByTestId('apartment-currency');
  await expect(picker).toContainText('🇺🇸 USD');

  await picker.click();
  for (const [code, flag] of FLAGS) {
    await expect(page.getByRole('option', { name: code, exact: true })).toContainText(`${flag} ${code}`);
  }
  await page.getByRole('option', { name: 'GBP', exact: true }).click();
  await expect(picker).toContainText('🇬🇧 GBP');

  await page.getByLabel('Apartment Name', { exact: true }).fill('Pound Apartment');

  const created = page.waitForRequest(
    (request) => request.method() === 'POST' && new URL(request.url()).pathname.endsWith('/apartments')
  );
  await page.getByRole('button', { name: 'Create', exact: true }).click();
  const request = await created;
  expect(request.postDataJSON()).toMatchObject({ name: 'Pound Apartment', currency: 'GBP' });
});

test('edits the currency of a euro apartment', async ({ page }) => {
  await signIn(page);
  await stubApi(page, {
    'GET /apartments': [USD_APARTMENT, EUR_APARTMENT],
    [`PUT /apartments/${EUR_APARTMENT.id}`]: {
      id: EUR_APARTMENT.id,
      name: EUR_APARTMENT.name,
      heatingType: 'CentralHeating',
      paymentDueDay: 15,
      isActive: true,
      fuelAmountReset: false,
      currency: 'TRY'
    }
  });
  await page.goto('/apartments');

  await page
    .getByRole('row')
    .filter({ hasText: 'Euro Residence' })
    .getByRole('button', { name: 'Edit', exact: true })
    .click();

  const picker = page.getByTestId('apartment-currency');
  await expect(picker).toContainText('🇪🇺 EUR');

  await picker.click();
  await page.getByRole('option', { name: 'TRY', exact: true }).click();
  await expect(picker).toContainText('🇹🇷 TRY');

  const updated = page.waitForRequest(
    (request) =>
      request.method() === 'PUT' &&
      new URL(request.url()).pathname.endsWith(`/apartments/${EUR_APARTMENT.id}`)
  );
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  const request = await updated;
  expect(request.postDataJSON()).toMatchObject({ name: 'Euro Residence', currency: 'TRY' });
});
