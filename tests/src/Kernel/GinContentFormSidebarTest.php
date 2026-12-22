<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\config\Form\ConfigSingleImportForm;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\gin_sidebar_test\Hook\GinSidebarTestHooks;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Tests that Gin hides the content form sidebar only when it is empty.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinContentFormSidebarTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'config',
    'entity_test',
    'field',
    'filter',
    'gin_sidebar_test',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('default', 'gin')->save();
    $this->config('gin.settings')->set('sticky_action_buttons', TRUE)->save();
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme('gin')
    );
  }

  /**
   * Tests that a non-content form keeps its own 'advanced' element.
   */
  public function testNonContentFormKeepsAdvanced(): void {
    $form = $this->container->get('form_builder')->getForm(ConfigSingleImportForm::class);
    // Gin processed the form with sticky actions.
    $this->assertArrayHasKey('submit', _gin_form_actions()['actions'] ?? []);

    $html = (string) $this->container->get('renderer')->renderInIsolation($form);
    $this->assertStringContainsString('name="custom_entity_id"', $html);
    $this->assertNotFalse($form['advanced']['#access'] ?? TRUE);
    $this->assertArrayNotHasKey('#gin_sidebar_empty', $form);
  }

  /**
   * Tests a sidebar whose only content is a nested member of 'advanced'.
   *
   * This is how the path widget adds its details element to the sidebar.
   */
  public function testNestedGroupMemberKeepsSidebar(): void {
    $form = $this->buildContentForm([
      'gin_test_path' => [
        'widget' => [
          0 => [
            '#type' => 'details',
            '#title' => 'URL alias',
            '#group' => 'advanced',
            'alias' => [
              '#type' => 'textfield',
              '#title' => 'URL alias',
            ],
          ],
        ],
      ],
    ]);
    $this->assertSidebarKept($form);
  }

  /**
   * Tests a sidebar whose only content is a direct child of 'advanced'.
   */
  public function testDirectChildKeepsSidebar(): void {
    $form = $this->buildContentForm([
      'advanced' => [
        'gin_test_direct' => [
          '#type' => 'textfield',
          '#title' => 'Direct',
        ],
      ],
    ]);
    $this->assertSidebarKept($form);
  }

  /**
   * Tests a sidebar whose only content is a hidden input.
   */
  public function testHiddenInputKeepsSidebar(): void {
    $form = $this->buildContentForm([
      'gin_test_group' => [
        '#type' => 'details',
        '#title' => 'Hidden only',
        '#group' => 'advanced',
        'secret' => [
          '#type' => 'hidden',
          '#value' => 'secret',
        ],
      ],
    ]);
    $this->assertSidebarKept($form);
  }

  /**
   * Tests that a sidebar without any accessible content is hidden.
   */
  public function testInaccessibleContentHidesSidebar(): void {
    $form = $this->buildContentForm([
      'gin_test_group' => [
        '#type' => 'details',
        '#title' => 'Denied only',
        '#group' => 'advanced',
        'denied' => [
          '#type' => 'textfield',
          '#title' => 'Denied',
          '#access' => FALSE,
        ],
      ],
    ]);
    $actions = _gin_form_actions() ?? [];
    $this->assertArrayHasKey('submit', $actions['actions'] ?? []);

    $this->assertTrue($form['#gin_sidebar_empty'] ?? FALSE);
    $this->assertFalse($form['advanced']['#access']);
    $this->assertArrayNotHasKey('gin_sidebar_toggle', $actions);
  }

  /**
   * Builds the entity_test form as a Gin content form.
   *
   * @param array $elements
   *   The elements that gin_sidebar_test adds to the form.
   *
   * @return array
   *   The built form.
   */
  private function buildContentForm(array $elements): array {
    $this->container->get('state')->set('gin_sidebar_test.elements', $elements);
    $request = Request::create('/gin-sidebar-test');
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, GinSidebarTestHooks::ROUTE);
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/gin-sidebar-test'));
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    return $this->container->get('entity.form_builder')->getForm(EntityTest::create());
  }

  /**
   * Asserts that the sidebar and its toggle are kept.
   *
   * @param array $form
   *   The built form.
   */
  private function assertSidebarKept(array $form): void {
    $this->assertArrayNotHasKey('#gin_sidebar_empty', $form);
    $this->assertNotFalse($form['advanced']['#access'] ?? TRUE);
    $this->assertArrayHasKey('gin_sidebar_toggle', _gin_form_actions() ?? []);
  }

}
