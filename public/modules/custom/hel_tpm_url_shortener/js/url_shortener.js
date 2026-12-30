(function ($, Drupal, once) {
  Drupal.AjaxCommands.prototype.shortUrlCommand = function(ajax, data, status) {
    let form = ajax.$form;
    if (!data.shortUrl) {
      showPopup(Drupal.t('Copying link failed'), form);
      return false;
    }
    let copied = navigator.clipboard
      .writeText(data.shortUrl)
      .then(() => {
        // On success hide copy clipboard to button and create message.
        $('.create-link', form).addClass('active');
        showPopup(Drupal.t('Link copied.'), form);
      })
      .catch((e) => {
        showShortUrl(data.shortUrl, form);
        showPopup(Drupal.t('Copying link failed'), form);
      });
    return false;
  }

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
   * Drupal behavior for URL shortener functionality.
   *
   * This behavior is responsible for attaching functionality to shorten URLs
   * on specific elements or pages within a Drupal site. It ensures that the
   * defined behavior executes when the page loads or when new content is
   * loaded via AJAX.
   *
   * @namespace
   * @property {Object} attach - Method executed when this behavior is applied. This is typically invoked on page load or when content is added.
   * @property {HTMLElement} attach.context - The current context in which the behavior is executed, provided by Drupal's framework.
   * @property {Object} attach.settings - An object containing any settings or configuration needed for the behavior.
   */
  Drupal.behaviors.url_shortener = {
    attach: function (context, settings) {
      const behavior = this;
      // once() per control group, so a re-attach does not add a second click
      // handler. Elements are looked up inside each group, so several groups
      // on one page do not affect each other.
      once('url-shortener', '.shorten-link', context).forEach(function (wrapper) {
        let createLink = $('.create-link', wrapper);
        let hideShortLink = $('.hide-short-link', wrapper);
        let shortLinkResult = $('.short-link-result', wrapper);
        $('.current-path', wrapper).val(window.location.pathname + window.location.search);
        behavior.showCreateLink(createLink);
        behavior.hideShortLinkResult(shortLinkResult);

        hideShortLink.on('click', function () {
          behavior.hideShortLinkResult(shortLinkResult);
          behavior.showCreateLink(createLink);
          $(this).prop('hidden', true);
          // Focus was on this button, so move it to the copy button.
          createLink.trigger('focus');
        });
      });
    },

    showCreateLink: function (createLink) {
      createLink.prop('hidden', false);
      createLink.removeClass('active');
      createLink.attr('disabled', false);
    },

    hideCreateLink: function (createLink) {
      createLink.removeClass('active');
      createLink.prop('hidden', true);
    },

    hideShortLinkResult: function (shortLinkResult) {
      shortLinkResult.prop('hidden', true);
      $('.short-link', shortLinkResult).text('');

    }
  }
})(jQuery, Drupal, once);
