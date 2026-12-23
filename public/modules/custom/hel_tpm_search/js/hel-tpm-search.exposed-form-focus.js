/**
 * @file
 * Keeps keyboard focus in place when the search filters update the results.
 *
 * The exposed form of the search view submits itself over AJAX when a filter
 * changes, and Views replaces the whole form with a new one. The element that
 * had focus is removed from the page, so focus would fall back to the start of
 * the document. This moves focus back to the same control in the new form, so
 * keyboard and screen reader users stay where they made the selection.
 *
 * The form also tells beforehand that changing a filter updates the results,
 * and announces when the results have been updated.
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  const FORM_SELECTOR = 'form.views-exposed-form[data-hel-tpm-search-keep-focus]';
  const DESCRIPTION_SELECTOR = '[data-hel-tpm-search-auto-update-description]';
  const SUBMIT_SELECTOR = '[data-bef-auto-submit-click]';
  const FOCUSABLE = 'input:not([type="hidden"]), select, textarea, button, a[href], summary, [tabindex]:not([tabindex="-1"])';
  // Ancestors whose attributes stay the same between renders of the form, so
  // they can be used to find an element without a name in the new form.
  const STABLE_SCOPES = ['data-dropdown-filter', 'data-drupal-selector'];
  // How many of the preceding controls to remember, in case the focused one is
  // not shown in the new form, such as a reset button after resetting.
  const FALLBACK_COUNT = 5;

  // Where focus was in each exposed form, keyed by the view and display. The
  // form's own ID and selector are different in each AJAX response.
  const lastFocus = {};

  function scopeOf(element, form) {
    for (let node = element.parentElement; node && node !== form; node = node.parentElement) {
      const attribute = STABLE_SCOPES.find((name) => node.hasAttribute(name));
      if (attribute) {
        return `[${attribute}="${CSS.escape(node.getAttribute(attribute))}"]`;
      }
    }
    return null;
  }

  // Describes an element so the same element can be found in the new form.
  function describe(element, form) {
    // Views gives the submit button a different selector in each AJAX response.
    if (element.matches(SUBMIT_SELECTOR)) {
      return { selector: SUBMIT_SELECTOR };
    }
    if (element.name) {
      let selector = `[name="${CSS.escape(element.name)}"]`;
      if (element.type === 'radio' || element.type === 'checkbox') {
        selector += `[value="${CSS.escape(element.value)}"]`;
      }
      return { selector };
    }
    if (element.dataset.drupalSelector) {
      return { selector: `[data-drupal-selector="${CSS.escape(element.dataset.drupalSelector)}"]` };
    }
    // Elements without a name, such as the dropdown filter buttons and the
    // Select2 sort, are found by their tag, first class and position.
    const scope = scopeOf(element, form);
    const root = scope ? form.querySelector(scope) : form;
    const firstClass = element.classList[0];
    const similar = element.tagName.toLowerCase() + (firstClass ? `.${CSS.escape(firstClass)}` : '');
    return { scope, similar, index: Array.from(root.querySelectorAll(similar)).indexOf(element) };
  }

  function find(description, form) {
    if (description.selector) {
      return form.querySelector(description.selector);
    }
    const root = description.scope ? form.querySelector(description.scope) : form;
    return root ? root.querySelectorAll(description.similar)[description.index] : null;
  }

  function isFocusable(element) {
    return element
      && !element.disabled
      && element.getClientRects().length > 0
      // Select2 hides the original select visually, its combobox is used.
      && !element.matches('.select2-hidden-accessible')
      && !element.closest('[hidden], [aria-hidden="true"], details:not([open]) > :not(summary)');
  }

  function remember(element, form) {
    const focusable = Array.from(form.querySelectorAll(FOCUSABLE));
    const index = focusable.indexOf(element);
    // Skip controls that can't have focus, such as options in closed dropdowns.
    const preceding = focusable.slice(0, Math.max(0, index)).filter(isFocusable);
    const candidates = [element].concat(preceding.slice(-FALLBACK_COUNT).reverse());
    lastFocus[form.dataset.helTpmSearchKeepFocus] = candidates.map((candidate) => describe(candidate, form));
  }

  // Better Exposed Filters also moves focus back to the filter that submitted
  // the form, even when the user has moved on. Make it forget that filter.
  function forgetTriggeredFilter() {
    delete drupalSettings.bef_autosubmit_triggered_selector;
  }

  function forget(form) {
    forgetTriggeredFilter();
    delete lastFocus[form.dataset.helTpmSearchKeepFocus];
  }

  // Focus is lost when the focused element was removed from the page.
  function focusWasLost() {
    return !document.activeElement || document.activeElement === document.body;
  }

  function restore(form) {
    const candidates = lastFocus[form.dataset.helTpmSearchKeepFocus];
    // Only forms the user was using, not ones replaced for other reasons.
    if (!candidates) {
      return;
    }
    Drupal.announce(Drupal.t('The search results have been updated.'));
    if (!focusWasLost()) {
      return;
    }
    let target = candidates.map((description) => find(description, form)).find(isFocusable);
    if (!target) {
      // Keep focus in the form if none of the controls are shown anymore.
      form.setAttribute('tabindex', '-1');
      target = form;
    }
    target.focus({ preventScroll: true });
  }

  function describeAutoUpdate(form) {
    const description = form.querySelector(DESCRIPTION_SELECTOR);
    if (!description) {
      return;
    }
    // Text fields are submitted with a button, so they don't need this.
    form.querySelectorAll('select:not(.select2-hidden-accessible), .select2-selection, input[type="radio"], [data-dropdown-filter] summary').forEach((control) => {
      const describedBy = (control.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
      if (!describedBy.includes(description.id)) {
        describedBy.push(description.id);
        control.setAttribute('aria-describedby', describedBy.join(' '));
      }
    });
  }

  function init(form) {
    form.addEventListener('focusin', (event) => {
      remember(event.target, form);
      if (event.target.dataset.drupalSelector !== drupalSettings.bef_autosubmit_triggered_selector) {
        forgetTriggeredFilter();
      }
    });
    // Focus moved somewhere else on the page, so it must not be moved back
    // when the form is replaced later.
    form.addEventListener('focusout', (event) => {
      if (event.relatedTarget && !form.contains(event.relatedTarget)) {
        forget(form);
      }
    });

    // Wait for the other behaviors to finish updating the new form, as they
    // can hide controls and move focus themselves. Some of them do it in
    // jQuery ready callbacks, which run in a timeout of their own.
    setTimeout(() => setTimeout(() => {
      describeAutoUpdate(form);
      restore(form);
    }, 0), 0);
  }

  // Clicking outside the form moves focus elsewhere even when the clicked
  // element can't be focused.
  document.addEventListener('pointerdown', (event) => {
    // The options of the Select2 sort are rendered outside the form.
    if (event.target.closest('.select2-dropdown')) {
      return;
    }
    document.querySelectorAll(FORM_SELECTOR).forEach((form) => {
      if (!form.contains(event.target)) {
        forget(form);
      }
    });
  });

  Drupal.behaviors.helTpmSearchExposedFormFocus = {
    attach(context) {
      once('hel-tpm-search-exposed-form-focus', FORM_SELECTOR, context).forEach(init);
    },
  };
})(Drupal, drupalSettings, once);
