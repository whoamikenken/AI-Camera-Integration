import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { usePaginatedResource } from '../../resources/js/composables/usePaginatedResource.js';

describe('usePaginatedResource', () => {
    beforeEach(() => {
        vi.useRealTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('guards against out-of-bounds page navigation', async () => {
        const fetchCalls = [];
        const mockFetch = async (params) => {
            fetchCalls.push(params);
            return {
                data: [
                    { id: 1, name: 'Item 1' },
                    { id: 2, name: 'Item 2' },
                ],
                current_page: params.page || 1,
                last_page: 3,
                per_page: 2,
                total: 6,
            };
        };

        const paginator = usePaginatedResource(mockFetch, {
            initialPage: 1,
            initialPerPage: 2,
            immediate: false,
        });

        await paginator.fetch(1);
        expect(paginator.currentPage.value).toBe(1);
        expect(fetchCalls).toHaveLength(1);

        // Lower boundary
        expect(paginator.prevPage()).toBeUndefined();
        expect(paginator.currentPage.value).toBe(1);
        expect(fetchCalls).toHaveLength(1);

        expect(paginator.goToPage(0)).toBeUndefined();
        expect(paginator.goToPage(-5)).toBeUndefined();
        expect(paginator.currentPage.value).toBe(1);
        expect(fetchCalls).toHaveLength(1);

        // Advance to page 2 and page 3
        await paginator.nextPage();
        expect(paginator.currentPage.value).toBe(2);
        expect(fetchCalls).toHaveLength(2);

        await paginator.nextPage();
        expect(paginator.currentPage.value).toBe(3);
        expect(fetchCalls).toHaveLength(3);

        // Upper boundary
        expect(paginator.nextPage()).toBeUndefined();
        expect(paginator.currentPage.value).toBe(3);
        expect(fetchCalls).toHaveLength(3);

        expect(paginator.goToPage(4)).toBeUndefined();
        expect(paginator.goToPage(999)).toBeUndefined();
        expect(paginator.currentPage.value).toBe(3);
        expect(fetchCalls).toHaveLength(3);
    });

    it('debounces search queries and resets page to 1', async () => {
        vi.useFakeTimers();

        const fetchHistory = [];
        const mockFetch = async (params) => {
            fetchHistory.push({ ...params });
            return {
                data: [{ id: 10, title: 'Result' }],
                current_page: params.page || 1,
                last_page: 5,
                total: 50,
            };
        };

        const paginator = usePaginatedResource(mockFetch, {
            initialPage: 3,
            debounceMs: 150,
            immediate: false,
        });

        await paginator.fetch(3);
        expect(paginator.currentPage.value).toBe(3);
        const baselineCalls = fetchHistory.length;

        // Rapid keystrokes within debounce window
        paginator.searchQuery.value = 'a';
        await vi.advanceTimersByTimeAsync(30);
        paginator.searchQuery.value = 'ap';
        await vi.advanceTimersByTimeAsync(30);
        paginator.searchQuery.value = 'app';
        await vi.advanceTimersByTimeAsync(30);
        paginator.searchQuery.value = 'apple';

        // Still before debounce threshold
        await vi.advanceTimersByTimeAsync(40);
        expect(fetchHistory).toHaveLength(baselineCalls);

        // Pass debounce threshold
        await vi.advanceTimersByTimeAsync(160);
        expect(fetchHistory).toHaveLength(baselineCalls + 1);
        expect(paginator.currentPage.value).toBe(1);
        expect(fetchHistory[fetchHistory.length - 1].search).toBe('apple');
        expect(fetchHistory[fetchHistory.length - 1].page).toBe(1);
    });

    it('normalizes wrapped, paginator, resource meta, flat array, and null response shapes', async () => {
        // 1. Nested wrapped ApiResponse
        const p1 = usePaginatedResource(
            async () => ({
                success: true,
                data: {
                    data: [{ id: 1 }, { id: 2 }],
                    current_page: 2,
                    last_page: 4,
                    per_page: 10,
                    total: 40,
                },
            }),
            { immediate: false }
        );
        await p1.fetch(2);
        expect(p1.items.value).toHaveLength(2);
        expect(p1.pagination.value.current_page).toBe(2);
        expect(p1.pagination.value.total).toBe(40);

        // 2. Direct Laravel Paginator
        const p2 = usePaginatedResource(
            async () => ({
                data: [{ id: 101 }, { id: 102 }, { id: 103 }],
                current_page: 1,
                last_page: 2,
                total: 5,
                per_page: 3,
            }),
            { immediate: false }
        );
        await p2.fetch(1);
        expect(p2.items.value).toHaveLength(3);
        expect(p2.pagination.value.last_page).toBe(2);

        // 3. API Resource Collection with meta
        const p3 = usePaginatedResource(
            async () => ({
                data: [{ id: 201 }],
                meta: {
                    current_page: 3,
                    last_page: 8,
                    per_page: 1,
                    total: 8,
                },
            }),
            { immediate: false }
        );
        await p3.fetch(3);
        expect(p3.items.value).toHaveLength(1);
        expect(p3.pagination.value.current_page).toBe(3);
        expect(p3.pagination.value.last_page).toBe(8);

        // 4. Flat array directly
        const p4 = usePaginatedResource(
            async () => [
                { id: 'a', name: 'Alpha' },
                { id: 'b', name: 'Beta' },
                { id: 'c', name: 'Gamma' },
            ],
            { immediate: false }
        );
        await p4.fetch(1);
        expect(p4.items.value).toHaveLength(3);
        expect(p4.pagination.value.current_page).toBe(1);
        expect(p4.pagination.value.total).toBe(3);

        // 5. Flat array inside data without pagination meta
        const p5 = usePaginatedResource(
            async () => ({
                data: [{ id: 'x' }, { id: 'y' }],
            }),
            { immediate: false }
        );
        await p5.fetch(1);
        expect(p5.items.value).toHaveLength(2);
        expect(p5.pagination.value.total).toBe(2);

        // 6. Null safety
        const p6 = usePaginatedResource(async () => null, { immediate: false });
        await p6.fetch(1);
        expect(p6.items.value).toHaveLength(0);

        // 7. Optimistic mutate()
        p4.mutate((items) => items.filter((i) => i.id !== 'b'));
        expect(p4.items.value).toHaveLength(2);
        expect(p4.items.value.map((i) => i.id)).toEqual(['a', 'c']);
    });
});
