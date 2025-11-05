<?php

namespace Drupal\yse_migration_cache_toggle\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configuration form for YSE Migration Cache Toggle settings.
 *
 * Provides a simple checkbox to enable or disable cache disabling during
 * migration operations. When enabled, expensive caches are replaced with
 * null backends during migration import, then restored and flushed after
 * migration completes.
 */
class MigrationCacheSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'yse_migration_cache_toggle_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['yse_migration_cache_toggle.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('yse_migration_cache_toggle.settings');

    $form['disable_migration_caches'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Disable caches during migrations'),
      '#description' => $this->t(
        'When enabled, selected caches (entity, render, page, dynamic page) ' .
        'and cache tag invalidation will be disabled during migrations. This ' .
        'significantly improves performance for large data imports (tens of ' .
        'thousands of nodes or more). Caches are automatically re-enabled and ' .
        'flushed after migration completes.'
      ),
      '#default_value' => $config->get('disable_migration_caches'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('yse_migration_cache_toggle.settings')
      ->set('disable_migration_caches', (bool) $form_state->getValue('disable_migration_caches'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
