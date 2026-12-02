<?php

declare(strict_types=1);

namespace Drupal\service_manual_workflow\Plugin\Validation\Constraint;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\hel_tpm_forms\ServiceTimeAndPlaceFieldVisibility;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\require_on_publish\Plugin\Validation\Constraint\RequireOnPublishValidator;
use Symfony\Component\Validator\Constraint;

/**
 * Validates the Service Require on Publish constraint.
 */
final class ServiceRequireOnPublishConstraintValidator extends RequireOnPublishValidator {

  /**
   * Holds a list of additional states indicating readiness for publishing.
   */
  protected const ADDITIONAL_PUBLISHED_STATE_IDS = [
    'ready_to_publish',
  ];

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
    // value. A boolean is empty only when no value has been selected.
    if ($items->getFieldDefinition()->getType() === 'boolean' && !$items->isEmpty()) {
      return;
    }

    parent::validateField($items, $is_published, $constraint);
  }

  /**
   * {@inheritdoc}
   *
   * Same as the parent implementation, but skips paragraph fields that are
   * hidden by the paragraph's own values, e.g. the service_time_and_place
   * fields not shown for the selected service channel or date selection.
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
            ->atPath("{$field_name}[$delta].$subname")
            ->addViolation();
        }
      }
    }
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
