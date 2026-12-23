<?php

namespace Drupal\hel_tpm_url_shortener\Entity;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hel_tpm_url_shortener\ShortenerredirectInterface;
use Drupal\link\LinkItemInterface;

/**
 * Defines the shortenerredirect entity class.
 *
 * @ContentEntityType(
 *   id = "shortenerredirect",
 *   label = @Translation("Shortener Redirect"),
 *   label_collection = @Translation("Shortener Redirects"),
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "list_builder" = "Drupal\hel_tpm_url_shortener\ShortenerredirectListBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *     "form" = {
 *       "add" = "Drupal\hel_tpm_url_shortener\Form\ShortenerredirectForm",
 *       "edit" = "Drupal\hel_tpm_url_shortener\Form\ShortenerredirectForm",
 *       "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm"
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *     }
 *   },
 *   base_table = "shortenerredirect",
 *   admin_permission = "access shortenerredirect overview",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "id",
 *     "uuid" = "uuid"
 *   },
 *   links = {
 *     "add-form" = "/admin/content/shortenerredirect/add",
 *     "canonical" = "/shortenerredirect/{shortenerredirect}",
 *     "edit-form" = "/admin/content/shortenerredirect/{shortenerredirect}/edit",
 *     "delete-form" = "/admin/content/shortenerredirect/{shortenerredirect}/delete",
 *     "collection" = "/admin/content/shortenerredirect"
 *   },
 * )
 */
class Shortenerredirect extends ContentEntityBase implements ShortenerredirectInterface {

  use EntityChangedTrait;
  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function getCreatedTime() {
    return $this->get('created')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setCreatedTime($timestamp) {
    $this->set('created', $timestamp);
    return $this;
  }

  /**
   * Set last usage.
   *
   * @param string $timestamp
   *   Unix timestamp.
   *
   * @return void
   *   Void.
   */
  public function setLastUsage($timestamp) {
    $this->set('last_usage', $timestamp);
  }

  /**
   * Removes the 'internal:' prefix the link widget adds to a short path.
   *
   * @param string $uri
   *   The short path as stored or entered.
   *
   * @return string
   *   The path as matched against the request, for example /abc123.
   */
  public static function normalizeShortPath(string $uri): string {
    return str_starts_with($uri, 'internal:') ? substr($uri, strlen('internal:')) : $uri;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage) {
    parent::preSave($storage);
    // The redirect subscriber matches the stored value against the request
    // path, so it must be stored without the prefix the link widget adds.
    if (!$this->get('shortened_link')->isEmpty()) {
      $this->get('shortened_link')->uri = static::normalizeShortPath((string) $this->get('shortened_link')->uri);
    }
    // The redirect source widget splits the query string from the path, but the
    // target is stored and read as one string, so put them back together.
    $target = $this->get('redirect_source')->first();
    if ($target && $target->query) {
      $target->setValue(['path' => $target->path . '?' . UrlHelper::buildQuery($target->query)]);
    }
    // ShortUrlService finds an existing link for a page by this hash, so it
    // must follow the target when the target is changed in the admin form.
    $this->set('hash', md5((string) $this->getRedirectSource()));
  }

  /**
   * Short url getter.
   *
   * @return string
   *   Shortened link uri.
   */
  public function getShortUrl() {
    // phpcs:ignore entities cannot have dependency injection.
    return \Drupal::request()->getSchemeAndHttpHost() . $this->shortened_link->uri;
  }

  /**
   * Redirect source getter.
   *
   * @return mixed
   *   Path to redirection source.
   */
  public function getRedirectSource() {
    return $this->redirect_source->path;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {

    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['hash'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Hash'))
      ->setSetting('max_length', 64)
      ->setDescription(t('The redirect hash.'));

    $fields['redirect_source'] = BaseFieldDefinition::create('redirect_source')
      ->setLabel(t('Target page'))
      ->setDescription(t('The page the short link redirects to.'))
      ->setRequired(TRUE)
      ->setTranslatable(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'redirect_link',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['shortened_link'] = BaseFieldDefinition::create('link')
      ->setLabel(t('Short path'))
      ->setDescription(t('The path of the short link, for example /abc123. It must not be an existing page on the site.'))
      ->setRequired(TRUE)
      ->setTranslatable(FALSE)
      ->setSettings([
        'link_type' => LinkItemInterface::LINK_GENERIC,
        'title' => DRUPAL_DISABLED,
      ])
      ->addConstraint('ShortenedLink')
      ->setDisplayOptions('form', [
        'type' => 'link',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Authored on'))
      ->setDescription(t('The time that the shortenerredirect was created.'))
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'timestamp',
        'weight' => 20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('form', [
        'type' => 'datetime_timestamp',
        'weight' => 20,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the shortenerredirect was last edited.'));

    $fields['last_usage'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Last usage'))
      ->setDescription(t('The last time short link has been used'));

    return $fields;
  }

}
