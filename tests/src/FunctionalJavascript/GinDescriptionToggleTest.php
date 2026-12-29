<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\FunctionalJavascript;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests clicking the description toggle on formatted text fields.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinDescriptionToggleTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'text',
    'gin_description_toggle_test',
  ];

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

    // A multi-value field inside a details group (see
    // gin_description_toggle_test). It always shows its description.
    FieldStorageConfig::create([
      'field_name' => 'field_multi',
      'entity_type' => 'node',
      'type' => 'string',
      'cardinality' => FieldStorageConfig::CARDINALITY_UNLIMITED,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_multi',
      'entity_type' => 'node',
      'bundle' => 'article',
      'label' => 'Multi',
      'description' => 'Multi help text.',
    ])->save();
    \Drupal::service('entity_display.repository')
      ->getFormDisplay('node', 'article')
      ->setComponent('field_multi', ['type' => 'string_textfield'])
      ->save();

    $this->drupalLogin($this->drupalCreateUser([
      'create article content',
      'view the administration theme',
    ]));
  }

  /**
   * Tests that the Body toggle shows only the Body description.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3316265
   */
  public function testBodyToggleShowsOnlyBodyDescription(): void {
    $this->drupalGet('/node/add/article');
    $assert_session = $this->assertSession();
    $toggle = $assert_session->elementExists('css', '.form-item--field-body-0-value .help-icon__description-toggle');

    $this->assertSame('edit-field-body-0--description', $toggle->getAttribute('aria-controls'));
    $this->assertTrue($this->isHidden('edit-field-body-0--description'));
    $this->assertTrue($this->isHidden('edit-field-body-0-summary--description'));

    // Clicking must not submit the form or reload the page.
    $this->getSession()->executeScript('window.ginDescriptionToggleTest = true;');
    $toggle->click();

    $this->assertFalse($this->isHidden('edit-field-body-0--description'));
    $this->assertSame('true', $toggle->getAttribute('aria-expanded'));
    // The Summary description has its own toggle and stays hidden.
    $this->assertTrue($this->isHidden('edit-field-body-0-summary--description'));
    $this->assertTrue($this->getSession()->evaluateScript('window.ginDescriptionToggleTest === true'));
  }

  /**
   * Tests that a group toggle leaves nested multi-value descriptions alone.
   *
   * Multi-value fields always show their description and have no toggle of
   * their own, so the group's toggle must not hide it.
   */
  public function testGroupToggleIgnoresNestedDescriptions(): void {
    $this->drupalGet('/node/add/article');
    $assert_session = $this->assertSession();
    $group = $assert_session->elementExists('css', 'details[data-drupal-selector="edit-gin-test-group"]');
    $toggle = $assert_session->elementExists('css', 'summary .help-icon__description-toggle', $group);
    $multi = $assert_session->elementExists('xpath', '//*[contains(@class, "description") and normalize-space(text())="Multi help text."]', $group);
    $group_description = $assert_session->elementExists('xpath', '//*[contains(@class, "description") and normalize-space(text())="Group help text."]', $group);

    $this->assertStringNotContainsString((string) $multi->getAttribute('id'), (string) $toggle->getAttribute('aria-controls'));
    $this->assertFalse($multi->hasClass('visually-hidden'));
    $this->assertTrue($group_description->hasClass('visually-hidden'));

    $toggle->click();

    $this->assertFalse($group_description->hasClass('visually-hidden'));
    $this->assertSame('true', $toggle->getAttribute('aria-expanded'));
    $this->assertFalse($multi->hasClass('visually-hidden'));
  }

  /**
   * Checks whether a description is visually hidden.
   */
  private function isHidden(string $id): bool {
    return $this->getSession()->evaluateScript("document.getElementById('$id').classList.contains('visually-hidden')");
  }

}
