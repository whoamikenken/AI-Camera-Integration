import fs from 'node:fs';
import {
    test,
    expect,
    assertProdSafeOperation,
    buildAuthHeaders,
    PROD_AUTH_STORAGE_PATH,
    PROD_CANARY_AUTH_STORAGE_PATH,
} from '../fixtures/a11y-theme.fixture.mjs';
import { CANARY_DATE, CANARY_PREFIX } from '../fixtures/prod-safety.fixture.mjs';
import { isProdCanaryEnabled, isProdTarget } from '../fixtures/env.mjs';

const canaryStorageStatePath = fs.existsSync(PROD_CANARY_AUTH_STORAGE_PATH)
    ? PROD_CANARY_AUTH_STORAGE_PATH
    : PROD_AUTH_STORAGE_PATH;

function normalizeHolidaysArray(payload) {
    if (Array.isArray(payload)) {
        return payload;
    }
    if (payload && Array.isArray(payload.data)) {
        return payload.data;
    }
    return [];
}

function isSafeCanaryHolidayRecord(record) {
    if (!record || typeof record !== 'object') {
        return false;
    }
    const name = typeof record.name === 'string' ? record.name : '';
    const date = typeof record.date === 'string' ? record.date : '';
    return name.startsWith(CANARY_PREFIX) && date.startsWith('2099-');
}

async function sweepStaleCanaryHolidays(prodSafeApiRequest, headers) {
    const res = await prodSafeApiRequest.get(
        `/api/holidays?search=${encodeURIComponent(CANARY_PREFIX)}`,
        { headers }
    );
    expect(res.status(), 'Pre-run orphan search GET /api/holidays must return 200').toBe(200);

    const records = normalizeHolidaysArray(await res.json());
    for (const record of records) {
        if (!isSafeCanaryHolidayRecord(record)) {
            continue;
        }
        const delRes = await prodSafeApiRequest.delete(`/api/holidays/${record.id}`, { headers });
        expect(
            [200, 404],
            `Orphan cleanup DELETE /api/holidays/${record.id} must return 200 or 404`
        ).toContain(delRes.status());
    }
}

test.describe('E2E-PROD-06: Opt-In Non-Camera Canary CRUD Suite (Holiday)', () => {
    if (fs.existsSync(PROD_CANARY_AUTH_STORAGE_PATH)) {
        test.use({ storageState: PROD_CANARY_AUTH_STORAGE_PATH });
    }

    test.beforeEach(() => {
        test.skip(
            !isProdTarget() || !isProdCanaryEnabled(),
            'Canary CRUD requires both E2E_TARGET=prod and E2E_PROD_CANARY=true.'
        );
    });

    test('creates, verifies, reloads, updates, and hard-deletes a 2099-12-31 Holiday canary', async ({
        page,
        prodSafeApiRequest,
        blockedRequests,
    }) => {
        const headers = buildAuthHeaders(canaryStorageStatePath);
        const canaryName = `${CANARY_PREFIX}${Date.now()}`;
        const updatedName = `${canaryName}-UPDATED`;
        let createdHolidayId = null;

        assertProdSafeOperation({
            entity: 'holiday',
            action: 'create',
            name: canaryName,
            date: CANARY_DATE,
            is_recurring: false,
        });

        // 1. Pre-run stale orphan sweep (strictly E2E-CANARY-* on 2099-*)
        await sweepStaleCanaryHolidays(prodSafeApiRequest, headers);

        try {
            // 2. Create via UI (#schedules -> Holiday Calendar -> Add Holiday modal)
            await page.goto('/#schedules', { waitUntil: 'domcontentloaded' });
            await expect(page.locator('#sidebar-nav')).toBeVisible({ timeout: 25_000 });

            const holidaysTab = page.locator('#schedule-tab-holidays');
            await expect(holidaysTab).toBeVisible({ timeout: 20_000 });
            await holidaysTab.click();
            await expect(page.locator('#schedule-panel-holidays')).toBeVisible();

            const addHolidayButton = page
                .locator('#schedule-panel-holidays button', { hasText: /Add Holiday/i })
                .first();
            await expect(addHolidayButton).toBeVisible();
            await addHolidayButton.click();

            const modal = page.locator('[role="dialog"][aria-labelledby="holiday-modal-title"]');
            await expect(modal).toBeVisible();

            await modal.locator('#holiday_name').fill(canaryName);
            await modal.locator('#holiday_date').fill(CANARY_DATE);
            await modal.locator('#holiday_type').selectOption('optional');

            const recurringCheckbox = modal.locator('#holiday_is_recurring');
            if (await recurringCheckbox.isChecked()) {
                await recurringCheckbox.uncheck();
            }

            const createResponsePromise = page.waitForResponse(
                (res) =>
                    res.request().method() === 'POST' &&
                    new URL(res.url()).pathname === '/api/holidays',
                { timeout: 20_000 }
            );

            await modal.locator('button[type="submit"]').click();

            const createResponse = await createResponsePromise;
            expect(createResponse.status(), 'POST /api/holidays must return 201 Created').toBe(201);

            const createBody = await createResponse.json();
            createdHolidayId = createBody?.data?.id ?? createBody?.id ?? null;
            expect(createdHolidayId, 'Created holiday ID must be returned by POST /api/holidays').toBeTruthy();

            // Dismiss SweetAlert2 success toast/modal if displayed
            const swalConfirm = page.locator('.swal2-confirm');
            if ((await swalConfirm.count()) > 0 && (await swalConfirm.first().isVisible())) {
                await swalConfirm.first().click();
            }

            // 3. Read & verify via List view + guarded API query + reload persistence
            const listViewButton = page
                .locator('#schedule-panel-holidays button', { hasText: /List/i })
                .first();
            if ((await listViewButton.count()) > 0 && (await listViewButton.isVisible())) {
                await listViewButton.click();
            }

            const verifyCreateRes = await prodSafeApiRequest.get(
                `/api/holidays?year=2099&search=${encodeURIComponent(canaryName)}`,
                { headers }
            );
            expect(verifyCreateRes.status()).toBe(200);
            const createdRecords = normalizeHolidaysArray(await verifyCreateRes.json());
            const matchedCreated = createdRecords.find((item) => item.id === createdHolidayId);
            expect(matchedCreated).toBeTruthy();
            expect(matchedCreated.name).toBe(canaryName);
            expect(String(matchedCreated.date)).toContain(CANARY_DATE);
            expect(matchedCreated.type).toBe('optional');
            expect(Boolean(matchedCreated.is_recurring)).toBe(false);

            // Reload persistence verification
            await page.reload({ waitUntil: 'domcontentloaded' });
            await expect(page.locator('#sidebar-nav')).toBeVisible({ timeout: 25_000 });

            const postReloadRes = await prodSafeApiRequest.get(
                `/api/holidays?year=2099&search=${encodeURIComponent(canaryName)}`,
                { headers }
            );
            expect(postReloadRes.status()).toBe(200);
            const postReloadRecords = normalizeHolidaysArray(await postReloadRes.json());
            expect(postReloadRecords.some((item) => item.id === createdHolidayId)).toBe(true);

            // 4. Update canary holiday to ${canaryName}-UPDATED
            assertProdSafeOperation({
                entity: 'holiday',
                action: 'update',
                name: updatedName,
                date: CANARY_DATE,
                is_recurring: false,
            });

            const editButton = page.locator(
                `button[aria-label*="Edit holiday ${canaryName}"]`
            );

            if ((await editButton.count()) > 0 && (await editButton.first().isVisible())) {
                await editButton.first().click();
                const editModal = page.locator(
                    '[role="dialog"][aria-labelledby="holiday-modal-title"]'
                );
                await expect(editModal).toBeVisible();
                await editModal.locator('#holiday_name').fill(updatedName);

                const updateResponsePromise = page.waitForResponse(
                    (res) =>
                        res.request().method() === 'PUT' &&
                        new URL(res.url()).pathname === `/api/holidays/${createdHolidayId}`,
                    { timeout: 20_000 }
                );
                await editModal.locator('button[type="submit"]').click();

                const updateResponse = await updateResponsePromise;
                expect(updateResponse.status()).toBe(200);
                await expect(page.getByText(updatedName)).toBeVisible();
            } else {
                // HolidayCalendar defaults to current year; perform guarded PUT for 2099-12-31 canary
                const updateRes = await prodSafeApiRequest.put(
                    `/api/holidays/${createdHolidayId}`,
                    {
                        headers: {
                            ...headers,
                            'Content-Type': 'application/json',
                        },
                        data: {
                            name: updatedName,
                            date: CANARY_DATE,
                            type: 'optional',
                            is_recurring: false,
                        },
                    }
                );
                expect(updateRes.status(), 'PUT /api/holidays/:id must return 200 OK').toBe(200);
            }

            const verifyUpdateRes = await prodSafeApiRequest.get(
                `/api/holidays?year=2099&search=${encodeURIComponent(updatedName)}`,
                { headers }
            );
            expect(verifyUpdateRes.status()).toBe(200);
            const updatedRecords = normalizeHolidaysArray(await verifyUpdateRes.json());
            const matchedUpdated = updatedRecords.find((item) => item.id === createdHolidayId);
            expect(matchedUpdated).toBeTruthy();
            expect(matchedUpdated.name).toBe(updatedName);
        } finally {
            // 5. Guaranteed hard delete via guarded Node-side API context
            if (createdHolidayId !== null) {
                const delRes = await prodSafeApiRequest.delete(`/api/holidays/${createdHolidayId}`, {
                    headers,
                });
                expect(
                    [200, 404],
                    `Guaranteed cleanup DELETE /api/holidays/${createdHolidayId} must return 200 or 404`
                ).toContain(delRes.status());
            }
        }

        // 6. Post-delete verification: 0 E2E-CANARY- records remaining & zero blockedRequests
        const postDeleteRes = await prodSafeApiRequest.get(
            `/api/holidays?search=${encodeURIComponent(CANARY_PREFIX)}`,
            { headers }
        );
        expect(postDeleteRes.status()).toBe(200);
        const remaining = normalizeHolidaysArray(await postDeleteRes.json()).filter(
            isSafeCanaryHolidayRecord
        );
        expect(remaining, 'Expected 0 remaining E2E-CANARY- holiday records after hard delete').toHaveLength(0);

        expect(
            blockedRequests,
            'Expected zero blocked requests during Holiday canary lifecycle'
        ).toEqual([]);
    });
});
