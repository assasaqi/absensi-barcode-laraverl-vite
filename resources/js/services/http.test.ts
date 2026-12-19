// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { getJson, getJsonConditional, HttpStatusError, postJson } from './http';

describe('http service (CSRF & error handling)', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
    document.head.innerHTML = '';
  });

  it('sends decoded X-XSRF-TOKEN header from cookie when present', async () => {
    document.cookie = 'XSRF-TOKEN=abc%2B123%3D; path=/';

    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ ok: true }), {
        status: 200,
        headers: { 'content-type': 'application/json' },
      }),
    );

    const data = await postJson<{ ok: boolean }>('/api/attendance/scan', { qr_token: 'STD-1' });
    expect(data.ok).toBe(true);
    const [, init] = fetchSpy.mock.calls[0];
    const headers = init?.headers as Record<string, string>;
    expect(headers['X-XSRF-TOKEN']).toBe('abc+123=');
    expect(headers['X-CSRF-TOKEN']).toBeUndefined();
  });

  it('falls back to meta csrf-token when XSRF-TOKEN cookie is absent', async () => {
    const meta = document.createElement('meta');
    meta.name = 'csrf-token';
    meta.content = 'meta-token-xyz';
    document.head.appendChild(meta);

    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ ok: true }), {
        status: 200,
        headers: { 'content-type': 'application/json' },
      }),
    );

    await postJson('/kiosk/verify-exit', { credential: '9999' });
    const [, init] = fetchSpy.mock.calls[0];
    const headers = init?.headers as Record<string, string>;
    expect(headers['X-CSRF-TOKEN']).toBe('meta-token-xyz');
  });

  it('throws HttpStatusError on 419 CSRF mismatch and 401 session expiry', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response('Page Expired', { status: 419 }));
    await expect(postJson('/api/attendance/scan', { qr_token: 'STD-1' })).rejects.toMatchObject({
      status: 419,
    });

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response('Unauthorized', { status: 401 }));
    await expect(postJson('/api/attendance/scan', { qr_token: 'STD-1' })).rejects.toBeInstanceOf(
      HttpStatusError,
    );
  });

  it('throws HttpStatusError when server returns non-JSON body', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response('<html>500</html>', { status: 500, headers: { 'content-type': 'text/html' } }),
    );
    await expect(postJson('/api/attendance/scan', { qr_token: 'STD-1' })).rejects.toMatchObject({
      status: 500,
    });
  });

  it('returns parsed JSON in getJson and throws on non-OK HTTP status', async () => {
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ attendances: [] }), {
          status: 200,
          headers: { 'content-type': 'application/json' },
        }),
      )
      .mockResolvedValueOnce(new Response('Forbidden', { status: 403 }));

    const okRes = await getJson<{ attendances: unknown[] }>('/api/attendance/today');
    expect(okRes.attendances).toEqual([]);

    await expect(getJson('/api/attendance/today')).rejects.toMatchObject({ status: 403 });
  });

  it('supports conditional JSON requests with ETag and 304 responses', async () => {
    const fetchSpy = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ today: '2026-12-18', attendances: [] }), {
          status: 200,
          headers: { 'content-type': 'application/json', etag: '"etag-1"' },
        }),
      )
      .mockResolvedValueOnce(new Response(null, { status: 304, headers: { etag: '"etag-1"' } }));

    const first = await getJsonConditional<{ today: string; attendances: unknown[] }>(
      '/api/attendance/today',
    );
    expect(first.status).toBe(200);
    expect(first.etag).toBe('"etag-1"');
    expect(first.data?.today).toBe('2026-12-18');

    const second = await getJsonConditional<{ today: string; attendances: unknown[] }>(
      '/api/attendance/today',
      first.etag,
    );
    expect(second).toEqual({ status: 304, data: null, etag: '"etag-1"' });

    const [, secondInit] = fetchSpy.mock.calls[1];
    const secondHeaders = secondInit?.headers as Record<string, string>;
    expect(secondHeaders['If-None-Match']).toBe('"etag-1"');
    expect(secondInit?.cache).toBe('no-store');
  });

  it('throws on non-OK conditional requests', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response('Forbidden', { status: 403 }));
    await expect(getJsonConditional('/api/attendance/today')).rejects.toMatchObject({ status: 403 });
  });
});
