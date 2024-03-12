<?php

namespace Drupal\custom_elements_ui\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;

/**
 * Dummy plugin implementation of the 'auto' formatter.
 *
 * @todo It's only for testing purpose.
 *
 * @FieldFormatter(
 *   id = "auto",
 *   label = @Translation("Auto")
 * )
 */
class AutoCustomElementFormatter extends FormatterBase {

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode) {
    $elements = [];

    foreach ($items as $delta => $item) {
      $elements[$delta] = [
        '#type' => 'inline_template',
        '#template' => '{{ value|nl2br }}',
        '#context' => ['value' => $item->value],
      ];
    }

    return $elements;
  }

}
