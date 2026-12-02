<?php

namespace Skpr;

/**
 * Utility for loading skipper config files.
 *
 * @phpstan-consistent-constructor
 */
class SkprConfig {

  /**
   * The config filename.
   */
  const CONFIG_FILENAME = '/etc/skpr/data/config.json';

  /**
   * The IP ranges filename.
   */
  const IP_RANGES_FILENAME = '/etc/skpr/data/ip-ranges.json';

  /**
   * The hostnames filename.
   */
  const HOSTNAMES_FILE = '/etc/skpr/data/hostnames.json';

  /**
   * The list of file paths that need a cache clear.
   */
  const FILE_PATHS = [
    '/etc/skpr',
    '/etc/skpr/data',
    '/etc/skpr/data/..data',
    '/etc/skpr/data/..data/config.json',
    self::CONFIG_FILENAME,
    '/etc/skpr/data/..data/hostnames.json',
    self::HOSTNAMES_FILE,
    '/etc/skpr/data/..data/ip-ranges.json',
    self::IP_RANGES_FILENAME,
  ];

  /**
   * A map of config.
   *
   * @var array<mixed>
   */
  protected array $config = [];

  /**
   * The list of IP ranges.
   *
   * @var string[]
   */
  protected array $ipRanges = [];

  /**
   * The list of hostnames.
   *
   * @var string[]
   */
  protected array $hostNames = [];

  /**
   * Factory method.
   *
   * @return static
   *   A new config object.
   */
  public static function create(): static {
    return new static();
  }

  /**
   * Loads the skpr config.
   *
   * @param string $filename
   *   The config filename. Only used for testing.
   *
   * @return $this
   */
  public function load(string $filename = self::CONFIG_FILENAME): static {
    // We cache the config in memory.
    if (empty($this->config)) {
      $data = $this->loadFreshData($filename);
      if ($data === FALSE) {
        return $this;
      }
      $this->config = $this->decode($data);
    }
    return $this;
  }

  /**
   * Puts the list of Skpr config into env vars.
   *
   * @param string[] $keys
   *   The list of config keys to include. An empty array will
   *   include all keys.
   */
  public function putEnvs(array $keys): void {
    foreach ($keys as $key) {
      $this->putEnv($key);
    }
  }

  /**
   * Puts all Skpr config into env vars.
   */
  public function putAllEnvs(): void {
    foreach (array_keys($this->config) as $key) {
      $this->putEnv((string) $key);
    }
  }

  /**
   * Puts a Skpr config into an env var.
   *
   * @param string $key
   *   The config key.
   */
  public function putEnv(string $key): void {
    $value = $this->get($key);
    // Scalars keep their string casting. A missing key (FALSE) becomes an
    // empty string. Anything else is JSON encoded.
    if (!is_scalar($value) && $value !== NULL) {
      $value = json_encode($value);
    }
    putenv($this->convertToEnvVarName($key) . '=' . $value);
  }

  /**
   * Gets the hostnames for the current environment.
   *
   * @param string $filename
   *   The filename used for testing.
   *
   * @return string[]
   *   The host names.
   */
  public function hostNames(string $filename = self::HOSTNAMES_FILE): array {
    return $this->readFile($filename, $this->hostNames);
  }

  /**
   * Gets a list of trusted IP Ranges used for reverse proxies.
   *
   * @param string $filename
   *   The filename used for testing.
   *
   * @return string[]
   *   The IP ranges.
   */
  public function ipRanges(string $filename = self::IP_RANGES_FILENAME): array {
    return $this->readFile($filename, $this->ipRanges);
  }

  /**
   * Reads the file and caches it in the given property.
   *
   * @param string $filename
   *   The filename.
   * @param string[] $cache
   *   The property to cache the data in.
   *
   * @return string[]
   *   The data. Values that are not strings are ignored.
   */
  protected function readFile(string $filename, array &$cache): array {
    if (empty($cache)) {
      $data = $this->loadFreshData($filename);
      if ($data === FALSE) {
        return [];
      }
      $cache = array_filter($this->decode($data), 'is_string');
    }
    return $cache;
  }

  /**
   * Loads fresh data.
   *
   * Here is an adventure into how PHP caches stat data on the filesystem.
   * Kubernetes ConfigMaps structure mounted configuration as follows:
   * /etc/skpr/config.json ->
   * /etc/skpr/..data/config.json ->
   * /etc/skpr/..4984_21_04_13_51_28.237024315/config.json.
   *
   * The issue is here is when values are updated there is a short TTL of
   * time where PHP will keep looking at a non-existent timestamped
   * directory.
   *
   * After looking into opcache and apc it turns out core php has a cache
   * for this as well.
   *
   * These lines ensure that our Skipper configuration is always fresh and
   * readily available for the remaining config lookups by the
   * application.
   *
   * @param string $filename
   *   The file name.
   *
   * @return string|false
   *   The file data, or false if not found.
   */
  protected function loadFreshData(string $filename): string|false {
    if (!is_readable($filename) || !is_file($filename)) {
      return FALSE;
    }
    $data = $this->readContents($filename);
    // If the data is not found, symlinks may be outdated.
    if ($data === FALSE) {
      error_log("Failed loading Skpr config from: " . realpath($filename) . '. Clearing realpath caches.');
      foreach (self::FILE_PATHS as $path) {
        clearstatcache(TRUE, $path);
      }
      $data = $this->readContents($filename);
      if ($data === FALSE) {
        // Nothing more we can do at this point.
        error_log("Failed to load skpr configuration from: " . realpath($filename));
        return $data;
      }
      error_log("Successfully loaded Skpr config from: " . realpath($filename));
    }
    return $data;
  }

  /**
   * Reads the contents of a file, resolving any symlinks.
   *
   * @param string $filename
   *   The file name.
   *
   * @return string|false
   *   The file contents, or false if the file could not be read.
   */
  protected function readContents(string $filename): string|false {
    // The symlink target may have been swapped out since it was checked.
    $path = realpath($filename);
    if ($path === FALSE) {
      return FALSE;
    }
    return @file_get_contents($path);
  }

  /**
   * Decodes JSON data.
   *
   * @param string $data
   *   The JSON data.
   *
   * @return array<mixed>
   *   The decoded data, or an empty array if the data is not a JSON object
   *   or array.
   */
  protected function decode(string $data): array {
    $decoded = json_decode($data, TRUE);
    return is_array($decoded) ? $decoded : [];
  }

  /**
   * Gets a config value.
   *
   * @param string $key
   *   The key.
   * @param mixed $fallback
   *   Default value if the config value doesn't exist.
   *
   * @return mixed
   *   The config value, or the fallback if not found.
   */
  public function get(string $key, mixed $fallback = FALSE): mixed {
    return array_key_exists($key, $this->config) ? $this->config[$key] : $fallback;
  }

  /**
   * Converts an key to a valid env var key.
   *
   * @param string $key
   *   The key.
   *
   * @return string
   *   The env var key.
   */
  protected function convertToEnvVarName(string $key): string {
    return strtoupper((string) preg_replace("/[^A-Za-z0-9 ]/", '_', $key));
  }

  /**
   * Gets the list of variables.
   *
   * @param bool $environment_format
   *   TRUE to return variables in uppercase format e.g s3.bucket would be
   *   S3_BUCKET.
   * @param string $filename
   *   The config filename.
   *
   * @return array<mixed>
   *   Values.
   */
  public function getAll(bool $environment_format = FALSE, string $filename = self::CONFIG_FILENAME): array {
    $this->load($filename);
    if (!$environment_format) {
      return $this->config;
    }
    return array_combine(array_map(function (int|string $name) {
      return $this->convertToEnvVarName((string) $name);
    }, array_keys($this->config)), $this->config);
  }

}
