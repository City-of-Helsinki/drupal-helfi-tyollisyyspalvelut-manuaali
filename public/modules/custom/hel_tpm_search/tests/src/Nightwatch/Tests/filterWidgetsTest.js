/**
 * @file
 * Tests the hel_tpm_search filter widget scripts in a browser.
 *
 * The test page is provided by the hel_tpm_search_js_test module.
 */

const page = '/hel-tpm-search-js-test';
const button = (tid) => `#btn-field_service_set-${tid}`;
const childGroup = (tid) => `[data-group-parent-tid="${tid}"]`;
const results = '#filter-results';

module.exports = {
  '@tags': ['hel_tpm_search'],

  before(browser) {
    browser.drupalInstall({
      setupFile:
        'modules/custom/hel_tpm_search/tests/src/Nightwatch/TestSiteInstallScript.php',
    });
  },

  after(browser) {
    browser.drupalUninstall();
  },

  'Term hierarchy buttons select, open children and deselect': (browser) => {
    browser
      .drupalRelativeURL(page)
      .waitForElementPresent(button(1))
      .assert.hasClass(childGroup(1), 'hidden')
      .assert.attributeEquals(button(1), 'aria-pressed', 'false');

    // Selecting a parent opens its child terms.
    browser
      .click(button(1))
      .assert.textEquals(results, 'Selected: 1')
      .assert.hasClass(button(1), 'highlight')
      .assert.attributeEquals(button(1), 'aria-pressed', 'true')
      .assert.not.hasClass(childGroup(1), 'hidden')
      .assert.hasClass(childGroup(2), 'hidden');

    // Selecting a child keeps its parent selected.
    browser
      .click(button(3))
      .assert.textEquals(results, 'Selected: 1,3')
      .assert.hasClass(button(1), 'highlight')
      .assert.hasClass(button(3), 'highlight');

    // Clicking a selected child deselects only the child.
    browser
      .click(button(3))
      .assert.textEquals(results, 'Selected: 1')
      .assert.not.hasClass(button(3), 'highlight')
      .assert.hasClass(button(1), 'highlight');

    // Clicking a selected parent clears the filter and closes its children.
    browser
      .click(button(1))
      .assert.textEquals(results, 'Selected: none')
      .assert.not.hasClass(button(1), 'highlight')
      .assert.attributeEquals(button(1), 'aria-pressed', 'false')
      .assert.hasClass(childGroup(1), 'hidden');
  },

  'The newest filter change wins over a slow request': (browser) => {
    // Results for Parent A take two seconds with ?slow=1.
    browser
      .drupalRelativeURL(`${page}?slow=1`)
      .waitForElementPresent(button(1))
      .click(button(1))
      .pause(300)
      .click(button(2))
      .assert.textEquals(results, 'Selected: 2')
      // The aborted request must not overwrite the results later...
      .pause(2500)
      .assert.textEquals(results, 'Selected: 2')
      // ...nor leave its throbber or a disabled submit button behind.
      .assert.not.elementPresent('.ajax-progress-fullscreen')
      .assert.enabled('#edit-submit');
  },

  'Enter on a language radio selects it without reloading the page': (
    browser,
  ) => {
    browser
      .drupalRelativeURL(page)
      .waitForElementPresent('#edit-langcode-sv')
      .execute(function () {
        window.helTpmSearchNoReload = true;
      })
      .sendKeys('#edit-langcode-sv', browser.Keys.ENTER)
      .assert.selected('#edit-langcode-sv')
      .execute(
        function () {
          return window.helTpmSearchNoReload === true;
        },
        [],
        (result) => {
          browser.assert.strictEqual(
            result.value,
            true,
            'The page was not reloaded',
          );
        },
      )
      .drupalLogAndEnd({ onlyOnError: true });
  },
};
