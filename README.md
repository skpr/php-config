# PHP Config

[![build](https://github.com/skpr/php-config/actions/workflows/build.yml/badge.svg)](https://github.com/skpr/php-config/actions/workflows/build.yml)

A simple utility for reading skpr config from a directory, and populating
environment variables in PHP applications.

The default skpr config directory is /etc/skpr

## Requirements

PHP 8.2 or later. CI tests against PHP 8.2, 8.3, 8.4 and 8.5.

## Usage

### Loading config

```php
$config = SkprConfig::create()->load();
$config->get('foo.bar');
```

### Setting environment variables

You can optionally set environment variables from Skpr config.

```php
$config = SkprConfig::create()->load();
$config->putAllEnvs();
```

Keys will be converted to uppercase, and dots are
converted to underscores. For example:

```
getenv('FOO_BAR')
```

You can also provide a list of config keys, to avoid adding all config as environment
variables:

```php
$config = SkprConfig::create()->load();
$config->putEnvs(['my.key1', 'my.key2']);
```

## Testing

Run tests using the following:

`composer test`

## Code Standards

Run code style checks and static analysis with the following:

`composer lint`
