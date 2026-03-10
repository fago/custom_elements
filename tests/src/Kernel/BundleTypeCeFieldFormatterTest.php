<?php

namespace Drupal\Tests\custom_elements\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\custom_elements\CustomElementGeneratorTrait;
use Drupal\custom_elements\Entity\EntityCeDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\custom_elements\Plugin\CustomElementsFieldFormatter\BundleTypeCeFieldFormatter;
use Drupal\Tests\custom_elements\Traits\TestHelperTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\user\Entity\User;

/**
 * Tests the entity_bundle_type custom element formatter.
 *
 * @group custom_elements
 */
class BundleTypeCeFieldFormatterTest extends KernelTestBase {

  use CustomElementGeneratorTrait;
  use UserCreationTrait;
  use TestHelperTrait;

  /**
   * {@inheritdoc}
   *
   * @var bool
   * @phpcs:disable DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
   */
  protected $strictConfigSchema = FALSE;

  /**
   * Modules to install.
   *
   * @var string[]
   */
  protected static $modules = [
    'custom_elements',
    'user',
    'field',
    'file',
    'paragraphs',
    'entity_reference_revisions',
    'system',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['custom_elements']);
  }

  /**
   * Tests output as attribute and slot with skip_access_check.
   */
  public function testOutputWithSkipAccessCheck(): void {
    ParagraphsType::create([
      'id' => 'test_paragraph',
      'label' => 'Test Paragraph',
    ])->save();

    $display = EntityCeDisplay::create([
      'targetEntityType' => 'paragraph',
      'customElementName' => 'test-paragraph',
      'bundle' => 'test_paragraph',
      'mode' => 'default',
    ])
      ->setComponent('type', [
        'field_name' => 'type',
        'is_slot' => FALSE,
        'formatter' => 'entity_bundle_type',
        'configuration' => [
          'skip_access_check' => TRUE,
        ],
      ]);
    $display->save();

    $paragraph = Paragraph::create([
      'type' => 'test_paragraph',
    ]);
    $paragraph->save();

    // Test as anonymous user - should still see the type.
    $anon = User::getAnonymousUser();
    $this->container->get('current_user')->setAccount($anon);

    // Test as attribute.
    $custom_element = $this->getCustomElementGenerator()->generate($paragraph, 'default');
    $this->assertEquals('test_paragraph', $custom_element->getAttribute('type'));

    // Reconfigure as slot and test.
    $display->setComponent('type', [
      'field_name' => 'type',
      'is_slot' => TRUE,
      'formatter' => 'entity_bundle_type',
      'configuration' => [
        'skip_access_check' => TRUE,
      ],
    ])->save();

    $custom_element = $this->getCustomElementGenerator()->generate($paragraph, 'default');
    $slot = $custom_element->getSlot('type');
    $this->assertNotNull($slot);
    $this->assertEquals('test_paragraph', (string) $slot['content']);
  }

  /**
   * Tests that access check is enforced by default (skip_access_check=FALSE).
   */
  public function testAccessCheckEnforcedByDefault(): void {
    ParagraphsType::create([
      'id' => 'test_paragraph',
      'label' => 'Test Paragraph',
    ])->save();

    // Use default config (skip_access_check = FALSE).
    EntityCeDisplay::create([
      'targetEntityType' => 'paragraph',
      'customElementName' => 'test-paragraph',
      'bundle' => 'test_paragraph',
      'mode' => 'default',
    ])
      ->setComponent('type', [
        'field_name' => 'type',
        'is_slot' => FALSE,
        'formatter' => 'entity_bundle_type',
      ])
      ->save();

    $paragraph = Paragraph::create([
      'type' => 'test_paragraph',
    ]);
    $paragraph->save();

    // As anonymous, paragraph type access check should fail (requires
    // "administer paragraphs_type entities" permission).
    $anon = User::getAnonymousUser();
    $this->container->get('current_user')->setAccount($anon);

    $custom_element = $this->getCustomElementGenerator()->generate($paragraph, 'default');
    $this->assertNull($custom_element->getAttribute('type'), 'Type attribute should not be visible when access check fails.');
  }

  /**
   * Tests isApplicable for bundle and non-bundle entity references.
   */
  public function testIsApplicable(): void {
    // Create a user reference field - user is not a bundle entity type.
    $field_storage = FieldStorageConfig::create([
      'field_name' => 'ref_user',
      'type' => 'entity_reference',
      'cardinality' => 1,
      'entity_type' => 'user',
      'settings' => [
        'target_type' => 'user',
      ],
    ]);
    $field_storage->save();

    FieldConfig::create([
      'field_name' => 'ref_user',
      'entity_type' => 'user',
      'bundle' => 'user',
      'label' => 'Referenced user',
      'settings' => [
        'handler' => 'default',
      ],
    ])->save();

    $field_definition = FieldConfig::loadByName('user', 'user', 'ref_user');
    $this->assertFalse(
      BundleTypeCeFieldFormatter::isApplicable('entity_bundle_type', $field_definition),
      'Formatter should not be applicable to user entity references.'
    );

    // Test applicable for paragraph type references.
    ParagraphsType::create([
      'id' => 'test_paragraph',
      'label' => 'Test Paragraph',
    ])->save();

    $paragraph = Paragraph::create([
      'type' => 'test_paragraph',
    ]);
    $paragraph->save();

    $field_definition = $paragraph->getFieldDefinition('type');
    $this->assertTrue(
      BundleTypeCeFieldFormatter::isApplicable('entity_bundle_type', $field_definition),
      'Formatter should be applicable to paragraph type references.'
    );
  }

}
