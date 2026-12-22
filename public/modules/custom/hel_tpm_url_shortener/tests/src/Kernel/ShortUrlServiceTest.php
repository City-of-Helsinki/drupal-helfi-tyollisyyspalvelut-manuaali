<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Drupal\hel_tpm_url_shortener\ShortUrlService;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests short link generation.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortUrlServiceTest extends KernelTestBase {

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
   * The short url service.
   */
  private ShortUrlService $shortUrlService;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('shortenerredirect');
    $this->container->get('router.builder')->rebuild();
    $this->shortUrlService = $this->container->get('hel_tpm_url_shortener.short_url_service');
  }

  /**
   * A path without a query string gets a short link.
   */
  public function testPathWithoutQueryGetsShortLink(): void {
    $link = $this->shortUrlService->generateShortLink('/user/login');

    $this->assertNotFalse($link);
    $this->assertSame('/user/login', $link->getRedirectSource());
  }

  /**
   * A generated code that is already in use is replaced with a new one.
   */
  public function testClashingCodeIsRegenerated(): void {
    Shortenerredirect::create([
      'redirect_source' => '/other-page',
      'shortened_link' => '/AbC12x',
    ])->save();

    $service = new SequenceShortUrlService(
      $this->container->get('entity_type.manager'),
      $this->container->get('request_stack'),
    );
    $service->codes = ['AbC12x', 'XyZ98q'];
    $link = $service->generateShortLink('/user/login');

    $this->assertSame('/XyZ98q', $link->get('shortened_link')->uri);
  }

  /**
   * Generated codes have six characters with a lowercase, uppercase and digit.
   */
  public function testGeneratedCodeFormat(): void {
    $generate = new \ReflectionMethod(ShortUrlService::class, 'generateRandomString');
    for ($i = 0; $i < 50; $i++) {
      $code = $generate->invoke($this->shortUrlService);
      $this->assertMatchesRegularExpression('#^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])[A-Za-z0-9]{6}$#', $code);
    }
  }

  /**
   * Form and helper query parameters are removed, other ones are kept.
   */
  public function testFormQueryParamsAreRemoved(): void {
    $link = $this->shortUrlService->generateShortLink('/user/login?keys=test&form_build_id=a&form_token=b&form_id=c&current_path=d');

    $this->assertNotFalse($link);
    $this->assertSame('/user/login?keys=test', $link->getRedirectSource());
  }

}
