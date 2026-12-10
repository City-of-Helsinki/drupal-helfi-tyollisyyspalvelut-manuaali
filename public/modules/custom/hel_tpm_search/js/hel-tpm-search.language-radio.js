(function ($, Drupal, once) {
  Drupal.behaviors.hel_tpm_search_language_radio = {
    attach: function (context) {
      // Select the language with the keyboard through the radio's change
      // event, which submits the exposed form with AJAX. Without this, Enter
      // on a radio submits the form natively and reloads the page.
      $(once('hel-tpm-search-language-radio', '.langcode-filter-wrapper', context))
        .on('keydown', 'input[type="radio"], label.option', function (e) {
          const isLabel = this.tagName === 'LABEL';
          // The theme makes the labels focusable, so they handle Space too.
          if (e.key !== 'Enter' && !(isLabel && e.key === ' ')) {
            return;
          }
          e.preventDefault();
          const radio = isLabel ? document.getElementById(this.htmlFor) : this;
          if (radio && !radio.checked) {
            radio.click();
          }
        });
    }
  };
})(jQuery, Drupal, once);
