<?php

declare(strict_types=1);

namespace Drupal\gin_description_toggle_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for gin_description_toggle_test.
 */
class GinDescriptionToggleTestHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for node_form.
   *
   * Adds a details group with a description, like a Field Group details
   * element, and moves the multi-value field into it.
   */
  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(array &$form): void {
    if (!isset($form['field_multi'])) {
      return;
    }
    $form['gin_test_group'] = [
      '#type' => 'details',
      '#title' => $this->t('Test group'),
      '#description' => $this->t('Group help text.'),
      '#open' => TRUE,
      '#weight' => $form['field_multi']['#weight'] ?? 50,
    ];
    $form['field_multi']['#group'] = 'gin_test_group';
  }

}
