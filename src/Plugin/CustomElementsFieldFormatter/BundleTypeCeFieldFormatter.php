<?php

namespace Drupal\custom_elements\Plugin\CustomElementsFieldFormatter;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementsFieldFormatterBase;
use Drupal\custom_elements\CustomElementsFieldFormatterUtilsTrait;

/**
 * Custom element formatter for bundle type references.
 *
 * Outputs the target ID of entity reference fields that point to bundle
 * config entities (e.g., node_type, paragraphs_type). Supports an optional
 * configuration to skip access checks on the referenced entities, which is
 * useful when bundle config entity access requires admin permissions (e.g.,
 * "administer paragraph types") that anonymous users don't have.
 *
 * @CustomElementsFieldFormatter(
 *   id = "entity_bundle_type",
 *   label = @Translation("Bundle type"),
 *   field_types = {
 *     "entity_reference",
 *     "entity_reference_revisions"
 *   }
 * )
 */
class BundleTypeCeFieldFormatter extends CustomElementsFieldFormatterBase {

  use CustomElementsFieldFormatterUtilsTrait;

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(string $plugin_id, FieldDefinitionInterface $field_definition) {
    $target_type = $field_definition->getFieldStorageDefinition()->getSetting('target_type');
    if (empty($target_type)) {
      return FALSE;
    }
    $entity_type = \Drupal::entityTypeManager()->getDefinition($target_type, FALSE);
    return $entity_type && $entity_type->getBundleOf();
  }

  /**
   * {@inheritdoc}
   */
  public function build(FieldItemListInterface $items, CustomElement $custom_element, $langcode = NULL) {
    $values = [];
    $skip_access = !empty($this->configuration['skip_access_check']);

    foreach ($items as $item) {
      $target_id = $item->target_id ?? NULL;
      if ($target_id === NULL) {
        continue;
      }

      if ($skip_access) {
        $values[] = $target_id;
      }
      else {
        $entity = $item->entity;
        if ($entity && $entity->access('view')) {
          $values[] = $target_id;
          $custom_element->addCacheableDependency($entity);
        }
      }
    }

    if (empty($values)) {
      return;
    }
    $this->setMultipleValue($custom_element, $this->getName(), $values);
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'skip_access_check' => FALSE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form['skip_access_check'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Skip access check'),
      '#description' => $this->t('When enabled, the bundle type is output without checking access on the referenced entity. Useful when access checks require admin permissions that anonymous users lack.'),
      '#default_value' => $this->configuration['skip_access_check'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $this->configuration['skip_access_check'] = (bool) $form_state->getValue('skip_access_check');
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary() {
    $summary = [];
    if (!empty($this->configuration['skip_access_check'])) {
      $summary[] = $this->t('Access check skipped.');
    }
    return $summary;
  }

}
