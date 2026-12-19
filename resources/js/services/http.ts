function getCookieValue(name: string): string | null {
  const prefix = `${name}=`;
  const parts = document.cookie.split(';');
  for (const part of parts) {
    const trimmed = part.trim();
    if (trimmed.startsWith(prefix)) {
      try {
        return decodeURIComponent(trimmed.slice(prefix.length));
      } catch {
        return trimmed.slice(prefix.length);
      }
    }
  }
  return null;
}

export function getCsrfToken(): string {
  const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
  return meta?.content ?? '';
}

function buildCsrfHeaders(): Record<string, string> {
  const xsrfCookie = getCookieValue('XSRF-TOKEN');
  if (xsrfCookie) {
    return { 'X-XSRF-TOKEN': xsrfCookie };
  }
  const metaToken = getCsrfToken();
  return metaToken ? { 'X-CSRF-TOKEN': metaToken } : {};
}

export class HttpStatusError extends Error {
  readonly status: number;

  constructor(status: number, message: string) {
    super(message);
    this.status = status;
  }
}

export async function postJson<TResponse>(url: string, body: Record<string, unknown>): Promise<TResponse> {
  const response = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...buildCsrfHeaders(),
    },
    body: JSON.stringify(body),
  });

  if (response.status === 419) {
    throw new HttpStatusError(419, 'Sesi keamanan kedaluwarsa. Muat ulang halaman lalu coba kembali.');
  }

  if (response.status === 401) {
    throw new HttpStatusError(401, 'Sesi login telah berakhir. Silakan masuk kembali.');
  }

  const contentType = response.headers.get('content-type') ?? '';
  if (!contentType.includes('application/json')) {
    throw new HttpStatusError(response.status, `Respons server tidak valid (HTTP ${response.status}).`);
  }

  const data = (await response.json()) as TResponse;
  return data;
}

export interface ConditionalJsonResult<TResponse> {
  status: number;
  data: TResponse | null;
  etag: string | null;
}

export async function getJson<TResponse>(url: string): Promise<TResponse> {
  const response = await fetch(url, {
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
  });

  if (!response.ok) {
    throw new HttpStatusError(response.status, `HTTP ${response.status}`);
  }

  return (await response.json()) as TResponse;
}

export async function getJsonConditional<TResponse>(
  url: string,
  etag?: string | null,
): Promise<ConditionalJsonResult<TResponse>> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  };
  if (etag) {
    headers['If-None-Match'] = etag;
  }

  const response = await fetch(url, {
    credentials: 'same-origin',
    cache: 'no-store',
    headers,
  });

  if (response.status === 304) {
    return {
      status: 304,
      data: null,
      etag: response.headers.get('etag') ?? etag ?? null,
    };
  }

  if (!response.ok) {
    throw new HttpStatusError(response.status, `HTTP ${response.status}`);
  }

  const contentType = response.headers.get('content-type') ?? '';
  if (!contentType.includes('application/json')) {
    throw new HttpStatusError(response.status, `Respons server tidak valid (HTTP ${response.status}).`);
  }

  return {
    status: response.status,
    data: (await response.json()) as TResponse,
    etag: response.headers.get('etag'),
  };
}
