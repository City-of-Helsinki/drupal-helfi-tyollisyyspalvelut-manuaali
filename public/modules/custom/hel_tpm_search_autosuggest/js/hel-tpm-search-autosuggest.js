(function ($, Drupal, drupalSettings, once) {

  const resultCount = 5;
  const minLength = 3;
  const storageKey = 'hel_search_history';
  const wrapperSelector = '.search-autocomplete-wrapper';
  const inputSelector = 'input[name="search_api_fulltext"]';
  const dropdownSelector = '.search-dropdown-wrapper';
  const historySelector = '.search-history-wrapper';
  const autocompleteSelector = '.hel-search-autocomplete';

  const beforeSend = Drupal.Ajax.prototype.beforeSend;

  /**
   * Stores the searched term in the history before a views AJAX request.
   *
   * Views exposed form submits do not carry the form values in extraData, so
   * fall back to reading the value from the submitted form.
   *
   * @param {XMLHttpRequest} xmlhttprequest
   *   The XMLHttpRequest (jqXHR) object used for the Ajax request.
   * @param {Object} options
   *   A plain object containing settings for the Ajax request.
   *
   * @return {*}
   *   Whatever the original beforeSend returns.
   */
  Drupal.Ajax.prototype.beforeSend = function (xmlhttprequest, options) {
    const result = beforeSend.call(this, xmlhttprequest, options);
    const extraData = options.extraData || {};
    if (extraData.view_name === 'solr_service_search') {
      let term = extraData.search_api_fulltext;
      if (typeof term !== 'string' && this.$form) {
        term = this.$form.find(inputSelector).val();
      }
      Drupal.behaviors.hel_tpm_search_autocomplete.appendSearchHistory(term);
    }
    return result;
  };

  /**
   * Decodes HTML entities into plain text without executing any markup.
   *
   * @param {string} html
   *   HTML-escaped text.
   *
   * @return {string}
   *   Decoded plain text.
   */
  function decodeEntities(html) {
    return new DOMParser().parseFromString(html, 'text/html').documentElement.textContent;
  }

  /**
   * Builds a keyboard operable word suggestion element.
   *
   * @param {string} value
   *   Search term the suggestion submits.
   *
   * @return {jQuery}
   *   The suggestion element.
   */
  function wordSuggestion(value) {
    return $('<span class="suggestion-item word-suggestion" tabindex="0" role="button"></span>')
      .attr('value', value);
  }

  Drupal.behaviors.hel_tpm_search_autocomplete = {

    getSearchHistory: function () {
      let history = null;
      try {
        history = JSON.parse(window.localStorage.getItem(storageKey));
      }
      catch (e) {
        // Storage is unavailable or the stored value is corrupt.
        return [];
      }
      if (!Array.isArray(history)) {
        return [];
      }
      return history.filter(function (item) {
        return typeof item === 'string' && item.length > 0;
      });
    },

    setSearchHistory: function (value) {
      try {
        window.localStorage.setItem(storageKey, JSON.stringify(value));
      }
      catch (e) {
        // Storage is unavailable or full; history is a convenience only.
      }
    },

    appendSearchHistory: function (value) {
      if (typeof value !== 'string') {
        return;
      }
      value = value.trim();
      if (value.length <= 0) {
        return;
      }
      const searchHistory = this.getSearchHistory();
      if (searchHistory.indexOf(value) > -1) {
        return;
      }
      searchHistory.unshift(value);
      this.setSearchHistory(searchHistory.slice(0, resultCount));
    },

    buildSearchHistory: function ($wrapper) {
      const items = this.getSearchHistory().map(function (value) {
        return wordSuggestion(value).text(value);
      });
      $wrapper.find('.search-history .item-list').empty().append(items);
    },

    buildSuggestions: function ($wrapper, data) {
      const services = [];
      const suggestions = [];
      (Array.isArray(data) ? data : []).forEach(function (item) {
        if (!item || typeof item.value !== 'string') {
          return;
        }
        if (item.url) {
          // The value is generated from rendered (escaped) markup, decode it
          // so it is not double-escaped when inserted as text.
          const link = $('<a></a>').attr('href', item.url).text(decodeEntities(item.value));
          services.push($('<span class="suggestion-item"></span>').append(link));
        }
        else {
          // The label is markup rendered and escaped by Drupal on the server.
          const label = String(item.label || '').replace(/<!--[\s\S]*?-->/g, '');
          suggestions.push(wordSuggestion(item.value).html(label));
        }
      });
      $wrapper.find('.service-list .item-list').empty().append(services);
      $wrapper.find('.suggestions .item-list').empty().append(suggestions);
    },

    clearSuggestions: function ($wrapper) {
      $wrapper.find('.service-list .item-list, .suggestions .item-list').empty();
    },

    showAutocomplete: function ($wrapper, term) {
      const showSuggestions = term.length >= minLength;
      $wrapper.find(historySelector).toggle(!showSuggestions);
      $wrapper.find(autocompleteSelector).toggle(showSuggestions);
      $wrapper.find(dropdownSelector).show();
    },

    hideAutocomplete: function ($wrapper) {
      $wrapper.find(dropdownSelector).hide();
      $wrapper.find(inputSelector).removeClass('autocomplete-open');
    },

    submitSelection: function ($wrapper, value) {
      const $form = $wrapper.closest('form');
      $form.find(inputSelector).val(value);
      $form.find('[id^="edit-submit-"]').first().trigger('click');
    },

    fetchSuggestions: function ($wrapper, term) {
      const self = this;
      const previous = $wrapper.data('helTpmSearchXhr');
      if (previous) {
        previous.abort();
      }
      const xhr = $.ajax({
        dataType: 'json',
        url: drupalSettings.path.baseUrl + drupalSettings.path.pathPrefix + 'search_api_autocomplete/solr_service_search',
        data: {q: term},
        success: function (data) {
          // Ignore responses for a term the user has already changed.
          if ($wrapper.find(inputSelector).val() !== term) {
            return;
          }
          self.buildSuggestions($wrapper, data);
        },
        complete: function () {
          if ($wrapper.data('helTpmSearchXhr') === xhr) {
            $wrapper.removeData('helTpmSearchXhr');
          }
        }
      });
      $wrapper.data('helTpmSearchXhr', xhr);
    },

    createAutocomplete: function ($wrapper) {
      const term = $wrapper.find(inputSelector).val() || '';
      this.buildSearchHistory($wrapper);
      this.showAutocomplete($wrapper, term);
      if (term.length >= minLength) {
        this.fetchSuggestions($wrapper, term);
      }
      else if (term.length === 0) {
        this.clearSuggestions($wrapper);
      }
    },

    attach: function (context) {
      const self = this;
      once('hel-tpm-search-autocomplete', wrapperSelector, context).forEach(function (wrapper) {
        const $wrapper = $(wrapper);
        const debouncedCreate = Drupal.debounce(function () {
          self.createAutocomplete($wrapper);
        }, 200);

        const $input = $wrapper.find(inputSelector);
        // Set while Escape moves focus back to the input, so that the focus
        // doesn't reopen the dropdown it just closed.
        let suppressOpen = false;

        $input
          .on('focus click', function () {
            if (suppressOpen) {
              suppressOpen = false;
              return;
            }
            // Don't recreate autocomplete element if it is already open.
            if ($input.hasClass('autocomplete-open')) {
              return;
            }
            $input.addClass('autocomplete-open');
            self.createAutocomplete($wrapper);
          })
          .on('keyup', function (event) {
            if (event.key === 'Escape' || event.key === 'Tab') {
              return;
            }
            $(this).addClass('autocomplete-open');
            debouncedCreate();
          });

        $wrapper
          .on('keydown', function (event) {
            if (event.key === 'Escape') {
              self.hideAutocomplete($wrapper);
              if (document.activeElement !== $input[0]) {
                suppressOpen = true;
                $input[0].focus();
                suppressOpen = false;
              }
            }
          })
          .on('mousedown', '.word-suggestion', function (event) {
            event.stopPropagation();
          })
          .on('click', '.word-suggestion', function () {
            self.submitSelection($wrapper, $(this).attr('value'));
          })
          .on('keydown', '.word-suggestion', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
              event.preventDefault();
              self.submitSelection($wrapper, $(this).attr('value'));
            }
          });
      });

      // Close open dropdowns on clicks or focus moves outside of them.
      once('hel-tpm-search-autocomplete-document', 'html', context).forEach(function () {
        $(document).on('click keyup', function (event) {
          $(wrapperSelector).each(function () {
            if (!this.contains(event.target)) {
              self.hideAutocomplete($(this));
            }
          });
        });
      });
    }
  };

})(jQuery, Drupal, drupalSettings, once);
