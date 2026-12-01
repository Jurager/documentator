---
title: Generating Documentation
weight: 30
---

# Generating Documentation

## Generating a Specification

Run the `documentator:generate` Artisan command after updating your API:

```shell
php artisan documentator:generate
```

The specification is written to `docs/openapi.json`. Use the `--output` option to choose another path or `--format` to select a [response format](response-formats.md):

```shell
php artisan documentator:generate --output=public/openapi.json
php artisan documentator:generate --format=json-api
```

The command prints a summary: API title and version, response format, route, operation, schema and tag counts, and the output file with its size. When some sources could not be read, it reports how many warnings occurred.

Use verbose output to list processed routes with their controller actions and to see each warning:

```shell
php artisan documentator:generate -v
```

Form request rules are read the way Laravel prepares a request: constructor dependencies are resolved, `prepareForValidation()` runs first, route parameters receive empty instances of their bound models, and `$this->user()` returns an empty instance of the default guard's user model. Rules that still fail, for example because they query an unavailable database, are reported as warnings; document those fields with `@bodyParam`.

If a route is missing, check `php artisan route:list` and your [route configuration](configuration.md#routes). Controller methods provide PHPDoc, validation rules, and resource information; closure routes receive basic generated operations.

## Generating from Code

The `generate` method returns the specification as an array using the same configuration:

```php
use Jurager\Documentator\Documentator;

$specification = app(Documentator::class)->generate();
```

## Checking Parameters

The `documentator:lint` command checks shared query parameters and headers for inconsistent types or descriptions:

```shell
php artisan documentator:lint
```

Use [presets](phpdoc-annotations.md#presets) to share parameter definitions. The command returns a non-zero exit code when it finds differences. Generation returns a non-zero exit code when it cannot build or write the specification.
