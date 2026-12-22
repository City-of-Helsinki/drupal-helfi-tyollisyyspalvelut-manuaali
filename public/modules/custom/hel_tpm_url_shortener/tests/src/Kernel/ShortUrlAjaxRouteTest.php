<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\Core\Access\CsrfRequestHeaderAccessCheck;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;

/**
 * Tests the access rules of the short link AJAX route.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortUrlAjaxRouteTest extends KernelTestBase {

  use UserCreationTrait;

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
   * The route path.
   */
  private const PATH = '/hel_tpm_url_shortener/ajax/url-shortener';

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
   * Builds a request that comes with a session cookie, like a browser's.
   */
  private function browserRequest(string $method, ?string $token = NULL): Request {
    $request = Request::create(self::PATH, $method, ['current_path' => '/user/login']);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $cookie_name = $this->container->get('session_configuration')->getOptions($request)['name'];
    $request->cookies->set($cookie_name, 'session-id');
    if ($token !== NULL) {
      $request->headers->set('X-CSRF-Token', $token);
    }
    $this->container->get('request_stack')->push($request);
    return $request;
  }

  /**
   * Checks route access the way the router does for a real request.
   */
  private function isAllowed(Request $request): bool {
    // Core's router listener does this at the start of every request.
    $this->container->get('router.request_context')->fromRequest($request);
    $request->attributes->add($this->container->get('router.no_access_checks')->matchRequest($request));
    return $this->container->get('access_manager')->checkRequest($request);
  }

  /**
   * GET is refused, so a link or image tag cannot create short links.
   */
  public function testGetIsNotAllowed(): void {
    $this->setUpCurrentUser();

    $this->expectException(MethodNotAllowedException::class);
    $this->isAllowed($this->browserRequest('GET'));
  }

  /**
   * A logged-in POST without a CSRF token is refused.
   */
  public function testPostWithoutTokenIsDenied(): void {
    $this->setUpCurrentUser();

    $this->assertFalse($this->isAllowed($this->browserRequest('POST')));
  }

  /**
   * A logged-in POST with a valid CSRF token is allowed.
   */
  public function testPostWithTokenIsAllowed(): void {
    $this->setUpCurrentUser();
    $token = $this->container->get('csrf_token')->get(CsrfRequestHeaderAccessCheck::TOKEN_KEY);

    $this->assertTrue($this->isAllowed($this->browserRequest('POST', $token)));
  }

  /**
   * Anonymous users are refused even with a valid token.
   */
  public function testAnonymousIsDenied(): void {
    $token = $this->container->get('csrf_token')->get(CsrfRequestHeaderAccessCheck::TOKEN_KEY);

    $this->assertFalse($this->isAllowed($this->browserRequest('POST', $token)));
  }

}
