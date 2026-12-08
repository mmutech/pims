import { Platform } from 'react-native';
import type {
  CountEntry,
  CountSummary,
  Paginated,
  StockCount,
  User,
} from './types';

const configuredBaseUrl = process.env.EXPO_PUBLIC_API_URL?.trim();
const baseUrl =
  configuredBaseUrl ||
  `http://${Platform.OS === 'android' ? '192.168.2.70' : 'localhost'}:8000/api/v1`;

interface LoginResponse {
  token: string;
  user: User;
}

export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

async function request<T>(
  path: string,
  options: RequestInit = {},
  token?: string,
): Promise<T> {
  let response: Response;

  try {
    response = await fetch(`${baseUrl.replace(/\/$/, '')}${path}`, {
      ...options,
      headers: {
        Accept: 'application/json',
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...options.headers,
      },
    });
  } catch {
    throw new Error(
      `Could not connect to ${baseUrl}. Check the server address and network connection.`,
    );
  }

  const body: unknown = await response.json().catch(() => null);
  if (!response.ok) {
    throw new ApiError(getErrorMessage(body), response.status);
  }

  return body as T;
}

function getErrorMessage(body: unknown): string {
  if (typeof body !== 'object' || body === null) {
    return 'The server returned an unexpected response.';
  }

  const response = body as {
    message?: unknown;
    errors?: Record<string, unknown>;
  };
  const firstError = Object.values(response.errors ?? {}).flat()[0];

  if (typeof firstError === 'string') return firstError;
  if (typeof response.message === 'string') return response.message;

  return 'The request could not be completed.';
}

export function login(email: string, password: string): Promise<LoginResponse> {
  return request<LoginResponse>('/login', {
    method: 'POST',
    body: JSON.stringify({ email, password }),
  });
}

export function getCurrentUser(token: string): Promise<User> {
  return request<User>('/me', {}, token);
}

export function logout(token: string): Promise<{ message: string }> {
  return request<{ message: string }>('/logout', { method: 'DELETE' }, token);
}

export function getCounts(
  token: string,
  page = 1,
  search = '',
): Promise<Paginated<CountSummary>> {
  const query = new URLSearchParams({ page: String(page) });
  if (search.trim() !== '') query.set('search', search.trim());

  return request<Paginated<CountSummary>>(
    `/stock-counts?${query.toString()}`,
    {},
    token,
  );
}

export function getCount(
  token: string,
  id: number,
  page = 1,
  search = '',
): Promise<StockCount> {
  const query = new URLSearchParams({ items_page: String(page) });
  if (search.trim() !== '') query.set('items_search', search.trim());

  return request<StockCount>(
    `/stock-counts/${id}?${query.toString()}`,
    {},
    token,
  );
}

export function startCount(token: string, id: number): Promise<StockCount> {
  return request<StockCount>(`/stock-counts/${id}/start`, { method: 'POST' }, token);
}

export function recordEntries(
  token: string,
  id: number,
  entries: CountEntry[],
  search = '',
): Promise<StockCount> {
  const query = new URLSearchParams();
  if (search.trim() !== '') query.set('items_search', search.trim());
  const queryString = query.toString();

  return request<StockCount>(
    `/stock-counts/${id}/entries${queryString ? `?${queryString}` : ''}`,
    {
      method: 'POST',
      body: JSON.stringify({ entries }),
    },
    token,
  );
}
