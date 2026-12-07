---
title: Documenting Endpoints
weight: 50
---

# Documenting Endpoints

## Descriptions

Add a PHPDoc block to your controller method. The first line becomes the summary, followed by the description:

```php
/**
 * List users.
 *
 * Return users visible to the current account.
 *
 * @group Users
 */
```

Use `@summary` or `@description` to set either value explicitly. Add `@deprecated` to mark an endpoint as deprecated.

Descriptions are Markdown. Blank lines separate paragraphs, and indentation after the leading `* ` is kept, so nested lists, code blocks and callouts render as written:

```php
/**
 * Import products.
 *
 * The file is processed in the background.
 *
 * - `products.csv` — products
 *   - one row per product
 *
 * > [!WARNING]
 * > Existing values are overwritten.
 */
```

## Parameters

Use `@queryParam`, `@urlParam`, and `@header` to describe parameters:

```php
/**
 * @urlParam user integer required The user ID. Example: 42
 * @queryParam search string optional Filter by name. Example: Alex
 * @header Accept-Language string optional Preferred language. Example: en
 */
```

Each definition contains a name, type, `required` or `optional`, and a description. Add `Example:` to provide a value. Supported types include `string`, `integer`, `number`, `boolean`, `object`, and arrays such as `integer[]`.

URL parameter names must match the route placeholders. Path parameters are always required.

For a collection resolved to a model, the package adds `filter`, `sort` and `include` parameters from the model and its resource. A nested list such as `/posts/{post}/comments` takes the model from its resource, not from the parent in the path. Add `@noAutoParams` when the endpoint does not support these parameters, for example a full-text search with its own filters.

## Request Fields

Use `@bodyParam` to add descriptions and examples to request fields:

```php
/**
 * @bodyParam name string required The user's name. Example: Alex
 * @bodyParam items[].id integer required The product ID. Example: 42
 * @bodyParam attachments file[] optional Supporting documents.
 */
```

Nested fields accept both `items.*.id` and `items[].id` notation.

Fields a form request fills from the route in `prepareForValidation()`, such as `$this->merge(['post_id' => $this->route('post')->id])`, are not part of the request body. A field named like a path parameter is left out too, unless it is documented with `@bodyParam`.

## Responses

Use `@response` to provide response examples and status codes:

```php
/**
 * @response 200 {"success":true,"data":{"id":42,"name":"Alex"}}
 * @response 404 {"message":"User not found."}
 */
```

These responses replace the generated success response. Write each example on one line. The status defaults to 200 when omitted.

A status without an example keeps the generated body of a successful response. For example, a `POST` route that updates a resource and returns it, or one that returns nothing:

```php
/**
 * @response 200
 */

/**
 * @response 204
 */
```

Use `@responseFile` to keep a longer example in a JSON file. Relative paths are resolved from your application root:

```php
/**
 * @responseFile 200 docs/examples/user.json
 */
```

Examples use the media type of the configured [response format](response-formats.md).

## Grouping Endpoints

Use `@group Users` to group related endpoints. Add the tag to the controller class to group all its methods; a method may still declare its own group. Group descriptions may be defined in your [configuration](configuration.md#tags).

Use `@resource user` to set the name used for resource discovery and JSON:API resource types.

## Authentication

Endpoints inherit authentication from your [configuration](configuration.md#authentication). Add `@unauthenticated` to document a public endpoint. When the configured authentication is optional, add `@authenticated` to an endpoint that requires it.

## Presets

Define shared query parameters and headers in `config/documentator.php`:

```php
'presets' => [
    'locale' => [
        'header' => [
            'Accept-Language string optional Preferred language. Example: en',
        ],
    ],
],
```

Apply the preset to a controller method:

```php
/**
 * @preset locale
 */
```

The package includes `pagination` and `accept-language` presets. Parameters declared on the method take precedence over presets. Use [`documentator:lint`](generate-specification.md#checking-parameters) to check for inconsistent definitions.
