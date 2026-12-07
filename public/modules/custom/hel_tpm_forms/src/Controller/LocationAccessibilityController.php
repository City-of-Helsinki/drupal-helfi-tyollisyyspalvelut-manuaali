<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_forms\Controller;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\hel_tpm_forms\LocationAccessibilityBuilder;
use Drupal\node\NodeInterface;

/**
 * Returns the accessibility information of a service location.
 *
 * Used on the service edit form when a location is selected. This is much
 * faster than an #ajax form callback, which would post and rebuild the whole
 * service form only to render one location.
 */
final class LocationAccessibilityController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private readonly LocationAccessibilityBuilder $locationAccessibilityBuilder,
  ) {}

  /**
   * Replaces the content of the requesting display with the location's.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The service location node.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The AJAX response.
   */
  public function content(NodeInterface $node): AjaxResponse {
    $content = $this->locationAccessibilityBuilder->build($node);

    // Without a selector the content goes into the "wrapper" of the
    // Drupal.ajax instance that made the request (see js/hel_tpm_forms.js).
    $response = new AjaxResponse();
    $response->addCommand(new HtmlCommand(NULL, $content));
    return $response;
  }

}
