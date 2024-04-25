<?php

namespace Drupal\custom_elements;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for 'CustomElementsFieldFormatter' plugin implementations.
 *
 * @ingroup custom_element_formatter
 */
abstract class CustomElementsFieldFormatterBase extends PluginBase implements CustomElementsFieldFormatterInterface, ContainerFactoryPluginInterface {

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    // @phpstan-ignore-next-line
    return new static($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function summary() {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function prepareBuild(array $entities_items) {}

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition) {
    // By default, formatters are available for all fields.
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getConfiguration() {
    return $this->configuration;
  }

  /**
   * {@inheritdoc}
   */
  public function setConfiguration(array $configuration) {
    $this->configuration = $configuration + $this->defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies() {
    return [];
  }

  /**
   * Gets field definition object.
   */
  protected function getFieldDefinition() {
    // It was added to the PluginConfiguration by.
    return $this->configuration['field_definition'];
  }

  /**
   * Gets the current view mode.
   */
  protected function getViewMode() {
    return $this->configuration['view_mode'];
  }

  /**
   * Gets the display component's configured name.
   */
  protected function getComponentName() {
    return $this->configuration['name'] ?? '';
  }

  /**
   * Gets the display component's configured weight.
   */
  protected function getComponentWeight() {
    return $this->configuration['weight'] ?? 0;
  }

  /**
   * Checks that item is a slot or not.
   */
  protected function isSlot() {
    return (bool) ($this->configuration['is_slot'] ?? FALSE);
  }

}
