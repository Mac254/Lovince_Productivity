import { expect, test, type Page } from '@playwright/test';
import { owner } from '../playwright.config';

const errors: string[] = [];

async function openChat(page: Page): Promise<void> {
    errors.length = 0;
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('/login');
    await page.getByLabel('Email').fill(owner.email);
    await page.getByLabel('Password', { exact: true }).fill(owner.password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await page.goto('/chat');
    await expect(page.getByRole('heading', { level: 1, name: 'Chat' })).toBeVisible();
}

async function say(page: Page, text: string): Promise<void> {
    const box = page.getByRole('textbox', { name: 'Message' });
    await box.fill(text);
    await box.press('Enter');
}

test('records what you say, shows it in Tasks and takes it back', async ({ page }) => {
    await openChat(page);
    await say(page, 'Tidied the garage for 40 minutes and painted the fence');
    const log = page.getByRole('log');
    await expect(log.getByText('Saved 2 things.')).toBeVisible();
    await expect(log.getByText('Added as done · Today · 40m')).toBeVisible();

    await log.getByRole('button', { name: 'Undo Painted the fence' }).click();
    await expect(log.getByText('Not saved · Today')).toBeVisible();

    await page.goto('/tasks?status=completed');
    const noGoal = page.getByRole('button', { name: /^No goal/ });
    await expect(noGoal).toBeVisible();
    if ((await noGoal.getAttribute('aria-expanded')) === 'false') await noGoal.click();
    await expect(page.getByRole('link', { name: 'Tidied the garage', exact: true }).first()).toBeVisible();
    await expect(page.getByText('Painted the fence')).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('keeps a message while offline and records it once back online', async ({ page, context }) => {
    await openChat(page);
    await context.setOffline(true);
    await say(page, 'Watered the plants');
    await expect(page.getByText('Kept on this device.', { exact: false })).toBeVisible();

    await context.setOffline(false);
    await expect(page.getByRole('button', { name: 'Undo Watered the plants' })).toHaveCount(1);
    await expect(page.getByText('Kept on this device.', { exact: false })).toHaveCount(0);
});

test('settings control the chat', async ({ page }) => {
    await openChat(page);
    await page.getByRole('link', { name: 'Chat settings' }).click();
    const section = page.locator('#module-chat');
    const saved = page.waitForResponse(
        (response) => response.url().endsWith('/settings') && response.request().method() === 'PATCH',
    );
    await section.getByRole('switch', { name: 'Money' }).click();
    await saved;

    await page.goto('/chat');
    await say(page, 'spent 90 on tea');
    await expect(page.getByText(/^Money is turned off in the Chat settings/)).toBeVisible();

    await page.goto('/account?tab=features');
    const restored = page.waitForResponse(
        (response) => response.url().endsWith('/settings') && response.request().method() === 'PATCH',
    );
    await section.getByRole('switch', { name: 'Money' }).click();
    await restored;
});

test('splits two amounts and answers a money question', async ({ page }) => {
    await openChat(page);
    await say(page, 'bought airtime 50 and lunch 200');
    await expect(page.getByText('Check these 2 before I save them.')).toBeVisible();
    const discard = page.getByRole('button', { name: 'Don’t save' });
    await discard.last().click();
    await expect(discard).toHaveCount(1);
    await discard.click();
    await expect(discard).toHaveCount(0);

    await say(page, 'how much did I spend in January 2020?');
    await expect(page.getByText('You have no spending recorded in January 2020.')).toBeVisible();
});

test('money waits for confirmation', async ({ page }) => {
    await openChat(page);
    await say(page, 'spent 250 on snacks');
    await expect(page.getByLabel(/^Amount/)).toHaveValue('250');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Choose an account.')).toBeVisible();
    await page.getByRole('button', { name: 'Don’t save' }).click();
    await expect(page.getByText('Not saved · Today').last()).toBeVisible();
});

test('talks, remembers what was said and answers about the day', async ({ page }) => {
    await openChat(page);
    const log = page.getByRole('log');
    await say(page, 'my friend came to visit');
    await expect(log.getByRole('button', { name: 'Add to journal' })).toBeVisible();
    await say(page, 'yes');
    await expect(log.getByText('Okay, it’s in your journal now.')).toBeVisible();
    await expect(log.getByRole('button', { name: 'Add to journal' })).toHaveCount(0);

    await say(page, 'repaired the bicycle');
    await expect(log.getByRole('button', { name: 'Undo Repaired the bicycle' })).toBeVisible();
    await say(page, '45 minutes');
    await expect(log.getByText('Got it, 45m on “Repaired the bicycle”.')).toBeVisible();

    await say(page, 'remind me to renew the permit tomorrow');
    await expect(log.getByText('I’ve added “Renew the permit” to your tasks for tomorrow.')).toBeVisible();
    await say(page, 'how is my day going?');
    await expect(log.getByText(/Today you finished .*Repaired the bicycle/s)).toBeVisible();
});
