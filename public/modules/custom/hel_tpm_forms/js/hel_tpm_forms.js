(function ($, Drupal, drupalSettings, once) {
  Drupal.behaviors.hel_tpm_forms = {
    attach: function (context, settings) {
      addError();
      toggleAgeRange();
      handleSelectedStatement();
      handleSelectedObligatoryness();

      // hide age range on the first a page of service entity form.
      function toggleAgeRange() {
        let ageGroupRadio = '.field--name-field-age-groups .form-item .form-checkbox';
        toggleAgeField(ageGroupRadio);

        //handle age accordion
        $(ageGroupRadio).click(function() {
          toggleAgeField(this);
        });
      }

      /**
       * Toggle field age element.
       *
       * @param elem
       */
      function toggleAgeField(elem) {
        let ageField = '.field--name-field-age';
        if ($(elem).is(':checked')) {
          $(ageField).hide();
        }
        else {
          $(ageField).show();
        }
      }

      /**
       * Highlights step buttons whose tab contains validation errors.
       *
       * Uses data-step-index set by the pagination script, as tab and button
       * positions differ when a disabled step has no tab.
       */
      function addError() {
        const steps = document.querySelectorAll('.step');

        document.querySelectorAll('.tab.field-group-html-element').forEach(function (tab) {
          const index = Number(tab.dataset.stepIndex);
          if (!Number.isInteger(index) || !steps[index]) {
            return;
          }

          const step = steps[index];
          const hasError = tab.querySelector('.error, [aria-invalid="true"]') !== null;
          step.classList.toggle('highlight-error', hasError);
        });
      }


      // handle checkbox select color changed
      // input selected -> parent gets "selected" class
      // when unselected -> "selected" class removed
      function handleSelectedStatement() {
        let statementRadio = '.field--name-field-statements .form-item--radio-button .form-radio';
        let statementItem = $(statementRadio).parent();

        if ($(statementRadio).is(":checked") === true) {
          $(statementItem).addClass('selected');
        }

        $(statementRadio).parent().click(function () {
          if ($(this).children('.form-radio').is(":checked") === true) {
            $(this).addClass('selected');
            $(this).siblings('.form-item--radio-button').removeClass('selected');
          }
        });
      }

      // handle checkbox select color changed
      // input selected -> parent gets "selected" class
      // when unselected -> "selected" class removed
      function handleSelectedObligatoryness() {
        let obligatorynessRadio = '.field--name-field-obligatoryness .form-item--radio-button .form-radio';
        let obligatorynessItem = $(obligatorynessRadio).parent();

        if ($(obligatorynessRadio).is(":checked") === true) {
          $(obligatorynessItem).addClass('selected');
        }

        $(obligatorynessRadio).parent().click(function () {
          if ($(this).children('.form-radio').is(":checked") === true) {
            $(this).addClass('selected');
            $(this).siblings('.form-item--radio-button').removeClass('selected');
          }
        });
      }
    }
  }

  /**
   * Re-syncs the location accessibility display after browser form restore.
   *
   * On reload the server renders the display from the saved location, but the
   * browser may restore a different (or emptied) input value. The display is
   * hidden by CSS (data-location-accessibility-pending) until checked here:
   * - input unchanged: reveal the display;
   * - input emptied: clear the display;
   * - input changed: trigger "change" so the AJAX callback replaces the
   *   display (the replacement is not pending, so it shows).
   */
  Drupal.behaviors.helTpmLocationAccessibilitySync = {
    attach(context) {
      const inputs = once(
        'hel-tpm-location-accessibility-sync',
        'input[data-location-accessibility-wrapper]',
        context
      );
      if (!inputs.length) {
        return;
      }
      // Defer until all behaviors (incl. Drupal.ajax bindings) are attached.
      setTimeout(function () {
        inputs.forEach(function (input) {
          const wrapper = document.getElementById(input.dataset.locationAccessibilityWrapper);
          if (!wrapper) {
            return;
          }
          skipUnchangedLocationRequests(input);
          if (input.value === input.defaultValue) {
            wrapper.removeAttribute('data-location-accessibility-pending');
          }
          else if (input.value.trim() === '') {
            wrapper.replaceChildren();
            wrapper.removeAttribute('data-location-accessibility-pending');
          }
          else {
            $(input).trigger('change');
          }
        });
      }, 0);
    }
  };

  /**
   * Skips the location AJAX request when the value was already fetched.
   *
   * Selecting an autocomplete suggestion fires "autocompleteclose" and, when
   * the field is left, "change" for the same value. Without this the slow
   * request would run twice.
   *
   * @param {HTMLInputElement} input
   *   The location autocomplete input.
   */
  function skipUnchangedLocationRequests(input) {
    const ajax = findAjaxInstance(input);
    if (ajax === null) {
      return;
    }

    // The server rendered the display for the input's default value.
    let lastRequestedValue = input.defaultValue;
    const originalEventResponse = ajax.eventResponse;

    ajax.eventResponse = function (element, event) {
      if (input.value === lastRequestedValue) {
        return;
      }
      lastRequestedValue = input.value;
      return originalEventResponse.call(this, element, event);
    };
  }

  /**
   * Finds the Drupal AJAX instance bound to the given element.
   *
   * @param {HTMLElement} element
   *   The element the #ajax settings are attached to.
   *
   * @return {Drupal.Ajax|null}
   *   The AJAX instance, or null if there is none.
   */
  function findAjaxInstance(element) {
    if (!Array.isArray(Drupal.ajax.instances)) {
      return null;
    }
    const instance = Drupal.ajax.instances.find(function (ajaxInstance) {
      return ajaxInstance !== null && ajaxInstance.element === element;
    });
    if (instance === undefined) {
      return null;
    }
    return instance;
  }

  /**
   * Shows a loading message in the location accessibility display.
   *
   * Core calls this for the #ajax 'progress' type "locationAccessibility"
   * (core builds the method name with only the first letter in upper case).
   * Core removes the loading message when the request ends, and on success
   * the whole display is replaced with the loaded content.
   */
  Drupal.Ajax.prototype.setProgressIndicatorLocationaccessibility = function () {
    if (!this.wrapper) {
      return;
    }
    const wrapper = document.querySelector(this.wrapper);
    if (wrapper === null) {
      return;
    }

    const loadingMarkup = Drupal.theme('helTpmLocationAccessibilityLoading', this.progress.message);
    this.progress.element = $(loadingMarkup);

    // The previous location's information is stale while loading.
    wrapper.replaceChildren();
    wrapper.removeAttribute('data-location-accessibility-pending');
    wrapper.append(this.progress.element.get(0));
  };

  /**
   * Themes the location accessibility loading message.
   *
   * Uses the same .location-accessibility and .infobox classes as the loaded
   * display (node--service-location--location-accessibility.html.twig), so
   * the box looks the same and only its content changes when loaded. The
   * wrapper has aria-live="polite", so the message is announced from there.
   *
   * @param {string} message
   *   The message to show.
   *
   * @return {string}
   *   The HTML markup.
   */
  Drupal.theme.helTpmLocationAccessibilityLoading = function (message) {
    const text = Drupal.checkPlain(message);
    return `
      <div class="location-accessibility">
        <div class="infobox hel-tpm-location-accessibility__loading-box">
          <span class="hel-tpm-location-accessibility__spinner" aria-hidden="true"></span>
          <span>${text}</span>
        </div>
      </div>`;
  };

  /**
   * Name of the "Add service time and location" paragraph button.
   */
  const ADD_SERVICE_TIME_BUTTON_NAME = 'field_service_time_and_location_service_time_and_place_add_more';

  /**
   * Delay before scrolling, so the AJAX commands and core's refocus are done.
   */
  const SCROLL_TO_NEW_ROW_DELAY_MS = 1000;

  /**
   * Returns the name of the form element that triggered an AJAX request.
   *
   * @param {object} ajaxSettings
   *   The jQuery AJAX settings of the request.
   *
   * @return {string}
   *   The element name, or an empty string for non-form requests.
   */
  function getTriggeringElementName(ajaxSettings) {
    if (!ajaxSettings || !ajaxSettings.extraData) {
      return '';
    }
    const name = ajaxSettings.extraData._triggering_element_name;
    if (typeof name !== 'string') {
      return '';
    }
    return name;
  }

  /**
   * Finds the first visible fillable field in a row.
   *
   * Fields hidden with #states (e.g. the location before a channel is chosen)
   * have no position on the page: scrolling to one scrolls to the top.
   *
   * @param {jQuery} $row
   *   The row to search.
   *
   * @return {HTMLElement|null}
   *   The field, or null if the row has no visible fields.
   */
  function findFirstVisibleField($row) {
    const $fields = $row.find('input, select, textarea').not('[type="hidden"], [type="submit"], [type="button"]');
    const $visibleFields = $fields.filter(':visible');
    if ($visibleFields.length === 0) {
      return null;
    }
    return $visibleFields.get(0);
  }

  /**
   * Focuses the newly added service time and location row and scrolls to it.
   */
  function scrollToNewServiceTimeRow() {
    const $newRow = $('.field-service-time-and-location-values > tbody > .table__row').last();
    const rowWasAdded = $newRow.find('.ajax-new-content').length > 0;
    if (!rowWasAdded) {
      return;
    }

    const firstField = findFirstVisibleField($newRow);
    if (firstField !== null) {
      firstField.focus({ preventScroll: true });
      firstField.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
    else {
      $newRow.get(0).scrollIntoView({ block: 'start', behavior: 'smooth' });
    }
  }

  /**
   * Brings a newly added service time and location row into view.
   */
  Drupal.behaviors.serviceTimeParagraphScroll = {
    attach() {
      // Bind only once: behaviors are re-attached after every AJAX request.
      const isFirstAttach = once('service-time-paragraph-scroll', 'html').length > 0;
      if (!isFirstAttach) {
        return;
      }

      $(document).on('ajaxComplete', function (event, xhr, ajaxSettings) {
        const triggeringElementName = getTriggeringElementName(ajaxSettings);
        if (!triggeringElementName.includes(ADD_SERVICE_TIME_BUTTON_NAME)) {
          return;
        }
        setTimeout(scrollToNewServiceTimeRow, SCROLL_TO_NEW_ROW_DELAY_MS);
      });
    }
  };


})(jQuery, Drupal, drupalSettings, once );
