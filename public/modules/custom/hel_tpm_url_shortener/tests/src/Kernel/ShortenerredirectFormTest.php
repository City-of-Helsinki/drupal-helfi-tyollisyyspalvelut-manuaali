<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Render\RenderContext;
use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests saving short links through the admin entity form.
 *
 * @group hel_tpm_url_shortener
 */
final class ShortenerredirectFormTest extends KernelTestBase {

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
