import { beforeEach, describe, expect, it, vi } from 'vitest';

const authState = vi.hoisted(() => ({ isSignedIn: true }));

vi.mock('@/stores/authStore', () => ({
  useAuthStore: () => ({
    get isSignedIn() {
      return authState.isSignedIn;
    },
    isAuthorized: () => true
  })
}));

vi.mock('@/layout/PanelLayout.vue', () => ({ default: { render: () => null } }));
vi.mock('@/pages/Dashboard.vue', () => ({ default: { render: () => null } }));
vi.mock('@/pages/SignIn.vue', () => ({ default: { render: () => null } }));

import { router } from './index';

describe('router document title', () => {
  beforeEach(() => {
    authState.isSignedIn = true;
    document.title = '';
  });

  it('uses the UncleFuat suffix for a titled route', async () => {
    await router.push({ name: 'dashboard' });

    expect(document.title).toBe('Dashboard · UncleFuat');
    expect(document.title).not.toContain('FuatAmca');
  });

  it('uses the UncleFuat suffix on the sign-in route', async () => {
    authState.isSignedIn = false;
    await router.push({ name: 'sign-in' });

    expect(document.title).toBe('Sign In · UncleFuat');
  });

  it('falls back to the UncleFuat Management Panel title for a route without a title', async () => {
    router.addRoute({ path: '/untitled-test', name: 'untitled-test', component: { render: () => null } });

    await router.push({ name: 'untitled-test' });

    expect(document.title).toBe('UncleFuat Management Panel');
    expect(document.title).not.toContain('FuatAmca');
  });
});
