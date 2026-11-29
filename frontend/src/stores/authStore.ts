import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { authService } from '@/api/services';
import { storeKeys, deleteTokens, writeTokens } from '@/api/client';
import { policyRoles, type Policy } from '@/shared/permission';
import type { ApartmentOption, SignInRequest, RoleName } from '@/types/api';

interface StoredUser {
  userId: string;
  fullName: string;
  email: string;
  roles: RoleName[];
  apartments: ApartmentOption[];
}

function readStored(): StoredUser | null {
  const raw = localStorage.getItem(storeKeys.user);
  if (!raw) {
    return null;
  }

  try {
    return JSON.parse(raw) as StoredUser;
  } catch {
    localStorage.removeItem(storeKeys.user);
    return null;
  }
}

export const useAuthStore = defineStore('auth', () => {
  const stored = readStored();

  const userId = ref<string | null>(stored?.userId ?? null);
  const fullName = ref<string>(stored?.fullName ?? '');
  const email = ref<string>(stored?.email ?? '');
  const roles = ref<RoleName[]>(stored?.roles ?? []);
  const apartments = ref<ApartmentOption[]>(stored?.apartments ?? []);
  const loading = ref(false);

  // localStorage is not reactive: track token presence in a ref; otherwise, the session status
  // stays cached at its initial value (false), redirecting back to the sign-in screen after signing in.
  const hasAccessToken = ref(Boolean(localStorage.getItem(storeKeys.accessToken)));

  const isSignedIn = computed(() => hasAccessToken.value && userId.value !== null);

  /** Whether the user has a role that satisfies the given policy. */
  function isAuthorized(policy: Policy): boolean {
    const allowedRoles: readonly RoleName[] = policyRoles[policy];
    return roles.value.some((role) => allowedRoles.includes(role));
  }

  function writeUser(info: StoredUser): void {
    userId.value = info.userId;
    fullName.value = info.fullName;
    email.value = info.email;
    roles.value = info.roles;
    apartments.value = info.apartments;
    localStorage.setItem(storeKeys.user, JSON.stringify(info));
  }

  async function signIn(request: SignInRequest): Promise<void> {
    loading.value = true;

    try {
      const response = await authService.signIn(request);
      writeTokens(response.accessToken, response.refreshToken);
      hasAccessToken.value = true;
      writeUser({
        userId: response.userId,
        fullName: response.fullName,
        email: response.email,
        roles: response.roles,
        apartments: response.apartments
      });
    } finally {
      loading.value = false;
    }
  }

  /** Refreshes the profile from the API; apartment permissions may have changed. */
  async function refreshProfile(): Promise<void> {
    const response = await authService.whoAmI();
    writeUser({
      userId: response.userId,
      fullName: response.fullName,
      email: response.email,
      roles: response.roles,
      apartments: response.apartments.map((apartment) => ({ id: apartment.id, name: apartment.name }))
    });
  }

  /** Clears local session data while preserving the selected apartment preference. */
  function clearSession(): void {
    deleteTokens();
    hasAccessToken.value = false;
    localStorage.removeItem(storeKeys.user);
    userId.value = null;
    fullName.value = '';
    email.value = '';
    roles.value = [];
    apartments.value = [];
  }

  async function signOut(): Promise<void> {
    try {
      await authService.signOut(localStorage.getItem(storeKeys.refreshToken));
    } catch {
      // End the local session even if the server does not respond.
    } finally {
      clearSession();
    }
  }

  return {
    userId,
    fullName,
    email,
    roles,
    apartments,
    loading,
    isSignedIn,
    isAuthorized,
    signIn,
    refreshProfile,
    clearSession,
    signOut
  };
});
