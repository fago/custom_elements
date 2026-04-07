<?php

namespace Drupal\custom_elements\Plugin\CustomElementsFieldFormatter;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementsFieldFormatterBase;
use Drupal\custom_elements\CustomElementsFieldFormatterUtilsTrait;

/**
 * CE field formatter for plain text (string) fields.
 *
 * Outputs the raw field value with whitespace trimmed. Optionally strips
 * newlines and truncates the text using Unicode::truncate().
 *
 * @CustomElementsFieldFormatter(
 *   id = "plain_text",
 *   label = @Translation("Plain text"),
 * )
 */
class PlainTextCeFieldFormatter extends CustomElementsFieldFormatterBase {

  use CustomElementsFieldFormatterUtilsTrait;

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(string $plugin_id, FieldDefinitionInterface $field_definition) {
    return in_array($field_definition->getType(), ['string', 'string_long']);
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'settings' => [
        'strip_newlines' => FALSE,
        'max_length' => 0,
        'wordsafe' => FALSE,
        'ellipsis' => FALSE,
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function build(FieldItemListInterface $items, CustomElement $custom_element, $langcode = NULL) {
    $settings = $this->configuration['settings'] ?? [];
    $max_length = (int) ($settings['max_length'] ?? 0);
    $strip_newlines = !empty($settings['strip_newlines'] ?? FALSE);

    $values = [];
    foreach ($items as $item) {
      $value = trim($item->value);
      if ($strip_newlines) {
        $value = preg_replace('/\s+/', ' ', $value);
      }
      if ($max_length > 0) {
        $value = Unicode::truncate($value, $max_length, !empty($settings['wordsafe']), !empty($settings['ellipsis']));
      }
      $values[] = $value;
    }

    $this->setMultipleValue($custom_element, $this->getName(), $values);
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $settings = $this->configuration['settings'] ?? [];

    $form['strip_newlines'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Strip newlines'),
      '#description' => $this->t('Replace newlines and multiple spaces with a single space.'),
      '#default_value' => $settings['strip_newlines'] ?? FALSE,
    ];

    $form['max_length'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum length'),
      '#description' => $this->t('Maximum number of characters. Set to 0 for no limit.'),
      '#default_value' => $settings['max_length'] ?? 0,
      '#min' => 0,
    ];

    $max_length_states = $this->buildStates(['max_length'], ['!value' => '0']);

    $form['wordsafe'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Word-safe truncation'),
      '#description' => $this->t('Truncate at the nearest word boundary.'),
      '#default_value' => $settings['wordsafe'] ?? FALSE,
      '#states' => $max_length_states,
    ];

    $form['ellipsis'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Add ellipsis'),
      '#description' => $this->t('Append an ellipsis when text is truncated.'),
      '#default_value' => $settings['ellipsis'] ?? FALSE,
      '#states' => $max_length_states,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $this->configuration['settings'] = [
      'strip_newlines' => $form_state->getValue('strip_newlines'),
      'max_length' => $form_state->getValue('max_length'),
      'wordsafe' => $form_state->getValue('wordsafe'),
      'ellipsis' => $form_state->getValue('ellipsis'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary() {
    $summary = [];
    $settings = $this->configuration['settings'] ?? [];
    if (!empty($settings['strip_newlines'])) {
      $summary[] = $this->t('Strip newlines');
    }
    $max_length = (int) ($settings['max_length'] ?? 0);
    if ($max_length > 0) {
      $summary[] = $this->t('Max length: @length', ['@length' => $max_length]);
      if (!empty($settings['wordsafe'])) {
        $summary[] = $this->t('Word-safe');
      }
      if (!empty($settings['ellipsis'])) {
        $summary[] = $this->t('Ellipsis');
      }
    }
    return $summary;
  }

  /**
   * Builds the #states key for form elements.
   *
   * @param string[] $path
   *   The remote element path.
   * @param array $conditions
   *   The conditions to be checked.
   *
   * @return array[]
   *   The #states array.
   */
  protected function buildStates(array $path, array $conditions): array {
    $path = '[' . implode('][', $path) . ']';
    return [
      'visible' => [
        [
          ":input[name='fields[{$this->getFieldDefinition()->getName()}][settings_edit_form][form]$path']" => $conditions,
        ],
      ],
    ];
  }

}
