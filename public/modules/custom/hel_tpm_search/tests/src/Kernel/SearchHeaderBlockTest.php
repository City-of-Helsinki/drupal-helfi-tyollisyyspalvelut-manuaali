<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the search header block.
 *
 * @see \Drupal\hel_tpm_search\Plugin\Block\SearchHeaderBlock
 */
#[Group('hel_tpm_search')]
#[RunTestsInSeparateProcesses]
final class SearchHeaderBlockTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'block',
    'search_api',
    'hel_tpm_search',
  ];

  /**
   * Tests that the block renders one heading named by its visible text.
   */
  public function testHeading(): void {
    $block = $this->container->get('plugin.manager.block')->createInstance('search_header');
    $build = $block->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $dom = new \DOMDocument();
    $dom->loadHTML('<!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
    $headings = $dom->getElementsByTagName('h1');

    $this->assertCount(1, $headings);
    $this->assertSame('Search for services suitable for you', trim($headings->item(0)->textContent));
    // The visible text names the heading; an aria-label would only repeat it.
    $this->assertFalse($headings->item(0)->hasAttribute('aria-label'));
  }

}
