import { isAxiosError } from 'axios';
import type { ProblemDetail } from '@/types/api';

/**
 * Converts an API error into a single-line message for the user.
 * FluentValidation errors arrive in the "errors" dictionary; all messages are combined.
 */
export function errorMessage(error: unknown, fallback = 'The operation could not be completed.'): string {
  if (!isAxiosError<ProblemDetail>(error)) {
    return error instanceof Error && error.message ? error.message : fallback;
  }

  if (error.code === 'ERR_NETWORK') {
    return 'Could not reach the server. Is the API running?';
  }

  const body = error.response?.data;
  if (!body) {
    return fallback;
  }

  const validationMessages = Object.values(body.errors ?? {}).flat();
  if (validationMessages.length > 0) {
    return validationMessages.join(' ');
  }

  return body.detail || body.title || fallback;
}

/** Returns validation errors by field name for display below the form. */
export function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError<ProblemDetail>(error)) {
    return {};
  }

  const result: Record<string, string> = {};

  for (const [field, messages] of Object.entries(error.response?.data?.errors ?? {})) {
    // FluentValidation uses PascalCase field names; forms use camelCase.
    const key = field.charAt(0).toLowerCase() + field.slice(1);
    result[key] = messages.join(' ');
  }

  return result;
}
