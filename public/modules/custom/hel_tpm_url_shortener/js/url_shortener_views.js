(function ($, Drupal, once) {

  /**
   * Displays a popup with a provided message, attaching it to the given form.
   *
   * @param {string} message - The message to display in the popup.
   * @param {jQuery} form - The form element associated with the popup.
   * @return {void} This function does not return a value.
   */
  function showPopup (message, form) {
    let clipBoardStatus = $(form).find('.clipboard-status');
    let popupTitle = $('.popup-title', clipBoardStatus);
    clipBoardStatus.css('display', 'block');
    // Clear first, so a repeated message is announced again.
    popupTitle.text('');
    popupTitle.text(message);
    clipBoardStatus.fadeTo(300, 1, function() {});
    clipBoardStatus.delay(3000).fadeOut(300, function() {});
  }

  /**
   * Displays a short URL in the given form and toggles its visibility.
   *
   * @param {string} shortUrl The short URL to be displayed.
   * @param {HTMLElement} form The form element in which the short URL should be shown.
   * @return {void}
   */
  function showShortUrl(shortUrl, form) {
    let shortUrlWrapper = $(form).find('.short-link-result');
    let shortUrlElement = $(form).find('.short-link');
    let hideShortLink = $(form).find('.hide-short-link');
    let createLinkButton = $(form).find('.create-link');
    shortUrlElement.text(shortUrl);
    shortUrlWrapper.prop('hidden', false);
    hideShortLink.prop('hidden', false);
    Drupal.behaviors.url_shortener.hideCreateLink(createLinkButton);
    // Focus was on the copy button, which is now hidden.
    hideShortLink.trigger('focus');
  }

  /**
   * Copy link button on the search page.
   *
   * The url_shortener behavior resets the controls and handles the hide
   * button. This behavior only handles the search page copy button, which
   * creates the link with its own request instead of a Drupal AJAX form.
   */
  Drupal.behaviors.url_shortener_views = {
    attach: function (context) {
      // once() keeps re-attaches, such as after Views AJAX, from adding a
      // second click handler.
      once('url-shortener-views', '.hel-tpm-url-shortener-shorten-url-link-views .create-link', context).forEach(function (button) {
        $(button).on('click', function (event) {
          event.preventDefault();
          let form = $(this).closest('.shorten-link');
          let ajaxUrl = $(this).attr('data-ajax-url');
          // Read the path on click, so a search changed after page load is used.
          let currentPath = window.location.pathname + window.location.search;
          // The endpoint requires POST with a CSRF token.
          $.get(Drupal.url('session/token')).then(function (token) {
            return $.ajax({
              'url': ajaxUrl,
              'type': 'POST',
              'headers': {'X-CSRF-Token': token},
              'data': {
                current_path: currentPath
              }
            });
          }).then(
            function (data) {
              let link = data.data;
              navigator.clipboard
                .writeText(link)
                .then(() => {
                  // On success mark the button and show a message.
                  $('.create-link', form).addClass('active');
                  showPopup(Drupal.t('Link copied.'), form);
                })
                .catch(() => {
                  showShortUrl(link, form);
                  showPopup(Drupal.t('Copying link failed'), form);
                });
            },
            function () {
              showPopup(Drupal.t('Copying link failed'), form);
            }
          );
        });
      });
    }
  };
})(jQuery, Drupal, once);
