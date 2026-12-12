<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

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
   * Tests that gin_accent pulls in core/drupal.
   *
   * @see https://www.drupal.org/project/gin/issues/3508335
   */
  public function testAccentLibraryDependsOnDrupal(): void {
    $libraries = $this->container->get('library.dependency_resolver')
      ->getLibrariesWithDependencies(['gin/gin_accent']);

    $this->assertContains('core/drupal', $libraries);
  }

}
