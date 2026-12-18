<?php

declare(strict_types=1);

namespace Drupal\service_manual_workflow\Plugin\Validation\Constraint;

use Drupal\content_moderation\ModerationInformationInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\hel_tpm_forms\ServiceTimeAndPlaceFieldVisibility;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\require_on_publish\Plugin\Validation\Constraint\RequireOnPublishValidator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Constraint;

/**
 * Validates the Service Require on Publish constraint.
 */
final class ServiceRequireOnPublishConstraintValidator extends RequireOnPublishValidator {

  /**
   * Constructs a ServiceRequireOnPublishConstraintValidator object.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger.
   * @param \Drupal\content_moderation\ModerationInformationInterface|null $moderation_info
   *   The moderation information service.
   * @param \Drupal\Core\Entity\EntityDisplayRepositoryInterface|null $entityDisplayRepository
   *   The entity display repository.
   */
  public function __construct(
    ModuleHandlerInterface $module_handler,
    RequestStack $request_stack,
    MessengerInterface $messenger,
    ?ModerationInformationInterface $moderation_info = NULL,
    protected ?EntityDisplayRepositoryInterface $entityDisplayRepository = NULL,
  ) {
    parent::__construct($module_handler, $request_stack, $messenger, $moderation_info);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('module_handler'),
      $container->get('request_stack'),
      $container->get('messenger'),
      $container->has('content_moderation.moderation_information')
        ? $container->get('content_moderation.moderation_information')
        : NULL,
      $container->get('entity_display.repository'),
    );
  }

  /**
   * Holds a list of additional states indicating readiness for publishing.
   */
  protected const ADDITIONAL_PUBLISHED_STATE_IDS = [
    'ready_to_publish',
  ];

  /**
   * The field type of telephone numbers with a title.
   */
  protected const TELEPHONE_WITH_TITLE_FIELD_TYPE = 'hel_tpm_telephone_with_title';

  /**
   * Service fields that are not required in ready to publish state.
   */
  protected const SERVICE_FIELDS_NOT_REQUIRED_ON_READY_TO_PUBLISH = [
    'field_service_req_speacialist',
    'field_service_coordination',
    'field_obligatoryness_freetext',
    'field_obligatoryness',
    'field_career_markings',
    'field_statements_unemployment',
    'field_statements',
    'field_service_suits_job_search',
    'field_responsible_updatee',
  ];

  /**
   * Determines the published status of the given entity.
   *
   * If the entity is a paragraph entity, its published status is determined
   * based on the parent entity. Otherwise, the published status is determined
   * directly from the given entity.
   *
   * @param mixed $entity
   *   The entity whose published status needs to be determined.
   *
   * @return bool
   *   TRUE if the entity is published, FALSE otherwise.
   */
  protected function determinePublishedStatus($entity): bool {
    if ($this->isParagraphEntity($entity)) {
      $parent = $entity->getParentEntity();
      // Unsaved hosts validate paragraph fields through their reference field.
      // A paragraph's own published flag does not reflect its host's state.
      if (!$parent) {
        return FALSE;
      }

      return $this->determineParagraphPublishedStatus($parent);
    }

    return $this->determineEntityPublishedStatus($entity);
  }

  /**
   * {@inheritdoc}
   */
  protected function validateField(FieldItemListInterface $items, bool $is_published, Constraint $constraint): void {
    // Fields hidden by the entity's own values are not validated.
    if (ServiceTimeAndPlaceFieldVisibility::isHiddenOnEntity($items->getEntity(), $items->getFieldDefinition()->getName())
      || $this->isHiddenServiceField($items)) {
      return;
    }

    if ($is_published && $this->isServiceReadyToPublishFieldExempt($items)) {
      return;
    }

    // The parent treats FALSE booleans as empty, but with radios (e.g.
    // field_free_service: "free" = 0, "has costs" = 1) FALSE is a selected
    // value. A boolean edited with radios is empty only when no value has
    // been selected. An unchecked single checkbox is still empty.
    if ($items->getFieldDefinition()->getType() === 'boolean'
      && !$items->isEmpty()
      && $this->isEditedWithRadios($items)) {
      return;
    }

    parent::validateField($items, $is_published, $constraint);

    if ($is_published) {
      $this->validateTelephoneTitles($items, $items->getFieldDefinition()->getName(), $constraint);
    }
  }

  /**
   * {@inheritdoc}
   *
   * Same as the parent implementation, but skips paragraph fields that are
   * hidden by the paragraph's own values, e.g. the service_time_and_place
   * fields not shown for the selected service channel or date selection.
   *
   * The violations are added at a property path of the reference field, e.g.
   * "field_service_time_and_location.0.entity.field_service_location". The
   * parent's "field[0].subfield" path is not a field name, so the form would
   * show the message as an entity level error without highlighting the field.
   * This matters for new hosts: their paragraphs have no parent yet, so they
   * are validated only through the host.
   *
   * @see \Drupal\hel_tpm_service_dates\Plugin\Field\FieldWidget\ServiceTimeAndPlaceWidgetWidget::errorElement()
   */
  protected function validateParagraphReferenceField(FieldItemListInterface $items, bool $is_published, Constraint $constraint): void {
    $field_name = $items->getFieldDefinition()->getName();

    foreach ($items as $delta => $item) {
      $paragraph = $item->entity;
      if (!$paragraph instanceof ParagraphInterface) {
        continue;
      }

      foreach ($paragraph->getFields() as $subfield) {
        $definition = $subfield->getFieldDefinition();
        if (!$definition instanceof FieldConfigInterface) {
          continue;
        }
        $subname = $definition->getName();
        if (ServiceTimeAndPlaceFieldVisibility::isHiddenOnEntity($paragraph, $subname)) {
          continue;
        }

        $empty = $subfield->isEmpty();
        $label = $definition->getLabel();

        // Draft/unpublished: only warn_on_empty.
        if (!$is_published) {
          if ($empty && $definition->getThirdPartySetting('require_on_publish', 'warn_on_empty', FALSE)) {
            $this->messenger->addWarning($this->t('@label may be empty until publishing.', ['@label' => $label]));
          }
          continue;
        }

        if ($empty && $definition->getThirdPartySetting('require_on_publish', 'require_on_publish', FALSE)) {
          $this->context
            ->buildViolation($constraint->message, ['@field_label' => $label])
            ->atPath("$field_name.$delta.entity.$subname")
            ->addViolation();
          continue;
        }

        $this->validateTelephoneTitles($subfield, "$field_name.$delta.entity.$subname", $constraint);
      }
    }
  }

  /**
   * Requires the titles of a telephone with title field on publish.
   *
   * A require on publish telephone with title field may be saved without a
   * title in an unpublished state. On publish every number needs a title.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $items
   *   The field items.
   * @param string $path
   *   The property path of the field.
   * @param \Symfony\Component\Validator\Constraint $constraint
   *   The constraint.
   *
   * @see \Drupal\hel_tpm_general\Plugin\Field\FieldType\TelephoneWithTitleItem::isTitleAlwaysRequired()
   */
  protected function validateTelephoneTitles(FieldItemListInterface $items, string $path, Constraint $constraint): void {
    $definition = $items->getFieldDefinition();
    if ($definition->getType() !== self::TELEPHONE_WITH_TITLE_FIELD_TYPE
      || !$definition instanceof FieldConfigInterface
      || !$definition->getThirdPartySetting('require_on_publish', 'require_on_publish', FALSE)
      || !$definition->getSetting('title_required')) {
      return;
    }

    $title_label = $definition->getSetting('title_label') ?: $this->t('Title');
    foreach ($items as $delta => $item) {
      if (trim((string) $item->value) === '' || trim((string) $item->title) !== '') {
        continue;
      }
      $this->context
        ->buildViolation($constraint->message, ['@field_label' => $title_label])
        ->atPath("$path.$delta.title")
        ->addViolation();
    }
  }

  /**
   * Checks whether the field is edited with radios on the default form.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $items
   *   The field items.
   *
   * @return bool
   *   TRUE if the field uses the options_buttons widget.
   */
  protected function isEditedWithRadios(FieldItemListInterface $items): bool {
    if (!$this->entityDisplayRepository) {
      return FALSE;
    }
    $entity = $items->getEntity();
    $component = $this->entityDisplayRepository
      ->getFormDisplay($entity->getEntityTypeId(), $entity->bundle())
      ->getComponent($items->getFieldDefinition()->getName());
    return ($component['type'] ?? NULL) === 'options_buttons';
  }

  /**
   * Checks whether a service field is hidden by another field's value.
   *
   * The price is shown only when "The service has costs" (1) is selected in
   * field_free_service.
   */
  protected function isHiddenServiceField(FieldItemListInterface $items): bool {
    $entity = $items->getEntity();
    if ($entity->getEntityTypeId() !== 'node'
      || $entity->bundle() !== 'service'
      || $items->getFieldDefinition()->getName() !== 'field_price'
      || !$entity->hasField('field_free_service')) {
      return FALSE;
    }

    return (string) $entity->get('field_free_service')->value !== '1';
  }

  /**
   * Checks whether a service field is exempt in ready to publish state.
   */
  protected function isServiceReadyToPublishFieldExempt(FieldItemListInterface $items): bool {
    $entity = $items->getEntity();
    $is_service_node = $entity->getEntityTypeId() === 'node'
      && $entity->bundle() === 'service';

    if (!$is_service_node || !$entity->hasField('moderation_state')) {
      return FALSE;
    }

    $moderation_state = $entity->get('moderation_state');

    if ($moderation_state->isEmpty()) {
      return FALSE;
    }

    $moderation_state_id = $moderation_state->value;
    $has_ready_to_publish_state = in_array($moderation_state_id, self::ADDITIONAL_PUBLISHED_STATE_IDS, TRUE);

    if (!$has_ready_to_publish_state) {
      return FALSE;
    }

    $field_definition = $items->getFieldDefinition();
    $field_name = $items->getName();

    return $field_definition instanceof FieldConfigInterface
      && in_array($field_name, self::SERVICE_FIELDS_NOT_REQUIRED_ON_READY_TO_PUBLISH, TRUE);
  }

  /**
   * Determines published status from workflow state when available.
   */
  protected function determineEntityPublishedStatus(ContentEntityInterface $entity): bool {
    if (!$this->moderationInfo || !$this->moderationInfo->isModeratedEntity($entity)) {
      return $entity->isPublished();
    }

    if (!$entity->hasField('moderation_state')) {
      return $entity->isPublished();
    }

    $moderation_state = $entity->get('moderation_state');

    if ($moderation_state->isEmpty()) {
      return $entity->isPublished();
    }

    $workflow = $this->moderationInfo->getWorkflowForEntity($entity);
    $state_id = $moderation_state->value;
    $state = $workflow?->getTypePlugin()->getState($state_id);

    if (!$state) {
      return $entity->isPublished();
    }

    return $this->isStatePublished($state);
  }

  /**
   * Determines published status for a paragraph based on its parent entity.
   */
  protected function determineParagraphPublishedStatus(ContentEntityInterface $parent): bool {
    if (
      $this->moderationInfo
      && $this->moderationInfo->isModeratedEntity($parent)
      && ($state_id = $this->getModerationStateFromRequest())
    ) {
      $workflow = $this->moderationInfo->getWorkflowForEntity($parent);
      $state = $workflow?->getTypePlugin()->getState($state_id);

      if ($state) {
        return $this->isStatePublished($state);
      }
    }

    $posted_status = $this->getStatusFromRequest();

    if ($posted_status !== NULL) {
      return $posted_status;
    }

    return $parent->isPublished();
  }

  /**
   * Checks whether the entity is a paragraph entity.
   */
  protected function isParagraphEntity(EntityInterface $entity): bool {
    return $this->moduleHandler->moduleExists('paragraphs')
      && $entity->getEntityTypeId() === 'paragraph';
  }

  /**
   * Checks whether a workflow state should be treated as published.
   */
  protected function isStatePublished($state): bool {
    return $state->isPublishedState()
      || in_array($state->id(), self::ADDITIONAL_PUBLISHED_STATE_IDS, TRUE);
  }

  /**
   * Gets the posted moderation state ID, if available.
   */
  protected function getModerationStateFromRequest(): ?string {
    $requestStack = $this->requestStack;

    if (!$requestStack->getCurrentRequest()->isMethod('POST')) {
      return NULL;
    }

    $moderation_state = $requestStack->getCurrentRequest()->get('moderation_state');

    if (!is_array($moderation_state) || !isset($moderation_state[0]['state'])) {
      return NULL;
    }

    return (string) $moderation_state[0]['state'];
  }

  /**
   * Gets the posted publication status, if available.
   */
  protected function getStatusFromRequest(): ?bool {
    $requestStack = $this->requestStack;

    if (!$requestStack->getCurrentRequest()->isMethod('POST')) {
      return NULL;
    }

    $status = $requestStack->getCurrentRequest()->get('status');

    if (!is_array($status) || !array_key_exists('value', $status)) {
      return NULL;
    }

    return (bool) $status['value'];
  }

}
