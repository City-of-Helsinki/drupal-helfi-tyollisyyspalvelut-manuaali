<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search_autosuggest_test\Controller;

use Drupal\Component\Utility\Html;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Returns fixed autocomplete suggestions in the search_api_autocomplete format.
 *
 * Like the real controller, "label" is rendered (escaped) markup, and "value"
 * of a URL suggestion is that markup with the tags stripped, so it is still
 * HTML-escaped.
 *
 * @see \Drupal\search_api_autocomplete\Controller\AutocompleteController::autocomplete()
 */
final class StubAutocompleteController {

  /**
   * A service title with characters that HTML escaping changes.
   */
  public const SPECIAL_TITLE = 'Kela & "Co" \'x\'';

  /**
   * A service title that runs script if inserted as HTML.
   */
  public const XSS_TITLE = '<img src="x" class="hel-xss" onerror="window.helXss = 1">';

  /**
   * Returns the suggestions for the search keys.
   *
   * The keys "slow" respond after two seconds, so that a newer request can
   * overtake them.
   */
  public function suggestions(Request $request): JsonResponse {
    $keys = (string) $request->query->get('q', '');
    if ($keys === '') {
      return new JsonResponse([]);
    }
    if ($keys === 'slow') {
      sleep(2);
    }

    $suggestion = $keys . ' suggestion';
    $matches = [
      [
        'value' => $suggestion,
        // Twig debug comments end up in rendered labels on development sites.
        'label' => '<!-- THEME DEBUG --><span class="stub-label">' . Html::escape($suggestion) . '</span>',
      ],
    ];
    foreach (['/stub/special' => self::SPECIAL_TITLE, '/stub/xss' => self::XSS_TITLE] as $url => $title) {
      $label = '<div class="search-api-autocomplete-suggestion">' . Html::escape($title) . '</div>';
      $matches[] = [
        'value' => trim(strip_tags($label)),
        'url' => $url,
        'label' => $label,
      ];
    }
    return new JsonResponse($matches);
  }

}
