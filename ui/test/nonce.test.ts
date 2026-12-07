import { describe, expect, it } from 'vitest';

import { nonceOf } from '../src/app/nonce';

describe('nonceOf', () => {
  it('reads the csrfToken prop the adapter shares', () => {
    expect(nonceOf({ props: { csrfToken: 'abc123' } })).toBe('abc123');
  });

  it('is empty when the page has no token', () => {
    expect(nonceOf({ props: {} })).toBe('');
    expect(nonceOf({ props: { csrfToken: 42 } })).toBe('');
    expect(nonceOf({ props: { wpNonce: 'plugin' } })).toBe('');
    expect(nonceOf({ props: { csrf_token: 'old' } })).toBe('');
    expect(nonceOf(null)).toBe('');
    expect(nonceOf('page')).toBe('');
  });
});
