/**
 * @file
 * Lets the newest filter change win over a filter request still running.
 *
 * Core ignores a new AJAX event while the same element still waits for its
 * response, so quick filter changes would show the results of the first one.
 * Requests sent from exposed filter forms abort the one still running
 * instead. Everything else is left to core, which this wraps, not replaces.
 *
 * Originally based on https://www.drupal.org/sandbox/holist/3156043.
 */
(function ($, Drupal, once) {
  'use strict';

  /**
   * The filter request still running, as {ajax, xhr}, or null.
   *
   * @type {?object}
   */
  let pending = null;

  /**
   * Tells whether the element belongs to an exposed filter form.
   *
   * @param {HTMLElement} element - The element that triggered the request.
   * @return {boolean} TRUE for elements of exposed filter forms.
   */
  function inFilters(element) {
    return $(element).closest('.views-exposed-form, .filter-ajax-watcher').length > 0;
  }

  /**
   * Aborts the pending filter request and undoes what it set up.
   *
   * Core cleans up in its success and error handlers, which an abort skips.
   *
   * @return {void} Returns nothing.
   */
  function abortPending() {
    const { ajax, xhr } = pending;
    pending = null;
    xhr.abort();

    ajax.ajaxing = false;
    if (ajax.progress.element) {
      $(ajax.progress.element).remove();
      ajax.progress.element = null;
    }
    if (ajax.progress.object) {
      ajax.progress.object.stopMonitoring();
    }
    $(ajax.element).prop('disabled', false);
  }

  /**
   * Wraps core's handlers once, when the page has a watched filter form.
   */
  Drupal.behaviors.filterAjaxWatcher = {
    attach: function (context) {
      if (!Drupal.Ajax || !once('filter-ajax-watcher', '.filter-ajax-watcher', context).length) {
        return;
      }
      if (!once('filter-ajax-watcher-wrap', 'html').length) {
        return;
      }

      const coreEventResponse = Drupal.Ajax.prototype.eventResponse;
      const coreBeforeSend = Drupal.Ajax.prototype.beforeSend;

      Drupal.Ajax.prototype.eventResponse = function (element, event) {
        if (pending && inFilters(element)) {
          abortPending();
        }
        return coreEventResponse.call(this, element, event);
      };

      Drupal.Ajax.prototype.beforeSend = function (xhr, options) {
        if (inFilters(this.element) && xhr && typeof xhr.abort === 'function') {
          const request = { ajax: this, xhr: xhr };
          pending = request;
          if (typeof xhr.always === 'function') {
            xhr.always(function () {
              if (pending === request) {
                pending = null;
              }
            });
          }
        }
        return coreBeforeSend.call(this, xhr, options);
      };
    },
  };
})(jQuery, Drupal, once);
