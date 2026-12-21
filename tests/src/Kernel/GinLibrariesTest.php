<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests the Gin library definitions.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinLibrariesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('theme_installer')->install(['gin']);
  }

  /**
   * Tests that libraries whose scripts use Drupal pull in core/drupal.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3598645
   */
  #[TestWith(['gin/gin_description_toggle'])]
  #[TestWith(['gin/core_navigation'])]
  #[TestWith(['gin/gin_horizontal_toolbar'])]
  #[TestWith(['gin/gin_classic_toolbar'])]
  #[TestWith(['gin/escape_admin'])]
  #[TestWith(['gin/settings'])]
  #[TestWith(['gin/tooltip'])]
  #[TestWith(['gin/more_actions'])]
  #[TestWith(['gin/ckeditor'])]
  public function testLibraryDependsOnDrupal(string $library): void {
    $libraries = $this->container->get('library.dependency_resolver')
      ->getLibrariesWithDependencies([$library]);

    $this->assertContains('core/drupal', $libraries);
  }

  /**
   * Tests that gin_accent pulls in core/drupal.
   *
   * @see https://www.drupal.org/project/gin/issues/3508335
   */
  public function testAccentLibraryDependsOnDrupal(): void {
    $libraries = $this->container->get('library.dependency_resolver')
      ->getLibrariesWithDependencies(['gin/gin_accent']);

    $this->assertContains('core/drupal', $libraries);
  }

  /**
   * Tests that libraries calling Drupal.debounce() pull in its dependencies.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3598647
   */
  #[TestWith(['gin/sidebar'])]
  #[TestWith(['gin/tableheader'])]
  public function testDebounceLibraryDependencies(string $library): void {
    $libraries = $this->container->get('library.dependency_resolver')
      ->getLibrariesWithDependencies([$library]);

    $this->assertContains('core/drupal', $libraries);
    $this->assertContains('core/drupal.debounce', $libraries);
  }

}
