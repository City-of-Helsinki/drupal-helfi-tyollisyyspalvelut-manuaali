<?php

declare(strict_types=1);

namespace Drupal\Tests\service_manual_workflow\Unit;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Field\FieldItemList;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\service_manual_workflow\Plugin\Validation\Constraint\ServiceRequireOnPublishConstraint;
use Drupal\service_manual_workflow\Plugin\Validation\Constraint\ServiceRequireOnPublishConstraintValidator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;

/**
 * Tests require-on-publish validation before a paragraph has a saved parent.
 */
#[Group('service_manual_workflow')]
final class ServiceRequireOnPublishConstraintValidatorTest extends UnitTestCase {

  /**
   * Tests that a parentless paragraph does not enforce its own published flag.
   */
  public function testParentlessParagraph(): void {
    $paragraph = $this->createParagraph();
    $context = $this->createMock(ExecutionContextInterface::class);
    $context->expects($this->never())->method('buildViolation');

    $validator = $this->createValidator($context);
    $validator->validate($paragraph, new ServiceRequireOnPublishConstraint());
  }

  /**
   * Tests that an unpublished host does not require empty paragraph fields.
   */
  public function testUnpublishedHost(): void {
    $this->validateHost(FALSE);
  }

  /**
   * Tests that a published host still requires empty paragraph fields.
   */
  public function testPublishedHost(): void {
    $this->validateHost(TRUE);
  }

  /**
   * Tests that only visible service_time_and_place fields are required.
   *
   * With the "location" channel, an empty field_service_location is required
   * on publish, but the hidden field_online_service_link is not.
   */
  public function testHiddenServiceTimeAndPlaceFieldsAreSkipped(): void {
    $paragraph = $this->createMock(Paragraph::class);
    $paragraph->method('getEntityTypeId')->willReturn('paragraph');
    $paragraph->method('bundle')->willReturn('service_time_and_place');
    $paragraph->method('getParentEntity')->willReturn(NULL);
    $paragraph->method('hasField')->willReturn(TRUE);
    $paragraph->method('get')->willReturnMap([
      ['field_service_channel', $this->createValueList('location')],
      ['field_date_selection', $this->createValueList(NULL)],
    ]);
    $paragraph->method('getFields')->willReturn([
      'field_service_location' => $this->createEmptyRequiredOnPublishItems('field_service_location', $paragraph),
      'field_online_service_link' => $this->createEmptyRequiredOnPublishItems('field_online_service_link', $paragraph),
    ]);

    $definition = $this->createMock(FieldConfigInterface::class);
    $definition->method('getType')->willReturn('entity_reference_revisions');
    $definition->method('getSetting')->with('target_type')->willReturn('paragraph');
    $definition->method('getName')->willReturn('field_service_time_and_location');
    $items = $this->createMock(FieldItemList::class);
    $items->method('getFieldDefinition')->willReturn($definition);
    $items->method('getIterator')->willReturn(new \ArrayIterator([
      (object) ['entity' => $paragraph],
    ]));
    $node = $this->createMock(NodeInterface::class);
    $node->method('getEntityTypeId')->willReturn('node');
    $node->method('isPublished')->willReturn(TRUE);
    $node->method('getFields')->willReturn(['field_service_time_and_location' => $items]);

    $builder = $this->createMock(ConstraintViolationBuilderInterface::class);
    $builder->expects($this->once())->method('atPath')
      ->with('field_service_time_and_location[0].field_service_location')->willReturnSelf();
    $builder->expects($this->once())->method('addViolation');
    $context = $this->createMock(ExecutionContextInterface::class);
    $context->expects($this->once())->method('buildViolation')->willReturn($builder);

    $this->createValidator($context)->validate($node, new ServiceRequireOnPublishConstraint());
  }

  /**
   * Tests that a FALSE boolean (e.g. "free service" radio) is not empty.
   */
  #[DataProvider('providerBooleanField')]
  public function testBooleanField(?int $value, bool $violation): void {
    $definition = $this->createMock(FieldConfigInterface::class);
    $definition->method('getType')->willReturn('boolean');
    $definition->method('getName')->willReturn('field_free_service');
    $definition->method('getLabel')->willReturn('Free service');
    $definition->method('getThirdPartySetting')->willReturnMap([
      ['require_on_publish', 'require_on_publish', FALSE, TRUE],
      ['require_on_publish', 'warn_on_empty', FALSE, FALSE],
    ]);
    $items = $this->getMockBuilder(FieldItemList::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['__get', 'isEmpty', 'getFieldDefinition', 'getEntity'])
      ->getMock();
    $items->method('__get')->with('value')->willReturn($value);
    $items->method('isEmpty')->willReturn($value === NULL);
    $items->method('getFieldDefinition')->willReturn($definition);
    $node = $this->createMock(NodeInterface::class);
    $node->method('getEntityTypeId')->willReturn('node');
    $node->method('isPublished')->willReturn(TRUE);
    $node->method('getFields')->willReturn(['field_free_service' => $items]);
    $items->method('getEntity')->willReturn($node);

    $context = $this->createMock(ExecutionContextInterface::class);
    if ($violation) {
      $builder = $this->createMock(ConstraintViolationBuilderInterface::class);
      $builder->method('atPath')->willReturnSelf();
      $builder->expects($this->once())->method('addViolation');
      $context->expects($this->once())->method('buildViolation')->willReturn($builder);
    }
    else {
      $context->expects($this->never())->method('buildViolation');
    }

    $this->createValidator($context)->validate($node, new ServiceRequireOnPublishConstraint());
  }

  /**
   * Data provider for testBooleanField().
   */
  public static function providerBooleanField(): array {
    return [
      'free service selected' => [0, FALSE],
      'has costs selected' => [1, FALSE],
      'nothing selected' => [NULL, TRUE],
    ];
  }

  /**
   * Tests that the price is required on publish only for services with costs.
   */
  #[DataProvider('providerPriceField')]
  public function testPriceField(?string $free_service, bool $published, bool $violation): void {
    $definition = $this->createMock(FieldConfigInterface::class);
    $definition->method('getType')->willReturn('string');
    $definition->method('getName')->willReturn('field_price');
    $definition->method('getLabel')->willReturn('Price');
    $definition->method('getThirdPartySetting')->willReturnMap([
      ['require_on_publish', 'require_on_publish', FALSE, TRUE],
      ['require_on_publish', 'warn_on_empty', FALSE, FALSE],
    ]);
    $items = $this->createMock(FieldItemListInterface::class);
    $items->method('getFieldDefinition')->willReturn($definition);
    $items->method('getName')->willReturn('field_price');
    $items->method('isEmpty')->willReturn(TRUE);

    $node = $this->createMock(NodeInterface::class);
    $node->method('getEntityTypeId')->willReturn('node');
    $node->method('bundle')->willReturn('service');
    $node->method('isPublished')->willReturn($published);
    $node->method('hasField')->willReturnMap([
      ['field_free_service', TRUE],
      ['moderation_state', FALSE],
    ]);
    $node->method('get')->with('field_free_service')->willReturn($this->createValueList($free_service));
    $node->method('getFields')->willReturn(['field_price' => $items]);
    $items->method('getEntity')->willReturn($node);

    $context = $this->createMock(ExecutionContextInterface::class);
    if ($violation) {
      $builder = $this->createMock(ConstraintViolationBuilderInterface::class);
      $builder->method('atPath')->willReturnSelf();
      $builder->expects($this->once())->method('addViolation');
      $context->expects($this->once())->method('buildViolation')->willReturn($builder);
    }
    else {
      $context->expects($this->never())->method('buildViolation');
    }

    $this->createValidator($context)->validate($node, new ServiceRequireOnPublishConstraint());
  }

  /**
   * Data provider for testPriceField().
   */
  public static function providerPriceField(): array {
    return [
      'has costs, publish' => ['1', TRUE, TRUE],
      'has costs, draft' => ['1', FALSE, FALSE],
      'free, publish' => ['0', TRUE, FALSE],
      'nothing selected, publish' => [NULL, TRUE, FALSE],
    ];
  }

  /**
   * Creates a field item list returning the given value.
   */
  private function createValueList(?string $value): FieldItemList {
    $list = $this->getMockBuilder(FieldItemList::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['__get'])
      ->getMock();
    $list->method('__get')->with('value')->willReturn($value);
    return $list;
  }

  /**
   * Creates an empty required-on-publish field item list.
   */
  private function createEmptyRequiredOnPublishItems(string $field_name, Paragraph $paragraph): FieldItemListInterface {
    $definition = $this->createMock(FieldConfigInterface::class);
    $definition->method('getName')->willReturn($field_name);
    $definition->method('getLabel')->willReturn($field_name);
    $definition->method('getThirdPartySetting')->willReturnMap([
      ['require_on_publish', 'require_on_publish', FALSE, TRUE],
      ['require_on_publish', 'warn_on_empty', FALSE, FALSE],
    ]);
    $items = $this->createMock(FieldItemListInterface::class);
    $items->method('getFieldDefinition')->willReturn($definition);
    $items->method('getName')->willReturn($field_name);
    $items->method('isEmpty')->willReturn(TRUE);
    $items->method('getEntity')->willReturn($paragraph);
    return $items;
  }

  /**
   * Validates a host referencing a paragraph without a saved parent.
   */
  private function validateHost(bool $published): void {
    $definition = $this->createMock(FieldConfigInterface::class);
    $definition->method('getType')->willReturn('entity_reference_revisions');
    $definition->method('getSetting')->with('target_type')->willReturn('paragraph');
    $definition->method('getName')->willReturn('field_paragraphs');
    $items = $this->createMock(FieldItemList::class);
    $items->method('getFieldDefinition')->willReturn($definition);
    $items->method('getIterator')->willReturn(new \ArrayIterator([
      (object) ['entity' => $this->createParagraph()],
    ]));
    $node = $this->createMock(NodeInterface::class);
    $node->method('getEntityTypeId')->willReturn('node');
    $node->method('isPublished')->willReturn($published);
    $node->method('getFields')->willReturn(['field_paragraphs' => $items]);

    $context = $this->createMock(ExecutionContextInterface::class);
    if ($published) {
      $builder = $this->createMock(ConstraintViolationBuilderInterface::class);
      $builder->expects($this->once())->method('atPath')
        ->with('field_paragraphs[0].field_text')->willReturnSelf();
      $builder->expects($this->once())->method('addViolation');
      $context->expects($this->once())->method('buildViolation')->willReturn($builder);
    }
    else {
      $context->expects($this->never())->method('buildViolation');
    }

    $this->createValidator($context)->validate($node, new ServiceRequireOnPublishConstraint());
  }

  /**
   * Creates a published paragraph with an empty required-on-publish field.
   */
  private function createParagraph(): Paragraph {
    $definition = $this->createMock(FieldConfigInterface::class);
    $definition->method('getType')->willReturn('string');
    $definition->method('getName')->willReturn('field_text');
    $definition->method('getLabel')->willReturn('Text');
    $definition->method('getThirdPartySetting')->willReturnMap([
      ['require_on_publish', 'require_on_publish', FALSE, TRUE],
      ['require_on_publish', 'warn_on_empty', FALSE, FALSE],
    ]);
    $items = $this->createMock(FieldItemListInterface::class);
    $items->method('getFieldDefinition')->willReturn($definition);
    $items->method('isEmpty')->willReturn(TRUE);
    $paragraph = $this->createMock(Paragraph::class);
    $paragraph->method('getEntityTypeId')->willReturn('paragraph');
    $paragraph->method('getParentEntity')->willReturn(NULL);
    $paragraph->method('isPublished')->willReturn(TRUE);
    $paragraph->method('getFields')->willReturn(['field_text' => $items]);
    $items->method('getEntity')->willReturn($paragraph);

    return $paragraph;
  }

  /**
   * Creates the validator with paragraph support enabled.
   */
  private function createValidator(ExecutionContextInterface $context): ServiceRequireOnPublishConstraintValidator {
    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $module_handler->method('moduleExists')->with('paragraphs')->willReturn(TRUE);
    $validator = new ServiceRequireOnPublishConstraintValidator(
      $module_handler,
      new RequestStack(),
      $this->createMock(MessengerInterface::class),
    );
    $validator->initialize($context);

    return $validator;
  }

}
