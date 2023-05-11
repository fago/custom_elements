<?php

namespace Drupal\custom_elements\Processor;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\custom_elements\CustomElement;
use Drupal\text\Plugin\Field\FieldType\TextItemBase;

/**
 * Default processor for text field items.
 */
class TextFieldItemProcessor implements CustomElementProcessorInterface {

  /**
   * {@inheritdoc}
   */
  public function supports($data, $viewMode) {
    return $data instanceof FieldItemInterface && $data instanceof TextItemBase;
  }

  /**
   * {@inheritdoc}
   */
  public function addtoElement($data, CustomElement $element, $viewMode) {
    assert($data instanceof FieldItemInterface);
    $field_item = $data;

    // Render the field using the selected view mode.
    // @todo Using of $field_item->view() with $viewMode causes infinite loop
    //   when custom_elements_ui activated for view mode.
    //   It calls entity build again and again with this display mode.
    //   FieldItemBase->view() -> EntityViewBuilder->viewFieldItem() ->
    //   -> EntityViewBuilder->viewField() -> EntityViewDisplay->build()
    //   @see EntityViewBuilder::getSingleFieldDisplay()
    //   As workaround I get display options first and use it instead of
    //   $viewMode. It should give the same result.
    //   But the problem is that we shouldn't rely on $viewMode configuration.
    $display = EntityViewDisplay::collectRenderDisplay($field_item->getEntity(), $viewMode);
    $display_options = $display->getComponent($field_item->getFieldDefinition()->getName()) ?? [];
    $build = $field_item->view($display_options);

    $element->setSlotFromRenderArray('default', $build);
  }

}
