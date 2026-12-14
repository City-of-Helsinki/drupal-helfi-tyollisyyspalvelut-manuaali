<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_group\Plugin\views\area;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\group\GroupMembershipLoaderInterface;
use Drupal\views\Attribute\ViewsArea;
use Drupal\views\Plugin\views\area\TextCustom;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Text area shown only to users who hold given group roles in any group.
 *
 * Use it as the "No results behavior" of a block display that has "Hide block
 * if the view output is empty" enabled. When the current user holds none of
 * the configured group roles, the area is treated as empty, so the whole block
 * (including its title) is hidden. Otherwise, the text is shown as usual.
 */
#[ViewsArea("hel_tpm_group_group_role_text")]
final class GroupRoleText extends TextCustom implements CacheableDependencyInterface {

  /**
   * Cache tag invalidated whenever any group membership changes.
   *
   * The display cache metadata is calculated once and stored in the view
   * config, so a per-user tag cannot be used here.
   */
  private const MEMBERSHIP_LIST_CACHE_TAG = 'group_content_list:plugin:group_membership';

  /**
   * Whether the current user holds a configured role, keyed by user ID.
   *
   * @var bool[]
   */
  private array $hasRole = [];

  /**
   * Constructs a GroupRoleText area plugin.
   *
   * @param array $configuration
   *   Plugin configuration.
   * @param string $plugin_id
   *   Plugin ID.
   * @param mixed $plugin_definition
   *   Plugin definition.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\group\GroupMembershipLoaderInterface $membershipLoader
   *   The group membership loader.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly AccountInterface $currentUser,
    private readonly GroupMembershipLoaderInterface $membershipLoader,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('current_user'),
      $container->get('group.membership_loader'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    $options['group_roles'] = ['default' => []];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    parent::buildOptionsForm($form, $form_state);

    $role_options = [];
    /** @var \Drupal\group\Entity\GroupRoleInterface $role */
    foreach ($this->entityTypeManager->getStorage('group_role')->loadMultiple() as $role) {
      if ($role->getScope() !== 'individual') {
        continue;
      }
      $role_options[$role->id()] = Html::escape($role->getGroupType()->label() . ': ' . $role->label());
    }

    $form['group_roles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Group roles'),
      '#options' => $role_options,
      '#default_value' => $this->options['group_roles'],
      '#description' => $this->t('The text is shown only to users who have at least one of these roles in any group. For other users the area is empty, so a block display with "Hide block if the view output is empty" is hidden entirely.'),
      '#required' => TRUE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function submitOptionsForm(&$form, FormStateInterface $form_state) {
    $roles = $form_state->getValue(['options', 'group_roles']) ?? [];
    $form_state->setValue(['options', 'group_roles'], array_values(array_filter($roles)));
    parent::submitOptionsForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function adminSummary() {
    $roles = array_filter($this->options['group_roles']);
    return $roles ? implode(', ', $roles) : new TranslatableMarkup('No group roles selected');
  }

  /**
   * {@inheritdoc}
   */
  public function isEmpty() {
    if (!$this->currentUserHasGroupRole()) {
      return TRUE;
    }
    return parent::isEmpty();
  }

  /**
   * {@inheritdoc}
   */
  public function render($empty = FALSE) {
    if (!$this->currentUserHasGroupRole()) {
      return [];
    }
    return parent::render($empty);
  }

  /**
   * Checks whether the current user holds a configured role in any group.
   *
   * @return bool
   *   TRUE if the user has at least one of the configured group roles.
   */
  private function currentUserHasGroupRole(): bool {
    $uid = (int) $this->currentUser->id();
    if (!isset($this->hasRole[$uid])) {
      $roles = array_values(array_filter($this->options['group_roles']));
      $this->hasRole[$uid] = $uid > 0
        && $roles !== []
        && $this->membershipLoader->loadByUser($this->currentUser, $roles) !== [];
    }
    return $this->hasRole[$uid];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts() {
    return ['user'];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags() {
    return [self::MEMBERSHIP_LIST_CACHE_TAG];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    return Cache::PERMANENT;
  }

}
