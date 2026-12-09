<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Language\Language;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that the service search defaults to the current language.
 *
 * @see hel_tpm_search_views_pre_build()
 */
#[Group('hel_tpm_search')]
final class SearchLanguageDefaultTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once __DIR__ . '/../../../hel_tpm_search.module';

    $language_manager = $this->createMock(LanguageManagerInterface::class);
    $language_manager->method('getCurrentLanguage')->willReturn(new Language(['id' => 'sv']));
    $container = new ContainerBuilder();
    $container->set('language_manager', $language_manager);
    \Drupal::setContainer($container);
  }

  /**
   * Tests that a missing language is set to the current language.
   *
   * @param array $input
   *   The exposed input.
   * @param array $expected
   *   The expected exposed input.
   */
  #[DataProvider('providerDefaultLanguage')]
  public function testDefaultLanguage(array $input, array $expected): void {
    $this->assertSame($expected, $this->preBuild('solr_service_search', $input));
  }

  /**
   * Data provider for testDefaultLanguage().
   */
  public static function providerDefaultLanguage(): array {
    return [
      'no input' => [[], ['langcode' => 'sv']],
      'empty language' => [['langcode' => '', 'search' => 'kela'], ['langcode' => 'sv', 'search' => 'kela']],
      'selected language' => [['langcode' => 'en'], ['langcode' => 'en']],
    ];
  }

  /**
   * Tests that other views keep their input.
   */
  public function testOtherViewsAreNotChanged(): void {
    $this->assertSame([], $this->preBuild('solr_service_list', []));
  }

  /**
   * Runs the hook and returns the view's exposed input afterwards.
   *
   * @param string $view_id
   *   The view ID.
   * @param array $input
   *   The exposed input.
   *
   * @return array
   *   The exposed input after the hook.
   */
  private function preBuild(string $view_id, array $input): array {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn($view_id);
    $view->method('getExposedInput')->willReturnCallback(function () use (&$input): array {
      return $input;
    });
    $view->method('setExposedInput')->willReturnCallback(function (array $new_input) use (&$input): void {
      $input = $new_input;
    });

    hel_tpm_search_views_pre_build($view);
    return $input;
  }

}
