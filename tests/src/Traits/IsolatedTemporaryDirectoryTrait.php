<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Traits;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Points temporary:// at a directory of the test's own, removed afterwards.
 *
 * Kernel tests do not set file_temp_path, so temporary:// is the system
 * temporary directory and files a test writes there outlive it. The site
 * directory cannot hold them instead: it is a vfsStream URL, and PHP's
 * tempnam(), which FileSystem::saveData() relies on, does not support stream
 * wrappers. A directory per test also keeps concurrent runs apart.
 */
trait IsolatedTemporaryDirectoryTrait {

  /**
   * The test's temporary directory.
   */
  private string $temporaryDirectory;

  /**
   * Creates the directory and makes it the temporary:// path.
   *
   * Call from setUp() after parent::setUp().
   */
  protected function setUpTemporaryDirectory(): void {
    $this->temporaryDirectory = sys_get_temp_dir() . '/tool_test_' . $this->randomMachineName();
    (new Filesystem())->mkdir($this->temporaryDirectory);
    $this->setSetting('file_temp_path', $this->temporaryDirectory);
  }

  /**
   * Removes the directory and everything the test wrote into it.
   *
   * Call from tearDown() before parent::tearDown().
   */
  protected function tearDownTemporaryDirectory(): void {
    // Unset when setUp() failed before creating it.
    if (isset($this->temporaryDirectory)) {
      (new Filesystem())->remove($this->temporaryDirectory);
    }
  }

}
