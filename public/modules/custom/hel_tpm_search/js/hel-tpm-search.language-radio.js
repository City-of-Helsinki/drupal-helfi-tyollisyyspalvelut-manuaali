(function ($, Drupal, once) {
  Drupal.behaviors.hel_tpm_search_language_radio = {
    attach: function (context) {
      // Select the language with Enter through the radio's change event, which
      // submits the exposed form with AJAX. Without this, Enter on a radio
      // submits the form natively and reloads the page. The browser handles
      // Space and the arrow keys.
      $(once('hel-tpm-search-language-radio', '.langcode-filter-wrapper', context))
        .on('keydown', 'input[type="radio"]', function (e) {
          if (e.key !== 'Enter') {
            return;
          }
          e.preventDefault();
          if (!this.checked) {
            this.click();
          }
        });
    }
  };
})(jQuery, Drupal, once);
