import { describe, expect, it } from 'vitest';
import { rejectsUrl, SYNC_CLIENT_REV } from './client';

describe('api client', () => {
    it('builds the rejects download path', () => {
        expect(rejectsUrl('a1b2c3')).toBe('/api/imports/a1b2c3/rejects.csv');
    });

    it('exposes the client revision marker', () => {
        expect(SYNC_CLIENT_REV).toMatch(/^[0-9a-f]{8}$/);
    });
});
