<?php

declare(strict_types=1);

namespace Drupal\Tests\custom_elements\Kernel;

use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\Entity\EntityCeDisplay;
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
  use \Drupal\custom_elements\CustomElementGeneratorTrait;

  /**
   * Global debug output killswitch.
   *
   * Set to TRUE to enable debug output, FALSE to disable.
   */
  protected const DEBUG_ENABLED = FALSE;

  /**
   * {@inheritdoc}
   *
   * @var bool
   * @todo Fix config schema for CE-displays and re-enable.
   *
   * phpcs:disable DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
   */
  protected $strictConfigSchema = FALSE;
  // phpcs:enable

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
   * Tests basic XB component conversion with multiple components.
   */
  public function testXbBasicComponentConversion(): void {
    // Create a node with three XB components.
    $node = Node::create([
      'type' => 'article',
      'title' => 'Test Node',
      'field_component_tree' => [
        [
          'uuid' => 'aaaaaaaa-1111-2222-3333-444444444444',
          'component_id' => 'sdc.xb_test_sdc.props-no-slots',
          'component_version' => 'active',
          'inputs' => [
            'heading' => [
              'sourceType' => 'static:field_item:string',
              'value' => 'First Component',
              'expression' => 'ℹ︎string␟value',
            ],
          ],
        ],
        [
          'uuid' => 'bbbbbbbb-1111-2222-3333-444444444444',
          'component_id' => 'sdc.xb_test_sdc.props-no-slots',
          'component_version' => 'active',
          'inputs' => [
            'heading' => [
              'sourceType' => 'static:field_item:string',
              'value' => 'Second Component',
              'expression' => 'ℹ︎string␟value',
            ],
          ],
        ],
        [
          'uuid' => 'cccccccc-1111-2222-3333-444444444444',
          'component_id' => 'sdc.xb_test_sdc.props-no-slots',
          'component_version' => 'active',
          'inputs' => [
            'heading' => [
              'sourceType' => 'static:field_item:string',
              'value' => 'Third Component',
              'expression' => 'ℹ︎string␟value',
            ],
          ],
        ],
      ],
    ]);
    $node->save();

    // Get the XB field render array.
    $field_items = $node->get('field_component_tree');
    $xb_render_array = $field_items->toRenderable($node);
    $this->assertIsArray($xb_render_array, 'XB should return render array');

    /**
     * @var \Drupal\custom_elements\RenderConverter\ExperienceBuilderRenderConverter $converter
     */
    $converter = $this->container->get('custom_elements.experience_builder_render_converter');
    $custom_element = $converter->convertRenderArray($xb_render_array);

    // Verify we get a renderless-container for multiple components.
    $this->assertInstanceOf(CustomElement::class, $custom_element);
    $this->assertEquals('renderless-container', $custom_element->getTag(), 'Multiple components should use renderless-container');

    // Normalize to verify JSON structure.
    $normalizer = $this->container->get('custom_elements.normalizer');
    $normalized = $normalizer->normalize($custom_element);

    // Should be a flat array, not nested with UUIDs.
    $this->assertIsArray($normalized);
    $this->assertCount(3, $normalized, 'Normalized output should have 3 components');

    // Verify each component in the flat array.
    $this->assertEquals('xb-test-sdc-props-no-slots', $normalized[0]['element']);
    $this->assertEquals('First Component', $normalized[0]['heading']);

    $this->assertEquals('xb-test-sdc-props-no-slots', $normalized[1]['element']);
    $this->assertEquals('Second Component', $normalized[1]['heading']);

    $this->assertEquals('xb-test-sdc-props-no-slots', $normalized[2]['element']);
    $this->assertEquals('Third Component', $normalized[2]['heading']);

    $this->debug('/tmp/xb_conversion_test.json', [
      'render_array' => $xb_render_array,
      'custom_element' => $custom_element,
      'normalized' => $normalized,
    ]);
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

  /**
   * Tests the Experience Builder field formatter with entity CE display.
   */
  public function testExperienceBuilderFormatter(): void {
    // Create a node with XB content.
    $node = Node::create([
      'type' => 'article',
      'title' => 'Test XB Formatter',
      'field_component_tree' => [
        [
          'uuid' => '12345678-formatter-test',
          'component_id' => 'sdc.xb_test_sdc.props-no-slots',
          'component_version' => 'active',
          'inputs' => [
            'heading' => [
              'sourceType' => 'static:field_item:string',
              'value' => 'XB Component Heading',
              'expression' => 'ℹ︎string␟value',
            ],
          ],
        ],
      ],
    ]);
    $node->save();

    // Configure CE display for node with XB field as slot.
    EntityCeDisplay::create([
      'targetEntityType' => 'node',
      'customElementName' => 'article',
      'bundle' => 'article',
      'mode' => 'default',
    ])
      ->setComponent('title', [
        'field_name' => 'title',
        'is_slot' => FALSE,
        'formatter' => 'flattened',
      ])
      ->setComponent('xb_content', [
        'field_name' => 'field_component_tree',
        'is_slot' => TRUE,
        'formatter' => 'experience_builder',
      ])
      ->save();

    // Generate the custom element using the CE display.
    $custom_element = $this->getCustomElementGenerator()
      ->generate($node, 'default');

    // Verify the node is rendered as custom element.
    $this->assertEquals('article', $custom_element->getTag());
    $this->assertEquals('Test XB Formatter', $custom_element->getAttribute('title'));

    // Verify XB content was added as slot.
    $slots = $custom_element->getSlots();
    $this->assertArrayHasKey('xb-content', $slots);
    $this->assertNotEmpty($slots['xb-content']);

    $xb_element = $slots['xb-content'][0]['content'];
    $this->assertInstanceOf(CustomElement::class, $xb_element);
    $this->assertEquals('xb-test-sdc-props-no-slots', $xb_element->getTag());
    $this->assertEquals('XB Component Heading', $xb_element->getAttribute('heading'));

    // Test formatter as attribute by updating the CE display.
    EntityCeDisplay::load('node.article.default')
      ->setComponent('xb_data', [
        'field_name' => 'field_component_tree',
        'is_slot' => FALSE,
        'formatter' => 'experience_builder',
      ])
      ->removeComponent('xb_content')
      ->save();

    // Generate custom element with XB as attribute.
    $custom_element2 = $this->getCustomElementGenerator()
      ->generate($node, 'default');

    // Verify normalized data was added as attribute.
    $xb_data = $custom_element2->getAttribute('xb-data');
    $this->assertNotNull($xb_data, 'XB data attribute should be set');
    $this->assertIsArray($xb_data);
    $this->assertEquals('xb-test-sdc-props-no-slots', $xb_data['element']);
    $this->assertArrayHasKey('heading', $xb_data);
    $this->assertEquals('XB Component Heading', $xb_data['heading']);

    // Verify the slot was removed.
    $slots2 = $custom_element2->getSlots();
    $this->assertArrayNotHasKey('xb-content', $slots2);
  }

}
