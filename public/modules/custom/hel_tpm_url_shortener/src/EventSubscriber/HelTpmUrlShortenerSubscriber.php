<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_url_shortener\EventSubscriber;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\PageCache\ResponsePolicy\KillSwitch;
use Drupal\Core\Routing\LocalRedirectResponse;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects short links to their target paths.
 */
class HelTpmUrlShortenerSubscriber implements EventSubscriberInterface {

  /**
   * Constructs event subscriber.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Entity type manager.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   Time service.
   * @param \Drupal\Core\PageCache\ResponsePolicy\KillSwitch $pageCacheKillSwitch
   *   Page cache kill switch.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
    private readonly KillSwitch $pageCacheKillSwitch,
  ) {}

  /**
   * Redirects the request if its path is a short link.
   *
   * @param \Symfony\Component\HttpKernel\Event\RequestEvent $event
   *   The request event.
   */
  public function onKernelRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }

    // Short links are a single path segment. Skip the lookup for all other
    // paths, as this runs on every request.
    $uri = $event->getRequest()->getPathInfo();
    if (!preg_match('#^/[^/]+$#', $uri)) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage('shortenerredirect');
    $result = $storage->getQuery()
      ->condition('shortened_link', $uri)
      ->accessCheck(FALSE)
      ->range(0, 1)
      ->execute();
    if (empty($result)) {
      return;
    }

    /** @var \Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect $link */
    $link = $storage->load(reset($result));
    $link->setLastUsage($this->time->getRequestTime());
    $link->save();

    // Every use must reach this subscriber to keep last_usage current, so the
    // redirect must not be stored in the page cache.
    $this->pageCacheKillSwitch->trigger();
    $event->setResponse(new LocalRedirectResponse($link->getRedirectSource()));
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Run before the router listener (32), which would otherwise throw a 404
    // for the short link path.
    return [
      KernelEvents::REQUEST => ['onKernelRequest', 35],
    ];
  }

}
