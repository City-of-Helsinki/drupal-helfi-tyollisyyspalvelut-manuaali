<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests the short link admin overview list.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortenerredirectListBuilderTest extends KernelTestBase {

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
   * The short links in the list.
   *
   * @var \Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect[]
   */
  private array $links = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('shortenerredirect');
    $this->installConfig(['system']);
    $this->container->get('router.builder')->rebuild();

    $request = Request::create('/admin/content/shortenerredirect');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);

    // Take uid 1, which bypasses all access checks, out of the way.
    $this->createUser();
    $this->setCurrentUser($this->createUser(['access shortenerredirect overview']));

    foreach (['/AbC12x' => '/first-page', '/XyZ34q' => '/second-page'] as $short => $target) {
      $link = Shortenerredirect::create([
        'redirect_source' => $target,
        'shortened_link' => $short,
      ]);
      $link->save();
      $this->links[] = $link;
    }
  }

  /**
   * Tests the list shows every link with its operations and the total.
   */
  public function testListContent(): void {
    // On a real page load this is the list page itself.
    $this->container->get('redirect.destination')->set('/admin/content/shortenerredirect');
    $list_builder = $this->container->get('entity_type.manager')->getListBuilder('shortenerredirect');
    $build = $list_builder->render();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    foreach (['ID', 'Short path', 'Target page', 'Created', 'Updated', 'Operations'] as $header) {
      $this->assertStringContainsString('>' . $header . '<', $html);
    }

    // Admins can tell the links apart without opening each one.
    $this->assertStringContainsString('<td>/AbC12x</td>', $html);
    $this->assertStringContainsString('<td>/first-page</td>', $html);
    $this->assertStringContainsString('<td>/XyZ34q</td>', $html);
    $this->assertStringContainsString('<td>/second-page</td>', $html);

    foreach ($this->links as $link) {
      $id = $link->id();
      $this->assertMatchesRegularExpression('#<a href="/shortenerredirect/' . $id . '"[^>]*>' . $id . '</a>#', $html);
      // Edit and delete return to the list afterwards.
      $this->assertStringContainsString('href="/admin/content/shortenerredirect/' . $id . '/edit?destination=/admin/content/shortenerredirect"', $html);
      $this->assertStringContainsString('href="/admin/content/shortenerredirect/' . $id . '/delete?destination=/admin/content/shortenerredirect"', $html);
    }

    $this->assertStringContainsString('Total shortenerredirects: 2', $html);
  }

}
