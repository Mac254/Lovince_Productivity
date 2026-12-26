import { expect, test, type Page } from '@playwright/test';
import { owner } from '../playwright.config';

async function signIn(page: Page): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email').fill(owner.email);
    await page.getByLabel('Password', { exact: true }).fill(owner.password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible();
}

async function recordViewTransitions(page: Page): Promise<void> {
    await page.addInitScript(() => {
        const seen: string[] = [];
        Object.defineProperty(window, '__viewTransitions', { value: seen });
        const start = document.startViewTransition?.bind(document);
        if (!start) return;
        document.startViewTransition = ((update: ViewTransitionUpdateCallback) => {
            seen.push(document.documentElement.dataset.direction ?? 'none');
            return start(update);
        }) as typeof document.startViewTransition;
    });
}

const viewTransitions = (page: Page) =>
    page.evaluate(() => (window as unknown as { __viewTransitions: string[] }).__viewTransitions.slice());

async function createTask(page: Page, title: string, { cover = false } = {}): Promise<void> {
    await page.getByRole('button', { name: 'New task' }).first().click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Title').fill(title);
    if (cover) await dialog.getByRole('switch', { name: 'Cover photo' }).click();
    await dialog.getByRole('button', { name: /^(Create|Add|Save)/ }).click();
    await expect(dialog).toBeHidden();
}

async function createGoal(page: Page, title: string): Promise<void> {
    await page.goto('/goals');
    await page.getByRole('button', { name: 'New goal' }).first().click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Title').fill(title);
    await dialog.getByRole('button', { name: 'Create goal' }).click();
    await expect(dialog).toBeHidden();
}

async function openTask(page: Page, title: string): Promise<void> {
    await page.goto('/tasks');
    const noGoal = page.getByRole('button', { name: /^No goal/ });
    if ((await noGoal.getAttribute('aria-expanded')) === 'false') await noGoal.click();
    await page.getByRole('link', { name: title, exact: true }).first().click();
    await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
}

const isShaking = (page: Page, selector: string) =>
    page.waitForFunction(
        (target) => {
            const el = document.querySelector(target);
            return el?.getAnimations().some((animation) => animation.id === 'motion-shake') ?? false;
        },
        selector,
        { timeout: 2_000 },
    );

test.describe('motion', () => {
    test('slides into a task, back out of it, crossfades between sections and moves focus', async ({ page }) => {
        await recordViewTransitions(page);
        await signIn(page);
        await createTask(page, 'Ride the route transition');

        await openTask(page, 'Ride the route transition');
        await page.waitForTimeout(600);
        await expect(page.locator('#main')).toBeFocused();
        expect(await viewTransitions(page)).toContain('forward');

        await page.getByRole('link', { name: 'Back to all tasks' }).click();
        await expect(page).toHaveURL(/\/tasks$/);
        await expect.poll(() => viewTransitions(page)).toContain('back');

        await page.goto('/tasks');
        const before = (await viewTransitions(page)).length;
        await page.getByRole('navigation').getByRole('link', { name: 'Goals', exact: true }).first().click();
        await expect(page).toHaveURL(/\/goals$/);
        await expect.poll(async () => (await viewTransitions(page)).slice(before)).toContain('none');
    });

    test('keeps the page still when only the query changes', async ({ page }) => {
        await recordViewTransitions(page);
        await signIn(page);
        await page.goto('/focus?mode=timer');
        const before = (await viewTransitions(page)).length;
        await page.goto('/focus?mode=clock');
        expect((await viewTransitions(page)).length).toBe(before);
    });

    test('shakes the title field when a task is saved without one, and only once', async ({ page }) => {
        await signIn(page);
        await page.getByRole('button', { name: 'New task' }).first().click();
        const dialog = page.getByRole('dialog');
        const title = dialog.getByLabel('Title');
        const id = await title.getAttribute('id');
        await dialog.getByRole('button', { name: /^(Create|Add|Save)/ }).click();
        await expect(title).toHaveAttribute('aria-invalid', 'true');
        await isShaking(page, `#${id}`);
        await page.waitForTimeout(400);
        await dialog.getByRole('button', { name: /^(Create|Add|Save)/ }).click();
        await page.waitForTimeout(50);
        expect(
            await title.evaluate((el) => el.getAnimations().some((animation) => animation.id === 'motion-shake')),
        ).toBe(false);
    });

    test('lights an interactive card under the pointer and lets it go on leave', async ({ page }) => {
        await signIn(page);
        await createGoal(page, 'Light this card');
        const card = page.locator('[data-spotlight]').filter({ hasText: 'Light this card' }).first();
        await expect(card).toBeVisible();
        await expect(card.locator('[data-spotlight-clip]')).toHaveAttribute('aria-hidden', 'true');
        const box = await card.boundingBox();
        if (!box) throw new Error('The goal card has no box');
        await page.mouse.move(box.x + box.width / 3, box.y + box.height / 2, { steps: 6 });
        await expect(card).toHaveAttribute('data-lit', '');
        await page.mouse.move(1, box.y + box.height + 200, { steps: 6 });
        await expect(card).not.toHaveAttribute('data-lit', '');
    });

    test('opens a task cover full size, zooms it and closes with Escape', async ({ page }) => {
        await signIn(page);
        await createTask(page, 'Cover to view', { cover: true });
        await openTask(page, 'Cover to view');

        const trigger = page.getByRole('button', { name: 'View the cover for “Cover to view” full size' });
        await expect(trigger.locator('[data-frame]')).toHaveAttribute('data-frame-state', 'loaded');
        await trigger.click();

        const viewer = page.getByRole('dialog', { name: 'Task cover' });
        await expect(viewer).toBeVisible();
        await expect(viewer.locator('[data-viewer="stage"] img')).toHaveAttribute('alt', 'Cover for “Cover to view”');
        await expect(viewer.getByRole('button', { name: 'Previous image' })).toHaveCount(0);

        await viewer.getByRole('button', { name: 'Zoom in' }).click();
        await expect(viewer).toHaveAttribute('data-zoomed', '');
        await viewer.getByRole('button', { name: 'Zoom out' }).click();
        await expect(viewer).not.toHaveAttribute('data-zoomed', '');

        await page.keyboard.press('Escape');
        await expect(viewer).toBeHidden();
        await expect(trigger).toBeFocused();
    });

    test('shows the fallback when a cover cannot load', async ({ page }) => {
        await signIn(page);
        await createTask(page, 'Broken cover', { cover: true });
        await page.route('**/covers/**', (route) => route.abort());
        await openTask(page, 'Broken cover');
        const frame = page
            .getByRole('button', { name: 'View the cover for “Broken cover” full size' })
            .locator('[data-frame]');
        await expect(frame).toHaveAttribute('data-frame-state', 'error');
        await expect(frame.locator('[data-frame-fallback]')).toBeVisible();
    });

    test('turns every effect off under reduced motion', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await recordViewTransitions(page);
        await signIn(page);
        await createTask(page, 'Stay still');

        await openTask(page, 'Stay still');
        await page.waitForTimeout(600);
        await expect(page.locator('#main')).toBeFocused();
        expect(await viewTransitions(page)).toEqual([]);

        await createGoal(page, 'Stay still goal');
        const card = page.locator('[data-spotlight]').filter({ hasText: 'Stay still goal' }).first();
        await card.hover();
        await page.waitForTimeout(300);
        await expect(card).not.toHaveAttribute('data-lit', '');

        await page.getByRole('button', { name: 'New task' }).first().click();
        const dialog = page.getByRole('dialog');
        const title = dialog.getByLabel('Title');
        await dialog.getByRole('button', { name: /^(Create|Add|Save)/ }).click();
        await expect(title).toHaveAttribute('aria-invalid', 'true');
        await page.waitForTimeout(100);
        expect(
            await title.evaluate((el) => el.getAnimations().some((animation) => animation.id === 'motion-shake')),
        ).toBe(false);
    });
});
