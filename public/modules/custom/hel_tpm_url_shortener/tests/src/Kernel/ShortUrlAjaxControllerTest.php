<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\hel_tpm_url_shortener\Controller\ShortUrlAjaxController;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests the AJAX endpoint that creates short links.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortUrlAjaxControllerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'link',
    'path_alias',
    'redirect',
    'hel_tpm_url_shortener',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('shortenerredirect');
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Calls the controller with the given current_path query value.
   */
  private function callController(string $current_path): JsonResponse {
    $request = Request::create('/hel_tpm_url_shortener/ajax/url-shortener', 'POST', ['current_path' => $current_path]);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    return ShortUrlAjaxController::create($this->container)->createShortUrl();
  }

  /**
   * An accessible internal path returns its short link.
   */
  public function testAccessiblePathReturnsShortLink(): void {
    $response = $this->callController('/user/login?keys=test');

    $this->assertSame(200, $response->getStatusCode());
    $data = json_decode($response->getContent(), TRUE);
    $this->assertMatchesRegularExpression('#^https?://[^/]+/[A-Za-z0-9]{6}$#', $data['data']);
  }

  /**
   * Paths that cannot get a short link return 400 instead of crashing.
   */
  #[DataProvider('invalidPathProvider')]
  public function testInvalidPathReturnsBadRequest(string $current_path): void {
    $response = $this->callController($current_path);

    $this->assertSame(400, $response->getStatusCode());
    $this->assertSame([], json_decode($response->getContent(), TRUE));
  }

  /**
   * Provides paths that must not get a short link.
   */
  public static function invalidPathProvider(): array {
    return [
      'no leading slash' => ['user/login'],
      'external url' => ['https://example.com'],
      'protocol-relative url' => ['//example.com'],
      'unrouted path' => ['/no-such-page'],
      'inaccessible path' => ['/admin'],
    ];
  }

}
