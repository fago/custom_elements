<?php

namespace Drupal\custom_elements_ui\Form;

use Drupal\Core\Config\Entity\ConfigEntityBundleBase;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\PluginSettingsInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\field_ui\FieldUI;
use Drupal\field_ui\Form\EntityDisplayFormBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a form containing the Custom element display configuration.
 *
 * @internal
 *   Form classes are internal.
 */
class EntityCustomElementsDisplayForm extends EntityDisplayFormBase {

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin.manager.field.field_type'),
      $container->get('plugin.manager.field.formatter'),
      $container->get('entity_display.repository'),
      $container->get('entity_field.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state) {
    $entity = $this->getEntity();
    // @todo Or maybe set default name to be only entity_type_id?
    //   i.e. default node processor generates custom_element with name "node".
    $default_name = implode('-', [
      $entity->getTargetEntityTypeId(),
      $entity->getTargetBundle(),
      $entity->getMode(),
    ]);
    $form['ce_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Element name'),
      '#default_value' => $this->entity->getThirdPartySetting('custom_elements', 'custom_element_name', $default_name),
      '#size' => 20,
      '#required' => TRUE,
    ];
    return parent::form($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getBaseFormId() {
    return $this->getEntity()->getEntityTypeId() . '_ce_builder_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function buildFieldRow(FieldDefinitionInterface $field_definition, array $form, FormStateInterface $form_state) {
    $field_row = parent::buildFieldRow($field_definition, $form, $form_state);
    $field_name = $field_definition->getName();
    $ce_fields = $this->entity->getThirdPartySetting('custom_elements', 'custom_element_fields', []);
    $display_options = $ce_fields[$field_name] ?? [];

    // Set default values. If there is no any field configured yet let's take
    // default values from display configuration.
    $region_default = $display_options['region'] ?? 'hidden';
    $weight_default = $display_options['weight'] ?? 0;
    if (empty($ce_fields)) {
      $display_component_options = $this->entity->getComponent($field_name);
      $region_default = $display_component_options['region'] ?? 'hidden';
      $weight_default = $display_component_options['weight'] ?? 0;
    }
    $field_row['region']['#default_value'] = $region_default;
    $field_row['weight']['#default_value'] = $weight_default;

    // Build default field value.
    $field_prefix = 'field_';
    // @todo Check if php 7 support is still needed.
    if (str_starts_with($field_name, $field_prefix)) {
      $field_name = substr($field_name, strlen($field_prefix));
    }
    // Insert the label column.
    $label = [
      'label' => [
        '#type' => 'textfield',
        '#title' => $this->t('Name'),
        '#title_display' => 'invisible',
        '#default_value' => $display_options['label'] ?? $field_name,
        '#size' => 20,
        '#required' => $field_row['region']['#default_value'] !== 'hidden',
      ],
    ];

    $is_slot = [
      'is_slot' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Is Slot'),
        '#title_display' => 'invisible',
        '#default_value' => $display_options['is_slot'] ?? FALSE,
      ],
    ];

    // Add custom formatter field with needed options.
    $formatter_options = [
      'auto' => $this->t('Auto'),
      'raw' => $this->t('Raw'),
    ];
    $formatters = [
      'formatter' => [
        '#type' => 'select',
        '#title' => $this->t('Formatter'),
        '#title_display' => 'invisible',
        '#options' => $formatter_options,
        '#default_value' => $display_options['type'] ?? 'auto',
      ],
    ];

    // Insert additional fields.
    $label_position = array_search('plugin', array_keys($field_row));
    $field_row = array_slice($field_row, 0, $label_position, TRUE) + $label + array_slice($field_row, $label_position, count($field_row) - 1, TRUE);
    $field_row = array_slice($field_row, 0, $label_position + 1, TRUE) + $is_slot + array_slice($field_row, $label_position, count($field_row) - 1, TRUE);
    $field_row = array_slice($field_row, 0, $label_position + 2, TRUE) + $formatters + array_slice($field_row, $label_position, count($field_row) - 1, TRUE);

    // Hide plugin field as it was replaced with custom one.
    // @todo View display formatter select fields only visually hidden bu stay
    //   on the form to not break draggable feature.
    //   See .field-plugin-type class in Drupal.fieldUIDisplayOverview.field
    //   If use #access = FALSE it will stop working.
    $field_row['plugin']['type']['#attributes']['class'][] = 'hidden';
    $field_row['settings_edit']['#access'] = FALSE;
    $field_row['settings_summary']['#access'] = FALSE;

    return $field_row;
  }

  /**
   * {@inheritdoc}
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state) {
    $form_values = $form_state->getValues();
    $is_enabled = $entity->getThirdPartySetting('custom_elements', 'enabled', FALSE);

    // Delete fields if form was submitted but ce display wasn't activated.
    if (!$is_enabled) {
      $entity->setThirdPartySetting('custom_elements', 'custom_element_fields', []);
      parent::copyFormValuesToEntity($entity, $form, $form_state);
    }
    $ce_fields = $entity->getThirdPartySetting('custom_elements', 'custom_element_fields', []);

    // Collect data for 'regular' fields.
    foreach ($form['#fields'] as $field_name) {
      $values = $form_values['fields'][$field_name];
      if ($values['region'] == 'hidden') {
        unset($ce_fields[$field_name]);
      }
      else {
        $options = $ce_fields[$field_name] ?? [];
        $options['type'] = $values['formatter'] ?? 'auto';
        // @todo Better if slots automatically move to the end of the form?
        $options['weight'] = (int) $values['weight'];
        $options['region'] = $values['region'];
        // Only formatters have configurable label visibility.
        if (isset($values['label'])) {
          $options['label'] = $values['label'];
        }
        $options['is_slot'] = (bool) $values['is_slot'];
        $ce_fields[$field_name] = $options;
      }
    }
    uasort($ce_fields, 'Drupal\Component\Utility\SortArray::sortByWeightElement');

    $entity->setThirdPartySetting('custom_elements', 'custom_element_fields', $ce_fields);
    $entity->setThirdPartySetting('custom_elements', 'custom_element_name', $form_values['ce_name']);
  }

  /**
   * {@inheritdoc}
   */
  protected function getTableHeader() {
    return [
      $this->t('Field'),
      $this->t('Weight'),
      $this->t('Parent'),
      $this->t('Region'),
      $this->t('Name'),
      $this->t('Is Slot'),
      ['data' => $this->t('Formatter'), 'colspan' => 3],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getEntityFromRouteMatch(RouteMatchInterface $route_match, $entity_type_id) {
    $route_parameters = $route_match->getParameters()->all();
    $bundle = $route_parameters['entity_type_id'];
    if (!empty($route_parameters['bundle_key']) && !empty($route_parameters[$route_parameters['bundle_key']])) {
      $bundle_entity = $route_parameters[$route_parameters['bundle_key']];
      if ($bundle_entity instanceof ConfigEntityBundleBase) {
        $bundle = $bundle_entity->id();
      }
    }
    elseif (!empty($route_parameters['bundle'])) {
      $bundle = $route_parameters['bundle'];
    }

    return $this->entityTypeManager->getStorage('entity_view_display')
      ->load($route_parameters['entity_type_id'] . '.' . $bundle . '.' . $route_parameters['view_mode_name']);
  }

  /**
   * {@inheritdoc}
   */
  protected function getEntityDisplay($entity_type_id, $bundle, $mode) {
    return $this->entityDisplayRepository->getViewDisplay($entity_type_id, $bundle, $mode);
  }

  /**
   * {@inheritdoc}
   */
  protected function getDefaultPlugin($field_type) {
    return $this->fieldTypes[$field_type]['default_formatter'] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function getDisplayModes() {
    return $this->entityDisplayRepository->getViewModes($this->entity->getTargetEntityTypeId());
  }

  /**
   * {@inheritdoc}
   */
  protected function getDisplayModeOptions() {
    return $this->entityDisplayRepository->getViewModeOptions($this->entity->getTargetEntityTypeId());
  }

  /**
   * {@inheritdoc}
   */
  protected function getDisplayModesLink() {
    return [
      '#type' => 'link',
      '#title' => $this->t('Manage view modes'),
      '#url' => Url::fromRoute('entity.entity_view_mode.collection'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function getOverviewUrl($mode) {
    $entity_type = $this->entityTypeManager->getDefinition($this->entity->getTargetEntityTypeId());
    return Url::fromRoute('entity.entity_view_display.' . $this->entity->getTargetEntityTypeId() . '.view_mode', [
      'view_mode_name' => $mode,
    ] + FieldUI::getRouteBundleParameter($entity_type, $this->entity->getTargetBundle()));
  }

  /**
   * {@inheritdoc}
   */
  protected function thirdPartySettingsForm(PluginSettingsInterface $plugin, FieldDefinitionInterface $field_definition, array $form, FormStateInterface $form_state) {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  protected function alterSettingsSummary(array &$summary, PluginSettingsInterface $plugin, FieldDefinitionInterface $field_definition) {
  }

  /***
   * Allows all fields and not only whose display is configurable.
   *
   * @return \Drupal\Core\Field\FieldDefinitionInterface[]
   *   The array of field definitions
   */
  protected function getFieldDefinitions() {
    return $this->entityFieldManager->getFieldDefinitions($this->entity->getTargetEntityTypeId(), $this->entity->getTargetBundle());
  }

}
