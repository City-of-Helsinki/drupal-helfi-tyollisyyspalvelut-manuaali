<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_dropdown_filter\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\hel_tpm_dropdown_filter\Hook\DropdownFilterThemeHooks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the template variables of the dropdown filter widget.
 *
 * @see \Drupal\hel_tpm_dropdown_filter\Hook\DropdownFilterThemeHooks::preprocessDropdownFilter()
 */
#[Group('hel_tpm_dropdown_filter')]
final class DropdownFilterThemeHooksTest extends UnitTestCase {

  /**
   * Tests the element of the filter label.
   *
   * @param string|null $tag
   *   The #dropdown_label_tag property, or NULL to leave it out.
   * @param string $expected
   *   The expected label_tag variable.
   */
  #[DataProvider('providerLabelTag')]
  public function testLabelTag(?string $tag, string $expected): void {
    $element = [
      '#id' => 'edit-age',
      '#name' => 'age',
      '#title' => 'Age',
      '#value' => [],
    ];
    if ($tag !== NULL) {
      $element['#dropdown_label_tag'] = $tag;
    }
    $variables = ['element' => $element];

    $hooks = new DropdownFilterThemeHooks();
    $hooks->setStringTranslation($this->getStringTranslationStub());
    $hooks->preprocessDropdownFilter($variables);

    $this->assertSame($expected, $variables['label_tag']);
  }

  /**
   * Data provider for testLabelTag().
   *
   * @return array
   *   The tag property and the expected label tag.
   */
  public static function providerLabelTag(): array {
    return [
      'default' => [NULL, 'span'],
      'span' => ['span', 'span'],
      'h2' => ['h2', 'h2'],
      'h3' => ['h3', 'h3'],
      'h6' => ['h6', 'h6'],
      'h1 is not allowed' => ['h1', 'span'],
      'other elements are not allowed' => ['div', 'span'],
      'markup is not allowed' => ['h3 onclick="alert(1)"', 'span'],
    ];
  }

}
