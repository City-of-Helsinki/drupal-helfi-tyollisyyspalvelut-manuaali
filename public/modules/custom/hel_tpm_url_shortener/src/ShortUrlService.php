<?php

namespace Drupal\hel_tpm_url_shortener;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Short url service service.
 */
class ShortUrlService {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * Entity types that can be short linked.
   *
   * @var string[]
   */
  protected $entityTypes = [
    '_entity',
    'node',
  ];

  /**
   * Constructs a ShortUrlService object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, RequestStack $request_stack) {
    $this->entityTypeManager = $entity_type_manager;
    $this->requestStack = $request_stack;
  }

  /**
   * Generate short url.
   *
   * @return \Drupal\Core\Entity\EntityInterface|false
   *   Returns shortenrredirect entity if link can be generated.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  public function generateShortLink($redirect_path) {
    // Protocol-relative input would be parsed as a host name, not a path.
    if (str_starts_with($redirect_path, '//')) {
      return FALSE;
    }
    try {
      $url = Url::fromUserInput($redirect_path);
    }
    catch (\InvalidArgumentException) {
      return FALSE;
    }

    // Don't generate url to unrouted url.
    if ($url->isExternal() || !$url->isRouted() || !$url->access()) {
      return FALSE;
    }

    $url = $this->filterQueryParams($url);

    $hash = md5($url->toString());
    $shortlink = $this->shortLinkExists($hash);
    if (!$shortlink) {
      $short_properties = [
        'hash' => $hash,
        'redirect_source' => $url->toString(),
        'shortened_link' => $this->generateUnusedShortPath(),
      ];
      $shortlink = $this->entityTypeManager->getStorage('shortenerredirect')->create($short_properties);
      $shortlink->save();
    }

    return $shortlink;
  }

  /**
   * Check if short link exists.
   *
   * @param string $hash
   *   Link hash to avoid duplication.
   *
   * @return \Drupal\Core\Entity\EntityInterface|false|null
   *   Shortenerredirect entity
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  protected function shortLinkExists($hash) {
    $entity_storage = $this->entityTypeManager->getStorage('shortenerredirect');
    $result = $entity_storage->getQuery()
      ->condition('hash', $hash)
      ->accessCheck()
      ->execute();
    if (empty($result)) {
      return FALSE;
    }
    return $entity_storage->load(reset($result));
  }

  /**
   * Generates a short path that no other short link uses.
   *
   * @return string
   *   The short path, for example /abc123.
   *
   * @throws \RuntimeException
   *   If no unused path is found after several attempts.
   */
  protected function generateUnusedShortPath(): string {
    $storage = $this->entityTypeManager->getStorage('shortenerredirect');
    for ($attempt = 0; $attempt < 10; $attempt++) {
      $path = '/' . $this->generateRandomString();
      $in_use = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('shortened_link', $path)
        ->count()
        ->execute();
      if (!$in_use) {
        return $path;
      }
    }
    throw new \RuntimeException('Could not generate an unused short path.');
  }

  /**
   * Generate random alphanumeric string.
   *
   * @param int $length
   *   Length of shortened url string.
   *
   * @return string
   *   String used in shortened link.
   */
  protected function generateRandomString($length = 6) {
    // No vowels, so codes cannot spell words.
    $sets = ['abcdfghjkmnpqrstvwxyz', 'ABCDFGHJKLMNPQRSTVWXYZ', '0123456789'];
    $all = implode('', $sets);
    // One character from each set, the rest from any set.
    $chars = [];
    foreach ($sets as $set) {
      $chars[] = $set[random_int(0, strlen($set) - 1)];
    }
    while (count($chars) < $length) {
      $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    // Fisher-Yates shuffle, so the guaranteed characters are not always first.
    for ($i = count($chars) - 1; $i > 0; $i--) {
      $j = random_int(0, $i);
      [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
  }

  /**
   * Filters query parameters from the given URL.
   *
   * Removes defined unnecessary query parameters from the URL.
   *
   * @param \Drupal\Core\Url $url
   *   The current URL object to process.
   *
   * @return \Drupal\Core\Url
   *   A URL object with the filtered query parameters.
   */
  protected function filterQueryParams(Url $url) {
    $bl = [
      'current_path',
      'form_build_id',
      'form_token',
      'form_id',
    ];
    $params = $url->getOptions();
    $params['query'] = array_diff_key($params['query'] ?? [], array_flip($bl));
    $url->setOptions($params);
    return $url;
  }

}
