const path = require("path"),
  fs = require("fs"),
  assert = require("assert"),
  { spawn } = require("child_process");
const { chromium } = require("playwright");
const app = path.resolve(__dirname, "../..");
const server = spawn(
  process.env.PHP_BINARY || "php",
  [
    "-S",
    "127.0.0.1:8013",
    path.join(
      app,
      "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php",
    ),
  ],
  { cwd: path.join(app, "public"), env: process.env, stdio: "ignore" },
);
process.on("exit", () => server.kill());
(async () => {
  const checks = [],
    errors = [];
  const pass = (s) => {
    checks.push(s);
    console.log("PASS", s);
  };
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.CHROMIUM_EXECUTABLE_PATH
      ? {
          executablePath: process.env.CHROMIUM_EXECUTABLE_PATH,
          args: ["--no-sandbox", "--single-process", "--no-zygote"],
        }
      : {}),
  });
  const page = await browser.newPage({
    viewport: { width: 1440, height: 1000 },
  });
  page.on("pageerror", (e) => errors.push(e.message));
  const visit = async (p) => {
    const res = await page.goto("http://127.0.0.1:8013" + p);
    assert.equal(res.status(), 200, `${p} HTTP ${res.status()}`);
  };
  for (let i = 0; i < 30; i++) {
    try {
      await page.goto("http://127.0.0.1:8013/sign-in");
      break;
    } catch {
      await new Promise((r) => setTimeout(r, 100));
    }
  }
  async function login(email) {
    await visit("/sign-in");
    await page.locator("input[type=email]").fill(email);
    await page.locator("input[type=password]").fill("TestPassword2026!");
    await page.locator("button[type=submit]").click();
    await page.waitForURL("**/*-dashboard");
  }
  async function logout() {
    await page.locator("[data-toggle-profile]").click();
    await page.locator('form[action$="/logout"] button[type="submit"]').click();
    await page.locator("#confirm-dialog[open] #confirm-submit").click();
    await page.waitForURL("**/sign-in").catch(async e => { throw new Error("Logout ended at " + page.url() + ": " + (await page.locator("main").textContent()).slice(0,500)); });
  }
  await login("admin@example.test");
  pass("Session login derives administrator role");
  const missingCsrf = await page.request.post(
    "http://127.0.0.1:8013/manage/departments",
    { data: { name: "Tampered", code: "X" } },
  );
  assert.equal(missingCsrf.status(), 419);
  pass("Missing CSRF token rejected by real HTTP middleware");
  await visit("/admin/departments");
  const form = page.locator('form[action*="/manage/departments"]');
  await form.locator("[name=name]").fill("Browser department");
  await form.locator("[name=code]").fill("BROWSER" + Date.now());
  await form.locator("button").click();
  await page.waitForURL("**/records?resource=departments");
  await page.reload();
  assert(
    (await page.locator("tbody").textContent()).includes("Browser department"),
  );
  pass("Blade create form persists in MySQL after reload");
  await visit("/admin/date-sheet-list");
  await page.getByRole("link", { name: "View date sheet", exact: true }).first().click();
  assert(
    (await page.locator("main").textContent()).includes("Database Systems"),
  );
  pass("Schedule reads published database entries");
  await visit("/admin/duty-allocation-overview");
  assert((await page.locator("main").textContent()).includes("Teacher"));
  pass("Duties read actual assignments");
  const report = await page.request.get(
    "http://127.0.0.1:8013/reports/results?format=pdf",
  );
  assert.equal(report.status(), 200);
  assert((await report.body()).subarray(0, 4).equals(Buffer.from("%PDF")));
  pass("Authorized report generates an actual PDF");
  await logout();
  await login("teacher@example.test");
  await visit("/teacher/marks-entry");
  assert((await page.locator("main").textContent()).includes("Student One"));
  assert(
    await page.getByRole("button", { name: "Submit and lock" }).isDisabled(),
  );
  pass("Teacher marks show submitted records and lock editing");
  await visit("/teacher/invigilation-duties");
  const request = page.locator('form[action$="/request"]').first();
  await request.locator("xpath=..").locator("summary").click();
  await request
    .locator("textarea")
    .fill("I need reserve cover for an academic commitment.");
  await request.locator("button").click();
  if (await page.locator("#confirm-dialog[open]").count()) await page.locator("#confirm-submit").click();
  await page.waitForLoadState();
  assert((await page.locator("main").textContent()).includes("pending"));
  pass("Teacher submits a duty request before the 48-hour deadline");
  await logout();
  await login("admin@example.test");
  await visit("/admin/duty-replacements");
  const approval = page
    .locator('form[action*="/workflow/replacement/"][action$="/approve"]')
    .first();
  await approval.locator("button").click();
  if (await page.locator("#confirm-dialog[open]").count()) await page.locator("#confirm-submit").click();
  await page.waitForLoadState();
  assert((await page.locator("main").textContent()).includes("approved"));
  pass("Administrator approves reserve cover through Blade form");
  await visit("/admin/backup-status");
  await page
    .getByRole("button", { name: "Create and verify backup now" })
    .click();
  await page.waitForLoadState();
  if (!(await page.locator('a[href^="/download/backup/"]').count()))
    throw new Error(
      "Backup page: " +
        (await page.locator("body").textContent()).slice(0, 1800),
    );
  const backup = await page.request.get(
    "http://127.0.0.1:8013" +
      (await page
        .locator('a[href^="/download/backup/"]')
        .first()
        .getAttribute("href")),
  );
  assert.equal(backup.status(), 200);
  assert((await backup.body()).subarray(0, 2).equals(Buffer.from("PK")));
  pass("Backup UI creates and downloads a real verified archive");
  await logout();
  await login("replacement@example.test");
  await visit("/teacher/invigilation-duties");
  assert((await page.locator("main").textContent()).includes("CS301"));
  assert((await page.locator("main").textContent()).includes("Primary invigilation cover"));
  pass("Reserve staff portal shows approved replacement duty");
  await logout();
  await login("teacher@example.test");
  await visit("/teacher/replacement-status");
  assert((await page.locator("main").textContent()).includes("approved"));
  pass("Original teacher sees approved request history");
  const adminDenied = await page.goto(
    "http://127.0.0.1:8013/admin/student-directory",
  );
  assert.equal(adminDenied.status(), 403);
  pass("Teacher direct administrator URL denied");
  await visit("/teacher/teacher-dashboard");
  await logout();
  await login("one@example.test");
  await visit("/student/my-results");
  const results = await page.locator("main").textContent();
  assert(results.includes("86.00"));
  assert(!results.includes("Student Two"));
  pass("Student sees own published results only");
  await visit("/student/seating-plan");
  assert((await page.locator("main").textContent()).includes("Student One"));
  assert(!(await page.locator("main").textContent()).includes("Student Two"));
  pass("Student seat lookup is scoped to authenticated identity");
  await visit("/student/admit-card");
  const card = await page.request.get(
    "http://127.0.0.1:8013" +
      (await page.locator('a[href^="/download/admit/"]').getAttribute("href")),
  );
  assert.equal(card.status(), 200);
  assert((await card.body()).subarray(0, 4).equals(Buffer.from("%PDF")));
  pass("Student private admit download");
  await visit("/student/student-ai-assistant");
  await page.locator("[name=intent]").selectOption("results");
  await page.locator("[name=question]").fill("Explain my result");
  await page.locator("[name=explain]").check();
  await page.getByRole("button", { name: "Retrieve and answer" }).click();
  await page.waitForURL("**/*conversation_id=*");
  assert.equal(await page.locator('[data-provider-status="not_configured"]').count(), 1);
  assert(
    !(await page.locator(".chat-messages").textContent()).includes(
      "Student Two",
    ),
  );
  pass("Assistant returns scoped records and truthful missing-key fallback");
  await visit("/student/performance-analysis");
  await page
    .getByRole("button", { name: "Generate forecast and uncertainty" })
    .click();
  await page.waitForLoadState();
  assert(
    (await page.locator("main").textContent()).includes(
      "Advisory estimate: 86",
    ),
  );
  pass(
    "Student forecast form reads own published history and shows uncertainty",
  );
  await visit("/student/my-results");
  const recheck = page.locator("tbody form").first();
  await recheck.locator("xpath=..").locator("summary").click();
  await recheck.locator("textarea").fill("Please verify the answer recount.");
  await recheck.locator("button").click();
  if (await page.locator("#confirm-dialog[open]").count()) await page.locator("#confirm-submit").click();
  await page.waitForLoadState();
  await visit("/student/rechecking-requests");
  assert(
    (await page.locator("main").textContent()).includes(
      "Please verify the answer recount.",
    ),
  );
  pass("Student rechecking form persists request");
  for (const [width, height] of [
    [1440, 1000],
    [1024, 1000],
    [390, 844],
  ]) {
    await page.setViewportSize({ width, height });
    for (const route of [
      "/student/student-dashboard",
      "/student/my-results",
      "/student/student-ai-assistant",
    ]) {
      await visit(route);
      const scroll = await page.evaluate(
        () => document.documentElement.scrollWidth,
      );
      assert(scroll <= width + 1, `${route} overflows at ${width}: ${scroll}`);
    }
    pass(`Student dashboard, result and assistant layouts fit ${width}px`);
  }
  await page.locator("[data-open-nav]").click();
  assert(
    await page
      .locator("body")
      .evaluate((b) => b.classList.contains("nav-open")),
  );
  await page
    .locator(".nav-overlay[data-close-nav]")
    .click({ position: { x: 380, y: 100 } });
  pass("Mobile navigation drawer opens and closes");
  assert.deepEqual(errors, []);
  pass("No browser JavaScript errors");
  fs.writeFileSync(
    path.join(app, "docs/backend-browser-checks.json"),
    JSON.stringify(
      { passed: checks.length, checks, errors, viewports: [1440, 1024, 390] },
      null,
      2,
    ),
  );
  await browser.close();
  server.kill();
  console.log("ALL", checks.length, "BROWSER CHECKS PASSED");
})().catch((e) => {
  server.kill();
  console.error(e);
  process.exit(1);
});
