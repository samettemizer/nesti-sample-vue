import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import PrimeVue from 'primevue/config';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { changePassword, add } = vi.hoisted(() => ({ changePassword: vi.fn(), add: vi.fn() }));

vi.mock('@/api/services', () => ({ authService: { changePassword } }));
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add }) }));

import ChangePassword from './ChangePassword.vue';

function render(): VueWrapper {
  return mount(ChangePassword, { global: { plugins: [PrimeVue] }, attachTo: document.body });
}

async function fill(wrapper: VueWrapper, current: string, next: string, confirm: string): Promise<void> {
  await wrapper.find('#currentPassword').setValue(current);
  await wrapper.find('#newPassword').setValue(next);
  await wrapper.find('#confirmPassword').setValue(confirm);
}

async function submit(wrapper: VueWrapper): Promise<void> {
  await wrapper.find('form').trigger('submit');
  await flushPromises();
}

function value(wrapper: VueWrapper, id: string): string {
  return (wrapper.find(`#${id}`).element as HTMLInputElement).value;
}

describe('ChangePassword', () => {
  beforeEach(() => {
    changePassword.mockReset();
    add.mockReset();
    document.body.innerHTML = '';
  });

  it('shows required messages and does not call the API for empty fields', async () => {
    const wrapper = render();
    await submit(wrapper);

    expect(wrapper.text()).toContain('Current password is required.');
    expect(wrapper.text()).toContain('New password is required.');
    expect(wrapper.text()).toContain('Please confirm the new password.');
    expect(changePassword).not.toHaveBeenCalled();
  });

  it('shows the rule message for a short or incomplete new password', async () => {
    const wrapper = render();
    await fill(wrapper, 'OldPassword123', 'Short1A', 'Short1A');
    await submit(wrapper);
    expect(wrapper.text()).toContain('Use at least 10 characters');

    await fill(wrapper, 'OldPassword123', 'alllowercase123', 'alllowercase123');
    await submit(wrapper);
    expect(wrapper.text()).toContain('Use at least 10 characters');
    expect(changePassword).not.toHaveBeenCalled();
  });

  it('shows the match message when the confirmation differs', async () => {
    const wrapper = render();
    await fill(wrapper, 'OldPassword123', 'NewPassword456', 'NewPassword457');
    await submit(wrapper);

    expect(wrapper.text()).toContain('Passwords do not match.');
    expect(changePassword).not.toHaveBeenCalled();
  });

  it('rejects a new password equal to the current one', async () => {
    const wrapper = render();
    await fill(wrapper, 'OldPassword123', 'OldPassword123', 'OldPassword123');
    await submit(wrapper);

    expect(wrapper.text()).toContain('The new password must differ from the current password.');
    expect(changePassword).not.toHaveBeenCalled();
  });

  it('submits valid input, shows a success toast and clears the form', async () => {
    changePassword.mockResolvedValue(undefined);
    const wrapper = render();
    await fill(wrapper, 'OldPassword123', 'NewPassword456', 'NewPassword456');
    await submit(wrapper);

    expect(changePassword).toHaveBeenCalledTimes(1);
    expect(changePassword).toHaveBeenCalledWith({ currentPassword: 'OldPassword123', newPassword: 'NewPassword456' });
    expect(add).toHaveBeenCalledWith(expect.objectContaining({ severity: 'success', summary: 'Password changed' }));
    expect(value(wrapper, 'currentPassword')).toBe('');
    expect(value(wrapper, 'newPassword')).toBe('');
    expect(value(wrapper, 'confirmPassword')).toBe('');
  });

  it('renders the server error under the current password field', async () => {
    changePassword.mockRejectedValue({
      response: { status: 422, data: { errors: { currentPassword: ['The current password is incorrect.'] } } }
    });
    const wrapper = render();
    await fill(wrapper, 'WrongPassword1', 'NewPassword456', 'NewPassword456');
    await submit(wrapper);

    expect(wrapper.text()).toContain('The current password is incorrect.');
    expect(add).not.toHaveBeenCalledWith(expect.objectContaining({ severity: 'success' }));
  });
});
