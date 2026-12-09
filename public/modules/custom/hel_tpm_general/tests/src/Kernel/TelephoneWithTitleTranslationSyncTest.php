<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_general\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\entity_test\Entity\EntityTestMul;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the translatable column groups of the telephone with title field.
 */
#[Group('hel_tpm_general')]
final class TelephoneWithTitleTranslationSyncTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'entity_test',
    'language',
    'content_translation',
    'purge',
    'options',
    'entity',
    'flexible_permissions',
    'group',
    'views',
    'block',
    'tmgmt',
    'tmgmt_content',
    'hel_tpm_general',
  ];

  /**
   * The field name used in the tests.
   */
  private const FIELD_NAME = 'field_phone';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test_mul');
    // TMGMT's entity hooks look for continuous jobs on save.
    $this->installEntitySchema('tmgmt_job');
    $this->installEntitySchema('tmgmt_job_item');
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fi')->save();
    ConfigurableLanguage::createFromLangcode('sv')->save();

    $this->container->get('content_translation.manager')
      ->setEnabled('entity_test_mul', 'entity_test_mul', TRUE);

    FieldStorageConfig::create([
      'field_name' => self::FIELD_NAME,
      'entity_type' => 'entity_test_mul',
      'type' => 'hel_tpm_telephone_with_title',
      'cardinality' => -1,
      'translatable' => TRUE,
    ])->save();
    FieldConfig::create([
      'field_name' => self::FIELD_NAME,
      'entity_type' => 'entity_test_mul',
      'bundle' => 'entity_test_mul',
      'translatable' => TRUE,
      'third_party_settings' => [
        'content_translation' => [
          'translation_sync' => [
            'title' => 'title',
            'value' => '0',
          ],
        ],
      ],
    ])->save();
  }

  /**
   * Tests that the field type defines the number and title column groups.
   */
  public function testColumnGroups(): void {
    $definition = $this->container->get('plugin.manager.field.field_type')
      ->getDefinition('hel_tpm_telephone_with_title');

    $this->assertSame(['value', 'title'], array_keys($definition['column_groups']));
    $this->assertFalse($definition['column_groups']['value']['translatable']);
    $this->assertTrue($definition['column_groups']['title']['translatable']);
  }

  /**
   * Tests that the shared number can be edited only in the original language.
   */
  public function testWidgetDisablesSharedNumberInTranslation(): void {
    $entity = EntityTestMul::create([
      'langcode' => 'fi',
      self::FIELD_NAME => [
        ['value' => '+358 40 1234567', 'title' => 'Neuvonta'],
        ['value' => '+358 40 7654321', 'title' => 'Ajanvaraus'],
      ],
    ]);
    $entity->save();
    $translation = $entity->addTranslation('sv', $entity->toArray());

    $original_form = $this->buildWidget($entity);
    $this->assertEmpty($original_form['widget'][0]['value']['#disabled'] ?? FALSE);
    $this->assertEmpty($original_form['widget'][0]['title']['#disabled'] ?? FALSE);
    $this->assertNotFalse($original_form['widget']['add_more']['#access'] ?? TRUE);

    $translation_form = $this->buildWidget($translation);
    foreach ([0, 1] as $delta) {
      $this->assertTrue($translation_form['widget'][$delta]['value']['#disabled']);
      $this->assertTrue($translation_form['widget'][$delta]['country_code']['#disabled']);
      $this->assertEmpty($translation_form['widget'][$delta]['title']['#disabled'] ?? FALSE);
      $this->assertFalse($translation_form['widget'][$delta]['_actions']['#access']);
      $this->assertTrue($translation_form['widget'][$delta]['_weight']['#disabled']);
    }
    $this->assertFalse($translation_form['widget']['add_more']['#access']);
  }

  /**
   * Builds the widget form of the field.
   *
   * @param \Drupal\entity_test\Entity\EntityTestMul $entity
   *   The entity, or its translation.
   *
   * @return array
   *   The widget form.
   */
  private function buildWidget(EntityTestMul $entity): array {
    $widget = $this->container->get('plugin.manager.field.widget')->getInstance([
      'field_definition' => $entity->getFieldDefinition(self::FIELD_NAME),
      'form_mode' => 'default',
      'configuration' => [
        'type' => 'hel_tpm_telephone_with_title_default',
        'settings' => [],
      ],
    ]);
    $form = ['#parents' => []];
    return $widget->form($entity->get(self::FIELD_NAME), $form, new FormState());
  }

  /**
   * Tests that TMGMT gets only the translatable properties.
   */
  public function testTmgmtSkipsSharedNumber(): void {
    $data = $this->extractTmgmtData();
    $this->assertFalse($data[0]['value']['#translate']);
    $this->assertTrue($data[0]['title']['#translate']);
  }

  /**
   * Tests that TMGMT gets both properties when both are translatable.
   */
  public function testTmgmtSendsBothPropertiesWhenBothAreTranslatable(): void {
    FieldConfig::loadByName('entity_test_mul', 'entity_test_mul', self::FIELD_NAME)
      ->setThirdPartySetting('content_translation', 'translation_sync', [
        'title' => 'title',
        'value' => 'value',
      ])
      ->save();

    $data = $this->extractTmgmtData();
    $this->assertTrue($data[0]['value']['#translate']);
    $this->assertTrue($data[0]['title']['#translate']);
  }

  /**
   * Extracts the TMGMT translatable data of the field of a new entity.
   *
   * @return array
   *   The data from the field processor of the field type.
   */
  private function extractTmgmtData(): array {
    $definition = $this->container->get('plugin.manager.field.field_type')
      ->getDefinition('hel_tpm_telephone_with_title');
    /** @var \Drupal\tmgmt_content\FieldProcessorInterface $processor */
    $processor = $this->container->get('class_resolver')
      ->getInstanceFromDefinition($definition['tmgmt_field_processor']);

    $entity = EntityTestMul::create([
      'langcode' => 'fi',
      self::FIELD_NAME => [
        ['value' => '040 1234567', 'title' => 'Neuvonta'],
      ],
    ]);
    return $processor->extractTranslatableData($entity->get(self::FIELD_NAME));
  }

  /**
   * Tests that the title is translated and the number is shared.
   */
  public function testNumberIsSyncedAndTitleIsTranslated(): void {
    $entity = EntityTestMul::create([
      'langcode' => 'fi',
      self::FIELD_NAME => [
        ['value' => '040 1234567', 'title' => 'Neuvonta'],
      ],
    ]);
    $entity->save();

    // Changing the number in the translation changes it in the original too.
    $translation = $entity->addTranslation('sv', [
      self::FIELD_NAME => [
        ['value' => '040 7654321', 'title' => 'Rådgivning'],
      ],
    ]);
    // The translation form sets the source language, the synchronizer uses it.
    $this->container->get('content_translation.manager')
      ->getTranslationMetadata($translation)
      ->setSource('fi');
    $translation->save();

    $entity = EntityTestMul::load($entity->id());
    $original = $entity->getTranslation('fi')->get(self::FIELD_NAME)->first();
    $swedish = $entity->getTranslation('sv')->get(self::FIELD_NAME)->first();

    // The number is shared between the translations.
    $this->assertSame('040 7654321', $original->value);
    $this->assertSame('040 7654321', $swedish->value);
    // The title is translated.
    $this->assertSame('Neuvonta', $original->title);
    $this->assertSame('Rådgivning', $swedish->title);
  }

}
