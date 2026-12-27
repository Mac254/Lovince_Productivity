import { expect, test, type Page } from '@playwright/test';
import { owner } from '../playwright.config';

const secret = 'Zebra crossing plan';
const own = 'Own-Password-2026';

async function signIn(page: Page, email: string, password: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Sign in' }).click();
}

async function signOut(page: Page): Promise<void> {
    await page.getByRole('button', { name: /^Account menu/ }).click();
    await page.getByRole('menuitem', { name: 'Sign out' }).click();
    await expect(page).toHaveURL(/\/login/);
}

async function choose(page: Page, name: string, action: string): Promise<void> {
    await page.getByRole('button', { name: `Actions for ${name}` }).click();
    await page.getByRole('menuitem', { name: action }).click();
}

test('a person signs up, waits, is approved and sees only their own data', async ({ page, browser }) => {
    await signIn(page, owner.email, owner.password);
    await expect(page).not.toHaveURL(/\/login/);
    await page.getByRole('button', { name: 'New task' }).first().click();
    await page.getByRole('dialog').getByLabel('Title').fill(secret);
    await page
        .getByRole('dialog')
        .getByRole('button', { name: /^(Create|Add|Save)/ })
        .click();
    await expect(page.getByRole('dialog')).toBeHidden();

    const guest = await (await browser.newContext()).newPage();
    await guest.goto('/login');
    await guest.getByRole('link', { name: 'Create one' }).click();
    await guest.getByLabel('Name').fill('Ann Lee');
    await guest.getByLabel('Email').fill('Ann@Lovince.test');
    await guest.getByLabel('Password', { exact: true }).fill(own);
    await guest.getByLabel('Repeat password').fill(own);
    await guest.getByRole('button', { name: 'Create account' }).click();
    await expect(guest.getByRole('heading', { name: 'Your account is waiting' })).toBeVisible();
    await signIn(guest, 'ann@lovince.test', own);
    await expect(guest.getByText(/waiting for an administrator/)).toBeVisible();

    await page.goto('/users');
    await page.getByRole('button', { name: 'Approve Ann Lee' }).click();
    await expect(page.getByText('Ann Lee can sign in now')).toBeVisible();

    await signIn(guest, 'ann@lovince.test', own);
    await expect(guest.getByRole('heading', { name: /^Welcome back, Ann/ })).toBeVisible();
    await guest.goto('/tasks');
    await expect(guest.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(guest.getByText(secret)).toHaveCount(0);
    await expect(guest.getByRole('link', { name: 'Users', exact: true })).toHaveCount(0);
    await guest.goto('/users');
    await expect(guest).toHaveURL(/\/no-access/);

    await page.getByRole('link', { name: 'Ann Lee' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Ann Lee' })).toBeVisible();
    await expect(page.getByText('Signed in now')).toBeVisible();
    await expect(page.getByRole('table', { name: 'Resource use' }).getByRole('row', { name: /Tasks/ })).toContainText(
        '127.0.0.1',
    );
    await expect(page.getByRole('table', { name: 'Activity' }).getByText('Signed in').first()).toBeVisible();
    await page.goto('/account?tab=sign-ups');
    await expect(page.getByRole('radio', { name: 'With approval' })).toBeVisible();
    await page.goto('/users');

    await choose(page, 'Ann Lee', 'Suspend');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Suspend' }).click();
    await expect(page.getByText('Ann Lee is suspended')).toBeVisible();
    await guest.goto('/tasks');
    await expect(guest).toHaveURL(/\/login/);
    await guest.context().close();
});

test('an added person must replace the temporary password', async ({ page }) => {
    await signIn(page, owner.email, owner.password);
    await expect(page).not.toHaveURL(/\/login/);
    await page.goto('/users');
    await page.getByRole('button', { name: 'Add person' }).click();
    await page.getByRole('dialog').getByLabel('Name').fill('Sam Doe');
    await page.getByRole('dialog').getByLabel('Email').fill('sam@lovince.test');
    await page.getByRole('dialog').getByRole('button', { name: 'Create account' }).click();
    const password = await page.getByRole('dialog', { name: 'Temporary password' }).locator('code').innerText();
    await page.getByRole('button', { name: 'Done' }).click();
    await signOut(page);

    await signIn(page, 'sam@lovince.test', password);
    await expect(page).toHaveURL(/\/new-password/);
    await page.goto('/tasks');
    await expect(page).toHaveURL(/\/new-password/);
    await page.getByLabel('Temporary password').fill(password);
    await page.getByLabel('New password', { exact: true }).fill(own);
    await page.getByLabel('Repeat new password').fill(own);
    await page.getByRole('button', { name: 'Save password' }).click();
    await expect(page).toHaveURL(/\/tasks/);
});

test('work left on a shared device never reaches the next account', async ({ page, context }) => {
    await signIn(page, owner.email, owner.password);
    await expect(page).not.toHaveURL(/\/login/);
    await page.evaluate(() =>
        localStorage.setItem(
            'focus.outbox',
            JSON.stringify([
                { kind: 'create', resource: 'tasks', id: -5, title: 'Leaked task', input: { title: 'Leaked task' } },
            ]),
        ),
    );
    await context.clearCookies();
    await signIn(page, 'sam@lovince.test', own);
    await expect(page.getByRole('heading', { name: /^Welcome back, Sam/ })).toBeVisible();
    const titles = await page.evaluate(async () => {
        const response = await fetch('/api/v1/tasks', { headers: { Accept: 'application/json' } });
        return JSON.stringify(await response.json());
    });
    expect(titles).toContain('"data"');
    expect(titles).not.toContain('Leaked task');
    expect(await page.evaluate(() => localStorage.getItem('focus.outbox'))).toBeNull();
});

test('a new role limits what its people can open, and an account can be deleted', async ({ page }) => {
    await signIn(page, owner.email, owner.password);
    await expect(page).not.toHaveURL(/\/login/);
    await page.goto('/roles');
    await page.getByRole('button', { name: 'New role' }).click();
    await page.getByRole('dialog').getByLabel('Name').fill('Task keeper');
    await page.getByRole('button', { name: 'Choose all Tasks permissions' }).click();
    await page.getByRole('button', { name: 'Create role' }).click();
    await expect(page.getByText('Role created')).toBeVisible();

    await page.getByRole('link', { name: 'Users', exact: true }).click();
    await choose(page, 'Sam Doe', 'Edit');
    await page.getByRole('dialog').getByLabel('Role').click();
    await page.getByRole('option', { name: 'Task keeper' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Account updated')).toBeVisible();
    await signOut(page);

    await signIn(page, 'sam@lovince.test', own);
    await expect(page).toHaveURL(/\/today/);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await page.goto('/money');
    await expect(page).toHaveURL(/\/no-access/);
    await signOut(page);

    await signIn(page, owner.email, owner.password);
    await expect(page).not.toHaveURL(/\/login/);
    await page.goto('/users');
    await choose(page, 'Sam Doe', 'Delete account');
    const dialog = page.getByRole('alertdialog');
    await expect(dialog.getByRole('button', { name: 'Delete account' })).toBeDisabled();
    await dialog.getByLabel(/^Type/).fill('sam@lovince.test');
    await dialog.getByRole('button', { name: 'Delete account' }).click();
    await expect(page.getByText('Sam Doe’s account is deleted')).toBeVisible();
    await page.getByRole('link', { name: 'Activity', exact: true }).click();
    const deleted = page.getByRole('row', { name: /Account deleted/ });
    await expect(deleted).toContainText('127.0.0.1');
    await expect(deleted).toContainText('Super admin');
    await expect(page.getByRole('tab')).toHaveCount(0);
});
