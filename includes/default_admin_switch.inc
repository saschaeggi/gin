<?php

/**
 * @file
 * Batch callbacks for the switch to Default Admin.
 *
 * The batch runs until Gin is uninstalled. Its context therefore holds no
 * objects of Gin classes, and the finished callback loads no Gin class.
 */

use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\gin\DefaultAdminSwitch;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Batch operation: runs one pass of the switch to Default Admin.
 *
 * @param array $options
 *   The switch options.
 * @param array $sandbox
 *   The sandbox after the first pass, which runs before the batch.
 * @param array $context
 *   The batch context.
 */
function _gin_default_admin_switch_batch_operation(array $options, array $sandbox, array &$context): void {
  if (!$context['sandbox']) {
    $context['sandbox'] = $sandbox;
  }
  try {
    $message = \Drupal::classResolver(DefaultAdminSwitch::class)->run($options, $context['sandbox']);
  }
  catch (\Exception $e) {
    Error::logException(\Drupal::logger('gin'), $e);
    $context['results']['error'] = $e->getMessage();
    $context['finished'] = 1;
    return;
  }
  $context['finished'] = $context['sandbox']['#finished'];
  if ($message) {
    $context['results']['next_steps'] = $message;
  }
}

/**
 * Batch finished callback for the switch to Default Admin.
 *
 * @param bool $success
 *   Whether the batch completed without a fatal error.
 * @param array $results
 *   The results of the operation.
 *
 * @return \Symfony\Component\HttpFoundation\RedirectResponse
 *   A redirect to the Appearance page.
 */
function _gin_default_admin_switch_batch_finished(bool $success, array $results): RedirectResponse {
  // A batch request can install and uninstall extensions, then render its
  // progress page with the services of the container it started with. They
  // can cache outdated data, e.g. component definitions without the ones of
  // Navigation. This request starts with the final container and renders
  // nothing, so rebuilding the caches here removes what they wrote.
  drupal_flush_all_caches();

  $messenger = \Drupal::messenger();
  if ($success && isset($results['next_steps'])) {
    $messenger->addStatus($results['next_steps']);
    \Drupal::logger('gin')->notice('Gin was replaced by Default Admin. Next steps: @next_steps', [
      '@next_steps' => PlainTextOutput::renderFromHtml((string) $results['next_steps']),
    ]);
  }
  else {
    $messenger->addError(t('The switch to Default Admin did not complete. @error', ['@error' => $results['error'] ?? '']));
  }
  return new RedirectResponse(Url::fromRoute('system.themes_page')->toString());
}
