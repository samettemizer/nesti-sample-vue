import axios, {
  AxiosHeaders,
  type AxiosError,
  type AxiosInstance,
  type AxiosRequestConfig,
  type InternalAxiosRequestConfig
} from 'axios';
import type { ProblemDetail, RefreshTokenResponse } from '@/types/api';

/** The base URL may also include a path prefix (e.g. http://server/api/v1). */
export const apiBaseUrl: string = (
  import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000'
).replace(/\/+$/, '');

export const storeKeys = {
  accessToken: 'fuat.accessToken',
  refreshToken: 'fuat.refreshToken',
  user: 'fuat.user',
  selectedApartment: 'fuat.selectedApartmentId'
} as const;

/** Set by the store to sign out when token refresh fails. */
let signOutHook: (() => void) | null = null;

export function setSignOutHook(hook: () => void): void {
  signOutHook = hook;
}

export function writeTokens(accessToken: string, refreshToken: string): void {
  localStorage.setItem(storeKeys.accessToken, accessToken);
  localStorage.setItem(storeKeys.refreshToken, refreshToken);
}

export function deleteTokens(): void {
  localStorage.removeItem(storeKeys.accessToken);
  localStorage.removeItem(storeKeys.refreshToken);
}

export const client: AxiosInstance = axios.create({
  baseURL: apiBaseUrl,
  timeout: 30_000,
  headers: { Accept: 'application/json' }
});

client.interceptors.request.use((configuration: InternalAxiosRequestConfig) => {
  const token = localStorage.getItem(storeKeys.accessToken);
  if (token) {
    configuration.headers = AxiosHeaders.from(configuration.headers);
    configuration.headers.set('Authorization', `Bearer ${token}`);
  }

  return configuration;
});

/** Concurrent 401 responses trigger a single refresh request; the others await this promise. */
let refreshPromise: Promise<string> | null = null;

async function refreshToken(): Promise<string> {
  const refreshToken = localStorage.getItem(storeKeys.refreshToken);
  if (!refreshToken) {
    throw new Error('No refresh token available.');
  }

  // Bare client without interceptors: the refresh call must not enter a 401 loop.
  const response = await axios.post<RefreshTokenResponse>(
    `${apiBaseUrl}/auth/refresh-token`,
    { refreshToken: refreshToken },
    { headers: { 'Content-Type': 'application/json' } }
  );

  writeTokens(response.data.accessToken, response.data.refreshToken);
  return response.data.accessToken;
}

interface RetryConfig extends AxiosRequestConfig {
  _retried?: boolean;
}

client.interceptors.response.use(
  (response) => response,
  async (error: AxiosError<ProblemDetail>) => {
    const request = error.config as (InternalAxiosRequestConfig & RetryConfig) | undefined;

    if (error.response?.status !== 401 || !request || request._retried) {
      return Promise.reject(error);
    }

    request._retried = true;

    try {
      refreshPromise ??= refreshToken().finally(() => {
        refreshPromise = null;
      });

      const newToken = await refreshPromise;
      request.headers = AxiosHeaders.from(request.headers);
      request.headers.set('Authorization', `Bearer ${newToken}`);
      return await client.request(request);
    } catch {
      deleteTokens();
      signOutHook?.();
      return Promise.reject(error);
    }
  }
);

/** Omits undefined / empty fields from the query string. */
export function queryParameters(source: Record<string, unknown>): Record<string, string> {
  const result: Record<string, string> = {};

  for (const [key, value] of Object.entries(source)) {
    if (value === undefined || value === null || value === '') {
      continue;
    }

    result[key] = String(value);
  }

  return result;
}
