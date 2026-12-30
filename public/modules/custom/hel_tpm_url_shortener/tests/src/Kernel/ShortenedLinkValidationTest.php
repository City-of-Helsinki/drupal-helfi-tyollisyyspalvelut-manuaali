<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Drupal\hel_tpm_url_shortener\Plugin\Validation\Constraint\ShortenedLinkConstraint;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests validation and storage of the short path.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortenedLinkValidationTest extends KernelTestBase {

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

    Shortenerredirect::create([
      'redirect_source' => '/target-page',
      'shortened_link' => '/AbC12x',
    ])->save();
  }

  /**
   * Returns the short path violation message templates for a new short link.
   */
  private function shortPathViolations(string $uri): array {
    $link = Shortenerredirect::create([
      'redirect_source' => '/target-page',
      'shortened_link' => $uri,
    ]);
    $messages = [];
    foreach ($link->validate()->getByField('shortened_link') as $violation) {
      $messages[] = $violation->getMessageTemplate();
    }
    return $messages;
  }

  /**
   * A custom single-segment short path is accepted.
   */
  public function testCustomShortPathIsValid(): void {
    $this->assertSame([], $this->shortPathViolations('internal:/kesa-2026'));
  }

  /**
   * Short paths that would break or hide something are rejected.
   */
  #[DataProvider('invalidShortPathProvider')]
  public function testInvalidShortPathIsRejected(string $uri, string $message_property): void {
    $message = (new ShortenedLinkConstraint())->{$message_property};
    $this->assertContains($message, $this->shortPathViolations($uri));
  }

  /**
   * Provides short paths that must not be accepted.
   */
  public static function invalidShortPathProvider(): array {
    return [
      'more than one segment' => ['internal:/a/b', 'formatMessage'],
      'external url' => ['https://example.com/abc', 'formatMessage'],
      'already used' => ['internal:/AbC12x', 'inUseMessage'],
      'already used, without prefix' => ['/AbC12x', 'inUseMessage'],
      'existing page' => ['internal:/user', 'existingPageMessage'],
    ];
  }

  /**
   * The short path is stored without the 'internal:' prefix.
   *
   * The redirect subscriber matches the stored value against the request path.
   */
  public function testInternalPrefixIsRemovedOnSave(): void {
    $link = Shortenerredirect::create([
      'redirect_source' => '/target-page',
      'shortened_link' => 'internal:/kesa-2026',
    ]);
    $link->save();

    $this->assertSame('/kesa-2026', Shortenerredirect::load($link->id())->get('shortened_link')->uri);
  }

  /**
   * The post-update repairs short paths saved with the 'internal:' prefix.
   */
  public function testPostUpdateRemovesInternalPrefix(): void {
    $link = Shortenerredirect::create([
      'redirect_source' => '/target-page',
      'shortened_link' => '/broken',
    ]);
    $link->save();
    // Simulate a link saved by the admin form before preSave normalized it.
    $this->container->get('database')->update('shortenerredirect')
      ->fields(['shortened_link__uri' => 'internal:/broken'])
      ->condition('id', $link->id())
      ->execute();
    $this->container->get('entity_type.manager')->getStorage('shortenerredirect')->resetCache();

    $this->container->get('module_handler')->loadInclude('hel_tpm_url_shortener', 'php', 'hel_tpm_url_shortener.post_update');
    hel_tpm_url_shortener_post_update_normalize_short_paths();

    $this->assertSame('/broken', Shortenerredirect::load($link->id())->get('shortened_link')->uri);
  }

  /**
   * The admin permission is marked as restricted.
   */
  public function testAdminPermissionIsRestricted(): void {
    $permissions = $this->container->get('user.permissions')->getPermissions();

    $this->assertTrue($permissions['access shortenerredirect overview']['restrict access'] ?? FALSE);
  }

}
