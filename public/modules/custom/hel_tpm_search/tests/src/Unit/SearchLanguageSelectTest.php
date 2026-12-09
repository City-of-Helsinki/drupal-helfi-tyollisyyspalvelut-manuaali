<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Unit;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Language\Language;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\facets\FacetInterface;
use Drupal\facets\Result\Result;
use Drupal\facets_exposed_filters\Plugin\views\filter\FacetsFilter;
use Drupal\hel_tpm_search\Plugin\better_exposed_filters\filter\SearchLanguageSelect;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the search language radio buttons widget.
 */
#[Group('hel_tpm_search')]
final class SearchLanguageSelectTest extends UnitTestCase {

  /**
   * Tests that options are labelled and ordered by the site languages.
   */
  public function testOptionsAreLabelledAndOrdered(): void {
    $form = $this->alterForm(['en' => 2, 'fi' => 10, 'sv' => 3]);

    $this->assertSame([
      'fi' => '<span class="text">Suomeksi</span> <span class="count active">10</span>',
      'sv' => '<span class="text">Ruotsiksi</span> <span class="count">3</span>',
      'en' => '<span class="text">Englanniksi</span> <span class="count">2</span>',
    ], $form['langcode']['#options']);
    $this->assertContains('hel_tpm_search/language_radio', $form['#attached']['library']);
  }

  /**
   * Tests that the submitted language is marked active.
   */
  public function testSubmittedLanguageIsActive(): void {
    $form = $this->alterForm(['fi' => 10, 'sv' => 3, 'en' => 2], ['langcode' => 'sv']);

    $this->assertSame([
      'fi' => '<span class="text">Suomeksi</span> <span class="count">10</span>',
      'sv' => '<span class="text">Ruotsiksi</span> <span class="count active">3</span>',
      'en' => '<span class="text">Englanniksi</span> <span class="count">2</span>',
    ], $form['langcode']['#options']);
  }

  /**
   * Tests that an array in the query string falls back to current language.
   *
   * A request like ?langcode[]=x caused a TypeError (HTTP 500).
   */
  public function testArrayInputFallsBackToCurrentLanguage(): void {
    $form = $this->alterForm(['fi' => 10, 'sv' => 3, 'en' => 2], ['langcode' => ['x']]);

    $this->assertSame([
      'fi' => '<span class="text">Suomeksi</span> <span class="count active">10</span>',
      'sv' => '<span class="text">Ruotsiksi</span> <span class="count">3</span>',
      'en' => '<span class="text">Englanniksi</span> <span class="count">2</span>',
    ], $form['langcode']['#options']);
  }

  /**
   * Tests that a site language without search results is not an option.
   */
  public function testLanguageWithoutResultsIsLeftOut(): void {
    $form = $this->alterForm(['fi' => 10, 'en' => 2]);

    $this->assertSame([
      'fi' => '<span class="text">Suomeksi</span> <span class="count active">10</span>',
      'en' => '<span class="text">Englanniksi</span> <span class="count">2</span>',
    ], $form['langcode']['#options']);
  }

  /**
   * Tests that a facet value which is not a site language is left out.
   */
  public function testUnknownLanguageIsLeftOut(): void {
    $form = $this->alterForm(['fi' => 10, 'und' => 4, 'sv' => 3, 'en' => 2]);

    $this->assertSame(['fi', 'sv', 'en'], array_keys($form['langcode']['#options']));
  }

  /**
   * Tests that the labels follow the interface language.
   */
  public function testLabelsFollowCurrentLanguage(): void {
    $form = $this->alterForm(['fi' => 10, 'sv' => 3, 'en' => 2], [], 'en');

    $this->assertSame([
      'fi' => '<span class="text">In Finnish</span> <span class="count">10</span>',
      'sv' => '<span class="text">In Swedish</span> <span class="count">3</span>',
      'en' => '<span class="text">In English</span> <span class="count active">2</span>',
    ], $form['langcode']['#options']);
  }

  /**
   * Runs the widget's exposedFormAlter() on a language facet form element.
   *
   * @param int[] $counts
   *   Facet result counts keyed by langcode, in facet order.
   * @param array $input
   *   The user input.
   * @param string $current_langcode
   *   The current interface language.
   *
   * @return array
   *   The altered form.
   */
  private function alterForm(array $counts, array $input = [], string $current_langcode = 'fi'): array {
    $language_manager = $this->createMock(LanguageManagerInterface::class);
    $language_manager->method('getCurrentLanguage')->willReturn(new Language(['id' => $current_langcode]));
    $language_manager->method('getLanguages')->willReturn([
      'fi' => new Language(['id' => 'fi']),
      'sv' => new Language(['id' => 'sv']),
      'en' => new Language(['id' => 'en']),
    ]);

    $facet = $this->createMock(FacetInterface::class);
    $handler = $this->createMock(FacetsFilter::class);
    $handler->method('isAGroup')->willReturn(FALSE);
    $handler->options = [
      'is_grouped' => FALSE,
      'expose' => [
        'identifier' => 'langcode',
        'operator_id' => 'langcode_op',
        'label' => 'Language',
        'description' => '',
      ],
    ];
    $options = ['All' => '- Any -'];
    foreach ($counts as $langcode => $count) {
      $handler->facet_results[] = new Result($facet, $langcode, $langcode, $count);
      $options[$langcode] = $langcode;
    }

    $widget = new SearchLanguageSelect(
      [],
      'search_language_select',
      [],
      new Request(),
      $this->createMock(ConfigFactoryInterface::class),
      $this->createMock(EntityTypeManagerInterface::class),
      $language_manager,
    );
    $widget->setStringTranslation($this->getStringTranslationStub());
    $widget->setView($this->createMock(ViewExecutable::class));
    $widget->setViewsHandler($handler);

    $form = [
      'langcode' => [
        '#type' => 'radios',
        '#options' => $options,
      ],
    ];
    $form_state = new FormState();
    $form_state->setUserInput($input);
    $widget->exposedFormAlter($form, $form_state);
    return $form;
  }

}
