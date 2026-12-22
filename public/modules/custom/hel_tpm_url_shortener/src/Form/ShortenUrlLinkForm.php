<?php

namespace Drupal\hel_tpm_url_shortener\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hel_tpm_url_shortener\Ajax\ShortUrlCommand;
use Drupal\hel_tpm_url_shortener\ShortUrlService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a Hel TPM Url shortener form.
 */
class ShortenUrlLinkForm extends FormBase {

  /**
   * Url shortener.
   *
   * @var \Drupal\hel_tpm_url_shortener\ShortUrlService
   */
  private ShortUrlService $urlShortener;

  public function __construct(ShortUrlService $url_shortener) {
    $this->urlShortener = $url_shortener;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('hel_tpm_url_shortener.short_url_service')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'hel_tpm_url_shortener_shorten_url_link';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {

    $form['wrapper'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'shorten-link', 'class' => ['shorten-link']],
    ];

    $element['current_path'] = [
      '#type' => 'hidden',
      '#attributes' => ['class' => ['current-path']],
      '#attached' => [
        'library' => [
          'hel_tpm_url_shortener/url_shortener',
        ],
      ],
    ];
    // The label is tied to the button, so clicking it presses the button.
    $button_id = Html::getUniqueId('shorten-link-copy');
    $element['label'] = [
      '#type' => 'html_tag',
      '#tag' => 'label',
      '#attributes' => ['class' => ['label'], 'for' => $button_id],
      '#value' => $this->t('Copy link to search results'),
    ];
    $element['submit'] = [
      '#type' => 'button',
      '#id' => $button_id,
      '#value' => $this->t('Copy Link To Search Results'),
      '#attributes' => [
        'id' => $button_id,
        'class' => ['create-link'],
        'title' => $this->t('Copy Link To Search Results'),
      ],
      '#ajax' => [
        'callback' => '::customSubmitAjax',
        'wrapper' => 'shorten-link',
        'event' => 'click',
      ],
    ];

    // role="status" makes screen readers announce the copy result.
    $element['clipboard-status'] = [
      '#markup' => '<div role="status" class="clipboard-status popup pill--small-message-base pill--small-message-url pill--small-message--add pill--padding-small-text small-font font-primary-blue font-weight-bold"><div class="popup-title"></div></div>',
    ];

    // Elements that start out hidden use the hidden attribute, which also
    // takes them out of the tab order and away from screen readers.
    $element['hide_short_link'] = [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#value' => $this->t('Hide short link'),
      '#attributes' => [
        'type' => 'button',
        'class' => ['hide-short-link'],
        'title' => $this->t('Hide short link'),
        'hidden' => 'hidden',
      ],
    ];
    $element['link'] = [
      '#type' => 'markup',
      '#markup' => '<div class="short-link-result" hidden><div class="short-link"></div></div>',
      '#attributes' => [
        'class' => ['short-link'],
      ],
    ];

    $form['wrapper'] += $element;

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {}

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {}

  /**
   * Handles AJAX submission for the form.
   *
   * @param array $form
   *   The form structure array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   An AJAX response with commands to process the shortened URL.
   */
  public function customSubmitAjax(array &$form, FormStateInterface $form_state) {
    $path = (string) $form_state->getValue('current_path');
    $url = $this->urlShortener->generateShortLink($path);
    $response = new AjaxResponse();
    // An empty URL tells the JavaScript that no link could be created.
    $response->addCommand(new ShortUrlCommand($url ? $url->getShortUrl() : ''));
    return $response;
  }

}
