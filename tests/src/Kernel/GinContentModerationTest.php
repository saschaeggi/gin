<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Tests the moderation state field in the sticky actions.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinContentModerationTest extends KernelTestBase {

  use ContentModerationTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'content_moderation',
    'field',
    'filter',
    'node',
    'system',
    'text',
    'user',
    'workflows',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('content_moderation_state');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'filter', 'node', 'content_moderation']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $workflow = $this->createEditorialWorkflow();
    $this->addEntityTypeAndBundleToWorkflow($workflow, 'node', 'article');

    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('default', 'gin')->save();
    $this->config('gin.settings')->set('sticky_action_buttons', TRUE)->save();
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme('gin')
    );

    // The first user is the admin, with access to all transitions.
    $this->setUpCurrentUser();

    // Gin only alters content forms on known routes.
    $request = Request::create('/node/1/edit');
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, 'entity.node.edit_form');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/node/{node}/edit'));
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
  }

  /**
   * Tests that the moved moderation state inputs stay linked to the form.
   */
  #[DataProvider('providerWidgets')]
  public function testFormAttribute(string $widget, string $input_key): void {
    $this->container->get('entity_display.repository')
      ->getFormDisplay('node', 'article')
      ->setComponent('moderation_state', ['type' => $widget])
      ->save();

    $form = $this->buildNodeForm('article');
    $this->assertSame('status', $form['moderation_state']['#group']);
    $this->assertContains('gin/content_moderation', $form['#attached']['library']);
    $this->assertSame($form['#id'], $form['moderation_state']['widget'][0][$input_key]['#attributes']['form']);
  }

  /**
   * Data provider for testFormAttribute().
   */
  public static function providerWidgets(): array {
    return [
      'select' => ['moderation_state_default', 'state'],
      'text field' => ['string_textfield', 'value'],
    ];
  }

  /**
   * Tests that a bundle without a workflow is left alone.
   */
  public function testBundleWithoutWorkflow(): void {
    $form = $this->buildNodeForm('page');
    $this->assertArrayNotHasKey('#group', $form['moderation_state']);
    $this->assertArrayNotHasKey('widget', $form['moderation_state']);
    $this->assertNotContains('gin/content_moderation', $form['#attached']['library']);
  }

  /**
   * Builds the edit form of a new node.
   */
  protected function buildNodeForm(string $bundle): array {
    $node = Node::create(['type' => $bundle, 'title' => 'Example']);
    $node->save();
    return $this->container->get('entity.form_builder')->getForm($node, 'edit');
  }

}
