import type { Page, Route } from '@playwright/test';

const CORS = {
  'access-control-allow-origin': '*',
  'access-control-allow-headers': 'authorization,content-type,accept',
  'access-control-allow-methods': 'GET,POST,PUT,DELETE,OPTIONS'
};

const APARTMENT = { id: 'a1111111-1111-4111-8111-111111111111', name: 'Test Apartment' };

interface User {
  roles?: string[];
}

function respond(route: Route, status: number, json: unknown): Promise<void> {
  return route.fulfill({
    status,
    headers: CORS,
    contentType: 'application/json',
    body: JSON.stringify(json)
  });
}

function isApiRequest(route: Route): boolean {
  return ['fetch', 'xhr'].includes(route.request().resourceType());
}

/** Sets up a session using the application's own storage keys; unknown API requests return 404. */
export async function signIn(page: Page, user: User = {}): Promise<void> {
  const roles = user.roles ?? ['Admin'];

  await page.addInitScript(
    ({ roles: role, apartment }) => {
      localStorage.setItem('fuat.accessToken', 'test-access');
      localStorage.setItem('fuat.refreshToken', 'test-refresh');
      localStorage.setItem('fuat.selectedApartmentId', apartment.id);
      localStorage.setItem(
        'fuat.user',
        JSON.stringify({
          userId: 'u1',
          fullName: 'Test User',
          email: 'test@example.com',
          roles: role,
          apartments: [apartment]
        })
      );
    },
    { roles, apartment: APARTMENT }
  );

  await page.route('**/*', async (route) => {
    if (!isApiRequest(route)) {
      return route.fallback();
    }

    const request = route.request();
    const path = new URL(request.url()).pathname;

    if (request.method() === 'OPTIONS') {
      return route.fulfill({ status: 204, headers: CORS });
    }

    if (request.method() === 'GET' && path.endsWith('/apartments')) {
      return respond(route, 200, [
        { ...APARTMENT, heatingType: 'CentralHeating', isActive: true, currency: 'USD' }
      ]);
    }

    if (request.method() === 'GET' && path.endsWith('/auth/me')) {
      return respond(route, 200, {
        userId: 'u1',
        fullName: 'Test User',
        email: 'test@example.com',
        roles: roles,
        apartments: [APARTMENT]
      });
    }

    console.warn(`Unstubbed request: ${request.method()} ${path}`);
    return respond(route, 404, { title: 'No stub found', status: 404 });
  });
}

type Body = unknown | { status: number; json: unknown };

function hasStatus(value: unknown): value is { status: number; json: unknown } {
  return typeof value === 'object' && value !== null && 'status' in value && 'json' in value;
}

/** Registers responses keyed by 'METHOD /path'; unmatched requests pass to the next handler. */
export async function stubApi(page: Page, stubs: Record<string, Body>): Promise<void> {
  await page.route('**/*', async (route) => {
    if (!isApiRequest(route)) {
      return route.fallback();
    }

    const request = route.request();
    const path = new URL(request.url()).pathname;

    for (const [key, body] of Object.entries(stubs)) {
      const [method, targetPath] = key.split(' ');

      if (request.method() === method && path.endsWith(targetPath)) {
        return hasStatus(body)
          ? respond(route, body.status, body.json)
          : respond(route, 200, body);
      }
    }

    return route.fallback();
  });
}
