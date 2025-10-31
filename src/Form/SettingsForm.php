<?php

namespace Drupal\custom_elements\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configure Custom Elements settings.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['custom_elements.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'custom_elements_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('custom_elements.settings');

    $form['settings_warning'] = [
      '#type' => 'item',
      '#markup' => '<div class="messages messages--warning">' . $this->t('<strong>Warning:</strong> Changing these settings may require updating your frontend application.') . '</div>',
    ];

    $form['markup_style'] = [
      '#type' => 'radios',
      '#title' => $this->t('Markup style'),
      '#description' => $this->t('The markup style to use when rendering custom elements as markup. This affects the slot syntax used in the generated markup.'),
      '#options' => [
        'web_component' => $this->t('Web component style'),
        'vue-3' => $this->t('Vue 3 shorthand style'),
      ],
      '#default_value' => $config->get('markup_style') ?? 'web_component',
    ];

    $form['json_format'] = [
      '#type' => 'radios',
      '#title' => $this->t('JSON serialization format'),
      '#description' => $this->t('The format to use when serializing custom elements to JSON for API responses.'),
      '#options' => [
        'explicit' => $this->t('Explicit (props and slots separated)'),
        'legacy' => $this->t('Legacy (props and slots mixed at root level)'),
      ],
      '#default_value' => $config->get('json_format') ?? 'explicit',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('custom_elements.settings')
      ->set('markup_style', $form_state->getValue('markup_style'))
      ->set('json_format', $form_state->getValue('json_format'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
