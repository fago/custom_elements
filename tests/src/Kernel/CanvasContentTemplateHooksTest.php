<?php

declare(strict_types=1);

namespace Drupal\Tests\custom_elements\Kernel;

use Drupal\canvas\Entity\ContentTemplate;
use Drupal\custom_elements\Entity\EntityCeDisplay;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\canvas\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;

/**
 * Tests CanvasContentTemplateHooks: canvas-prefix lifecycle on EntityCeDisplay.
 *
 * @group custom_elements
 */
class CanvasContentTemplateHooksTest extends KernelTestBase {

  use ContentTypeCreationTrait;
  use GenerateComponentConfigTrait;

  /**
   * {@inheritdoc}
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
    $this->installEntitySchema('node');
    $this->installEntitySchema('media');
    $this->installEntitySchema('path_alias');
    $this->installConfig(['system', 'field', 'node', 'filter', 'editor']);
    $this->installConfig(['canvas']);
    $this->createContentType(['type' => 'article', 'name' => 'Article']);
    $this->generateComponentConfig();
  }

  /**
   * Tests prefix state machine when the CE display already exists.
   *
   * Covers insert (disabled), enable, disable, delete, and custom-name
   * protection — all in one method to amortise the kernel setUp cost.
   */
  public function testPrefixLifecycleWithExistingCeDisplay(): void {
    // Start with a saved CE display (plain default name).
    EntityCeDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'article',
      'mode' => 'full',
    ])->save();
    $this->assertSame('node-article-full', $this->loadName());

    // Insert with status=FALSE — no prefix applied.
    $template = $this->createTemplate(FALSE);
    $this->assertSame('node-article-full', $this->loadName());

    // Enable (FALSE → TRUE) — prefix applied.
    $template->setStatus(TRUE)->save();
    $this->assertSame('canvas-node-article-full', $this->loadName());

    // Resave without status change while active — idempotent, no CE display save.
    $template->save();
    $this->assertSame('canvas-node-article-full', $this->loadName());

    // Disable (TRUE → FALSE) — prefix removed.
    $template->setStatus(FALSE)->save();
    $this->assertSame('node-article-full', $this->loadName());

    // Re-enable, then delete — prefix removed on delete.
    $template->setStatus(TRUE)->save();
    $this->assertSame('canvas-node-article-full', $this->loadName());
    $template->delete();
    $this->assertSame('node-article-full', $this->loadName());

    // Custom name is never touched through the full cycle.
    EntityCeDisplay::load('node.article.full')
      ->setCustomElementName('my-custom-tag')
      ->save();
    $template2 = $this->createTemplate(TRUE);
    $this->assertSame('my-custom-tag', $this->loadName(), 'Custom name preserved on enable');
    $template2->setStatus(FALSE)->save();
    $this->assertSame('my-custom-tag', $this->loadName(), 'Custom name preserved on disable');
    $template2->delete();
    $this->assertSame('my-custom-tag', $this->loadName(), 'Custom name preserved on delete');
  }

  /**
   * Tests that the hook creates a CE display when none exists yet.
   *
   * Covers the "first render hasn't happened yet" scenario where the
   * CE display has never been saved to config.
   */
  public function testPrefixCreatesNewCeDisplayWhenMissing(): void {
    // No CE display exists at all.
    $this->assertNull(EntityCeDisplay::load('node.article.full'));

    // Insert with status=FALSE — CE display still not created.
    $template = $this->createTemplate(FALSE);
    $this->assertNull(EntityCeDisplay::load('node.article.full'));

    // Resave while still disabled — still not created.
    $template->save();
    $this->assertNull(EntityCeDisplay::load('node.article.full'));

    // Enable — CE display created with canvas-prefixed name.
    $template->setStatus(TRUE)->save();
    $created = EntityCeDisplay::load('node.article.full');
    $this->assertNotNull($created, 'CE display was created by the hook');
    $this->assertSame('canvas-node-article-full', $created->getCustomElementName());

    // Delete the CE display again, re-test with a fresh status=TRUE insert.
    $created->delete();
    $this->assertNull(EntityCeDisplay::load('node.article.full'));
    $template->delete();

    $template2 = $this->createTemplate(TRUE);
    $created2 = EntityCeDisplay::load('node.article.full');
    $this->assertNotNull($created2, 'CE display created on status=TRUE insert');
    $this->assertSame('canvas-node-article-full', $created2->getCustomElementName());

    // Remove template — restores plain default.
    $template2->delete();
    $this->assertSame('node-article-full', EntityCeDisplay::load('node.article.full')->getCustomElementName());
  }

  /**
   * Creates a ContentTemplate for node.article.full with the given status.
   */
  private function createTemplate(bool $status): ContentTemplate {
    $template = ContentTemplate::create([
      'content_entity_type_id' => 'node',
      'content_entity_type_bundle' => 'article',
      'content_entity_type_view_mode' => 'full',
      'status' => $status,
    ]);
    $template->setComponentTree([]);
    $template->save();
    return $template;
  }

  /**
   * Returns the stored customElementName for node.article.full.
   */
  private function loadName(): string {
    // Reload from storage to get the saved value, not a cached object.
    \Drupal::entityTypeManager()->getStorage('entity_ce_display')->resetCache();
    return EntityCeDisplay::load('node.article.full')?->getCustomElementName() ?? '';
  }

}
