<?php

declare(strict_types=1);

namespace Drupal\gin_sidebar_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;

/**
 * Hook implementations for gin_sidebar_test.
 */
class GinSidebarTestHooks {

  /**
   * The route that Gin treats as a content form route.
   */
  public const ROUTE = 'gin_sidebar_test.content_form';

  public function __construct(
    protected readonly StateInterface $state,
  ) {}

  /**
   * Implements hook_gin_content_form_routes().
   */
  #[Hook('gin_content_form_routes')]
  public function ginContentFormRoutes(): array {
    return [self::ROUTE];
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for entity_test_form.
   *
   * Adds the elements from the state, before Gin's theme alter runs.
   */
  #[Hook('form_entity_test_form_alter')]
  public function formEntityTestFormAlter(array &$form): void {
    $form = array_replace_recursive($form, $this->state->get('gin_sidebar_test.elements', []));
  }

}
