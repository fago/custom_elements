<?php

declare(strict_types=1);

namespace Drupal\Tests\custom_elements\Kernel;

use Drupal\custom_elements\CustomElement;
use Drupal\experience_builder\Entity\Component;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\Tests\custom_elements\Traits\TestDebugHelperTrait;
use Drupal\Tests\experience_builder\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;

/**
 * Tests integration between Custom Elements and Experience Builder.
 */
class ExperienceBuilderIntegrationTest extends KernelTestBase {

  use ContentTypeCreationTrait;
  use TestDebugHelperTrait;
  use GenerateComponentConfigTrait;
  use NodeCreationTrait;

  /**
   * Global debug output killswitch.
   *
   * Set to TRUE to enable debug output, FALSE to disable.
   */
  protected const DEBUG_ENABLED = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'text',
    'filter',
    'editor',
    'ckeditor5',
    'options',
    'image',
    'file',
    'media',
    'link',
    'layout_discovery',
    'layout_builder',
    'block',
    'sdc',
    'custom_elements',
    'experience_builder',
    'xb_test_sdc',
    'xb_test_rendering',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'field', 'node', 'filter', 'editor']);

    // Install Experience Builder config.
    $this->installConfig(['experience_builder']);

    // Create a content type.
    $this->createContentType(['type' => 'article', 'name' => 'Article']);

    // Create XB component tree field.
    $this->createComponentTreeField('node', 'article');

    // Generate component config for XB components.
    $this->generateComponentConfig();

    // Debug: List all available components.
    $components = Component::loadMultiple();
    $this->debug(
          '/tmp/xb_available_components.json', [
            'component_ids' => array_keys($components),
            'component_details' => array_map(
              function ($c) {
                  return [
                    'id' => $c->id(),
                    'label' => $c->label(),
                    'source' => $c->get('source'),
                    'status' => $c->status(),
                  ];
              }, $components
            ),
          ]
      );
  }

  /**
   * Creates a component tree field for the given entity type and bundle.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $bundle
   *   The bundle name.
   */
  protected function createComponentTreeField(string $entity_type_id, string $bundle): void {
    $field_storage = FieldStorageConfig::create(
          [
            'field_name' => 'field_component_tree',
            'entity_type' => $entity_type_id,
            'type' => 'component_tree',
          ]
      );
    $field_storage->save();

    FieldConfig::create(
          [
            'field_storage' => $field_storage,
            'bundle' => $bundle,
          ]
      )->save();
  }

  /**
   * Tests basic XB component conversion with props.
   */
  public function testXbBasicComponentConversion(): void {
    // Create a node with XB component tree data.
    $node = Node::create(
          [
            'type' => 'article',
            'title' => 'Test Node',
            'field_component_tree' => [
          [
            'uuid' => '12345678-1234-1234-1234-123456789abc',
            'component_id' => 'sdc.xb_test_sdc.props-no-slots',
            'component_version' => 'active',
            'inputs' => [
              'heading' => [
                'sourceType' => 'static:field_item:string',
                'value' => 'Hello from XB Component!',
                'expression' => 'ℹ︎string␟value',
              ],
            ],
          ],
            ],
          ]
      );
    $node->save();

    // Get the XB field render array.
    $field_items = $node->get('field_component_tree');
    $xb_render_array = $field_items->toRenderable($node);

    // Debug the render array structure to understand what we're working with.
    $this->assertIsArray($xb_render_array, 'XB should return render array');

    // Test using the new ExperienceBuilderRenderConverter service.
    /**
     * @var \Drupal\custom_elements\RenderConverter\ExperienceBuilderRenderConverter $converter
     */
    $converter = $this->container->get('custom_elements.experience_builder_render_converter');
    $custom_element = $converter->convertRenderArray($xb_render_array);

    $this->assertInstanceOf(CustomElement::class, $custom_element);
    $this->assertNotEquals('drupal-markup', $custom_element->getTag(), 'Should not default to drupal-markup for XB content');

    // Assert the custom element contains the expected component.
    $this->assertEquals('xb-test-sdc-props-no-slots', $custom_element->getTag(), 'Custom element should have the correct component tag');

    // Assert the component has the expected prop input.
    $this->assertEquals('Hello from XB Component!', $custom_element->getAttribute('heading'), 'Component should have the heading prop with the correct value');

    $this->debug(
          '/tmp/xb_conversion_test.json', [
            'render_array' => $xb_render_array,
            'custom_element' => $custom_element,
          ]
      );
  }

  /**
   * Tests conversion of nested XB components with two column layout.
   */
  public function testXbNestedComponentConversion(): void {
    // Create a node with the actual two_column component from
    // Experience Builder.
    $node = Node::create(
          [
            'type' => 'article',
            'title' => 'Two Column Layout Test',
            'field_component_tree' => [
          // Two-column layout as root component.
          [
            'uuid' => '11111111-2222-3333-4444-555555555555',
            'component_id' => 'sdc.xb_test_sdc.two_column',
            'component_version' => 'active',
            'inputs' => [
              'width' => [
                'sourceType' => 'static:field_item:integer',
                'value' => 50,
                'expression' => 'ℹ︎integer␟value',
              ],
            ],
          ],
          // First column content - a simple props component.
          [
            'uuid' => '22222222-3333-4444-5555-666666666666',
            'component_id' => 'sdc.xb_test_sdc.props-no-slots',
            'component_version' => 'active',
            'parent_uuid' => '11111111-2222-3333-4444-555555555555',
            'slot' => 'column_one',
            'inputs' => [
              'heading' => [
                'sourceType' => 'static:field_item:string',
                'value' => 'First Column Heading',
                'expression' => 'ℹ︎string␟value',
              ],
            ],
          ],
          // Second column content - another props component.
          [
            'uuid' => '33333333-4444-5555-6666-777777777777',
            'component_id' => 'sdc.xb_test_sdc.props-no-slots',
            'component_version' => 'active',
            'parent_uuid' => '11111111-2222-3333-4444-555555555555',
            'slot' => 'column_two',
            'inputs' => [
              'heading' => [
                'sourceType' => 'static:field_item:string',
                'value' => 'Second Column Heading',
                'expression' => 'ℹ︎string␟value',
              ],
            ],
          ],
            ],
          ]
      );
    $node->save();

    // Get the XB field render array.
    $field_items = $node->get('field_component_tree');
    $xb_render_array = $field_items->toRenderable($node);

    $this->debug('/tmp/xb_debug_full.json', $xb_render_array);

    // Convert to custom element and see what happens.
    /**
     * @var \Drupal\custom_elements\RenderConverter\ExperienceBuilderRenderConverter $converter
     */
    $converter = $this->container->get('custom_elements.experience_builder_render_converter');
    $custom_element = $converter->convertRenderArray($xb_render_array);

    $this->debug(
          '/tmp/xb_conversion_debug.json', [
            'render_array' => $xb_render_array,
            'custom_element' => $custom_element,
          ]
      );

    // Verify the two column component was converted.
    $this->assertInstanceOf(CustomElement::class, $custom_element);
    $this->assertEquals('xb-test-sdc-two-column', $custom_element->getTag());

    // Verify the width prop was converted.
    $this->assertEquals(50, $custom_element->getAttribute('width'));

    // Verify both column slots are present.
    $slots = $custom_element->getSlots();
    $this->assertArrayHasKey('column-one', $slots, 'Column one slot must exist');
    $this->assertArrayHasKey('column-two', $slots, 'Column two slot must exist');

    // Verify content in column one.
    $this->assertNotEmpty($slots['column-one']);
    $column_one_content = $slots['column-one'][0]['content'];
    $this->assertInstanceOf(CustomElement::class, $column_one_content);
    $this->assertEquals('xb-test-sdc-props-no-slots', $column_one_content->getTag());
    $this->assertEquals('First Column Heading', $column_one_content->getAttribute('heading'));

    // Verify content in column two.
    $this->assertNotEmpty($slots['column-two']);
    $column_two_content = $slots['column-two'][0]['content'];
    $this->assertInstanceOf(CustomElement::class, $column_two_content);
    $this->assertEquals('xb-test-sdc-props-no-slots', $column_two_content->getTag());
    $this->assertEquals('Second Column Heading', $column_two_content->getAttribute('heading'));
  }

  /**
   * Tests conversion of real Drupal block plugins (dynamic components) in XB.
   *
   * Tests that blocks render as drupal-markup elements and cache metadata
   * is preserved.
   */
  public function testXbBlockComponent(): void {
    // Create a node with a two-column layout containing the "Powered by
    // Drupal" block.
    $node = Node::create(
          [
            'type' => 'article',
            'title' => 'Dynamic Component (Block) Test',
            'field_component_tree' => [
          // Two-column layout as root component.
          [
            'uuid' => '77777777-8888-9999-aaaa-bbbbbbbbbbbb',
            'component_id' => 'sdc.xb_test_sdc.two_column',
            'component_version' => 'active',
            'inputs' => [
              'width' => [
                'sourceType' => 'static:field_item:integer',
                'value' => 50,
                'expression' => 'ℹ︎integer␟value',
              ],
            ],
          ],
          // "Powered by Drupal" block in the first column.
          [
            'uuid' => '88888888-9999-aaaa-bbbb-cccccccccccc',
            'component_id' => 'block.system_powered_by_block',
            'component_version' => 'active',
            'parent_uuid' => '77777777-8888-9999-aaaa-bbbbbbbbbbbb',
            'slot' => 'column_one',
            'inputs' => [
              'label' => 'Powered by Drupal',
              'label_display' => 'visible',
            ],
          ],
          // A heading component in the second column.
          [
            'uuid' => '99999999-aaaa-bbbb-cccc-dddddddddddd',
            'component_id' => 'sdc.xb_test_sdc.props-no-slots',
            'component_version' => 'active',
            'parent_uuid' => '77777777-8888-9999-aaaa-bbbbbbbbbbbb',
            'slot' => 'column_two',
            'inputs' => [
              'heading' => [
                'sourceType' => 'static:field_item:string',
                'value' => 'Content alongside the block',
                'expression' => 'ℹ︎string␟value',
              ],
            ],
          ],
            ],
          ]
      );
    $node->save();

    // Get the XB field render array.
    $field_items = $node->get('field_component_tree');
    $xb_render_array = $field_items->toRenderable($node);

    $this->debug('/tmp/xb_block_debug.json', $xb_render_array);

    /**
     * @var \Drupal\custom_elements\RenderConverter\ExperienceBuilderRenderConverter $converter
     */
    $converter = $this->container->get('custom_elements.experience_builder_render_converter');
    $custom_element = $converter->convertRenderArray($xb_render_array);

    $this->debug(
          '/tmp/xb_block_conversion.json', [
            'render_array' => $xb_render_array,
            'custom_element' => $custom_element,
          ]
      );

    // Verify the root structure.
    $this->assertInstanceOf(CustomElement::class, $custom_element);
    $this->assertEquals('xb-test-sdc-two-column', $custom_element->getTag());

    // Get the block element from column one.
    $slots = $custom_element->getSlots();
    $this->assertArrayHasKey('column-one', $slots, 'Column one slot should exist');
    $this->assertNotEmpty($slots['column-one'], 'Column one should not be empty');

    $block_element = $slots['column-one'][0]['content'];

    // Blocks should be wrapped in drupal-markup.
    $this->assertInstanceOf(CustomElement::class, $block_element);
    $this->assertEquals('drupal-markup', $block_element->getTag());

    // Verify cache metadata is preserved on the custom element.
    $cache_tags = $block_element->getCacheTags();
    $this->assertContains('config:experience_builder.component.block.system_powered_by_block', $cache_tags, 'Block cache tags should be preserved');

    // Verify the heading in column two renders normally.
    $heading_element = $slots['column-two'][0]['content'];
    $this->assertEquals('xb-test-sdc-props-no-slots', $heading_element->getTag());
    $this->assertEquals('Content alongside the block', $heading_element->getAttribute('heading'));
  }

}
