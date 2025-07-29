<?php

namespace Drupal\custom_elements\Plugin\CustomElementsFieldFormatter;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementNormalizer;
use Drupal\custom_elements\CustomElementsFieldFormatterBase;
use Drupal\custom_elements\RenderConverter\ExperienceBuilderRenderConverter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the 'experience_builder' formatter.
 *
 * @CustomElementsFieldFormatter(
 *   id = "experience_builder",
 *   label = @Translation("Experience Builder: Component tree"),
 *   field_types = {
 *     "component_tree"
 *   },
 *   weight = -10
 * )
 */
class ExperienceBuilderFormatter extends CustomElementsFieldFormatterBase implements ContainerFactoryPluginInterface {

  /**
   * The Experience Builder render converter service.
   *
   * @var \Drupal\custom_elements\RenderConverter\ExperienceBuilderRenderConverter
   */
  protected $xbConverter;

  /**
   * The custom elements normalizer service.
   *
   * @var \Drupal\custom_elements\CustomElementNormalizer
   */
  protected $normalizer;

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, ExperienceBuilderRenderConverter $xb_converter, CustomElementNormalizer $normalizer) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->xbConverter = $xb_converter;
    $this->normalizer = $normalizer;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('custom_elements.experience_builder_render_converter'),
      $container->get('custom_elements.normalizer')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build(FieldItemListInterface $items, CustomElement $custom_element, $langcode = NULL) {
    // Get the render array from the field items.
    $entity = $items->getEntity();
    $xb_render_array = $items->toRenderable($entity);

    // Convert the XB render array to custom elements.
    $converted_element = $this->xbConverter->convertRenderArray($xb_render_array, $custom_element);

    if ($converted_element) {
      if ($this->isSlot()) {
        $custom_element->setSlotFromCustomElement($this->getName(), $converted_element);
      }
      else {
        $normalized = $this->normalizer->normalize($converted_element);
        $custom_element->setAttribute($this->getName(), $normalized);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    // No configuration to save.
  }

}
