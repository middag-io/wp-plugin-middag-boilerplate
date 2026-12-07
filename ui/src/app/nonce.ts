import { http, router } from '@inertiajs/react';

/** The header WordPress reads the REST/admin nonce from. */
export const NONCE_HEADER = 'X-WP-Nonce';

/**
 * Send the page's CSRF nonce on every Inertia request.
 *
 * The adapter shares the nonce as the page's `csrfToken` prop, after the
 * kernel's access gate granted the page, and the gate refuses a
 * POST/PUT/PATCH/DELETE that does not echo it back in `X-WP-Nonce`. The nonce is read from the first page object (the
 * mount node's `data-page`) and refreshed on every navigation.
 */
export function installNonceHeader(mount: HTMLElement | null): void {
  let nonce = nonceOf(readPage(mount));

  router.on('navigate', (event) => {
    nonce = nonceOf(event.detail.page);
  });

  http.onRequest((config) => {
    if (nonce === '') {
      return config;
    }

    return { ...config, headers: { ...config.headers, [NONCE_HEADER]: nonce } };
  });
}

function readPage(mount: HTMLElement | null): unknown {
  const raw = mount?.dataset.page;
  if (raw === undefined) {
    return null;
  }

  try {
    return JSON.parse(raw);
  } catch {
    return null;
  }
}

export function nonceOf(page: unknown): string {
  if (typeof page !== 'object' || page === null) {
    return '';
  }

  const props = (page as { props?: Record<string, unknown> }).props;
  const token = props?.csrfToken;

  return typeof token === 'string' ? token : '';
}
