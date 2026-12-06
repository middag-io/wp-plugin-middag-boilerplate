import { describe, expect, it } from 'vitest';

import { nonceOf } from '../src/app/nonce';

describe('nonceOf', () => {
  it('reads the wpNonce prop the plugin shares', () => {
    expect(nonceOf({ props: { wpNonce: 'abc123' } })).toBe('abc123');
  });

  it('prefers the framework csrfToken prop when the page carries it', () => {
    expect(nonceOf({ props: { csrfToken: 'framework', wpNonce: 'plugin' } })).toBe('framework');
  });

  it('is empty when the page has no token', () => {
    expect(nonceOf({ props: {} })).toBe('');
    expect(nonceOf({ props: { wpNonce: 42 } })).toBe('');
    expect(nonceOf({ props: { csrf_token: 'old' } })).toBe('');
    expect(nonceOf(null)).toBe('');
    expect(nonceOf('page')).toBe('');
  });
});
