<?php

declare(strict_types=1);

namespace Skpr\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Skpr\SkprConfig;

/**
 * Tests the SkprConfig class.
 */
#[CoversClass(SkprConfig::class)]
class SkprConfigTest extends TestCase {

  /**
   * Tests load().
   */
  public function testLoad(): void {
    $config = SkprConfig::create()->load(__DIR__ . '/../fixtures/config-link2.json');
    $this->assertSame('wiz', $config->get('foo.bar'));
    $this->assertFalse($config->get('does.not.exist'));
    $this->assertSame('but does have a default', $config->get('does.not.exist', 'but does have a default'));
    $this->assertSame('squirrel', $config->get('somewhat.secret'));
    $this->assertSame('sssh', $config->get('super.secret'));
    // An existing key is returned even when its value is falsy.
    $this->assertSame('0', $config->get('false.boolean'));
    $this->assertSame('0', $config->get('false.boolean', TRUE));
  }

  /**
   * Tests load() with a file that does not exist.
   */
  public function testLoadMissingFile(): void {
    $config = SkprConfig::create()->load(__DIR__ . '/../fixtures/does_not_exist');
    $this->assertFalse($config->get('foo.bar'));
    $this->assertSame('fallback', $config->get('foo.bar', 'fallback'));
  }

  /**
   * Tests loading files that do not contain valid JSON.
   */
  public function testLoadInvalidJson(): void {
    $filename = __DIR__ . '/../fixtures/invalid.json';
    $this->assertSame([], SkprConfig::create()->getAll(FALSE, $filename));
    $this->assertSame([], SkprConfig::create()->ipRanges($filename));
    $this->assertSame([], SkprConfig::create()->hostNames($filename));
  }

  /**
   * Tests that a failed read is retried after clearing the stat cache.
   */
  public function testLoadRetriesFailedRead(): void {
    $config = $this->createFlakyConfig([FALSE, '{"foo.bar": "wiz"}']);
    $log = $this->captureErrorLog(fn () => $config->load(__DIR__ . '/../fixtures/config.json'));

    $this->assertSame('wiz', $config->get('foo.bar'));
    $this->assertSame(2, $config->reads);
    $this->assertStringContainsString('Clearing realpath caches.', $log);
    $this->assertStringContainsString('Successfully loaded Skpr config', $log);
  }

  /**
   * Tests that loading gives up when the retry also fails.
   */
  public function testLoadGivesUpAfterRetry(): void {
    $config = $this->createFlakyConfig([FALSE, FALSE]);
    $log = $this->captureErrorLog(fn () => $config->load(__DIR__ . '/../fixtures/config.json'));

    $this->assertSame([], $config->getAll());
    $this->assertSame(2, $config->reads);
    $this->assertStringContainsString('Failed to load skpr configuration', $log);
  }

  /**
   * Tests reading a symlink whose target has disappeared.
   */
  public function testReadContentsBrokenSymlink(): void {
    $link = sys_get_temp_dir() . '/skpr-config-test-' . bin2hex(random_bytes(4));
    symlink(sys_get_temp_dir() . '/skpr-config-test-missing', $link);
    $config = new class() extends SkprConfig {

      /**
       * {@inheritdoc}
       */
      public function publicReadContents(string $filename): string|false {
        return $this->readContents($filename);
      }

    };
    try {
      $this->assertFalse($config->publicReadContents($link));
    }
    finally {
      unlink($link);
    }
  }

  /**
   * Tests putAllEnvs().
   */
  public function testPutAllEnvs(): void {
    putenv('FOO_BAR');
    $config = SkprConfig::create()->load(__DIR__ . '/../fixtures/config-link2.json');
    $config->putAllEnvs();
    $this->assertSame('wiz', getenv('FOO_BAR'));
  }

  /**
   * Tests putEnvs().
   */
  public function testPutEnvs(): void {
    // Clear env vars.
    putenv('FOO_BAR');
    putenv('SOMEWHAT_SECRET');
    putenv('CHIP_SHOP');
    putenv('SUPER_SECRET');

    $config = SkprConfig::create()->load(__DIR__ . '/../fixtures/config-link2.json');
    $config->putEnvs(['foo.bar', 'somewhat.secret']);

    $this->assertSame('wiz', getenv('FOO_BAR'));
    $this->assertSame('squirrel', getenv('SOMEWHAT_SECRET'));
    $this->assertFalse(getenv('CHIP_SHOP'));
    $this->assertFalse(getenv('SUPER_SECRET'));
  }

  /**
   * Tests how putEnv() converts values of each type.
   */
  public function testPutEnvValueTypes(): void {
    $config = SkprConfig::create()->load(__DIR__ . '/../fixtures/types.json');
    $config->putAllEnvs();
    $config->putEnv('types.missing');

    $this->assertSame('wiz', getenv('TYPES_STRING'));
    $this->assertSame('42', getenv('TYPES_INT'));
    $this->assertSame('1', getenv('TYPES_TRUE'));
    $this->assertSame('', getenv('TYPES_FALSE'));
    $this->assertSame('', getenv('TYPES_NULL'));
    $this->assertSame('["a","b"]', getenv('TYPES_LIST'));
    $this->assertSame('{"a":1}', getenv('TYPES_MAP'));
    $this->assertSame('', getenv('TYPES_MISSING'));
  }

  /**
   * Tests getAll().
   */
  public function testGetAll(): void {
    $filename = __DIR__ . '/../fixtures/config.json';
    $this->assertSame([
      'chip.shop' => 'snax',
      'foo.bar' => 'wiz',
      'somewhat.secret' => 'squirrel',
      'super.secret' => 'sssh',
      'false.boolean' => '0',
    ], SkprConfig::create()->getAll(FALSE, $filename));
    $this->assertSame([
      'CHIP_SHOP' => 'snax',
      'FOO_BAR' => 'wiz',
      'SOMEWHAT_SECRET' => 'squirrel',
      'SUPER_SECRET' => 'sssh',
      'FALSE_BOOLEAN' => '0',
    ], SkprConfig::create()->getAll(TRUE, $filename));
    $this->assertSame([], SkprConfig::create()->getAll(FALSE, __DIR__ . '/../fixtures/does_not_exist'));
  }

  /**
   * Tests ipRanges().
   */
  public function testIpRanges(): void {
    $filename = __DIR__ . '/../fixtures/ip-ranges.json';
    $skpr = SkprConfig::create();
    $ipRanges = $skpr->ipRanges($filename);
    $this->assertCount(119, $ipRanges);
    $this->assertContains("99.79.169.0/24", $ipRanges);
  }

  /**
   * Tests hostNames().
   */
  public function testHostNames(): void {
    $filename = __DIR__ . '/../fixtures/hostnames.json';
    $skpr = SkprConfig::create();
    $hostNames = $skpr->hostNames($filename);
    $this->assertCount(2, $hostNames);
    $this->assertContains("foo.bar", $hostNames);
  }

  /**
   * Captures what error_log() writes while running a callback.
   *
   * This is set inside the test method, after PHPUnit 12+ starts its own
   * error_log() capture, so it works with every supported PHPUnit version.
   *
   * @param callable $callback
   *   The callback to run.
   *
   * @return string
   *   The logged output.
   */
  protected function captureErrorLog(callable $callback): string {
    $file = (string) tempnam(sys_get_temp_dir(), 'skpr-config-test');
    $previous = ini_set('error_log', $file);
    try {
      $callback();
      return (string) file_get_contents($file);
    }
    finally {
      ini_set('error_log', (string) $previous);
      unlink($file);
    }
  }

  /**
   * Creates a config object whose file reads return the given results.
   *
   * @param array<string|false> $results
   *   The results of each read, in order.
   *
   * @return \Skpr\SkprConfig
   *   The config object. Its public $reads property counts the reads.
   */
  protected function createFlakyConfig(array $results): SkprConfig {
    return new class($results) extends SkprConfig {

      /**
       * The number of reads so far.
       */
      public int $reads = 0;

      /**
       * Constructs the config object.
       *
       * @param array<string|false> $results
       *   The results of each read, in order.
       */
      public function __construct(protected array $results) {}

      /**
       * {@inheritdoc}
       */
      protected function readContents(string $filename) {
        return $this->results[$this->reads++];
      }

    };
  }

}
