<?php

namespace Drupal\yse_migration_cache_toggle\EventSubscriber;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheFactoryInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\migrate\Event\MigrateEvents;
use Drupal\migrate\Event\MigrateImportEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Disables caches during migrations to improve performance.
 *
 * This subscriber temporarily disables expensive cache backends during
 * migration import operations. Disabling caches during large imports
 * (e.g., tens of thousands of nodes) can dramatically improve performance
 * by avoiding repeated cache invalidation overhead.
 *
 * Disabled caches:
 * - Entity cache
 * - Render cache
 * - Page cache
 * - Dynamic page cache
 * - Cache tag invalidation
 *
 * After migration completes, caches are re-enabled and flushed to ensure
 * data consistency.
 */
class MigrationCacheControlSubscriber implements EventSubscriberInterface {

  /**
   * Cache bins to disable during migration.
   *
   * @var array
   */
  protected array $cacheBins = [
    'entity',
    'render',
    'page',
    'dynamic_page_cache',
  ];

  /**
   * Stores original cache backends for restoration.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface[]
   */
  protected array $originalBackends = [];

  /**
   * Constructs a MigrationCacheControlSubscriber object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   * @param \Drupal\Core\Cache\CacheFactoryInterface $cacheFactory
   *   The cache factory service.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected CacheFactoryInterface $cacheFactory,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      MigrateEvents::PRE_IMPORT => ['onPreImport'],
      MigrateEvents::POST_IMPORT => ['onPostImport'],
    ];
  }

  /**
   * Responds to pre-import event.
   *
   * Disables caches to improve migration performance. This includes:
   * - Replacing cache backends with null backends
   * - Suspending cache tag invalidation
   *
   * @param \Drupal\migrate\Event\MigrateImportEvent $event
   *   The migration import event.
   */
  public function onPreImport(MigrateImportEvent $event): void {
    $config = $this->configFactory->get('yse_migration_cache_toggle.settings');
    if (!$config->get('disable_migration_caches')) {
      return;
    }

    $migration_id = $event->getMigration()->id();
    $logger = \Drupal::logger('yse_migration_cache_toggle');

    try {
      $container = \Drupal::getContainer();

      // Get null cache backend to replace real backends.
      $null_backend = $container->get('cache.backend.null');

      // Replace cache backends with null backend.
      foreach ($this->cacheBins as $bin) {
        $cache_service_id = "cache.$bin";
        if ($container->has($cache_service_id)) {
          // Q: will this survive a failure, or should we be writing to tempStorage?
          $this->originalBackends[$bin] = $container->get($cache_service_id);
          $container->set($cache_service_id, $null_backend);
        }
      }

      // Suspend cache tag invalidation.
      if ($container->has('cache_tags.invalidator')) {
        $invalidator = $container->get('cache_tags.invalidator');
        $invalidator->suspend();
      }

      $logger->notice('Caches disabled for migration @id', [
        '@id' => $migration_id,
      ]);
    }
    catch (\Exception $e) {
      $logger->error('Failed to disable caches for migration @id: @error', [
        '@id' => $migration_id,
        '@error' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Responds to post-import event.
   *
   * Re-enables caches after migration completes. This includes:
   * - Restoring original cache backends
   * - Resuming cache tag invalidation
   * - Flushing all caches to ensure data consistency
   *
   * @param \Drupal\migrate\Event\MigrateImportEvent $event
   *   The migration import event.
   */
  public function onPostImport(MigrateImportEvent $event): void {
    $config = $this->configFactory->get('yse_migration_cache_toggle.settings');
    if (!$config->get('disable_migration_caches')) {
      return;
    }

    $migration_id = $event->getMigration()->id();
    $logger = \Drupal::logger('yse_migration_cache_toggle');

    try {
      $container = \Drupal::getContainer();

      // Restore original cache backends.
      foreach ($this->cacheBins as $bin) {
        if (isset($this->originalBackends[$bin])) {
          $cache_service_id = "cache.$bin";
          $container->set($cache_service_id, $this->originalBackends[$bin]);
        }
      }
      $this->originalBackends = [];

      // Resume cache tag invalidation.
      if ($container->has('cache_tags.invalidator')) {
        $invalidator = $container->get('cache_tags.invalidator');
        $invalidator->resume();
      }

      // Flush all caches to ensure consistency.
      $this->flushAllCaches();

      $logger->notice('Caches re-enabled and flushed after migration @id', [
        '@id' => $migration_id,
      ]);
    }
    catch (\Exception $e) {
      $logger->error('Failed to re-enable caches after migration @id: @error', [
        '@id' => $migration_id,
        '@error' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Flushes all caches to ensure data consistency.
   *
   * Uses core cache clearing services instead of deprecated
   * drupal_flush_all_caches() function.
   */
  protected function flushAllCaches(): void {
    // Clear all cache bins.
    $cache_bins = [
      'bootstrap',
      'config',
      'data',
      'default',
      'discovery',
      'dynamic_page_cache',
      'entity',
      'menu',
      'page',
      'render',
    ];

    foreach ($cache_bins as $bin) {
      if ($cache = $this->cacheFactory->get($bin)) {
        $cache->deleteAll();
      }
    }

    // Reset static caches that may be loaded in memory.
    if (\Drupal::hasService('theme.manager')) {
      \Drupal::service('theme.manager')->resetActiveTheme();
    }
  }

}
