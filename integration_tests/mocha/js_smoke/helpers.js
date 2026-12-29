/*
 * Non-destructive JS smoke tests: every page that loads an OSEC JS bundle,
 * checked for browser console errors, failed requests and a few interactions.
 *
 * Unlike test/, nothing here installs, uninstalls or trashes anything. It reads
 * whatever the dev site has; `bin/dev-seed-block-test-data.php` gives it events,
 * categories and tags.
 *
 *   npm run test:js                      # all groups
 *   npm run test:js -- --grep @js-calendar
 *   BASE_URL=http://web:9400 npm run test:js     # another site
 *   Env: BASE_URL, CALENDAR_PATH, WP_ADMIN_USER/WP_ADMIN_PASS, SELENIUM_REMOTE_URL, SELENIUM_LOCAL=1,
 *        OSEC_TEST_HOST_RULES
 */
const fs = require('fs');
const assert = require('node:assert');
const {Builder, Browser, By, until, logging} = require('selenium-webdriver');
const chrome = require('selenium-webdriver/chrome');

const settings = Object.assign({}, fs.existsSync(__dirname + '/../settings.local.js')
    ? require('../settings.local.js')
    : require('../settings.js'));
// Another site than the settings name, e.g. in CI, a sandbox or a WordPress Playground (SQLite) server.
if (process.env.BASE_URL) {
    settings.domain = process.env.BASE_URL;
}
if (process.env.WP_ADMIN_USER) {
    settings.wpLogin = {admin: {user: process.env.WP_ADMIN_USER, pass: process.env.WP_ADMIN_PASS || ''}};
}

const TIMEOUT = 15000;

// Path of the calendar page, e.g. "/calendar-2/" where an older calendar page is in the trash.
const CAL_PATH = (process.env.CALENDAR_PATH || '/calendar/').replace(/\/?$/, '/');

async function buildDriver() {
    const prefs = new logging.Preferences();
    prefs.setLevel(logging.Type.BROWSER, logging.Level.ALL);
    const options = new chrome.Options()
        .addArguments('--headless=new', '--disable-gpu', '--ignore-certificate-errors')
        // A sandbox's wildcard host has no alias in the grid: OSEC_TEST_HOST_RULES='MAP *.ddev-wordpress.ddev.site ddev-router'.
        .addArguments(...(process.env.OSEC_TEST_HOST_RULES ? [`--host-resolver-rules=${process.env.OSEC_TEST_HOST_RULES}`] : []))
        .windowSize(settings.screen);
    options.setAcceptInsecureCerts(true);
    const builder = new Builder()
        .forBrowser(Browser.CHROME)
        .setChromeOptions(options)
        .setLoggingPrefs(prefs);
    // DDEV's Selenium grid by default; SELENIUM_LOCAL=1 starts a local Chrome (CI's browsers image).
    if (! process.env.SELENIUM_LOCAL) {
        builder.usingServer(process.env.SELENIUM_REMOTE_URL || 'http://selenium-chrome:4444/wd/hub');
    }
    return builder.build();
}

/**
 * Saves a screenshot of every failed test, and of a failed before() hook such as the login, to
 * MOCHA_SCREENSHOT_DIR (CI keeps that folder as artifacts), else settings.screenshotsDir.
 * Call it before the suite's own after() that quits the driver: after() hooks run in the order they were added.
 */
function screenshotOnFailure(getDriver) {
    const save = async (runnable) => {
        const driver = getDriver();
        if ( ! driver || ! runnable || runnable.state !== 'failed') {
            return;
        }
        const dir = process.env.MOCHA_SCREENSHOT_DIR || settings.screenshotsDir;
        const file = `${dir}/smoke_${runnable.fullTitle().replace(/[^\w-]+/g, '_').slice(0, 120)}.png`;
        try {
            fs.mkdirSync(dir, {recursive: true});
            fs.writeFileSync(file, await driver.takeScreenshot(), 'base64');
            console.log(`      screenshot: ${file} (${await driver.getCurrentUrl()})`);
        } catch (e) {
            console.log(`      no screenshot: ${e.message}`);
        }
    };
    afterEach(async function () {
        await save(this.currentTest);
    });
    after(async function () {
        for (const hook of this.test.parent._beforeAll || []) {
            await save(hook);
        }
    });
}

function url(path) {
    return settings.domain.replace(/\/$/, '') + path;
}

async function login(driver) {
    await driver.get(url('/wp-login.php'));
    const user = await driver.wait(until.elementLocated(By.id('user_login')), TIMEOUT);
    // wp-login.php focuses and selects the username field 200 ms after load (wp_attempt_focus()). Typing before
    // that lets the password replace the selected username. Wait for it; go on if a site turned it off.
    await driver.wait(
        () => driver.executeScript("return document.activeElement && document.activeElement.id === 'user_login';"),
        2000
    ).catch(() => {});
    await user.clear();
    await user.sendKeys(settings.wpLogin.admin.user);
    await driver.findElement(By.id('user_pass')).sendKeys(settings.wpLogin.admin.pass);
    await driver.findElement(By.id('wp-submit')).click();
    try {
        await driver.wait(until.elementLocated(By.id('wpadminbar')), TIMEOUT);
    } catch (e) {
        // Say why in the log: WordPress' login error, or the page the login ended on.
        const reason = await driver.executeScript(
            "const e = document.getElementById('login_error'); return e ? e.textContent.trim() : '';"
        ).catch(() => '');
        throw new Error(`Login as "${settings.wpLogin.admin.user}" failed on ${await driver.getCurrentUrl()}: `
            + (reason || e.message));
    }
}

/**
 * Loads a page, discarding earlier log entries, and waits until the given
 * modules have run. Only required modules run: "pages/<page>" and
 * "scripts/common_scripts/page_ready" are defined but never executed, so wait
 * for the page's main module (e.g. "scripts/calendar").
 */
async function open(driver, path, modules = []) {
    await driver.manage().logs().get(logging.Type.BROWSER);
    await driver.get(url(path));
    await driver.wait(
        async () => 'complete' === await driver.executeScript('return document.readyState;'),
        TIMEOUT,
        'page did not finish loading'
    );
    await waitForModules(driver, ['jquery_timely', 'domReady', ...modules]);
}

/**
 * Names of all modules the OSEC requirejs context has executed.
 */
async function definedModules(driver) {
    return driver.executeScript(
        'return window.timely && timely.require.s.contexts._ ? Object.keys(timely.require.s.contexts._.defined) : null;'
    );
}

async function waitForModules(driver, names) {
    await driver.wait(async () => {
        const defined = await definedModules(driver);
        return defined && names.every(n => defined.includes(n));
    }, TIMEOUT, 'modules not defined: ' + names.join(', '));
}

/**
 * Console errors and failed requests since the last call.
 *
 * Ignored: requests the page makes to other sites (map tiles, gravatar),
 * the favicon, and the unload handler WordPress core's TinyMCE registers in its
 * editor iframe (newer Chrome reports it as a permissions policy violation),
 * none of which say anything about the plugin's JS.
 */
async function assertNoConsoleErrors(driver, context) {
    const entries = await driver.manage().logs().get(logging.Type.BROWSER);
    const host = new URL(settings.domain).host;
    const errors = entries
        .filter(e => e.level.value >= logging.Level.SEVERE.value)
        .map(e => e.message)
        .filter(m => !/favicon\.ico/.test(m))
        .filter(m => !/\/wp-includes\/js\/tinymce\/tinymce\.min\.js\S* \d+ Permissions policy violation: unload is not allowed in this document\.$/.test(m))
        .filter(m => !/^https?:\/\//.test(m) || m.includes(host));
    assert.deepStrictEqual(errors, [], `${context}: browser console errors`);
}

async function visible(driver, css, timeout = TIMEOUT) {
    const el = await driver.wait(until.elementLocated(By.css(css)), timeout, `not found: ${css}`);
    await driver.wait(until.elementIsVisible(el), timeout, `not visible: ${css}`);
    return el;
}

/**
 * Clicks an element, looking it up again if an AJAX view reload replaced it in
 * between, and moving the mouse away if a tooltip left by an earlier hover
 * covers it.
 */
async function click(driver, css) {
    for (let attempt = 1; ; attempt++) {
        try {
            const el = await visible(driver, css);
            await driver.executeScript('arguments[0].scrollIntoView({block: "center"});', el);
            await el.click();
            return el;
        } catch (e) {
            if (!['StaleElementReferenceError', 'ElementClickInterceptedError'].includes(e.name) || attempt === 3) {
                throw e;
            }
            if (e.name === 'ElementClickInterceptedError') {
                await driver.actions({async: true}).move({x: 1, y: 1}).perform();
                await driver.wait(
                    () => driver.executeScript("return !document.querySelector('.ai1ec-tooltip.ai1ec-in');"),
                    TIMEOUT
                ).catch(() => {});
            }
        }
    }
}

module.exports = {
    settings, TIMEOUT, CAL_PATH, By, until, assert,
    buildDriver, screenshotOnFailure, url, login, open, definedModules, waitForModules, assertNoConsoleErrors, visible, click,
};
