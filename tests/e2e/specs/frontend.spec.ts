import { test, expect, type BrowserContext } from '@playwright/test';

async function consentCookies(context: BrowserContext) {
  const cookies = await context.cookies();
  return Object.fromEntries(
    cookies.filter(cookie => cookie.name.startsWith('wpeu_')).map(cookie => [cookie.name, cookie.value])
  );
}

test.describe('Frontend Consent Flow', () => {
  test.beforeEach(async ({ page }) => {
    // CookieConsent hides its dialogs from automated browsers by default.
    await page.addInitScript(() => Object.defineProperty(navigator, 'webdriver', { get: () => false }));
    await page.goto('/');
    await expect(page.locator('.cm[aria-hidden="false"]')).toBeVisible();
  });

  test('First visit sets no consent cookies', async ({ context }) => {
    expect(await consentCookies(context)).toEqual({});
  });

  test('A malformed escape in another cookie does not prevent startup', async ({ page }) => {
    await page.evaluate(() => { document.cookie = 'unrelated=50%; path=/'; });
    await page.reload();
    await expect(page.locator('.cm[aria-hidden="false"]')).toBeVisible();
  });

  for (const [choice, flag] of [['necessary', '0'], ['all', '1']]) {
    test(`Remember ${choice} on the next visit`, async ({ page, context }) => {
      await page.locator(`.cm [data-role="${choice}"]`).click();
      const expected = { wpeu_statistics: flag, wpeu_marketing: flag };
      expect(await consentCookies(context)).toMatchObject(expected);
      await page.reload();
      await expect(page.locator('.cm[aria-hidden="false"]')).toHaveCount(0);
      expect(await consentCookies(context)).toMatchObject(expected);
    });
  }

  test('Change statistics to marketing from a menu link', async ({ page, context }) => {
    await page.locator('.cm [data-role="show"]').click();
    const statistics = page.locator('.pm label:has(input[value="statistics"])');
    const marketing = page.locator('.pm label:has(input[value="marketing"])');
    await statistics.click();
    await page.locator('.pm [data-role="save"]').click();
    expect(await consentCookies(context)).toMatchObject({ wpeu_statistics: '1', wpeu_marketing: '0' });

    // Simulate the markup emitted by a WordPress custom menu link before banner initialization.
    await page.addInitScript(() => {
      document.addEventListener('DOMContentLoaded', () => {
        const link = document.createElement('a');
        link.href = '#wpeu-manage-consent';
        link.textContent = 'Test preferences';
        document.body.prepend(link);
      });
    });
    await page.reload();
    await page.getByText('Test preferences', { exact: true }).click();
    await expect(statistics.locator('input')).toBeChecked();
    await statistics.click();
    await marketing.click();
    await page.locator('.pm [data-role="save"]').click();
    expect(await consentCookies(context)).toMatchObject({ wpeu_statistics: '0', wpeu_marketing: '1' });
  });

  test('Disabled logging clears the old UUID and sends no log request', async ({ page, context }) => {
    test.skip(process.env.WP_CONSENT_LOGGING !== 'off', 'Requires consent logging disabled in Tools');
    const requests: string[] = [];
    page.on('request', request => {
      if (request.postData()?.includes('wpeu_cs_log_consent')) requests.push(request.url());
    });
    await page.evaluate(() => { document.cookie = 'wpeu_consent_uuid=old; path=/'; });
    await page.reload();
    await page.locator('.cm [data-role="necessary"]').click();
    await page.reload();
    const cookies = await consentCookies(context);
    expect(cookies.wpeu_consent_uuid).toBeUndefined();
    expect(cookies.wpeu_statistics).toBe('0');
    expect(requests).toEqual([]);
  });

  test('Revoke clears consent cookies and reopens the banner', async ({ page, context }) => {
    await page.locator('.cm [data-role="all"]').click();
    await expect(page.locator('.cm[aria-hidden="false"]')).toHaveCount(0);
    await page.evaluate(() => { window.dispatchEvent(new CustomEvent('wpeu-cs-revoke')); });
    await expect(page.locator('.cm[aria-hidden="false"]')).toBeVisible();
    expect(await consentCookies(context)).toEqual({});
  });
});
