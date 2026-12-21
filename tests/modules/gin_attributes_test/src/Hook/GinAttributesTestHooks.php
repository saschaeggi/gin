<?php

declare(strict_types=1);

namespace Drupal\gin_attributes_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Template\Attribute;

/**
 * Hook implementations for gin_attributes_test.
 */
class GinAttributesTestHooks {

  public function __construct(
    protected readonly StateInterface $state,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for html.
   *
   * Module preprocess runs before the theme's, so Gin receives an Attribute
   * object and its 'class' offset is an AttributeArray.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    $class = $this->state->get('gin_attributes_test.class', 'gin-attributes-test');
    if (!$this->state->get('gin_attributes_test.as_object', TRUE)) {
      $variables['attributes']['class'][] = $class;
      return;
    }
    $variables['attributes'] = new Attribute($variables['attributes']);
    $variables['attributes']->addClass($class);
  }

}
