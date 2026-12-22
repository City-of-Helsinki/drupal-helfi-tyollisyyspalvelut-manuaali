<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Form\FormState;
use Drupal\hel_tpm_url_shortener\Form\ShortenUrlLinkForm;
use Drupal\hel_tpm_url_shortener\Form\ShortenUrlLinkFormViews;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests the short link forms.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortenUrlLinkFormTest extends KernelTestBase {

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
    $this->installEntitySchema('shortenerredirect');
    $this->container->get('router.builder')->rebuild();

    $request = Request::create('/');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
  }

  /**
   * Submits the block form and returns the AJAX callback's short URL.
   */
  private function submitBlockForm(string $current_path): string {
    $form_object = ShortenUrlLinkForm::create($this->container);
    $form_state = (new FormState())->setValues(['current_path' => $current_path]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);

    $form = [];
    $response = $form_object->customSubmitAjax($form, $form_state);
    $this->assertInstanceOf(AjaxResponse::class, $response);
    $commands = $response->getCommands();
    $this->assertSame('shortUrlCommand', $commands[0]['command']);
    return $commands[0]['shortUrl'];
  }

  /**
   * The submitted current path is turned into a short link.
   */
  public function testBlockFormCreatesShortLink(): void {
    $short_url = $this->submitBlockForm('/user/login?keys=test');

    $this->assertMatchesRegularExpression('#^https?://[^/]+/[A-Za-z0-9]{6}$#', $short_url);
  }

  /**
   * A path that cannot get a short link returns an empty URL, not an error.
   */
  public function testBlockFormInvalidPathReturnsEmptyUrl(): void {
    $this->assertSame('', $this->submitBlockForm('/no-such-page'));
  }

  /**
   * The search page form keeps current_path disabled.
   *
   * The Views variant sits inside the exposed search form, which is submitted
   * with GET. A disabled input is not submitted, so it stays out of the
   * search URL.
   */
  public function testViewsFormCurrentPathIsDisabled(): void {
    $form = $this->container->get('form_builder')->getForm(ShortenUrlLinkFormViews::class);

    $this->assertTrue($form['wrapper']['current_path']['#disabled']);
  }

}
