<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Kernel;

use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests the sticky actions of a form that is rebuilt without actions.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinStickyActionsRebuildTest extends KernelTestBase implements FormInterface {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('default', 'gin')->save();
    $this->config('gin.settings')->set('sticky_action_buttons', TRUE)->save();
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme('gin')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'gin_sticky_actions_rebuild_test_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => 'Name',
    ];
    // The rebuild is a confirmation step without actions.
    if (!$form_state->get('confirm')) {
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['submit'] = [
        '#type' => 'submit',
        '#value' => 'Save',
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $form_state->set('confirm', TRUE);
    $form_state->setRebuild();
  }

  /**
   * Tests that a rebuild without actions does not render the old actions.
   */
  public function testRebuildWithoutActions(): void {
    // The first build has actions, and Gin keeps them for the top bar.
    $form_state = new FormState();
    $this->container->get('form_builder')->buildForm($this, $form_state);
    $this->assertArrayHasKey('submit', _gin_form_actions()['actions'] ?? []);

    // Submitting rebuilds the same form as a confirmation step.
    $request = Request::create('/', 'POST');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    $form_state = (new FormState())
      ->setUserInput([
        'form_id' => $this->getFormId(),
        'name' => 'Example',
        'op' => 'Save',
      ]);
    $form = $this->container->get('form_builder')->buildForm($this, $form_state);
    $this->assertTrue($form_state->get('confirm'));
    $this->assertArrayNotHasKey('actions', $form);

    // The top bar renders what _gin_form_actions() holds after the rebuild.
    $actions = _gin_form_actions() ?? [];
    $this->assertSame('', (string) $this->container->get('renderer')->renderInIsolation($actions));
  }

}
