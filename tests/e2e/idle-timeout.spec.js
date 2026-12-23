const { test, expect } = require("@playwright/test");
const fs = require("fs");
const path = require("path");

/**
 * Regression guard for the screen inactivity timer (public/js/idle-timeout.js, PR #433).
 *
 * The real script is served on a stub origin with the keep-alive and sign-out routes answered
 * by the test, and the page clock is driven by Playwright, so 8 hours take milliseconds and no
 * application server is needed. Two pages in one context share localStorage and its storage
 * events, exactly like two tabs.
 *
 *  - "Stay signed in" in the warning must reach the server at once (round-2 F-007): the next
 *    scheduled ping lands after the server's 8 hours, and the server signs the user out.
 *  - A 419 on one tab (stale token, e.g. signed in again elsewhere) must reload that tab only
 *    (round-2 F-006); a 401 (session really ended) still sends every tab to the sign-in page.
 *  - Activity the server reports from other pages keeps the screen (round-1 F-003).
 */

const SCRIPT = fs.readFileSync(path.join(__dirname, "..", "..", "public", "js", "idle-timeout.js"), "utf8");
const ORIGIN = "http://idle-timeout.test";

function pageHtml(opts) {
  return `<!doctype html><html><head><title>screen</title></head><body><p id="content">screen</p>
<script>${SCRIPT}</script>
<script>window.__timer = window.IdleTimeout.start(${JSON.stringify(opts)});</script></body></html>`;
}

const OPTS = {
  screen: "student_medical_exemption",
  minutes: 480,
  label: "8 hours",
  warnSeconds: 60,
  keepAliveSeconds: 300,
  keepAliveUrl: ORIGIN + "/keep-alive",
  signOutUrl: ORIGIN + "/sign-out",
  loginUrl: ORIGIN + "/login",
  csrf: "token",
};

/**
 * Serves the screen and answers the timer's requests. `keepAlive(body)` returns
 * { status, json }; every request is recorded with the page clock's time.
 */
async function serve(context, { keepAlive, signOut }) {
  const log = [];
  await context.route(ORIGIN + "/**", async (route) => {
    const req = route.request();
    const url = new URL(req.url());
    log.push({ path: url.pathname, body: req.postData() || "" });
    if (url.pathname === "/screen") {
      return route.fulfill({ contentType: "text/html", body: pageHtml(OPTS) });
    }
    if (url.pathname === "/login") {
      return route.fulfill({ contentType: "text/html", body: "<title>login</title>sign in" });
    }
    const answer = url.pathname === "/keep-alive" ? keepAlive(req.postData() || "") : signOut();
    return route.fulfill({ status: answer.status, contentType: "application/json", body: JSON.stringify(answer.json || {}) });
  });
  return log;
}

async function openScreen(context) {
  const page = await context.newPage();
  await page.clock.install();
  await page.goto(ORIGIN + "/screen");
  return page;
}

const pings = (log) => log.filter((r) => r.path === "/keep-alive");

test.describe("screen inactivity timer", () => {
  test("Stay signed in reports the activity to the server at once", async ({ browser }) => {
    const context = await browser.newContext();
    const log = await serve(context, {
      keepAlive: () => ({ status: 200, json: { idle: 9999 } }),
      signOut: () => ({ status: 200, json: { redirect: ORIGIN + "/login" } }),
    });
    const page = await openScreen(context);

    await page.clock.fastForward(8 * 3600 * 1000 - 30 * 1000);
    await expect(page.getByRole("alertdialog")).toBeVisible();
    const before = pings(log).length;

    // dispatchEvent, not click(): the installed clock also holds animation frames, which click() waits on.
    await page.getByRole("button", { name: "Stay signed in" }).dispatchEvent("click");
    await expect(page.getByRole("alertdialog")).toBeHidden();
    await expect.poll(() => pings(log).length).toBe(before + 1);
    expect(pings(log).at(-1).body).toContain("active=1");
    expect(log.some((r) => r.path === "/sign-out")).toBe(false);
    await context.close();
  });

  test("a 419 reloads only the stale tab", async ({ browser }) => {
    const context = await browser.newContext();
    let stale = false;
    const log = await serve(context, {
      keepAlive: () => (stale ? { status: 419 } : { status: 200, json: { idle: 0 } }),
      signOut: () => ({ status: 200, json: { redirect: ORIGIN + "/login" } }),
    });
    const tabA = await openScreen(context);
    const tabB = await openScreen(context);
    stale = true;

    const screenLoads = () => log.filter((r) => r.path === "/screen").length;
    const loadsBefore = screenLoads();
    await tabA.evaluate(() => window.__timer.keepAlive()); // tabA's ping meets the stale token
    await expect.poll(screenLoads).toBe(loadsBefore + 1);  // tabA reloaded itself

    await tabB.clock.runFor(2000);
    expect(new URL(tabB.url()).pathname).toBe("/screen");
    await expect(tabB.locator("#content")).toBeVisible();
    expect(log.some((r) => r.path === "/login")).toBe(false);
    await context.close();
  });

  test("a 401 sends every tab to the sign-in page", async ({ browser }) => {
    const context = await browser.newContext();
    let ended = false;
    await serve(context, {
      keepAlive: () => (ended ? { status: 401 } : { status: 200, json: { idle: 0 } }),
      signOut: () => ({ status: 200, json: { redirect: ORIGIN + "/login" } }),
    });
    const tabA = await openScreen(context);
    const tabB = await openScreen(context);
    ended = true;

    await tabA.evaluate(() => window.__timer.keepAlive());
    await expect(tabA).toHaveTitle("login");
    await expect(tabB).toHaveTitle("login");
    await context.close();
  });

  test("activity the server reports from other pages keeps the screen", async ({ browser }) => {
    const context = await browser.newContext();
    const log = await serve(context, {
      keepAlive: () => ({ status: 200, json: { idle: 5 } }),
      signOut: () => ({ status: 200, json: { redirect: ORIGIN + "/login" } }),
    });
    const page = await openScreen(context);

    await page.clock.fastForward(9 * 3600 * 1000);
    await page.clock.runFor(5000);
    expect(log.some((r) => r.path === "/sign-out")).toBe(false);
    await expect(page.locator("#content")).toBeVisible();
    await context.close();
  });
});
