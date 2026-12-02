import { describe, expect, it } from 'vitest';

import { nonceOf } from '../src/app/nonce';

describe('nonceOf', () => {
  it('reads the shared csrf_token prop of a page object', () => {
    expect(nonceOf({ props: { csrf_token: 'abc123' } })).toBe('abc123');
  });

  it('is empty when the page has no token', () => {
    expect(nonceOf({ props: {} })).toBe('');
    expect(nonceOf({ props: { csrf_token: 42 } })).toBe('');
    expect(nonceOf(null)).toBe('');
    expect(nonceOf('page')).toBe('');
  });
});
