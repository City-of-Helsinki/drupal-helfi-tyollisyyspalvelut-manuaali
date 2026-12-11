<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search_js_test\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * A form with language radios that submits without AJAX.
 *
 * Enter on a radio submits a form natively, which reloads the page. The
 * language_radio library must prevent that and select the radio instead.
 *
 * @see \Drupal\hel_tpm_search\Plugin\better_exposed_filters\filter\SearchLanguageSelect
 */
final class LanguageTestForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hel_tpm_search_js_test_language';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'hel_tpm_search/language_radio';
    $form['language'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['langcode-filter-wrapper']],
      'langcode' => [
        '#type' => 'radios',
        '#title' => $this->t('Language'),
        '#options' => ['fi' => 'Suomi', 'sv' => 'Svenska', 'en' => 'English'],
        '#default_value' => 'fi',
      ],
    ];
    $form['language_submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Apply language'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
  }

}
