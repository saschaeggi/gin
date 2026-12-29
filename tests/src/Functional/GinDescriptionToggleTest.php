<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the description toggle on formatted text fields.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinDescriptionToggleTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'text', 'taxonomy'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('admin', 'gin')->save();
    $this->config('node.settings')->set('use_admin_theme', TRUE)->save();
    $this->config('gin.settings')->set('show_description_toggle', TRUE)->save();

    // A formatted text field with a summary, like Body on the standard
    // profile. The summary has its own description and toggle. Drupal 11.5
    // moved this field type to the (deprecated) text_with_summary module.
    if (\Drupal::service('extension.list.module')->exists('text_with_summary')) {
      \Drupal::service('module_installer')->install(['text_with_summary']);
    }
    $this->drupalCreateContentType(['type' => 'article'], FALSE);
    FieldStorageConfig::create([
      'field_name' => 'field_body',
      'entity_type' => 'node',
      'type' => 'text_with_summary',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_body',
      'entity_type' => 'node',
      'bundle' => 'article',
      'label' => 'Body',
      'description' => 'Body help text.',
      'settings' => ['display_summary' => TRUE],
    ])->save();
    \Drupal::service('entity_display.repository')
      ->getFormDisplay('node', 'article')
      ->setComponent('field_body', ['type' => 'text_textarea_with_summary'])
      ->save();

    // The term form is not a Gin content form. Its formatted text field
    // Description gets a help text.
    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    \Drupal::service('entity_field.manager')
      ->getFieldDefinitions('taxonomy_term', 'tags')['description']
      ->getConfig('tags')
      ->setDescription('Term help text.')
      ->save();

    $this->drupalLogin($this->drupalCreateUser([
      'create article content',
      'create terms in tags',
      'view the administration theme',
    ]));
  }

  /**
   * Tests that a formatted text field gets a description toggle.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3316265
   */
  public function testTextFormatDescriptionToggle(): void {
    $this->drupalGet('/node/add/article');
    $assert_session = $this->assertSession();
    $assert_session->statusCodeEquals(200);

    // The toggle is rendered next to the Body label.
    $assert_session->elementExists('css', '.form-item--field-body-0-value .help-icon__description-toggle');

    // The description starts hidden inside the same container as the toggle.
    $assert_session->elementExists('css', '.help-icon__description-container .form-item--field-body-0-value');
    $description = $assert_session->elementExists('css', '#edit-field-body-0--description');
    $this->assertStringContainsString('Body help text.', $description->getText());
    $this->assertTrue($description->hasClass('visually-hidden'));
  }

  /**
   * Tests that forms without the toggle keep showing text format descriptions.
   */
  public function testTextFormatDescriptionOnNonContentForm(): void {
    $this->drupalGet('/admin/structure/taxonomy/manage/tags/add');
    $assert_session = $this->assertSession();
    $assert_session->statusCodeEquals(200);

    $assert_session->elementNotExists('css', '.help-icon__description-toggle');
    $description = $assert_session->elementExists('xpath', '//*[normalize-space(text())="Term help text."]');
    $this->assertFalse($description->hasClass('visually-hidden'));
  }

}
