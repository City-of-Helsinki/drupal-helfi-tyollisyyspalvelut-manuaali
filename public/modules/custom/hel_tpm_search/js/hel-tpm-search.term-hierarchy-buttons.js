(function ($, Drupal, once) {
  Drupal.behaviors.helTpmSearchTermHierarchyButtons = {
    attach: function (context) {
      // Each filter handles only its own buttons and hidden select. The
      // server renders the selected state, the JS updates it on click.
      once('term-hierarchy-buttons', '.term-hierarchy-buttons', context).forEach(function (wrapper) {
        let buttonWrapper = $(wrapper);
        let form = buttonWrapper.closest('form');
        let parentField = form.find('select[name="' + buttonWrapper.attr('parent_field') + '"]');

        $(window).on('load', function () {
          initialize(parentField);
        });

        $('.hierarchy-select-button', buttonWrapper).click(function () {
          handleButtonClick(this, parentField);
        });

        /**
         * Shows the selected values and submits the form once on page load.
         *
         * @param {jQuery} parentField - The hidden select of the filter.
         * @return {void} Returns nothing.
         */
        function initialize(parentField) {
          let initialValues = parentField.val();

          if (!initialValues || initialValues.length <= 0) {
            return;
          }
          toggleHighlight(initialValues);
          toggleButtonGroups(initialValues);

          once('initializeForm', form).forEach(function () {
            form.find('.form-submit').click();
          });
        }

        /**
         * Selects or deselects the clicked term and submits the form.
         *
         * @param {HTMLElement} button The button element that was clicked.
         * @param {jQuery} parentField The hidden select of the filter.
         * @return {void} This function does not return a value.
         */
        function handleButtonClick(button, parentField) {
          let tid = $(button).attr('data-term-id');
          let parentTid = $(button).attr('data-parent-tid');
          let values = [tid];
          let parentFieldValue = parentField.val();

          if (parentTid) {
            values.push(parentTid);
          }

          // Clicking a selected term deselects it (and its children).
          if ($.inArray(tid, parentFieldValue) !== -1) {
            if (parentTid === undefined) {
              values = [];
            }
            else {
              values = [parentTid];
            }
          }

          toggleHighlight(values);
          toggleButtonGroups(values);
          parentField.val(values);

          form.find('.form-submit').click();
        }

        /**
         * Highlights the buttons of the given terms.
         *
         * @param {Array} values - The term IDs to highlight.
         * @return {void} This function does not return a value.
         */
        function toggleHighlight(values) {
          $('.hierarchy-select-button', buttonWrapper)
            .removeClass('highlight')
            .attr('aria-pressed', 'false');

          values.forEach(function (value) {
            $('[data-term-id="' + value + '"]', buttonWrapper)
              .addClass('highlight')
              .attr('aria-pressed', 'true');
          });
        }

        /**
         * Shows the child term groups of the given terms.
         *
         * @param {Array} values - The term IDs whose child groups to show.
         * @return {void} This function does not return a value.
         */
        function toggleButtonGroups(values) {
          $('.term-hierarchy-child-group', buttonWrapper).addClass('hidden');
          values.forEach(function (value) {
            $('[data-group-parent-tid="' + value + '"]', buttonWrapper).removeClass('hidden');
          });
        }
      });
    },
  };
})(jQuery, Drupal, once);
