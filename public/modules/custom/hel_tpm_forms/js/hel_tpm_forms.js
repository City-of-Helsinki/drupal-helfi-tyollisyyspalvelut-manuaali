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
   * Path of the endpoint that returns a location's accessibility information.
   *
   * See hel_tpm_forms.routing.yml.
   */
  const LOCATION_ACCESSIBILITY_PATH = 'hel-tpm-forms/location-accessibility/';

  /**
   * Attribute that hides the server-rendered display until it is checked.
   */
  const PENDING_ATTRIBUTE = 'data-location-accessibility-pending';

  /**
   * Matches the node id in an autocomplete value, e.g. "(123)".
   *
   * Same as EntityAutocomplete::extractEntityIdFromAutocompleteInput(). Not
   * anchored to the end: labels with a comma are wrapped in double quotes
   * (Tags::encode()), e.g. "Address 1, 00100 Helsinki (123)" with the quotes.
   * The greedy ".+" makes it match the last parenthesis in the value.
   */
  const LOCATION_ID_PATTERN = /.+\s\((\d+)\)/;

  /**
   * Shows the selected location's accessibility information.
   *
   * The display is under the service location field on the service edit form.
   * On page load the server renders it for the saved location. The browser
   * may restore a different value to the field on reload, so the display is
   * hidden by CSS until the value has been checked here.
   */
  Drupal.behaviors.helTpmLocationAccessibility = {
    attach(context) {
      const inputs = once(
        'hel-tpm-location-accessibility',
        'input[data-location-accessibility-wrapper]',
        context
      );
      inputs.forEach(initLocationAccessibilityDisplay);
    }
  };

  /**
   * Keeps the accessibility display in sync with the location field.
   *
   * @param {HTMLInputElement} input
   *   The location autocomplete input.
   */
  function initLocationAccessibilityDisplay(input) {
    const wrapper = document.getElementById(input.dataset.locationAccessibilityWrapper);
    if (wrapper === null) {
      return;
    }

    // The server rendered the display for the field's default value.
    let requestedLocationId = getLocationId(input.defaultValue);

    function isStillSelected(locationId) {
      return requestedLocationId === locationId;
    }

    function updateDisplay() {
      const locationId = getLocationId(input.value);

      // Selecting a suggestion fires "autocompleteclose", and leaving the
      // field afterwards fires "change" for the same location.
      if (locationId === requestedLocationId) {
        wrapper.removeAttribute(PENDING_ATTRIBUTE);
        return;
      }
      requestedLocationId = locationId;

      if (locationId === null) {
        setDisplayContent(wrapper, '');
        return;
      }
      loadLocationAccessibility(wrapper, locationId, isStillSelected);
    }

    $(input).on('autocompleteclose change', updateDisplay);
    updateDisplay();
  }

  /**
   * Returns the location node id from the autocomplete field value.
   *
   * @param {string} value
   *   The field value, e.g. "Library (123)" or, for a label with a comma,
   *   "\"Address 1, 00100 Helsinki (123)\"".
   *
   * @return {string|null}
   *   The node id, or null if the value doesn't reference a node.
   */
  function getLocationId(value) {
    const match = value.match(LOCATION_ID_PATTERN);
    if (match === null) {
      return null;
    }
    return match[1];
  }

  /**
   * Replaces the content of the display and makes it visible.
   *
   * @param {HTMLElement} wrapper
   *   The display wrapper.
   * @param {string} markup
   *   The new content, from one of the Drupal.theme functions below.
   */
  function setDisplayContent(wrapper, markup) {
    wrapper.innerHTML = markup;
    wrapper.removeAttribute(PENDING_ATTRIBUTE);
  }

  /**
   * Loads the accessibility information of a location into the display.
   *
   * @param {HTMLElement} wrapper
   *   The display wrapper.
   * @param {string} locationId
   *   The location node id.
   * @param {function(string): boolean} isStillSelected
   *   Tells whether the location is still selected when its response arrives.
   */
  function loadLocationAccessibility(wrapper, locationId, isStillSelected) {
    // The previous location's information is outdated while loading.
    setDisplayContent(wrapper, Drupal.theme('helTpmLocationAccessibilityLoading'));

    const ajax = Drupal.ajax({
      url: Drupal.url(LOCATION_ACCESSIBILITY_PATH + locationId),
      httpMethod: 'GET',
      wrapper: wrapper.id,
      // The loading message above is shown instead of core's throbber.
      progress: {
        type: 'none',
      },
    });

    // Another location may have been selected while this one was loading:
    // then this response is outdated and must not replace the display.
    ajax.success = function (response, status) {
      forgetAjaxInstance(ajax);
      if (!isStillSelected(locationId)) {
        return;
      }
      return Drupal.Ajax.prototype.success.call(this, response, status);
    };

    ajax.error = function () {
      forgetAjaxInstance(ajax);
      if (!isStillSelected(locationId)) {
        return;
      }
      setDisplayContent(wrapper, Drupal.theme('helTpmLocationAccessibilityError'));
    };

    ajax.execute();
  }

  /**
   * Removes a finished one-off AJAX instance from Drupal.ajax.instances.
   *
   * @param {Drupal.Ajax} ajax
   *   The AJAX instance.
   */
  function forgetAjaxInstance(ajax) {
    Drupal.ajax.instances[ajax.instanceIndex] = null;
  }

  /**
   * Themes the location accessibility loading message.
   *
   * Uses the same .location-accessibility and .infobox classes as the loaded
   * display (node--service-location--location-accessibility.html.twig), so
   * the box looks the same and only its content changes when loaded. The
   * wrapper has aria-live="polite", so the message is announced from there.
   *
   * @return {string}
   *   The HTML markup.
   */
  Drupal.theme.helTpmLocationAccessibilityLoading = function () {
    const text = Drupal.checkPlain(Drupal.t('Loading location information…'));
    return `
      <div class="location-accessibility">
        <div class="infobox hel-tpm-location-accessibility__loading-box">
          <span class="hel-tpm-location-accessibility__spinner" aria-hidden="true"></span>
          <span>${text}</span>
        </div>
      </div>`;
  };

  /**
   * Themes the message shown when the location information can't be loaded.
   *
   * @return {string}
   *   The HTML markup.
   */
  Drupal.theme.helTpmLocationAccessibilityError = function () {
    const text = Drupal.checkPlain(Drupal.t('The location information could not be loaded.'));
    return `
      <div class="location-accessibility">
        <div class="infobox">
          <p>${text}</p>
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
