import { mount } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import { describe, expect, it, vi } from 'vitest';
import SignIn from './SignIn.vue';

vi.mock('@/stores/authStore', () => ({
  useAuthStore: () => ({
    loading: false,
    signIn: vi.fn()
  })
}));

vi.mock('@/stores/apartmentStore', () => ({
  useApartmentStore: () => ({
    loadList: vi.fn()
  })
}));

vi.mock('vue-router', () => ({
  useRoute: () => ({ query: {} }),
  useRouter: () => ({ replace: vi.fn() })
}));

describe('Sign-in screen', () => {
  it('displays Sign In on the submit button', () => {
    const wrapper = mount(SignIn, {
      global: { plugins: [PrimeVue] }
    });

    const button = wrapper.get('button[type="submit"]');

    expect(button.text()).toBe('Sign In');
    expect(button.attributes('aria-label') || button.text()).toBe('Sign In');
    expect(wrapper.text()).not.toContain('Log In');

    wrapper.unmount();
  });
});
