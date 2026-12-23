<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Drupal\Core\PageCache\ResponsePolicyInterface;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests that short links redirect through the full HTTP kernel.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortenerRedirectSubscriberTest extends KernelTestBase {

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
    'page_cache',
    'hel_tpm_url_shortener',
  ];

  /**
   * The short link used in the tests.
   */
  private Shortenerredirect $shortLink;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('redirect');
    $this->installEntitySchema('shortenerredirect');
    $this->installConfig(['system']);
    $this->container->get('router.builder')->rebuild();

    $this->shortLink = Shortenerredirect::create([
      'redirect_source' => '/target-page?keys=test',
      'shortened_link' => '/AbC12x',
    ]);
    $this->shortLink->save();
  }

  /**
   * Handles a GET request through the full HTTP kernel stack.
   */
  private function request(string $path): Response {
    $request = Request::create($path);
    // Output sent directly with Response::send() must not leak into the test.
    ob_start();
    try {
      $response = $this->container->get('http_kernel')->handle($request);
    }
    finally {
      ob_end_clean();
    }
    return $response;
  }

  /**
   * A short link returns a redirect to its target, not a 404 page.
   */
  public function testShortLinkRedirects(): void {
    $response = $this->request('/AbC12x');

    $this->assertSame(302, $response->getStatusCode());
    $this->assertStringEndsWith('/target-page?keys=test', $response->headers->get('Location'));
  }

  /**
   * Using a short link records the time it was used.
   */
  public function testShortLinkUsageIsRecorded(): void {
    $this->request('/AbC12x');

    $link = Shortenerredirect::load($this->shortLink->id());
    $this->assertNotEmpty($link->get('last_usage')->value);
  }

  /**
   * The redirect is never stored in the page cache.
   *
   * Every visit must reach the subscriber to keep last_usage current. The page
   * cache middleware skips CLI requests, so this checks the response policy it
   * uses to decide whether to store a response.
   */
  public function testShortLinkIsNotPageCached(): void {
    $request = Request::create('/AbC12x');
    $response = $this->request('/AbC12x');

    $policy = $this->container->get('page_cache_response_policy');
    $this->assertSame(ResponsePolicyInterface::DENY, $policy->check($response, $request));
  }

  /**
   * Paths that are not short links are left alone.
   */
  public function testUnknownPathIsNotRedirected(): void {
    $response = $this->request('/NoSuch1');

    $this->assertSame(404, $response->getStatusCode());
  }

}
