<?php

namespace Drupal\Tests\custom_elements\Kernel\Formatter;

use Drupal\custom_elements\CustomElementGeneratorTrait;
use Drupal\custom_elements\Entity\EntityCeDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\custom_elements\Traits\TestHelperTrait;

/**
 * Tests the plain_text CE field formatter.
 *
 * @group custom_elements
 */
class PlainTextCeFieldFormatterTest extends KernelTestBase {

  use CustomElementGeneratorTrait;
  use TestHelperTrait;

  /**
   * {@inheritdoc}
   *
   * @phpcs:disable DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
   * @todo Fix config schema for CE-displays and re-enable.
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'custom_elements',
    'user',
    'node',
    'field',
    'system',
    'text',
  ];

  /**
   * The node used in tests.
   *
   * @var \Drupal\node\NodeInterface
   */
  protected $node;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node']);

    NodeType::create([
      'type' => 'article',
      'name' => 'Article',
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_teaser_text',
      'entity_type' => 'node',
      'type' => 'string_long',
      'cardinality' => 1,
    ])->save();

    FieldConfig::create([
      'field_name' => 'field_teaser_text',
      'entity_type' => 'node',
      'bundle' => 'article',
      'label' => 'Teaser text',
    ])->save();

    $this->node = Node::create([
      'type' => 'article',
      'title' => 'Test Node',
      'field_teaser_text' => "  Hello world's test.\n\nSecond line.  ",
    ]);
    $this->node->save();

    EntityCeDisplay::create([
      'targetEntityType' => 'node',
      'customElementName' => 'article',
      'bundle' => 'article',
      'mode' => 'default',
    ])
      ->setComponent('excerpt', [
        'field_name' => 'field_teaser_text',
        'is_slot' => FALSE,
        'formatter' => 'plain_text',
      ])
      ->save();
  }

  /**
   * Updates the CE display component configuration.
   */
  protected function updateDisplayComponent(array $config): void {
    EntityCeDisplay::load('node.article.default')
      ->setComponent('excerpt', [
        'field_name' => 'field_teaser_text',
        'is_slot' => FALSE,
        'formatter' => 'plain_text',
      ] + $config)
      ->save();
  }

  /**
   * Tests default output trims whitespace but preserves newlines.
   */
  public function testDefaultOutput() {
    $ce = $this->getCustomElementGenerator()
      ->generate($this->node, 'default');
    $excerpt = $ce->getAttribute('excerpt');
    // Default: trim whitespace, but don't strip newlines.
    $this->assertEquals("Hello world's test.\n\nSecond line.", $excerpt);
  }

  /**
   * Tests that special characters are not HTML-escaped.
   */
  public function testSpecialCharactersNotEscaped() {
    $ce = $this->getCustomElementGenerator()
      ->generate($this->node, 'default');
    $excerpt = $ce->getAttribute('excerpt');
    // Single quotes must not be escaped to &#039;.
    $this->assertStringContainsString("world's", $excerpt);
    $this->assertStringNotContainsString('&#039;', $excerpt);
  }

  /**
   * Tests strip_newlines setting.
   */
  public function testStripNewlines() {
    $this->updateDisplayComponent([
      'configuration' => [
        'settings' => ['strip_newlines' => TRUE],
      ],
    ]);
    $ce = $this->getCustomElementGenerator()
      ->generate($this->node, 'default');
    $this->assertEquals("Hello world's test. Second line.", $ce->getAttribute('excerpt'));
  }

  /**
   * Tests truncation with max_length.
   */
  public function testTruncation() {
    $this->updateDisplayComponent([
      'configuration' => [
        'settings' => [
          'strip_newlines' => TRUE,
          'max_length' => 20,
        ],
      ],
    ]);
    $ce = $this->getCustomElementGenerator()
      ->generate($this->node, 'default');
    $excerpt = $ce->getAttribute('excerpt');
    $this->assertLessThanOrEqual(20, mb_strlen($excerpt));
  }

  /**
   * Tests word-safe truncation with ellipsis.
   */
  public function testWordsafeTruncationWithEllipsis() {
    $this->updateDisplayComponent([
      'configuration' => [
        'settings' => [
          'strip_newlines' => TRUE,
          'max_length' => 20,
          'wordsafe' => TRUE,
          'ellipsis' => TRUE,
        ],
      ],
    ]);
    $ce = $this->getCustomElementGenerator()
      ->generate($this->node, 'default');
    $excerpt = $ce->getAttribute('excerpt');
    $this->assertStringEndsWith('…', $excerpt);
    $this->assertLessThanOrEqual(20, mb_strlen($excerpt));
  }

  /**
   * Tests output as slot.
   */
  public function testSlotOutput() {
    EntityCeDisplay::load('node.article.default')
      ->setComponent('excerpt', [
        'field_name' => 'field_teaser_text',
        'is_slot' => TRUE,
        'formatter' => 'plain_text',
      ])
      ->save();
    $ce = $this->getCustomElementGenerator()
      ->generate($this->node, 'default');
    $this->assertNull($ce->getAttribute('excerpt'));
    $slot = $ce->getSlot('excerpt');
    $this->assertNotNull($slot);
  }

  /**
   * Tests empty field value.
   */
  public function testEmptyField() {
    $this->node->field_teaser_text->value = NULL;
    $this->node->save();
    $ce = $this->getCustomElementGenerator()
      ->generate($this->node, 'default');
    $this->assertNull($ce->getAttribute('excerpt'));
  }

  /**
   * Tests multi-value field support.
   */
  public function testMultiValueField() {
    // Change field to allow multiple values.
    $storage = FieldStorageConfig::loadByName('node', 'field_teaser_text');
    $storage->setCardinality(-1)->save();

    $this->node->field_teaser_text = [
      ['value' => ' First value '],
      ['value' => ' Second value '],
    ];
    $this->node->save();

    $ce = $this->getCustomElementGenerator()
      ->generate($this->node, 'default');
    $values = $ce->getAttribute('excerpt');
    $this->assertIsArray($values);
    $this->assertCount(2, $values);
    $this->assertEquals('First value', $values[0]);
    $this->assertEquals('Second value', $values[1]);
  }

  /**
   * Tests the formatter's settings summary.
   */
  public function testSettingsSummary() {
    $manager = \Drupal::service('custom_elements.plugin.manager.field.custom_element_formatter');

    // Default settings - no summary items.
    $formatter = $manager->createInstance('plain_text', [
      'settings' => [
        'strip_newlines' => FALSE,
        'max_length' => 0,
      ],
    ]);
    $summary = array_map('strval', $formatter->settingsSummary());
    $this->assertEmpty($summary);

    // With strip_newlines.
    $formatter->setConfiguration([
      'settings' => [
        'strip_newlines' => TRUE,
        'max_length' => 0,
      ],
    ]);
    $summary = array_map('strval', $formatter->settingsSummary());
    $this->assertContains('Strip newlines', $summary);

    // With max_length and options.
    $formatter->setConfiguration([
      'settings' => [
        'strip_newlines' => FALSE,
        'max_length' => 100,
        'wordsafe' => TRUE,
        'ellipsis' => TRUE,
      ],
    ]);
    $summary = array_map('strval', $formatter->settingsSummary());
    $this->assertContains('Max length: 100', $summary);
    $this->assertContains('Word-safe', $summary);
    $this->assertContains('Ellipsis', $summary);
  }

}
