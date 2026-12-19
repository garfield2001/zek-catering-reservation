import { expect, test } from "@playwright/test";
import { randomBytes } from "node:crypto";
import { execFileSync } from "node:child_process";
import { login } from "./workflow";

const run = randomBytes(6).toString("hex");
const password = `Browser-${randomBytes(18).toString("hex")}A1`;

test.beforeAll(() => {
    execFileSync("php", ["tests/Browser/seed.php"], {
        env: {
            ...process.env,
            BROWSER_RUN: run,
            BROWSER_PASSWORD: password,
            BROWSER_LEGACY: "0",
        },
    });
});

test("administrator navigation and dashboard lead to the customer requests workspace", async ({
    page,
}) => {
    await login(page, run, password);

    await expect(
        page.getByRole("heading", { name: "Current work queues" }),
    ).toBeVisible();
    await page.getByRole("link", { name: "New inquiries" }).first().click();
    await expect(page).toHaveURL(
        /\/admin\/customer-requests\?queue=new_inquiries$/,
    );
    await expect(
        page.getByRole("heading", { name: "Customer Requests" }),
    ).toBeVisible();
    await expect(
        page.getByRole("heading", { name: "New inquiries" }),
    ).toBeVisible();
    await expect(
        page.getByText(
            "Tentative leads, accepted quotations, and verified payments do not reserve an event date.",
        ),
    ).toBeVisible();

    const navigation = page.getByRole("navigation", {
        name: "Administration",
    });
    await expect(
        navigation.getByRole("link", {
            name: "Customer Requests",
            exact: true,
        }),
    ).toBeVisible();
    await expect(
        navigation.getByRole("link", { name: "Event Calendar", exact: true }),
    ).toBeVisible();
    await expect(
        navigation.getByRole("link", { name: "Finance", exact: true }),
    ).toBeVisible();
    await expect(
        navigation.getByRole("link", {
            name: "Reservation Requests",
            exact: true,
        }),
    ).toHaveCount(0);
});

test("mobile navigation preserves operational groups and hides unavailable customer queues from basic staff", async ({
    page,
}) => {
    await login(page, run, password, "staff");
    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole("button", { name: "Open navigation" }).click();

    const navigation = page.getByRole("dialog", { name: "Zek Catering" });
    await expect(
        navigation.getByRole("link", { name: "Dashboard", exact: true }),
    ).toBeVisible();
    await expect(
        navigation.getByRole("link", {
            name: "Customer Requests",
            exact: true,
        }),
    ).toHaveCount(0);
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
        ),
    ).toBe(true);
});
