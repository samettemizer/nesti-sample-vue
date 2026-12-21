<script setup lang="ts">
import Button from 'primevue/button';
import Card from 'primevue/card';
import Message from 'primevue/message';
import Password from 'primevue/password';
import { useToast } from 'primevue/usetoast';
import { reactive, ref } from 'vue';
import { authService } from '@/api/services';
import { errorMessage } from '@/shared/errorMessage';
import type { ProblemDetail } from '@/types/api';

type Field = 'currentPassword' | 'newPassword' | 'confirmPassword';

const toast = useToast();
const saving = ref(false);
const form = reactive<Record<Field, string>>({ currentPassword: '', newPassword: '', confirmPassword: '' });
const errors = reactive<Record<Field, string>>({ currentPassword: '', newPassword: '', confirmPassword: '' });

const RULE_MESSAGE = 'Use at least 10 characters with an uppercase letter, a lowercase letter and a digit.';

/** Mirrors the API's IdentityPassword rules. */
function meetsRules(value: string): boolean {
  return value.length >= 10 && /[A-Z]/.test(value) && /[a-z]/.test(value) && /[0-9]/.test(value);
}

function validate(): boolean {
  errors.currentPassword = form.currentPassword ? '' : 'Current password is required.';
  if (!form.newPassword) {
    errors.newPassword = 'New password is required.';
  } else if (!meetsRules(form.newPassword)) {
    errors.newPassword = RULE_MESSAGE;
  } else if (form.newPassword === form.currentPassword) {
    errors.newPassword = 'The new password must differ from the current password.';
  } else {
    errors.newPassword = '';
  }
  if (!form.confirmPassword) {
    errors.confirmPassword = 'Please confirm the new password.';
  } else if (form.confirmPassword !== form.newPassword) {
    errors.confirmPassword = 'Passwords do not match.';
  } else {
    errors.confirmPassword = '';
  }
  return !errors.currentPassword && !errors.newPassword && !errors.confirmPassword;
}

/** The API may send camelCase or PascalCase field names. */
function serverError(fieldErrors: Record<string, string[]>, field: Field): string {
  const key = Object.keys(fieldErrors).find((name) => name.toLowerCase() === field.toLowerCase());
  return key ? (fieldErrors[key]?.[0] ?? '') : '';
}

async function submit(): Promise<void> {
  if (!validate()) {
    return;
  }
  saving.value = true;
  try {
    await authService.changePassword({ currentPassword: form.currentPassword, newPassword: form.newPassword });
    form.currentPassword = '';
    form.newPassword = '';
    form.confirmPassword = '';
    toast.add({ severity: 'success', summary: 'Password changed', detail: 'Your password has been updated.', life: 4000 });
  } catch (error) {
    const fieldErrors = (error as { response?: { data?: ProblemDetail } })?.response?.data?.errors;
    const current = fieldErrors ? serverError(fieldErrors, 'currentPassword') : '';
    const next = fieldErrors ? serverError(fieldErrors, 'newPassword') : '';
    if (current || next) {
      errors.currentPassword = current;
      errors.newPassword = next;
    } else {
      toast.add({
        severity: 'error',
        summary: 'Password not changed',
        detail: errorMessage(error, 'Could not change the password.'),
        life: 6000
      });
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <Card style="max-width: 28rem">
    <template #title>Change Password</template>
    <template #content>
      <form class="column" style="gap: 1rem" novalidate @submit.prevent="submit">
        <div class="column" style="gap: 0.25rem">
          <label for="currentPassword">Current password</label>
          <Password
            v-model="form.currentPassword"
            input-id="currentPassword"
            :input-props="{ autocomplete: 'current-password' }"
            :feedback="false"
            :invalid="!!errors.currentPassword"
            toggle-mask
            fluid
          />
          <Message v-if="errors.currentPassword" severity="error" size="small" variant="simple">
            {{ errors.currentPassword }}
          </Message>
        </div>

        <div class="column" style="gap: 0.25rem">
          <label for="newPassword">New password</label>
          <Password
            v-model="form.newPassword"
            input-id="newPassword"
            :input-props="{ autocomplete: 'new-password' }"
            :invalid="!!errors.newPassword"
            toggle-mask
            fluid
          />
          <Message v-if="errors.newPassword" severity="error" size="small" variant="simple">
            {{ errors.newPassword }}
          </Message>
        </div>

        <div class="column" style="gap: 0.25rem">
          <label for="confirmPassword">Confirm new password</label>
          <Password
            v-model="form.confirmPassword"
            input-id="confirmPassword"
            :input-props="{ autocomplete: 'new-password' }"
            :feedback="false"
            :invalid="!!errors.confirmPassword"
            toggle-mask
            fluid
          />
          <Message v-if="errors.confirmPassword" severity="error" size="small" variant="simple">
            {{ errors.confirmPassword }}
          </Message>
        </div>

        <Button type="submit" label="Update Password" icon="pi pi-check" :loading="saving" />
      </form>
    </template>
  </Card>
</template>
