/**
 * @file
 * Tests the hel_tpm_search_autosuggest dropdown in a browser.
 *
 * The hel_tpm_search_autosuggest_test module provides /search with a
 * stand-in service search view and a stub autocomplete endpoint that returns
 * "<keys> suggestion" plus two services with hostile titles.
 */

const page = '/search';
const input = '#hel-tpm-search-autocomplete';
const dropdown = '.search-dropdown-wrapper';
const history = '.search-history-wrapper';
const autocomplete = '.hel-search-autocomplete';
const historyItems = '#search-history .word-suggestion';
const suggestion = '#search-suggestions .word-suggestion';
const serviceLinks = '#search-service-list .item-list a';

// Must match StubAutocompleteController.
const specialTitle = 'Kela & "Co" \'x\'';
const xssTitle =
  '<img src="x" class="hel-xss" onerror="window.helXss = 1">';

/**
 * Counts AJAX requests on html[data-views] and html[data-autocomplete].
 *
 * Runs in the browser.
 */
function countRequests() {
  const root = document.documentElement;
  root.setAttribute('data-views', '0');
  root.setAttribute('data-autocomplete', '0');
  if (window.helCounting) {
    return;
  }
  window.helCounting = true;
  window.jQuery(document).on('ajaxSend', (event, xhr, settings) => {
    let name = null;
    if (settings.url.indexOf('views/ajax') !== -1) {
      name = 'data-views';
    } else if (settings.url.indexOf('search_api_autocomplete') !== -1) {
      name = 'data-autocomplete';
    }
    if (name) {
      root.setAttribute(name, String(Number(root.getAttribute(name)) + 1));
    }
  });
}

/**
 * Loads the search page with the given stored history.
 *
 * @param {object} browser
 *   The Nightwatch browser.
 * @param {string|null} stored
 *   The raw localStorage value, or null for no history.
 */
function openPage(browser, stored = null) {
  browser
    .drupalRelativeURL(page)
    .waitForElementPresent(input)
    .execute(
      function (value) {
        if (value === null) {
          window.localStorage.removeItem('hel_search_history');
        } else {
          window.localStorage.setItem('hel_search_history', value);
        }
      },
      [stored],
    )
    // Reload so the page starts from the stored history.
    .refresh()
    .waitForElementPresent(input)
    .execute(countRequests);
}

/**
 * Asserts the stored search history.
 *
 * @param {object} browser
 *   The Nightwatch browser.
 * @param {string[]} expected
 *   The expected history, newest first.
 */
function assertHistory(browser, expected) {
  browser.execute(
    function () {
      return window.localStorage.getItem('hel_search_history');
    },
    [],
    (result) => {
      browser.assert.deepStrictEqual(
        JSON.parse(result.value),
        expected,
        'The search history is stored',
      );
    },
  );
}

module.exports = {
  '@tags': ['hel_tpm_search_autosuggest'],

  before(browser) {
    browser.drupalInstall({
      setupFile:
        'modules/custom/hel_tpm_search_autosuggest/tests/src/Nightwatch/TestSiteInstallScript.php',
    });
  },

  after(browser) {
    browser.drupalUninstall();
  },

  'Focus shows the history, three characters show suggestions': (browser) => {
    openPage(browser, JSON.stringify(['earlier search']));
    browser
      .click(input)
      .waitForElementVisible(history)
      .assert.not.visible(autocomplete)
      .assert.textEquals(historyItems, 'earlier search')
      .assert.hasClass(input, 'autocomplete-open');

    // Two characters still show the history and fetch nothing.
    browser
      .setValue(input, 'ke')
      .pause(500)
      .assert.visible(history)
      .assert.attributeEquals('html', 'data-autocomplete', '0');

    browser
      .sendKeys(input, 'la')
      .waitForElementVisible(suggestion)
      .assert.textEquals(suggestion, 'kela suggestion')
      .assert.not.visible(history)
      // Typing is debounced into one request.
      .assert.attributeEquals('html', 'data-autocomplete', '1');
  },

  'Suggestions show titles as text and never run markup': (browser) => {
    openPage(browser);
    browser
      .click(input)
      .setValue(input, 'kela')
      .waitForElementVisible(serviceLinks)
      .execute(
        function (selector) {
          return Array.from(document.querySelectorAll(selector)).map(
            (link) => [link.textContent, link.getAttribute('href')],
          );
        },
        [serviceLinks],
        (result) => {
          // Shown once decoded: no "&amp;" or "&#039;" and no markup.
          browser.assert.deepStrictEqual(result.value, [
            [specialTitle, '/stub/special'],
            [xssTitle, '/stub/xss'],
          ]);
        },
      )
      .assert.not.elementPresent('img.hel-xss')
      .execute(
        function (selector) {
          return {
            xss: window.helXss === undefined,
            comments: document.querySelector(selector).innerHTML.indexOf('<!--'),
          };
        },
        [suggestion],
        (result) => {
          browser.assert.strictEqual(result.value.xss, true, 'No script ran');
          browser.assert.strictEqual(
            result.value.comments,
            -1,
            'Debug comments are removed from the suggestion label',
          );
        },
      );
  },

  'Enter on a suggestion searches it once and stores it in the history': (
    browser,
  ) => {
    openPage(browser);
    browser
      .click(input)
      .setValue(input, 'kela')
      .waitForElementVisible(suggestion)
      .sendKeys(suggestion, browser.Keys.ENTER)
      .waitForElementPresent('html[data-views="1"]')
      .pause(1000)
      .assert.attributeEquals('html', 'data-views', '1');
    assertHistory(browser, ['kela suggestion']);
  },

  'A click on a suggestion searches once, and behaviors attach once': (
    browser,
  ) => {
    openPage(browser, JSON.stringify(['earlier search']));
    browser
      .click(input)
      .waitForElementVisible(historyItems)
      .click(historyItems)
      .waitForElementPresent('html[data-views="1"]')
      .pause(1000)
      .assert.attributeEquals('html', 'data-views', '1');

    // The views AJAX refresh attaches behaviors again: one change must still
    // send one autocomplete request. Count after the focus, which may fetch
    // suggestions for the value kept from the search.
    browser
      .click(input)
      .pause(500)
      .execute(countRequests)
      .setValue(input, 'abcd')
      .waitForElementVisible(suggestion)
      .pause(1000)
      .assert.attributeEquals('html', 'data-autocomplete', '1');
  },

  'Escape and a click outside close the dropdown': (browser) => {
    openPage(browser);
    browser
      .click(input)
      .setValue(input, 'kela')
      .waitForElementVisible(suggestion)
      .sendKeys(input, browser.Keys.ESCAPE)
      .assert.not.visible(dropdown)
      .assert.not.hasClass(input, 'autocomplete-open')
      // A click on the input opens it again.
      .click(input)
      .assert.visible(dropdown)
      // Escape on a suggestion closes and returns focus to the input.
      .sendKeys(suggestion, browser.Keys.ESCAPE)
      .assert.not.visible(dropdown)
      .execute(
        function (selector) {
          return document.activeElement === document.querySelector(selector);
        },
        [input],
        (result) => {
          browser.assert.strictEqual(result.value, true, 'The input has focus');
        },
      )
      .click(input)
      .assert.visible(dropdown)
      .execute(function () {
        document.body.click();
      })
      .assert.not.visible(dropdown);
  },

  'Broken or hostile stored history does not break the dropdown': (
    browser,
  ) => {
    openPage(browser, '{broken');
    browser
      .click(input)
      .waitForElementVisible(history)
      .assert.not.elementPresent(historyItems)
      .setValue(input, 'kela')
      .waitForElementVisible(suggestion);

    openPage(browser, JSON.stringify([xssTitle, 42, 'kela']));
    browser
      .click(input)
      .waitForElementVisible(history)
      .execute(
        function (selector) {
          return Array.from(document.querySelectorAll(selector)).map(
            (item) => item.textContent,
          );
        },
        [historyItems],
        (result) => {
          // Non-strings are dropped, markup is shown as text.
          browser.assert.deepStrictEqual(result.value, [xssTitle, 'kela']);
        },
      )
      .assert.not.elementPresent('img.hel-xss');
  },

  'A slow response does not overwrite newer suggestions': (browser) => {
    // The stub answers "slow" after two seconds.
    openPage(browser);
    browser
      .click(input)
      .setValue(input, 'slow')
      .pause(500)
      .sendKeys(input, 'er')
      .waitForElementVisible(suggestion)
      .assert.textEquals(suggestion, 'slower suggestion')
      .pause(2500)
      .assert.textEquals(suggestion, 'slower suggestion')
      .drupalLogAndEnd({ onlyOnError: true });
  },
};
