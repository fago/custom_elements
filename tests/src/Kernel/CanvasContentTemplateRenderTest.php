<?php

declare(strict_types=1);

namespace Drupal\Tests\custom_elements\Kernel;

use Drupal\canvas\Entity\ContentTemplate;
use Drupal\canvas\Entity\VersionedConfigEntityBase;
use Drupal\canvas_extjs\Plugin\Canvas\ComponentSource\ExternalJavaScriptComponent;
use Drupal\canvas\Entity\Component;
use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementGeneratorTrait;
use Drupal\custom_elements\Entity\EntityCeDisplay;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\Tests\canvas\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Tests rendering content entities via Canvas content templates.
 *
 * Covers the integration that mirrors the Layout Builder pattern: when a
 * Canvas ContentTemplate is active for a given entity_type/bundle/view_mode,
 * the CustomElementGenerator delegates rendering to the template and lets
 * additional CE-display-configured fields layer alongside.
 *
 * @group custom_elements
 */
class CanvasContentTemplateRenderTest extends KernelTestBase {

  use ContentTypeCreationTrait;
  use GenerateComponentConfigTrait;
  use UserCreationTrait;
  use CustomElementGeneratorTrait;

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
    'path',
    'path_alias',
    'block',
    'sdc',
    'datetime',
    'custom_elements',
    'canvas',
    'canvas_extjs',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    // Installs core.entity_view_mode.node.full needed by content templates.
    $this->installConfig(['system', 'field', 'node', 'filter', 'editor']);
    $this->installConfig(['canvas']);

    // These tests expect the legacy normalizer format.
    \Drupal::configFactory()
      ->getEditable('custom_elements.settings')
      ->set('json_format', 'legacy')
      ->save();

    $this->createContentType(['type' => 'article', 'name' => 'Article']);
    $this->generateComponentConfig();
  }

  /**
   * Creates a minimal ExtJS test component for use in the template.
   */
  protected function createTestButton(): void {
    if (Component::load('extjs.test_button')) {
      return;
    }
    $settings = [
      'label' => 'Test Button',
      'local_source_id' => 'TestButton',
      'props' => [
        'type' => 'object',
        'properties' => [
          'label' => ['type' => 'string', 'default' => 'Click me'],
        ],
      ],
      'slots' => [],
      'prop_field_definitions' => [],
    ];
    $component = Component::create([
      'id' => 'extjs.test_button',
      'label' => 'Test Button',
      'category' => 'Test',
      'source' => 'extjs',
      'provider' => NULL,
      'source_local_id' => 'TestButton',
      'active_version' => 'v1',
      'versioned_properties' => [
        VersionedConfigEntityBase::ACTIVE_VERSION => ['settings' => $settings],
      ],
      'status' => TRUE,
    ]);
    ExternalJavaScriptComponent::ensurePropFieldDefinitions($component);
    $component->save();
  }

  /**
   * Tests content-template rendering, tag prefix, and field coexistence.
   *
   * Single comprehensive test (per project convention) covering the related
   * behaviours together: phpunit setUp() runs per method, so grouping
   * assertions amortises that cost.
   *
   * Asserts:
   * - hook_content_template_insert applies `canvas-` prefix to the CE display.
   * - Rendering produces the canvas-prefixed entity tag.
   * - The converted template tree appears in the `components` slot.
   * - CE-display-configured fields (e.g. `title`) are layered alongside —
   *   same coexistence as the Layout Builder integration.
   * - Entity-field prop source resolves against the entity.
   * - Cache tags include the content_template list tag.
   */
  public function testContentTemplateRenderingAndCoexistence(): void {
    $this->createTestButton();

    // Save the CE display first (plain default name) — the hook will update it
    // when the template is saved below.
    EntityCeDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'article',
      'mode' => 'full',
    ])
      ->setComponent('title', [
        'field_name' => 'title',
        'is_slot' => FALSE,
        'formatter' => 'flattened',
      ])
      ->save();
    $this->assertSame('node-article-full', EntityCeDisplay::load('node.article.full')->getCustomElementName());

    // Saving the template triggers hook_content_template_insert which updates
    // the CE display name to the canvas-prefixed default.
    $template = ContentTemplate::create([
      'content_entity_type_id' => 'node',
      'content_entity_type_bundle' => 'article',
      'content_entity_type_view_mode' => 'full',
      'status' => TRUE,
    ]);
    $template->setComponentTree([
      [
        'uuid' => 'aaaaaaaa-1111-2222-3333-444444444444',
        'component_id' => 'extjs.test_button',
        'component_version' => Component::load('extjs.test_button')->getActiveVersion(),
        // Entity-field prop source: proves the entity is passed through
        // canvas hydration correctly.
        'inputs' => [
          'label' => [
            'sourceType' => 'entity-field',
            'expression' => 'ℹ︎␜entity:node:article␝title␞␟value',
          ],
        ],
      ],
    ]);
    $template->save();

    // Hook applied the canvas- prefix to the CE display.
    $reloaded = EntityCeDisplay::load('node.article.full');
    $this->assertSame('canvas-node-article-full', $reloaded->getCustomElementName());

    // Note: published + access perms are required so EntityFieldPropSource
    // resolves; otherwise access checks silently drop the prop (treated as
    // optional NULL) at hydration time.
    $node = Node::create([
      'type' => 'article',
      'title' => 'Some article',
      'status' => TRUE,
    ]);
    $node->save();
    $this->setUpCurrentUser(permissions: ['access content']);

    $element = $this->getCustomElementGenerator()->generate($node, 'full');

    // Rendering uses the hook-managed canvas-prefixed tag from the CE display.
    $this->assertSame('canvas-node-article-full', $element->getTag());

    // CE-display field still layers alongside.
    $this->assertSame('Some article', $element->getAttribute('title'));

    // Components slot carries the converted template tree.
    $components_slot = $element->getSlot('components');
    $this->assertNotEmpty($components_slot, 'components slot exists');
    $components = $components_slot['content'] ?? NULL;
    $this->assertInstanceOf(CustomElement::class, $components);
    // Single top-level component in the template means no renderless wrapper.
    $this->assertSame('TestButton', $components->getTag());
    // Entity-field prop source resolved against the entity (proves the
    // entity is passed through the canvas hydration correctly).
    $this->assertSame('Some article', $components->getAttribute('label'));

    // Cache tag exists for content template list invalidation.
    $this->assertContains('config:content_template_list', $element->getCacheTags());
  }

  /**
   * Tests rendering via a content template in the teaser view mode.
   *
   * Verifies the tag formula produces the correct `-teaser` suffix and that
   * the rendering path works identically for non-full view modes.
   */
  public function testContentTemplateRenderingTeaserViewMode(): void {
    $this->createTestButton();

    EntityCeDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'article',
      'mode' => 'teaser',
    ])->save();
    $this->assertSame('node-article-teaser', EntityCeDisplay::load('node.article.teaser')->getCustomElementName());

    $template = ContentTemplate::create([
      'content_entity_type_id' => 'node',
      'content_entity_type_bundle' => 'article',
      'content_entity_type_view_mode' => 'teaser',
      'status' => TRUE,
    ]);
    $template->setComponentTree([
      [
        'uuid' => 'bbbbbbbb-2222-3333-4444-555555555555',
        'component_id' => 'extjs.test_button',
        'component_version' => Component::load('extjs.test_button')->getActiveVersion(),
        'inputs' => ['label' => 'Teaser label'],
      ],
    ]);
    $template->save();

    $reloaded = EntityCeDisplay::load('node.article.teaser');
    $this->assertSame('canvas-node-article-teaser', $reloaded->getCustomElementName());

    $node = Node::create(['type' => 'article', 'title' => 'Teaser node', 'status' => TRUE]);
    $node->save();
    $this->setUpCurrentUser(permissions: ['access content']);

    $element = $this->getCustomElementGenerator()->generate($node, 'teaser');

    $this->assertSame('canvas-node-article-teaser', $element->getTag());
    $components_slot = $element->getSlot('components');
    $this->assertNotEmpty($components_slot);
    $this->assertSame('TestButton', ($components_slot['content'] ?? NULL)?->getTag());
    $this->assertContains('config:content_template_list', $element->getCacheTags());
  }

}
