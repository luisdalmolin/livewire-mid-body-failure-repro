import { expect, test } from '@playwright/test';

test('a response body failure strands the component after the server action completes', async ({ page }) => {
    const bodyReadFailure = new Promise((resolve) => {
        page.on('pageerror', (error) => {
            if (error.message.includes('Failed to fetch')) {
                resolve(error);
            }
        });
    });

    await page.goto('/');

    await expect(page.getByTestId('persisted-count')).toHaveText('0');
    await page.getByRole('button', { name: '1. Arm next response failure' }).click();
    await page.getByTestId('increment').click();

    await expect(page.getByRole('status')).toContainText('Response body failed');
    await bodyReadFailure;

    await expect(page.locator('#observed-request-count')).toHaveText('1');
    await expect(page.locator('#failure-callback-count')).toHaveText('0');
    await expect(page.locator('#finish-callback-count')).toHaveText('0');
    await expect(page.getByTestId('persisted-count')).toHaveText('0');
    await expect(page.getByTestId('loading')).toBeVisible();

    await page.getByTestId('ping').click();
    await page.waitForTimeout(250);

    await expect(page.locator('#observed-request-count')).toHaveText('1');
    await expect(page.getByTestId('ping-count')).toHaveText('0');

    await page.reload();

    await expect(page.getByTestId('persisted-count')).toHaveText('1');
});
