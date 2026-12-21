<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_general\Kernel;

use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the validation of the hel_tpm_telephone_with_title field type.
 */
#[Group('hel_tpm_general')]
final class TelephoneWithTitleItemTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'entity_test',
    'purge',
    'entity',
    'flexible_permissions',
    'options',
    'group',
    'require_on_publish',
    'hel_tpm_general',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('user');

    FieldStorageConfig::create([
      'field_name' => 'field_phone',
      'entity_type' => 'entity_test',
      'type' => 'hel_tpm_telephone_with_title',
    ])->save();
  }

  /**
   * Tests when a missing title is a violation of the field item.
   *
   * A title of a require on publish field is required only on publish, which
   * the require on publish validator checks, not the field item.
   */
  #[DataProvider('providerTitleRequired')]
  public function testTitleRequired(bool $title_required, bool $require_on_publish, int $violations): void {
    $field = FieldConfig::create([
      'field_name' => 'field_phone',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
      'settings' => ['title_required' => $title_required],
    ]);
    $field->setThirdPartySetting('require_on_publish', 'require_on_publish', $require_on_publish);
    $field->save();

    $entity = EntityTest::create([
      'field_phone' => [['value' => '+358 40 123 4567', 'title' => '']],
    ]);

    $result = $entity->get('field_phone')->validate();
    $this->assertCount($violations, $result);
    if ($violations) {
      $this->assertSame('0.title', $result->get(0)->getPropertyPath());
    }
  }

  /**
   * Data provider for testTitleRequired().
   */
  public static function providerTitleRequired(): array {
    return [
      'title required' => [TRUE, FALSE, 1],
      'title required on publish' => [TRUE, TRUE, 0],
      'title optional' => [FALSE, FALSE, 0],
    ];
  }

}
