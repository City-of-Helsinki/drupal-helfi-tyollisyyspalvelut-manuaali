<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Render\RenderContext;
use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests saving short links through the admin entity form.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortenerredirectFormTest extends KernelTestBase {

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
    $this->installEntitySchema('shortenerredirect');
    $this->installConfig(['system']);
    $this->container->get('router.builder')->rebuild();

    $request = Request::create('/');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
  }

  /**
   * The form labels say which field is the target and which the short path.
   */
  public function testFieldLabelsDescribeTheirPurpose(): void {
    $fields = $this->container->get('entity_field.manager')->getBaseFieldDefinitions('shortenerredirect');

    $this->assertSame('Target page', (string) $fields['redirect_source']->getLabel());
    $this->assertSame('Short path', (string) $fields['shortened_link']->getLabel());
  }

  /**
   * Saving a generated link in the edit form keeps its short path.
   */
  public function testEditFormKeepsShortPath(): void {
    $link = Shortenerredirect::create([
      'redirect_source' => '/target-page?keys=test',
      'shortened_link' => '/AbC12x',
    ]);
    $link->save();

    $form_object = $this->container->get('entity_type.manager')
      ->getFormObject('shortenerredirect', 'edit')
      ->setEntity($link);
    $form = $this->container->get('form_builder')->getForm($form_object);
    $form_state = (new FormState())->setValues([
      'redirect_source' => [['path' => $form['redirect_source']['widget'][0]['path']['#default_value']]],
      'shortened_link' => [['uri' => $form['shortened_link']['widget'][0]['uri']['#default_value']]],
      'op' => 'Save',
    ]);
    // A page request provides a render context; the form logs a rendered link.
    $this->container->get('renderer')->executeInRenderContext(
      new RenderContext(),
      fn () => $this->container->get('form_builder')->submitForm($form_object, $form_state),
    );

    $this->assertSame([], $form_state->getErrors());
    $saved = Shortenerredirect::load($link->id());
    $this->assertSame('/AbC12x', $saved->get('shortened_link')->uri);
  }

  /**
   * The edit form opens without PHP warnings for users who may link anywhere.
   *
   * Core's link widget only parses the stored value for users with the 'link
   * to any page' permission, and it expects the value to have a scheme.
   */
  public function testEditFormOpensWithoutWarnings(): void {
    $this->setUpCurrentUser([], ['link to any page', 'access shortenerredirect overview']);
    $link = Shortenerredirect::create([
      'redirect_source' => '/target-page',
      'shortened_link' => '/AbC12x',
    ]);
    $link->save();

    $warnings = [];
    set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
      $warnings[] = $message;
      return TRUE;
    }, E_WARNING);
    try {
      $form = $this->container->get('entity.form_builder')->getForm($link, 'edit');
    }
    finally {
      restore_error_handler();
    }

    $this->assertSame([], $warnings);
    $this->assertSame('/AbC12x', $form['shortened_link']['widget'][0]['uri']['#default_value']);
    // Showing the form does not change the link.
    $this->assertSame('/AbC12x', $link->get('shortened_link')->uri);
  }

  /**
   * Saving the edit form without changes keeps the search filters.
   */
  public function testEditFormKeepsTargetQuery(): void {
    $target = '/haku?search_api_fulltext=&field_municipality%5B33%5D=33&keys=ty%C3%B6%20a/b';
    $link = Shortenerredirect::create([
      'redirect_source' => $target,
      'shortened_link' => '/AbC12x',
    ]);
    $link->save();
    $hash = $link->get('hash')->value;

    // The second save starts from what the first one stored.
    foreach ([1, 2] as $save) {
      $form_object = $this->container->get('entity_type.manager')
        ->getFormObject('shortenerredirect', 'edit')
        ->setEntity(Shortenerredirect::load($link->id()));
      $form = $this->container->get('form_builder')->getForm($form_object);
      $form_state = (new FormState())->setValues([
        'redirect_source' => [['path' => $form['redirect_source']['widget'][0]['path']['#default_value']]],
        'shortened_link' => [['uri' => $form['shortened_link']['widget'][0]['uri']['#default_value']]],
        'op' => 'Save',
      ]);
      $this->container->get('renderer')->executeInRenderContext(
        new RenderContext(),
        fn () => $this->container->get('form_builder')->submitForm($form_object, $form_state),
      );

      $this->assertSame([], $form_state->getErrors());
      $this->container->get('entity_type.manager')->getStorage('shortenerredirect')->resetCache();
      $saved = Shortenerredirect::load($link->id());
      $this->assertSame($target, $saved->getRedirectSource(), "Target after save $save");
      $this->assertSame($hash, $saved->get('hash')->value, "Hash after save $save");
    }
  }

  /**
   * The edit form refuses a short path that is an existing page.
   */
  public function testEditFormRejectsExistingPage(): void {
    $link = Shortenerredirect::create([
      'redirect_source' => '/target-page?keys=test',
      'shortened_link' => '/AbC12x',
    ]);
    $link->save();

    $form_object = $this->container->get('entity_type.manager')
      ->getFormObject('shortenerredirect', 'edit')
      ->setEntity($link);
    $form = $this->container->get('form_builder')->getForm($form_object);
    $form_state = (new FormState())->setValues([
      'redirect_source' => [['path' => $form['redirect_source']['widget'][0]['path']['#default_value']]],
      'shortened_link' => [['uri' => '/user']],
      'op' => 'Save',
    ]);
    $this->container->get('renderer')->executeInRenderContext(
      new RenderContext(),
      fn () => $this->container->get('form_builder')->submitForm($form_object, $form_state),
    );

    $errors = implode(' ', array_map('strval', $form_state->getErrors()));
    $this->assertStringContainsString('is an existing page on the site', $errors);
    $saved = Shortenerredirect::load($link->id());
    $this->assertSame('/AbC12x', $saved->get('shortened_link')->uri);
  }

}
