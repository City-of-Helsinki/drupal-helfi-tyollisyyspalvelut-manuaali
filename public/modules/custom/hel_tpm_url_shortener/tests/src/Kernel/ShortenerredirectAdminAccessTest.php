<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests who can use the short link admin pages.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortenerredirectAdminAccessTest extends KernelTestBase {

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
   * A short link to open in the entity pages.
   */
  private Shortenerredirect $link;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('shortenerredirect');
    $this->container->get('router.builder')->rebuild();
    // Take uid 1, which bypasses all access checks, out of the way.
    $this->createUser();

    $this->link = Shortenerredirect::create([
      'redirect_source' => '/target-page',
      'shortened_link' => '/AbC12x',
    ]);
    $this->link->save();
  }

  /**
   * Checks whether the account may open the route.
   */
  private function canOpen(string $route, AccountInterface $account): bool {
    $parameters = $route === 'entity.shortenerredirect.collection' || $route === 'entity.shortenerredirect.add_form'
      ? []
      : ['shortenerredirect' => $this->link->id()];
    return $this->container->get('access_manager')->checkNamedRoute($route, $parameters, $account);
  }

  /**
   * Users with the short link permission can open every admin page.
   */
  #[DataProvider('adminRouteProvider')]
  public function testPermittedUserCanOpen(string $route): void {
    $editor = $this->createUser(['access shortenerredirect overview']);

    $this->assertTrue($this->canOpen($route, $editor));
  }

  /**
   * Logged-in users without the permission cannot open the admin pages.
   */
  #[DataProvider('adminRouteProvider')]
  public function testUserWithoutPermissionIsDenied(string $route): void {
    $user = $this->createUser(['access content']);

    $this->assertFalse($this->canOpen($route, $user));
  }

  /**
   * Anonymous users cannot open the admin pages.
   */
  #[DataProvider('adminRouteProvider')]
  public function testAnonymousIsDenied(string $route): void {
    $this->assertFalse($this->canOpen($route, new AnonymousUserSession()));
  }

  /**
   * Provides the short link admin routes.
   */
  public static function adminRouteProvider(): array {
    return [
      'collection' => ['entity.shortenerredirect.collection'],
      'add' => ['entity.shortenerredirect.add_form'],
      'view' => ['entity.shortenerredirect.canonical'],
      'edit' => ['entity.shortenerredirect.edit_form'],
      'delete' => ['entity.shortenerredirect.delete_form'],
    ];
  }

}
