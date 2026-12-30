<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Drupal\KernelTests\KernelTestBase;

/**
 * Test description.
 *
 * @group hel_tpm_url_shortener
 */
final class GarbageCollectorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system',
    'user',
    'field',
    'hel_tpm_url_shortener',
    'redirect',
    'path_alias',
    'link',
  ];

  /**
   * Garbage collector service.
   */
  private mixed $garbageCollector;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('shortenerredirect');
    // The redirect module removes redirects to entities that are deleted.
    $this->installEntitySchema('redirect');
    $this->garbageCollector = \Drupal::service('hel_tpm_url_shortener.garbage_collector');

    $datetime = new DrupalDateTime('-2 years');
    Shortenerredirect::create([
      'redirect_source' => '<front>',
      'shortened_link' => '<front>',
      'created' => $datetime->getTimestamp(),
      'changed' => $datetime->getTimestamp(),
    ])->save();

    Shortenerredirect::create([
      'redirect_source' => '<front>',
      'shortened_link' => '<front>',
      'created' => $datetime->getTimestamp(),
      'changed' => $datetime->getTimestamp(),
      'last_usage' => $datetime->add(\DateInterval::createFromDateString('1 year 6 months'))->getTimestamp(),
    ])->save();

    Shortenerredirect::create([
      'redirect_source' => '<front>',
      'shortened_link' => '<front>',
      'created' => $datetime->getTimestamp(),
      'changed' => $datetime->getTimestamp(),
    ])->save();
  }

  /**
   * Tests the functionality of the garbage collector.
   *
   * @return void
   *   Return nothing.
   */
  public function testGarbageCollector(): void {
    $this->garbageCollector->collect();
    $queue = $this->garbageCollector->getQueue();
    $this->assertEquals(1, $queue->numberOfItems());
    $item = $queue->claimItem();
    $this->assertNotEmpty($item->data);
    $this->assertArrayHasKey('1', $item->data);
    $this->assertArrayHasKey('id', $item->data[1]);
    $this->assertEquals('1', $item->data[1]['id']);
  }

  /**
   * Expired links are queued in batches of at most 50.
   */
  public function testExpiredLinksAreQueuedInBatches(): void {
    $old = (new DrupalDateTime('-2 years'))->getTimestamp();
    for ($i = 0; $i < 120; $i++) {
      Shortenerredirect::create([
        'redirect_source' => '<front>',
        'shortened_link' => '<front>',
        'created' => $old,
        'changed' => $old,
      ])->save();
    }

    $this->garbageCollector->collect();

    // 121 expired links: the one from setUp() and the 120 above.
    $queue = $this->garbageCollector->getQueue();
    $this->assertEquals(3, $queue->numberOfItems());
    $total = 0;
    while ($item = $queue->claimItem()) {
      $this->assertLessThanOrEqual(50, count($item->data));
      $total += count($item->data);
      $queue->deleteItem($item);
    }
    $this->assertSame(121, $total);
  }

  /**
   * The queue worker deletes the queued links and keeps the others.
   */
  public function testQueueWorkerDeletesQueuedLinks(): void {
    $this->garbageCollector->collect();
    $item = $this->garbageCollector->getQueue()->claimItem();
    $worker = $this->container->get('plugin.manager.queue_worker')
      ->createInstance('hel_tpm_url_shortener_garbage_queue_worker');

    $worker->processItem($item->data);

    $this->assertNull(Shortenerredirect::load(1));
    $this->assertNotNull(Shortenerredirect::load(2));
    $this->assertNotNull(Shortenerredirect::load(3));
  }

  /**
   * The queue worker skips links that are already deleted.
   */
  public function testQueueWorkerSkipsMissingLinks(): void {
    $worker = $this->container->get('plugin.manager.queue_worker')
      ->createInstance('hel_tpm_url_shortener_garbage_queue_worker');

    $worker->processItem([999 => ['id' => 999], 1 => ['id' => 1]]);

    $this->assertNull(Shortenerredirect::load(1));
  }

  /**
   * Cron collects garbage at most once a day.
   */
  public function testCronCollectsOncePerDay(): void {
    $queue = $this->garbageCollector->getQueue();

    _hel_tpm_url_shortener_garbage_collection();
    _hel_tpm_url_shortener_garbage_collection();
    $this->assertEquals(1, $queue->numberOfItems());

    $this->container->get('state')->set(
      'hel_tpm_url_shortener_garbage_collector_last_run',
      (new DrupalDateTime('-2 days'))->getTimestamp(),
    );
    _hel_tpm_url_shortener_garbage_collection();
    $this->assertEquals(2, $queue->numberOfItems());
  }

}
