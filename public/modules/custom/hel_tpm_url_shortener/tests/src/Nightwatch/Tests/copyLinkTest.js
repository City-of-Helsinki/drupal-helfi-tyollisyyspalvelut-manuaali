/**
 * @file
 * Tests the search page copy link scripts in a browser.
 *
 * The test page is provided by the hel_tpm_url_shortener_js_test module. It
 * renders the same controls hel_tpm_url_shortener_form_alter() adds to the
 * search page, without Search API or Solr.
 */

const page = '/hel-tpm-url-shortener-js-test';
const user = { name: 'shortlinkeditor', password: 'shortlinkeditor' };
const shortUrlPattern = /^https?:\/\/[^/]+\/[A-Za-z0-9]{6}$/;

/**
 * Stubs the clipboard and records the short link POST requests.
 *
 * Headless Chrome's clipboard permission is not reliable, so the clipboard is
 * replaced with one that succeeds or fails on demand.
 *
 * @param {object} browser
 *   The Nightwatch browser.
 * @param {boolean} clipboardWorks
 *   Whether writing to the clipboard succeeds.
 *
 * @return {Promise}
 *   Resolves when the stubs are in place.
 */
const stubPage = (browser, clipboardWorks) =>
  browser.execute(
    function (works) {
      window.shortLinkPosts = [];
      window.shortLinkCopied = null;
      window.shortLinkErrors = [];
      const ajax = jQuery.ajax;
      jQuery.ajax = function (...args) {
        const [options] = args;
        if (options && options.type === 'POST') {
          window.shortLinkPosts.push(options.data.current_path);
        }
        return ajax.apply(this, args).fail((xhr) => {
          window.shortLinkErrors.push(
            `${xhr.status} ${String(xhr.responseText).slice(0, 200)}`,
          );
        });
      };
      Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: {
          writeText(text) {
            if (!works) {
              return Promise.reject(new Error('Clipboard denied'));
            }
            window.shortLinkCopied = text;
            return Promise.resolve();
          },
        },
      });
    },
    [clipboardWorks],
  );

/**
 * Reads the state of the copy link controls.
 *
 * @param {object} browser
 *   The Nightwatch browser.
 *
 * @return {Promise<object>}
 *   The state.
 */
const readState = (browser) =>
  browser.execute(function () {
    const find = (selector) => document.querySelector(selector);
    return {
      posts: window.shortLinkPosts,
      errors: window.shortLinkErrors,
      uid: drupalSettings.user ? drupalSettings.user.uid : null,
      protocol: window.location.protocol,
      copied: window.shortLinkCopied,
      popup: find('.popup-title').textContent,
      shortLink: find('.short-link').textContent,
      resultHidden: find('.short-link-result').hidden,
      createHidden: find('.create-link').hidden,
      createActive: find('.create-link').classList.contains('active'),
      hideHidden: find('.hide-short-link').hidden,
      focus: document.activeElement.className,
    };
  });

/**
 * Waits until the copy flow has shown a message, then returns the state.
 *
 * The state is printed, so a failing run shows how far the flow got.
 *
 * @param {object} browser
 *   The Nightwatch browser.
 *
 * @return {Promise<object>}
 *   The state.
 */
const waitForCopyResult = async (browser) => {
  let state = await readState(browser);
  for (let i = 0; i < 20 && !state.popup; i++) {
    // eslint-disable-next-line no-await-in-loop
    await browser.pause(250);
    // eslint-disable-next-line no-await-in-loop
    state = await readState(browser);
  }
  // eslint-disable-next-line no-console
  console.log(`Copy link state: ${JSON.stringify(state)}`);
  return state;
};

let shortUrl = null;

module.exports = {
  '@tags': ['hel_tpm_url_shortener'],

  before(browser) {
    // Write the browser console log of every test to
    // reports/nightwatch/consoleLogs.
    browser.drupalLogConsole = true;
    browser.drupalLogConsoleOnlyOnError = false;
    browser
      .drupalInstall({
        setupFile:
          'modules/custom/hel_tpm_url_shortener/tests/src/Nightwatch/TestSiteInstallScript.php',
      })
      // Any permission will do: the shortener only needs a logged-in user,
      // but drupalCreateUser() stalls when the permission list is empty.
      .drupalCreateUser({ ...user, permissions: ['access content'] })
      .drupalLogin(user);
  },

  after(browser) {
    browser.drupalUninstall();
  },

  'One click copies a link to the current search': async (browser) => {
    await browser.drupalRelativeURL(`${page}?keys=old`);
    await browser.waitForElementVisible('.create-link');
    await stubPage(browser, true);

    // The search changes without a page load, as with Views AJAX, and the
    // behaviors are attached again.
    await browser.execute(function () {
      window.history.pushState({}, '', '?keys=new');
      Drupal.attachBehaviors(document, drupalSettings);
      Drupal.attachBehaviors(document, drupalSettings);
    });

    // Short links are only created for logged-in users.
    const before = await readState(browser);
    browser.assert.notStrictEqual(before.uid, 0, 'The test user is logged in');

    await browser.click('.create-link');
    const state = await waitForCopyResult(browser);

    browser.assert.deepStrictEqual(
      state.posts,
      [`${page}?keys=new`],
      'One POST with the current search',
    );
    browser.assert.strictEqual(state.popup, 'Link copied.', 'Success message');
    browser.assert.ok(
      shortUrlPattern.test(state.copied),
      `A short link was copied: ${state.copied}`,
    );
    browser.assert.ok(state.createActive, 'Copy button is marked active');
    shortUrl = state.copied;
  },

  'The copied short link opens the search': async (browser) => {
    browser.assert.ok(shortUrl, 'The previous test copied a short link');
    if (!shortUrl) {
      return;
    }
    await browser.url(shortUrl);
    await browser.waitForElementVisible('.create-link');
    browser.assert.urlContains(`${page}?keys=new`);
  },

  'When copying fails the link is shown and focus follows': async (browser) => {
    await browser.drupalRelativeURL(page);
    await browser.waitForElementVisible('.create-link');
    await stubPage(browser, false);

    await browser.click('.create-link');
    let state = await waitForCopyResult(browser);

    browser.assert.strictEqual(
      state.popup,
      'Copying link failed',
      'Failure message',
    );
    browser.assert.ok(
      shortUrlPattern.test(state.shortLink),
      `The short link is shown: ${state.shortLink}`,
    );
    browser.assert.ok(!state.resultHidden, 'Short link result is visible');
    browser.assert.ok(state.createHidden, 'Copy button is hidden');
    browser.assert.ok(!state.hideHidden, 'Hide button is visible');
    browser.assert.strictEqual(
      state.focus,
      'hide-short-link',
      'Focus is on the hide button',
    );

    await browser.sendKeys('.hide-short-link', browser.Keys.ENTER);
    state = await readState(browser);
    browser.assert.ok(state.resultHidden, 'Short link result is hidden again');
    browser.assert.ok(state.hideHidden, 'Hide button is hidden again');
    browser.assert.ok(!state.createHidden, 'Copy button is visible again');
    browser.assert.strictEqual(
      state.focus,
      'create-link',
      'Focus is back on the copy button',
    );
  },
};
