<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\taxonomy\Traits\TaxonomyTestTrait;
use Drupal\hel_tpm_search\Plugin\better_exposed_filters\filter\TermHierarchyButtons;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\taxonomy\VocabularyInterface;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the term hierarchy buttons exposed filter widget.
 */
#[Group('hel_tpm_search')]
#[RunTestsInSeparateProcesses]
final class TermHierarchyButtonsTest extends KernelTestBase {

  use TaxonomyTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'taxonomy',
    'language',
    'views',
    'better_exposed_filters',
    'selective_better_exposed_filters',
    'search_api',
    'hel_tpm_search',
  ];

  /**
   * The vocabulary of the terms.
   */
  private VocabularyInterface $vocabulary;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('user');
    $this->installConfig(['filter', 'language']);
    $this->vocabulary = $this->createVocabulary();
  }

  /**
   * Tests that parent buttons keep the option order.
   */
  public function testParentButtonsKeepOptionOrder(): void {
    $second = $this->createTerm($this->vocabulary, ['name' => 'Second']);
    $first = $this->createTerm($this->vocabulary, ['name' => 'First']);

    $form = $this->alterForm($this->multipleSelect([$first, $second]));
    $parents = $this->buttons($form, 'parent_tids');

    $this->assertSame([(int) $first->id(), (int) $second->id()], array_keys($parents));
    $this->assertSame('First', $parents[$first->id()]['#value']);
    $this->assertSame((int) $first->id(), $parents[$first->id()]['#attributes']['data-term-id']);
    $this->assertArrayNotHasKey('data-parent-tid', $parents[$first->id()]['#attributes']);
  }

  /**
   * Tests that child buttons are grouped under their parent.
   */
  public function testChildButtonsAreGroupedByParent(): void {
    $parent_a = $this->createTerm($this->vocabulary, ['name' => 'A']);
    $parent_b = $this->createTerm($this->vocabulary, ['name' => 'B']);
    $child_a = $this->createTerm($this->vocabulary, ['name' => 'A child', 'parent' => $parent_a->id()]);
    $child_b = $this->createTerm($this->vocabulary, ['name' => 'B child', 'parent' => $parent_b->id()]);

    $form = $this->alterForm($this->multipleSelect([$parent_a, $child_a, $parent_b, $child_b]));

    $this->assertSame([(int) $parent_a->id(), (int) $parent_b->id()], array_keys($this->buttons($form, 'parent_tids')));

    $group = $form['field_service_set_button_select']['buttons']['parent-group-' . $parent_b->id()];
    $this->assertEquals($parent_b->id(), $group['#attributes']['data-group-parent-tid']);
    $this->assertContains('hidden', $group['#attributes']['class']);
    $children = $this->buttons($form, 'parent-group-' . $parent_b->id());
    $this->assertSame([(int) $child_b->id()], array_keys($children));
    $this->assertSame('B child', $children[$child_b->id()]['#value']);
    $this->assertEquals($parent_b->id(), $children[$child_b->id()]['#attributes']['data-parent-tid']);
    $this->assertContains('child-button', $children[$child_b->id()]['#attributes']['class']);
  }

  /**
   * Tests that the buttons can be used with a keyboard and screen reader.
   */
  public function testButtonsAreAccessible(): void {
    $parent = $this->createTerm($this->vocabulary, ['name' => 'Parent']);
    $child = $this->createTerm($this->vocabulary, ['name' => 'Child', 'parent' => $parent->id()]);

    $form = $this->alterForm($this->multipleSelect([$parent, $child]));
    $buttons = $form['field_service_set_button_select']['buttons'];

    foreach ([$buttons['parent_tids'][$parent->id()], $buttons['parent-group-' . $parent->id()][$child->id()]] as $button) {
      $this->assertSame('button', $button['#tag']);
      $this->assertSame('button', $button['#attributes']['type']);
      $this->assertSame('false', $button['#attributes']['aria-pressed']);
    }

    $this->assertSame('group', $buttons['parent_tids']['#attributes']['role']);
    $this->assertSame('Service set', $buttons['parent_tids']['#attributes']['aria-label']);
    $child_group = $buttons['parent-group-' . $parent->id()];
    $this->assertSame('group', $child_group['#attributes']['role']);
    $this->assertSame('Parent', $child_group['#attributes']['aria-label']);
  }

  /**
   * Tests that the submitted terms are shown as selected.
   *
   * Matches what the JS sets on click: the selected terms are highlighted
   * and pressed, and the child group of a selected parent is shown.
   */
  public function testSubmittedTermsAreSelected(): void {
    $parent_a = $this->createTerm($this->vocabulary, ['name' => 'A']);
    $parent_b = $this->createTerm($this->vocabulary, ['name' => 'B']);
    $child_a = $this->createTerm($this->vocabulary, ['name' => 'A child', 'parent' => $parent_a->id()]);
    $child_b = $this->createTerm($this->vocabulary, ['name' => 'B child', 'parent' => $parent_b->id()]);
    $field = $this->multipleSelect([$parent_a, $child_a, $parent_b, $child_b]);

    $form = $this->alterForm($field, ['field_service_set' => [$child_a->id(), $parent_a->id()]]);
    $buttons = $form['field_service_set_button_select']['buttons'];

    $this->assertSelected($buttons['parent_tids'][$parent_a->id()]);
    $this->assertSelected($buttons['parent-group-' . $parent_a->id()][$child_a->id()]);
    $this->assertNotSelected($buttons['parent_tids'][$parent_b->id()]);
    $this->assertNotSelected($buttons['parent-group-' . $parent_b->id()][$child_b->id()]);
    $this->assertNotContains('hidden', $buttons['parent-group-' . $parent_a->id()]['#attributes']['class']);
    $this->assertContains('hidden', $buttons['parent-group-' . $parent_b->id()]['#attributes']['class']);
  }

  /**
   * Tests a single submitted value and values that are not options.
   */
  public function testSingleAndUnknownSubmittedValues(): void {
    $parent = $this->createTerm($this->vocabulary, ['name' => 'Parent']);
    $child = $this->createTerm($this->vocabulary, ['name' => 'Child', 'parent' => $parent->id()]);
    $field = $this->multipleSelect([$parent, $child]);

    $form = $this->alterForm($field, ['field_service_set' => $parent->id()]);
    $this->assertSelected($form['field_service_set_button_select']['buttons']['parent_tids'][$parent->id()]);

    foreach ([['999'], [['nested']], 'All', ''] as $input) {
      $buttons = $this->alterForm($field, ['field_service_set' => $input])['field_service_set_button_select']['buttons'];
      $this->assertNotSelected($buttons['parent_tids'][$parent->id()]);
      $this->assertContains('hidden', $buttons['parent-group-' . $parent->id()]['#attributes']['class']);
    }
  }

  /**
   * Tests the hidden select the buttons write their value to.
   */
  public function testSelectIsHiddenAndLinkedToButtons(): void {
    $term = $this->createTerm($this->vocabulary, ['name' => 'Term']);
    $field = $this->multipleSelect([$term]);
    $field['#type'] = 'checkboxes';
    unset($field['#multiple']);

    $form = $this->alterForm($field);

    $this->assertSame('select', $form['field_service_set']['#type']);
    $this->assertTrue($form['field_service_set']['#multiple']);
    $this->assertContains('hidden', $form['field_service_set']['#attributes']['class']);
    $this->assertSame('field_service_set[]', $form['field_service_set_button_select']['#attributes']['parent_field']);
    $this->assertContains('hel_tpm_search/term_hierarchy_buttons', $form['#attached']['library']);
  }

  /**
   * Tests a single value select.
   */
  public function testSingleValueSelect(): void {
    $term = $this->createTerm($this->vocabulary, ['name' => 'Term']);
    $field = $this->multipleSelect([$term]);
    unset($field['#multiple']);

    $form = $this->alterForm($field);

    $this->assertSame('field_service_set', $form['field_service_set_button_select']['#attributes']['parent_field']);
    $this->assertSame([(int) $term->id()], array_keys($this->buttons($form, 'parent_tids')));
  }

  /**
   * Tests that plain string options, like "- Any -", get no button.
   */
  public function testStringOptionsAreSkipped(): void {
    $term = $this->createTerm($this->vocabulary, ['name' => 'Term']);
    $field = $this->multipleSelect([$term]);
    $field['#options'] = ['All' => '- Any -'] + $field['#options'];

    $form = $this->alterForm($field);

    $this->assertSame([(int) $term->id()], array_keys($this->buttons($form, 'parent_tids')));
  }

  /**
   * Tests that the labels use the term translation of the current language.
   */
  public function testLabelsAreTranslated(): void {
    ConfigurableLanguage::createFromLangcode('fi')->save();
    ConfigurableLanguage::createFromLangcode('sv')->save();
    $this->container->get('language_manager')->reset();
    $translated = $this->createTerm($this->vocabulary, ['name' => 'Lapset', 'langcode' => 'fi']);
    $untranslated = $this->createTerm($this->vocabulary, ['name' => 'Nuoret', 'langcode' => 'fi']);
    $translated->addTranslation('sv', ['name' => 'Barn'])->save();
    $this->setCurrentLanguage('sv');

    $form = $this->alterForm($this->multipleSelect([$translated, $untranslated]));
    $parents = $this->buttons($form, 'parent_tids');

    $this->assertSame('Barn', $parents[$translated->id()]['#value']);
    $this->assertSame('Nuoret', $parents[$untranslated->id()]['#value']);
  }

  /**
   * Tests that markup in a term name is filtered when rendered.
   */
  public function testTermNameMarkupIsFiltered(): void {
    $term = $this->createTerm($this->vocabulary, ['name' => '<script>alert("xss")</script><em>Kids</em>']);

    $form = $this->alterForm($this->multipleSelect([$term]));
    $button = $form['field_service_set_button_select']['buttons']['parent_tids'][$term->id()];
    $html = (string) $this->container->get('renderer')->renderInIsolation($button);

    $this->assertStringNotContainsString('<script', $html);
    $this->assertStringContainsString('Kids', $html);
  }

  /**
   * Builds the select element a hierarchical term filter exposes.
   *
   * @param \Drupal\taxonomy\TermInterface[] $terms
   *   The terms, in option order.
   *
   * @return array
   *   The form element.
   */
  private function multipleSelect(array $terms): array {
    $options = [];
    foreach ($terms as $term) {
      $depth = $term->get('parent')->target_id ? 1 : 0;
      $option = new \stdClass();
      $option->option = [$term->id() => str_repeat('-', $depth) . $term->label()];
      $options[] = $option;
    }
    return [
      '#type' => 'select',
      '#multiple' => TRUE,
      '#options' => $options,
    ];
  }

  /**
   * Runs the widget's exposedFormAlter() on the given form element.
   *
   * @param array $field
   *   The filter's form element.
   * @param array $input
   *   The submitted exposed input.
   *
   * @return array
   *   The altered form.
   */
  private function alterForm(array $field, array $input = []): array {
    $handler = $this->createMock(FilterPluginBase::class);
    $handler->method('isAGroup')->willReturn(FALSE);
    $handler->method('isExposed')->willReturn(TRUE);
    $handler->options = [
      'is_grouped' => FALSE,
      'expose' => [
        'identifier' => 'field_service_set',
        'operator_id' => 'field_service_set_op',
        'label' => 'Service set',
        'description' => '',
      ],
    ];

    $widget = TermHierarchyButtons::create($this->container, [], 'bef_term_hierarchy_buttons', []);
    $widget->setView($this->createMock(ViewExecutable::class));
    $widget->setViewsHandler($handler);

    $form = ['field_service_set' => $field];
    $form_state = new FormState();
    $form_state->setUserInput($input);
    $widget->exposedFormAlter($form, $form_state);
    return $form;
  }

  /**
   * Gets the buttons of a button group, keyed by term ID.
   *
   * @param array $form
   *   The altered form.
   * @param string $group
   *   The button group key.
   *
   * @return array
   *   The button elements.
   */
  private function buttons(array $form, string $group): array {
    $buttons = [];
    foreach ($form['field_service_set_button_select']['buttons'][$group] as $key => $element) {
      if (is_int($key)) {
        $buttons[$key] = $element;
      }
    }
    return $buttons;
  }

  /**
   * Asserts that a button is shown as selected.
   *
   * @param array $button
   *   The button element.
   */
  private function assertSelected(array $button): void {
    $this->assertContains('highlight', $button['#attributes']['class']);
    $this->assertSame('true', $button['#attributes']['aria-pressed']);
  }

  /**
   * Asserts that a button is shown as not selected.
   *
   * @param array $button
   *   The button element.
   */
  private function assertNotSelected(array $button): void {
    $this->assertNotContains('highlight', $button['#attributes']['class']);
    $this->assertSame('false', $button['#attributes']['aria-pressed']);
  }

  /**
   * Sets the current language.
   *
   * @param string $langcode
   *   The language code.
   */
  private function setCurrentLanguage(string $langcode): void {
    $this->config('system.site')->set('default_langcode', $langcode)->save();
    $this->container->get('language.default')->set(ConfigurableLanguage::load($langcode));
    $this->container->get('language_manager')->reset();
  }

}
