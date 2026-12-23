/**
 * @file
 * Lets Space select the highlighted option of the search sort dropdown.
 *
 * Select2 opens the dropdown with Space, but selects only with Enter, Tab or
 * Ctrl+Space. The sort has no search field, so Space isn't needed for typing.
 */
(function ($, Drupal, once) {
  'use strict';

  Drupal.behaviors.helTpmSearchSortSelect = {
    attach(context) {
      once('hel-tpm-search-sort-select', '.sort-wrapper', context).forEach((wrapper) => {
        // Listen in the capture phase to run before Select2's own handler.
        wrapper.addEventListener('keydown', (event) => {
          if (event.key !== ' ' || event.ctrlKey || event.altKey || event.metaKey) {
            return;
          }
          const select2 = $('select[name="sort_bef_combine"]', wrapper).data('select2');
          // Select2 opens a closed dropdown with Space itself.
          if (!select2 || !select2.isOpen()) {
            return;
          }
          event.preventDefault();
          event.stopPropagation();
          select2.trigger('results:select', {});
        }, true);
      });
    },
  };
})(jQuery, Drupal, once);
