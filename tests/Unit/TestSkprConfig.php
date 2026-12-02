<?php

declare(strict_types=1);

namespace Skpr\Tests\Unit;

use Skpr\SkprConfig;

/**
 * A SkprConfig whose file reads can be observed and faked.
 */
class TestSkprConfig extends SkprConfig {

  /**
   * The results to return from each read, in order.
   *
   * NULL reads files as normal.
   *
   * @var array<string|false>|null
   */
  public ?array $results = NULL;

  /**
   * The number of reads so far.
   */
  public int $reads = 0;

  /**
   * {@inheritdoc}
   */
  protected function readContents(string $filename): string|false {
    $read = $this->reads++;
    if ($this->results === NULL) {
      return parent::readContents($filename);
    }
    return $this->results[$read] ?? FALSE;
  }

  /**
   * Exposes readContents() to tests.
   *
   * @param string $filename
   *   The file name.
   *
   * @return string|false
   *   The file contents, or false if the file could not be read.
   */
  public function publicReadContents(string $filename): string|false {
    return $this->readContents($filename);
  }

}
