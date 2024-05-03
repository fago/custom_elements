<?php

namespace Drupal\custom_elements\Plugin\CustomElementsFieldFormatter;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementGenerator;
use Drupal\custom_elements\CustomElementNormalizer;
use Drupal\custom_elements\CustomElementsFieldFormatterBase;

/**
 * Implementation of the 'auto' custom element formatter plugin.
 *
 * @CustomElementsFieldFormatter(
 *   id = "auto",
 *   label = @Translation("Auto"),
 *   weight = -10
 * )
 */
class AutoCeFieldFormatter extends CustomElementsFieldFormatterBase {

  /**
   * Custom elements generator.
   *
   * @var \Drupal\custom_elements\CustomElementGenerator
   */
  protected CustomElementGenerator $ceGenerator;

  /**
   * Construct.
   *
   * @param object $configuration
   *   Configuration.
   * @param string $plugin_id
   *   Plugin ID.
   * @param object $plugin_definition
   *   Plugin definition.
   * @param \Drupal\custom_elements\CustomElementGenerator $ce_generator
   *   Custom element generator.
   */
  public function __construct($configuration, $plugin_id, $plugin_definition, CustomElementGenerator $ce_generator) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->ceGenerator = $ce_generator;
  }

  /**
   * {@inheritdoc}
   */
  public static function create($container, array $configuration, $plugin_id, $plugin_definition) {
    // @phpstan-ignore-next-line
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('custom_elements.generator'));
  }

  /**
   * {@inheritdoc}
   */
  public function build(FieldItemListInterface $items, CustomElement $custom_element, $langcode = NULL) {
    // @todo Issue #3443794: Make auto-processing pickup a custom name, i.e.
    // $this->getComponentName()
    $nested_element = new CustomElement();
    $this->ceGenerator->process($items, $nested_element, $this->getViewMode());
    // @todo Processing does not support a custom component-name. Fix that
    // and pass the $custom_element directly.
    // var_export($nested_element);
    if ($this->isSlot()) {
      // The processor rendered into a slot. Take it over, but re-name it.
      if ($slots = $nested_element->getSlots()) {
        $original_name = key($slots);
        foreach ($slots[$original_name] as $index => $slot_entry) {
          $custom_element->setSlot($this->getComponentName(), $slot_entry['content'], 'div', [], $index, $slot_entry['weight']);
        }
      }
      elseif ($attributes = $nested_element->getAttributes()) {
        $value = reset($attributes);
        // Outputting arrays as slot is not supported and does not make much
        // sense. Anyway, output as JSON so all is visible.
        $custom_element->addSlot($this->getComponentName(), is_array($value) ? json_encode($value) : $value);
      }
      $custom_element->addCacheableDependency($nested_element);
    }
    else {
      $normalizer = new CustomElementNormalizer();
      $value = $normalizer->normalize($nested_element);
      // Single attribute values would result in an array with the field-name
      // as key. Flatten those.
      if (count($nested_element->getSlots()) == 0 && count($nested_element->getAttributes()) <= 1) {
        $value = reset($value);
      }
      $custom_element->setAttribute($this->getComponentName(), $value);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    // Nothing needed.
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    // Nothing needed.
  }

}
