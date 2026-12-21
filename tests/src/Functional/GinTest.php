<?php

namespace Drupal\Tests\gin\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the gin admin theme.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
class GinTest extends BrowserTestBase {

  /**
   * Modules to enable.
   *
   * Install the shortcut module so that gin.settings has its schema checked.
   * There's currently no way for Gin to provide a default and have valid
   * configuration as themes cannot react to a module install.
   *
   * @var string[]
   */
  protected static $modules = [
    'shortcut',
    'toolbar',
    'node',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Sets up the test.
   */
  protected function setUp(): void {
    parent::setUp();

    $this->assertTrue(\Drupal::service('theme_installer')->install(['gin']));
    $this->container->get('config.factory')
      ->getEditable('system.theme')
      ->set('default', 'gin')
      ->set('admin', 'gin')
      ->save();

    $adminUser = $this->drupalCreateUser([
      'access administration pages',
      'administer themes',
      'access toolbar',
      'access content overview',
    ]);
    $this->drupalLogin($adminUser);
  }

  /**
   * Tests that the Gin theme always adds its message CSS and Classy's.
   */
  public function testDefaultGinSettings() {
    $response = $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertStringContainsString('"darkmode":"0"', $response);
    $this->assertStringContainsString('"preset_accent_color":"blue"', $response);
    $this->assertStringContainsString('"preset_focus_color":"gin"', $response);
    $this->assertSession()->responseContains('gin.css');
    $this->assertSession()->responseContains('toolbar.css');
    $this->assertSession()->responseNotContains('classic_toolbar.css');
  }

  /**
   * Tests a module turning the html attributes into an Attribute object.
   */
  public function testHtmlAttributesAsAttributeObject(): void {
    \Drupal::service('module_installer')->install(['gin_attributes_test']);

    $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'body.gin-attributes-test[data-gin-accent="blue"]');
  }

  /**
   * Tests IMCE page detection when attributes are an Attribute object.
   */
  public function testImcePageWithAttributeObject(): void {
    \Drupal::state()->set('gin_attributes_test.class', 'imce-page');
    \Drupal::service('module_installer')->install(['gin_attributes_test']);

    $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'body.imce-page');
    $this->assertSession()->elementNotExists('css', 'body[data-gin-accent]');
  }

  /**
   * Tests IMCE page detection when attributes are a plain array.
   */
  public function testImcePageWithArray(): void {
    \Drupal::state()->set('gin_attributes_test.class', 'imce-page');
    \Drupal::state()->set('gin_attributes_test.as_object', FALSE);
    \Drupal::service('module_installer')->install(['gin_attributes_test']);

    $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'body.imce-page');
    $this->assertSession()->elementNotExists('css', 'body[data-gin-accent]');
  }

  /**
   * Tests Darkmode setting.
   */
  public function testDarkModeSetting() {
    \Drupal::configFactory()->getEditable('gin.settings')->set('enable_darkmode', '1')->save();
    $response = $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertStringContainsString('"darkmode":"1"', $response);
  }

  /**
   * Tests Classic Drupal Toolbar setting.
   */
  public function testClassicToolbarSetting() {
    \Drupal::configFactory()->getEditable('gin.settings')->set('classic_toolbar', 'classic')->save();
    $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseContains('classic_toolbar.css');
  }

  /**
   * Tests Color Accent setting.
   */
  public function testAccentColorSetting() {
    \Drupal::configFactory()->getEditable('gin.settings')->set('preset_accent_color', 'red')->save();
    $response = $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertStringContainsString('"preset_accent_color":"red"', $response);
  }

  /**
   * Tests Focus Accent setting.
   */
  public function testFocusColorSetting() {
    \Drupal::configFactory()->getEditable('gin.settings')->set('preset_focus_color', 'blue')->save();
    $response = $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertStringContainsString('"preset_focus_color":"blue"', $response);
  }

  /**
   * Tests the defaults of the Overlay color and Message style settings.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3598654
   */
  public function testOverlayAndMessageStyleDefaults(): void {
    $this->drupalGet('/admin/content');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'body[data-gin-overlay="light"][data-gin-messages="gin"]');

    $this->drupalGet('/admin/appearance/settings/gin');
    $this->assertSession()->fieldValueEquals('overlay_color', 'light');
    $this->assertSession()->fieldValueEquals('message_style', 'gin');
  }

  /**
   * Tests saving the Overlay color and Message style settings.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3598654
   */
  public function testOverlayAndMessageStyleSettings(): void {
    foreach (['drupal', 'bootstrap', 'gin'] as $message_style) {
      $overlay_color = $message_style === 'gin' ? 'light' : 'dark';
      $this->drupalGet('/admin/appearance/settings/gin');
      $this->submitForm([
        'overlay_color' => $overlay_color,
        'message_style' => $message_style,
      ], 'Save configuration');

      $this->assertSession()->statusMessageContains('The configuration options have been saved.', 'status');
      $this->assertSame($overlay_color, $this->config('gin.settings')->get('overlay_color'));
      $this->assertSame($message_style, $this->config('gin.settings')->get('message_style'));
      $this->assertSession()->fieldValueEquals('overlay_color', $overlay_color);
      $this->assertSession()->fieldValueEquals('message_style', $message_style);
      $this->assertSession()->elementExists('css', 'body[data-gin-overlay="' . $overlay_color . '"][data-gin-messages="' . $message_style . '"]');
    }
  }

  /**
   * Tests the fallback for missing and unknown setting values.
   *
   * Sites installed before the settings existed have no value for them, and
   * a value that is not one of the options must not reach the page.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3598654
   */
  public function testOverlayAndMessageStyleFallback(): void {
    $this->config('gin.settings')
      ->clear('overlay_color')
      ->clear('message_style')
      ->save();
    $this->drupalGet('/admin/content');
    $this->assertSession()->elementExists('css', 'body[data-gin-overlay="light"][data-gin-messages="gin"]');
    $this->drupalGet('/admin/appearance/settings/gin');
    $this->assertSession()->fieldValueEquals('overlay_color', 'light');
    $this->assertSession()->fieldValueEquals('message_style', 'gin');

    $this->config('gin.settings')
      ->set('overlay_color', 'purple"><script>alert(1)</script>')
      ->set('message_style', 'unknown')
      ->save();
    $this->drupalGet('/admin/content');
    $this->assertSession()->elementExists('css', 'body[data-gin-overlay="light"][data-gin-messages="gin"]');
    $this->assertSession()->responseNotContains('<script>alert(1)</script>');
  }

  /**
   * Tests per-user overrides of the Overlay color and Message style settings.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3598654
   */
  public function testOverlayAndMessageStyleUserSettings(): void {
    $this->config('gin.settings')->set('show_user_theme_settings', TRUE)->save();

    $user1 = $this->drupalCreateUser(['access administration pages']);
    $this->drupalLogin($user1);
    $this->drupalGet($user1->toUrl('edit-form'));
    $this->submitForm([
      'enable_user_settings' => TRUE,
      'overlay_color' => 'dark',
      'message_style' => 'drupal',
    ], 'Save');
    $this->drupalGet($user1->toUrl('edit-form'));
    $this->assertSession()->fieldValueEquals('overlay_color', 'dark');
    $this->assertSession()->fieldValueEquals('message_style', 'drupal');
    $this->drupalGet('/admin/config');
    $this->assertSession()->elementExists('css', 'body[data-gin-overlay="dark"][data-gin-messages="drupal"]');

    // Other users keep the site settings.
    $this->drupalLogin($this->rootUser);
    $this->drupalGet('/admin/config');
    $this->assertSession()->elementExists('css', 'body[data-gin-overlay="light"][data-gin-messages="gin"]');
  }

  /**
   * Tests that a WebP logo can be uploaded.
   *
   * @see https://www.drupal.org/project/gin/issues/3508555
   */
  public function testWebpLogoUpload(): void {
    \Drupal::service('module_installer')->install(['file']);

    $this->drupalGet('/admin/appearance/settings/gin');
    $this->submitForm([
      'default_logo' => FALSE,
      'files[logo_upload]' => \Drupal::root() . '/core/tests/fixtures/files/img-test.webp',
    ], 'Save configuration');

    $this->assertSession()->statusMessageNotExists('error');
    $this->assertSession()->statusMessageContains('The configuration options have been saved.', 'status');
    $this->assertStringEndsWith('img-test.webp', $this->config('gin.settings')->get('logo.path'));
  }

  /**
   * Tests that the settings form flag labels are translatable.
   *
   * @see https://www.drupal.org/project/gin/issues/3508553
   */
  public function testFlagLabelsAreTranslatable(): void {
    $this->writeSettings([
      'settings' => [
        'locale_custom_strings_en' => [
          '' => (object) [
            'value' => [
              'Experimental' => 'Experimental (custom)',
              'Beta' => 'Beta (custom)',
              'New' => 'New (custom)',
            ],
            'required' => TRUE,
          ],
        ],
      ],
    ]);

    $this->drupalGet('/admin/appearance/settings/gin');
    $this->assertSession()->elementTextEquals('css', '.gin-experimental-flag', 'Experimental (custom)');
    $this->assertSession()->elementTextEquals('css', '.gin-beta-flag', 'Beta (custom)');
    $this->assertSession()->elementTextEquals('css', '.gin-new-flag', 'New (custom)');
  }

  /**
   * Test user settings.
   */
  public function testUserSettings() {
    \Drupal::configFactory()->getEditable('gin.settings')->set('show_user_theme_settings', TRUE)->save();

    $user1 = $this->createUser();
    $this->drupalLogin($user1);

    // Change something on the logged in user form.
    $this->assertStringContainsString('"darkmode":"0"', $this->drupalGet($user1->toUrl('edit-form')));

    $this->submitForm([
      'sticky_action_buttons' => TRUE,
      'enable_user_settings' => TRUE,
      'enable_darkmode' => '1',
    ], 'Save');
    $this->assertStringContainsString('"darkmode":"1"', $this->drupalGet($user1->toUrl('edit-form')));

    // Login as admin.
    $this->drupalLogin($this->rootUser);
    $this->assertStringContainsString('"darkmode":"0"', $this->drupalGet('edit-form'));

    // Change something on user1 edit form.
    $this->drupalGet($user1->toUrl('edit-form'));
    $this->submitForm([
      'enable_user_settings' => TRUE,
      'high_contrast_mode' => TRUE,
      'enable_darkmode' => '1',
    ], 'Save');

    // Check logged-in's user is not affected.
    $loggedInUserResponse = $this->drupalGet('edit-form');
    $this->assertStringContainsString('"highcontrastmode":false', $loggedInUserResponse);
    $this->assertStringContainsString('"darkmode":"0"', $loggedInUserResponse);

    // Check settings of user1.
    $this->drupalLogin($user1);
    $rootUserResponse = $this->drupalGet($user1->toUrl('edit-form'));
    $this->assertStringContainsString('"highcontrastmode":true', $rootUserResponse);
    $this->assertStringContainsString('"darkmode":"1"', $rootUserResponse);
  }

}
