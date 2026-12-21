<script setup lang="ts">
import { isAxiosError } from 'axios';
import Button from 'primevue/button';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Password from 'primevue/password';
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import { errorMessage } from '@/shared/errorMessage';

/** Panel sign-in screen; displayed as a full page outside the layout. */
const auth = useAuthStore();
const apartmentStore = useApartmentStore();
const router = useRouter();
const path = useRoute();

const email = ref('');
const password = ref('');
const emailError = ref<string | null>(null);
const passwordError = ref<string | null>(null);
const serverError = ref<string | null>(null);

const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

function validate(): boolean {
  const cleanEmail = email.value.trim();

  emailError.value = !cleanEmail
    ? 'Email is required.'
    : emailPattern.test(cleanEmail)
      ? null
      : 'Enter a valid email address.';

  passwordError.value = password.value ? null : 'Password is required.';

  return !emailError.value && !passwordError.value;
}

async function signIn(): Promise<void> {
  serverError.value = null;

  if (!validate()) {
    return;
  }

  try {
    await auth.signIn({ email: email.value.trim(), password: password.value });
  } catch (error) {
    serverError.value =
      isAxiosError(error) && error.response?.status === 401
        ? 'Incorrect email or password.'
        : errorMessage(error, 'Unable to sign in.');
    return;
  }

  try {
    await apartmentStore.loadList();
  } catch {
    // If the apartment list cannot be retrieved, the panel displays its own error message.
  }

  const returnTo = path.query.returnTo;
  await router.replace(returnTo ? String(returnTo) : { name: 'dashboard' });
}
</script>

<template>
  <div class="sign-in-shell">
    <div class="sign-in-card card">
      <div class="column" style="align-items: center; gap: 0.25rem; margin-bottom: 1.25rem">
        <div class="brand" style="padding: 0">
          <i class="pi pi-building-columns" />
          <span>UncleFuat</span>
        </div>
        <span class="faded">Apartment and Residential Complex Management Panel</span>
      </div>

      <Message v-if="serverError" severity="error" class="full" style="margin-bottom: 1rem">
        {{ serverError }}
      </Message>

      <form class="column" style="gap: 0.875rem" @submit.prevent="signIn">
        <div class="form-field">
          <label for="sign-in-email">Email</label>
          <IconField>
            <InputIcon class="pi pi-envelope" />
            <InputText
              id="sign-in-email"
              v-model="email"
              type="email"
              autocomplete="username"
              placeholder="administrator@example.com"
              class="full"
              :invalid="Boolean(emailError)"
            />
          </IconField>
          <small v-if="emailError" class="p-error">{{ emailError }}</small>
        </div>

        <div class="form-field">
          <label for="sign-in-password">Password</label>
          <Password
            id="sign-in-password"
            v-model="password"
            autocomplete="current-password"
            placeholder="Your password"
            toggle-mask
            :feedback="false"
            class="full"
            input-class="full"
            :invalid="Boolean(passwordError)"
          />
          <small v-if="passwordError" class="p-error">{{ passwordError }}</small>
        </div>

        <Button
          type="submit"
          label="Sign In"
          icon="pi pi-sign-in"
          class="full"
          :loading="auth.loading"
        />
      </form>

      <p class="field-hint" style="margin: 1rem 0 0; text-align: center">
        Residents do not sign in to the panel; management adds their records.
      </p>
    </div>
  </div>
</template>
