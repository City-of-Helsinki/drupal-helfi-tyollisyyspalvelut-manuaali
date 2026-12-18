<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_forms\Kernel;

use Drupal\Core\Url;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\node\NodeInterface;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests the location accessibility AJAX endpoint.
 *
 * @group hel_tpm_forms
 * @coversDefaultClass \Drupal\hel_tpm_forms\Controller\LocationAccessibilityController
 */
final class LocationAccessibilityControllerTest extends EntityKernelTestBase {

  use ContentTypeCreationTrait;
  use NodeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'hel_tpm_forms',
    'address',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('node', ['node_access']);
    $this->installEntitySchema('node');
    // System config provides the date formats used when rendering nodes.
    $this->installConfig(['system', 'node', 'filter']);

    $this->createContentType(['type' => 'service']);
    $this->createContentType(['type' => 'service_location']);
    $this->createContentType(['type' => 'page']);

    // The service location title is generated from the address on save.
    FieldStorageConfig::create([
      'field_name' => 'field_address',
      'entity_type' => 'node',
      'type' => 'address',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_address',
      'entity_type' => 'node',
      'bundle' => 'service_location',
      'label' => 'Address',
    ])->save();

    // A service editor. Group permissions are covered by
    // \Drupal\Tests\hel_tpm_forms\Unit\ServiceEditorAccessCheckTest.
    $this->setUpCurrentUser([], ['access content', 'edit own service content']);
  }

  /**
   * Tests that a viewable location is returned as an AJAX "html" command.
   *
   * @covers ::content
   */
  public function testViewableLocation(): void {
    $location = $this->createNode([
      'type' => 'service_location',
      'field_address' => [
        'organization' => 'Test organization',
        'address_line1' => 'Test street 1',
        'postal_code' => '00100',
        'locality' => 'Helsinki',
        'country_code' => 'FI',
      ],
    ]);

    $response = $this->requestLocationAccessibility($location);
    $this->assertSame(Response::HTTP_OK, $response->getStatusCode());

    $commands = json_decode((string) $response->getContent(), TRUE);
    $insert_commands = array_values(array_filter($commands, static function (array $command): bool {
      return $command['command'] === 'insert';
    }));
    $this->assertCount(1, $insert_commands);

    $command = $insert_commands[0];
    $this->assertSame('html', $command['method']);
    // No selector: the content goes into the requesting display's wrapper.
    $this->assertNull($command['selector']);
    $this->assertStringContainsString('Test street 1', $command['data']);
  }

  /**
   * Tests that a location the user can't view is denied.
   *
   * @covers ::content
   */
  public function testUnpublishedLocationIsDenied(): void {
    $location = $this->createNode([
      'type' => 'service_location',
      'status' => NodeInterface::NOT_PUBLISHED,
    ]);

    $response = $this->requestLocationAccessibility($location);
    $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
  }

  /**
   * Tests that users who can't create or edit services are denied.
   *
   * @covers ::content
   */
  public function testUserWithoutServiceEditRightIsDenied(): void {
    $location = $this->createNode(['type' => 'service_location']);

    $viewer = $this->createUser(['access content']);
    $this->setCurrentUser($viewer);

    $response = $this->requestLocationAccessibility($location);
    $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
  }

  /**
   * Tests that nodes of other content types are not found.
   *
   * @covers ::content
   */
  public function testOtherContentTypeIsNotFound(): void {
    $page = $this->createNode(['type' => 'page']);

    $response = $this->requestLocationAccessibility($page);
    $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
  }

  /**
   * Requests the location accessibility endpoint like Drupal.ajax does.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The requested node.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response.
   */
  private function requestLocationAccessibility(NodeInterface $node): Response {
    $url = Url::fromRoute('hel_tpm_forms.location_accessibility', ['node' => $node->id()])
      ->setOption('query', [
        '_wrapper_format' => 'drupal_ajax',
        '_drupal_ajax' => '1',
      ])
      ->toString();

    $request = Request::create($url, 'GET');
    // Sent by jQuery for JSON requests. With the default "text/html" core
    // wraps the JSON in a <textarea> (for iframe file uploads).
    $request->headers->set('Accept', 'application/json');
    return $this->container->get('http_kernel')->handle($request);
  }

}
