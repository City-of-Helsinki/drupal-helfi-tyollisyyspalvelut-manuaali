<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Tests adding the copy link button to the search page form.
 *
 * @group hel_tpm_url_shortener
 */
final class SearchFormAlterTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'link',
    'path_alias',
    'redirect',
    'hel_tpm_url_shortener',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Runs the module's form alter on a search page exposed form.
   */
  private function alterSearchForm(array $form = []): array {
    $form += ['#theme' => ['views_exposed_form__solr_service_search__page']];
    hel_tpm_url_shortener_form_alter($form, new FormState(), 'views_exposed_form');
    return $form;
  }

  /**
   * Logged-in users get the copy link button.
   */
  public function testAuthenticatedUserGetsButton(): void {
    $this->setUpCurrentUser();

    $this->assertArrayHasKey('short_url_form', $this->alterSearchForm());
  }

  /**
   * Anonymous users do not get the copy link button.
   */
  public function testAnonymousUserGetsNoButton(): void {
    $this->assertArrayNotHasKey('short_url_form', $this->alterSearchForm());
  }

  /**
   * The form varies by login state, so cached copies are not shared.
   */
  public function testFormVariesByLoginState(): void {
    $form = $this->alterSearchForm();

    $this->assertContains('user.roles:authenticated', $form['#cache']['contexts'] ?? []);
  }

  /**
   * Exposed forms without theme suggestions are left alone.
   */
  public function testFormWithoutThemeIsIgnored(): void {
    $this->setUpCurrentUser();
    $form = [];
    hel_tpm_url_shortener_form_alter($form, new FormState(), 'views_exposed_form');

    $this->assertArrayNotHasKey('short_url_form', $form);
  }

  /**
   * The search page library declares the library it calls into.
   */
  public function testViewsLibraryDependsOnBaseLibrary(): void {
    $library = $this->container->get('library.discovery')
      ->getLibraryByName('hel_tpm_url_shortener', 'url_shortener_views');

    $this->assertContains('hel_tpm_url_shortener/url_shortener', $library['dependencies']);
  }

}
