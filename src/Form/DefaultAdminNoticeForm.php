<?php

declare(strict_types=1);

namespace Drupal\gin\Form;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\gin\DefaultAdminSwitch;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The buttons of the notice that recommends the switch to Default Admin.
 */
final class DefaultAdminNoticeForm extends FormBase {

  /**
   * Constructs the form.
   */
  public function __construct(
    protected StateInterface $state,
    protected CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $form = new static(
      $container->get('state'),
      $container->get('cache_tags.invalidator'),
    );
    $form->setRequestStack($container->get('request_stack'));
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'gin_default_admin_notice_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    // Not "actions", which Gin may turn into sticky action buttons.
    $form['buttons'] = ['#type' => 'actions'];
    $form['buttons']['switch'] = [
      '#type' => 'submit',
      '#value' => $this->t('Switch to Default Admin'),
      '#button_type' => 'primary',
      '#submit' => ['::switchToDefaultAdmin'],
    ];
    // Gin's secondary button has too little contrast on the background of a
    // warning message, its primary button has enough in light and dark mode.
    $form['buttons']['dismiss'] = [
      '#type' => 'submit',
      '#value' => $this->t("Don't show again"),
      '#button_type' => 'primary',
      '#submit' => ['::dismiss'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Each button has its own submit handler.
  }

  /**
   * Submit handler: goes to the switch section of Gin's theme settings.
   */
  public function switchToDefaultAdmin(array &$form, FormStateInterface $form_state): void {
    // A destination query would win over the redirect. The notice also shows
    // on error pages, which Drupal renders in a sub-request. There, the form
    // is processed with the sub-request, but the redirect response is checked
    // against the destination of both requests.
    foreach ([$this->requestStack->getCurrentRequest(), $this->requestStack->getMainRequest()] as $request) {
      $request?->query->remove('destination');
    }
    $form_state->setRedirectUrl(static::switchUrl());
  }

  /**
   * Submit handler: hides the notice.
   */
  public function dismiss(array &$form, FormStateInterface $form_state): void {
    $this->state->set(DefaultAdminSwitch::NOTICE_DISMISSED_STATE, TRUE);
    $this->cacheTagsInvalidator->invalidateTags([DefaultAdminSwitch::NOTICE_CACHE_TAG]);
    $this->messenger()->addStatus($this->t('The notice about Default Admin is hidden. To show it again, or to switch later, go to the <a href=":url">Gin theme settings</a>.', [
      ':url' => static::switchUrl()->toString(),
    ]));
  }

  /**
   * Returns the URL of the switch section in Gin's theme settings.
   */
  public static function switchUrl(): Url {
    return Url::fromRoute('system.theme_settings_theme', ['theme' => 'gin'], ['fragment' => 'gin-default-admin']);
  }

}
