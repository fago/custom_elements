<?php

namespace Drupal\custom_elements_ui\Form;

use Drupal\Component\Plugin\Factory\DefaultFactory;
use Drupal\Component\Plugin\PluginManagerBase;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Field\PluginSettingsInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\custom_elements\CustomElementsFieldFormatterPluginManager;
use Drupal\field_ui\FieldUI;
use Drupal\field_ui\Form\EntityDisplayFormBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a form containing the Custom element display configuration.
 *
 * @internal
 *   Form classes are internal.
 */
class EntityCustomElementsDisplayEditForm extends EntityDisplayFormBase {

  /**
   * The custom element formatter plugin manager.
   *
   * @var \Drupal\custom_elements\CustomElementsFieldFormatterPluginManager
   */
  protected $customElementFormatterPluginManager;

  /**
   * Constructs a new EntityCustomElementsDisplayEditForm.
   *
   * @param \Drupal\Core\Field\FieldTypePluginManagerInterface $field_type_manager
   *   The field type manager.
   * @param \Drupal\Component\Plugin\PluginManagerBase $plugin_manager
   *   The widget or formatter plugin manager.
   * @param \Drupal\Core\Entity\EntityDisplayRepositoryInterface $entity_display_repository
   *   (optional) The entity display_repository.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entity_field_manager
   *   (optional) The entity field manager.
   * @param \Drupal\custom_elements\CustomElementsFieldFormatterPluginManager $ce_formatter_plugin_manager
   *   The custom element formatter plugin manager.
   */
  public function __construct(
    FieldTypePluginManagerInterface $field_type_manager,
    PluginManagerBase $plugin_manager,
    EntityDisplayRepositoryInterface $entity_display_repository,
    EntityFieldManagerInterface $entity_field_manager,
    CustomElementsFieldFormatterPluginManager $ce_formatter_plugin_manager
  ) {
    parent::__construct($field_type_manager, $plugin_manager, $entity_display_repository, $entity_field_manager);
    $this->customElementFormatterPluginManager = $ce_formatter_plugin_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    // @phpstan-ignore-next-line
    return new static(
      $container->get('plugin.manager.field.field_type'),
      $container->get('plugin.manager.field.formatter'),
      $container->get('entity_display.repository'),
      $container->get('entity_field.manager'),
      $container->get('custom_elements.plugin.manager.field.custom_element_formatter')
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
    $form['custom_element_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Custom Element Name'),
      '#default_value' => $this->entity->getCustomElementName() ?? $default_name,
      '#size' => 20,
      '#required' => TRUE,
    ];
    return parent::form($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  protected function buildFieldRow(FieldDefinitionInterface $field_definition, array $form, FormStateInterface $form_state) {
    $field_row = parent::buildFieldRow($field_definition, $form, $form_state);

    $field_name = $field_definition->getName();
    $display_options = $this->entity->getComponent($field_name);

    // Build default field name value.
    $field_prefix = 'field_';
    if (str_starts_with($field_name, $field_prefix)) {
      $field_name = substr($field_name, strlen($field_prefix));
    }
    // Insert the name column.
    $ce_row_fields['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#title_display' => 'invisible',
      '#default_value' => $display_options['name'] ?? $field_name,
      '#size' => 20,
      '#required' => $field_row['region']['#default_value'] !== 'hidden',
    ];

    // And add is_slot.
    $ce_row_fields['is_slot'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Is Slot'),
      '#title_display' => 'invisible',
      '#default_value' => $display_options['is_slot'] ?? FALSE,
    ];

    $ce_formatter_default = $display_options['ce_formatter'] ?? FALSE;
    $ce_row_fields['ce_formatter'] = [
      '#type' => 'select',
      '#title' => $this->t('Custom Element Formatter'),
      '#options' => $this->getApplicableCeFormatterOptions($field_definition),
      '#title_display' => 'invisible',
      '#default_value' => $ce_formatter_default,
    ];

    // Add needed fields on specific position.
    $ce_position = array_search('plugin', array_keys($field_row));
    $field_row = array_slice($field_row, 0, $ce_position, TRUE) + $ce_row_fields + array_slice($field_row, $ce_position, NULL, TRUE);

    return $field_row;
  }

  /**
   * {@inheritdoc}
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state) {
    parent::copyFormValuesToEntity($entity, $form, $form_state);
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $entity */
    // Update CE specific values.
    $form_values = $form_state->getValues();
    foreach ($form['#fields'] as $field_name) {
      $component_options = $entity->getComponent($field_name);
      $values = $form_values['fields'][$field_name];
      if ($values['region'] !== 'hidden') {
        $component_options['ce_formatter'] = $values['ce_formatter'];
        $component_options['name'] = $values['name'];
        $component_options['is_slot'] = (bool) $values['is_slot'];
        $entity->setComponent($field_name, $component_options);
      }
    }
    $entity->setCustomElementName($form_values['custom_element_name']);
    $entity->setStatus(TRUE);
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
      $this->t('Custom Element Formatter'),
      ['data' => $this->t('Formatter'), 'colspan' => 3],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getEntityFromRouteMatch(RouteMatchInterface $route_match, $entity_type_id) {
    $route_parameters = $route_match->getParameters()->all();
    return $this->getEntityDisplay($route_parameters['entity_type_id'], $route_parameters['bundle'], $route_parameters['view_mode_name']);
  }

  /**
   * {@inheritdoc}
   */
  protected function getEntityDisplay($entity_type_id, $bundle, $mode) {
    $entity_ce_display_storage = $this->entityTypeManager->getStorage('entity_ce_display');
    $entity_ce_display_id = $entity_type_id . '.' . $bundle . '.' . $mode;
    $entity_ce_display = $entity_ce_display_storage->load($entity_ce_display_id);
    // Generate entity_ce_display entity from appropriate entity_view_display
    // when open form for the first time.
    if (empty($entity_ce_display)) {
      // @todo Generate default in a better way?
      $entity_view_display = $this->entityDisplayRepository->getViewDisplay($entity_type_id, $bundle, $mode);
      if (!empty($entity_view_display) && $entity_view_display->access('view')) {
        /** @var \Drupal\custom_elements\Entity\EntityCeDisplay $entity_ce_display */
        $entity_ce_display = $entity_ce_display_storage->create([
          'targetEntityType' => $entity_type_id,
          'bundle' => $bundle,
          'mode' => $mode,
        ]);
        // Copy basic components options from entity_view_display entity.
        foreach ($entity_view_display->getComponents() as $name => $component) {
          $ce_component = [
            'weight' => $component['weight'] ?? 0,
            'region' => $component['region'] ?? 'hidden',
          ];
          // Add more options.
          if (!empty($component['type'])) {
            $ce_component['type'] = $component['type'];
          }
          if (!empty($component['settings'])) {
            $ce_component['settings'] = $component['settings'];
          }
          if (!empty($component['third_party_settings'])) {
            $ce_component['third_party_settings'] = $component['third_party_settings'];
          }
          $entity_ce_display->setComponent($name, $ce_component);
        }
      }
    }
    return $entity_ce_display;
  }

  /**
   * {@inheritdoc}
   */
  protected function getDefaultPlugin($field_type) {
    // @todo We can change to "auto" by default here.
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
    return Url::fromRoute('entity.entity_ce_display.' . $this->entity->getTargetEntityTypeId() . '.view_mode', [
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
  protected function alterSettingsSummary(array &$summary, PluginSettingsInterface $plugin, FieldDefinitionInterface $field_definition) {}

  /***
   * Allows all fields and not only whose display is configurable.
   *
   * @return \Drupal\Core\Field\FieldDefinitionInterface[]
   *   The array of field definitions
   */
  protected function getFieldDefinitions() {
    return $this->entityFieldManager->getFieldDefinitions($this->entity->getTargetEntityTypeId(), $this->entity->getTargetBundle());
  }

  /**
   * Returns an array of applicable CE formatter options for a field.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $field_definition
   *   The field definition.
   *
   * @return array
   *   An array of applicable CE formatter options.
   */
  protected function getApplicableCeFormatterOptions(FieldDefinitionInterface $field_definition) {
    $options = $this->customElementFormatterPluginManager->getOptions($field_definition->getType());
    $applicable_options = [];
    foreach ($options as $option => $label) {
      $plugin_class = DefaultFactory::getPluginClass($option, $this->customElementFormatterPluginManager->getDefinition($option));
      if ($plugin_class::isApplicable($field_definition)) {
        $applicable_options[$option] = $label;
      }
    }
    return $applicable_options;
  }

}
