<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Jurager\Documentator\Documentator;
use Jurager\Documentator\Formats\SimpleFormat;
use Jurager\Documentator\Tests\Fixtures\GroupedController;
use Jurager\Documentator\Tests\Fixtures\WidgetsController;

it('generates a valid complete CRUD document for each response format', function (string $format) {
    Route::apiResource('api/widgets', WidgetsController::class);
    Route::post('api/queue', [WidgetsController::class, 'queue']);
    Route::post('api/upload', [WidgetsController::class, 'upload']);
    Route::post('api/inline', [WidgetsController::class, 'inline']);

    $spec = $this->specification(['format' => $format]);
    $mediaType = $format === 'json-api' ? 'application/vnd.api+json' : 'application/json';
    assertValidOpenApi($spec);
    expect($spec['security'])->toBe([['bearerAuth' => []]])
        ->and($spec['paths']['/api/queue']['post']['security'])->toBe([])
        ->and($spec['paths']['/api/queue']['post']['deprecated'])->toBeTrue()
        ->and((array) $spec['paths']['/api/queue']['post']['responses'][202]['content'][$mediaType]['example'])->toBe(['queued' => true])
        ->and($spec['paths']['/api/widgets/{widget}']['delete']['responses'][204])->toBe(['description' => 'No Content'])
        ->and($spec['paths']['/api/upload']['post']['requestBody']['content'])->toHaveKey('multipart/form-data');
})->with(['simple', 'json-api']);

it('generates a valid empty document and empty security maps', function () {
    config(['documentator.security.schemes' => [], 'documentator.security.default' => []]);
    $spec = $this->specification();
    assertValidOpenApi($spec);
    expect(json_encode($spec['paths']))->toBe('{}');
});

it('keeps operation IDs unique for unnamed paths and routes with multiple methods', function () {
    Route::get('api/widgets', fn () => []);
    Route::get('api/widgets/{widget}', fn () => []);
    Route::match(['PUT', 'PATCH'], 'api/widgets/{widget}', fn () => [])->name('widgets.update');
    assertValidOpenApi($this->specification());
});

it('keeps request components distinct for similar route segments', function () {
    Route::post('api/widgets', [WidgetsController::class, 'store']);
    Route::post('api/widgets/{widget}', [WidgetsController::class, 'update']);
    $spec = $this->specification();
    $first = $spec['paths']['/api/widgets']['post']['requestBody']['content']['application/json']['schema']['$ref'];
    $second = $spec['paths']['/api/widgets/{widget}']['post']['requestBody']['content']['application/json']['schema']['$ref'];
    expect($first)->not->toBe($second);
});

it('removes path fields from request properties required fields and examples', function () {
    Route::put('api/widgets/{widget}', [WidgetsController::class, 'update']);
    $spec = $this->specification();
    $request = collect($spec['components']['schemas'])->first(fn ($schema) => isset($schema['properties']['name']));
    expect($request['properties'])->not->toHaveKey('widget')
        ->and($request['required'])->not->toContain('widget')
        ->and($request['example'])->not->toHaveKey('widget');
});

it('keeps a documented body field named like a path parameter', function () {
    Route::put('api/widgets/{widget}/relabel', [WidgetsController::class, 'relabel']);
    $spec = $this->specification();
    $request = collect($spec['components']['schemas'])->first(fn ($schema) => isset($schema['properties']['name']));
    expect($request['properties']['widget']['description'])->toBe('New widget label.')
        ->and($request['required'])->toContain('widget');
    assertValidOpenApi($spec);
});

it('does not describe fields a request fills from the route as body fields', function () {
    Route::post('api/widgets/{widget}/archive', [WidgetsController::class, 'archive']);
    $spec = $this->specification();
    $request = collect($spec['components']['schemas'])->first(fn ($schema) => isset($schema['properties']['name']));
    expect(array_keys($request['properties']))->toBe(['name'])
        ->and($request['required'])->toBe(['name']);
    assertValidOpenApi($spec);
});

it('does not retain components and tags from a previous build', function () {
    Route::post('api/widgets', [WidgetsController::class, 'store']);
    $documentator = app(Documentator::class);
    $documentator->generate();
    Route::setRoutes(new RouteCollection);
    $spec = $documentator->generate();
    expect($spec)->not->toHaveKey('tags')
        ->and($spec['components']['schemas'])->toHaveCount(2);
});

it('preserves server variables relative root URLs and metadata', function () {
    $spec = $this->specification(['servers' => [['url' => '/', 'variables' => ['host' => ['default' => '', 'enum' => ['']]]]]]);
    assertValidOpenApi($spec);
    expect($spec['servers'][0]['url'])->toBe('/')
        ->and($spec['servers'][0]['variables']['host']['default'])->toBe('');
});

it('supports associative and alternative security requirements', function (array $security, array $expected) {
    config(['documentator.security.default' => $security]);
    $spec = $this->specification();
    expect(json_encode($spec['security']))->toBe(json_encode($expected));
    assertValidOpenApi($spec);
})->with([
    'AND map' => [['bearerAuth' => []], [['bearerAuth' => []]]],
    'OR list' => [[['bearerAuth' => []], []], [['bearerAuth' => []], (object) []]],
]);

it('requires authentication on endpoints marked authenticated when the default makes it optional', function () {
    Route::get('api/widgets', [WidgetsController::class, 'index']);
    Route::post('api/queue', [WidgetsController::class, 'queue']);
    Route::post('api/secure', [WidgetsController::class, 'secure']);
    $spec = $this->specification(['security' => ['default' => [[], ['bearerAuth' => []]]]]);
    expect(json_encode($spec['security']))->toBe('[{},{"bearerAuth":[]}]')
        ->and($spec['paths']['/api/secure']['post']['security'])->toBe([['bearerAuth' => []]])
        ->and($spec['paths']['/api/widgets']['get'])->not->toHaveKey('security')
        ->and($spec['paths']['/api/queue']['post']['security'])->toBe([])
        ->and($this->specification()['paths']['/api/secure']['post'])->not->toHaveKey('security');
    assertValidOpenApi($spec);
});

it('documents a list or a single record by the resource the controller returns', function () {
    Route::get('api/widgets/profile', [WidgetsController::class, 'profile']);
    Route::post('api/widgets/history', [WidgetsController::class, 'history']);
    Route::get('api/widgets/mapped', [WidgetsController::class, 'mapped']);
    $spec = $this->specification();
    $data = fn (string $path, string $method, int $status) => $spec['paths'][$path][$method]['responses'][$status]['content']['application/json']['schema']['properties']['data'];
    expect($data('/api/widgets/profile', 'get', 200))->not->toHaveKey('items')
        ->and(array_column($spec['paths']['/api/widgets/profile']['get']['parameters'] ?? [], 'name'))->not->toContain('sort')
        ->and($data('/api/widgets/history', 'post', 201)['type'])->toBe('array')
        ->and($data('/api/widgets/mapped', 'get', 200)['type'])->toBe('array');
    assertValidOpenApi($spec);
});

it('rejects unsupported OpenAPI versions', function (string $version) {
    $this->specification(['openapi_version' => $version]);
})->with(['2.0', '3.1.0', '3.2.0'])->throws(InvalidArgumentException::class, 'OpenAPI 3.0.x');

it('accepts built-in aliases and custom format classes', function (string $format) {
    $spec = $this->specification(['format' => $format]);
    assertValidOpenApi($spec);
})->with([SimpleFormat::class, 'simple']);

it('rejects custom formats that do not implement the format contract', function () {
    $this->specification(['format' => stdClass::class]);
})->throws(InvalidArgumentException::class, 'must implement');

it('keeps the generated body of documented success statuses without an example', function () {
    Route::post('api/widgets/{widget}/update', [WidgetsController::class, 'modify']);
    Route::post('api/widgets/{widget}/detach', [WidgetsController::class, 'detach']);
    $spec = $this->specification(['format' => 'json-api']);
    $update = $spec['paths']['/api/widgets/{widget}/update']['post']['responses'];
    expect(array_keys($update))->toBe([200, 404])
        ->and($update[200]['content']['application/vnd.api+json'])->toHaveKeys(['schema', 'example'])
        ->and($update[404])->toBe(['description' => 'Not Found'])
        ->and($spec['paths']['/api/widgets/{widget}/detach']['post']['responses'])->toBe([204 => ['description' => 'No Content']]);
    assertValidOpenApi($spec);
});

it('takes the group of a controller unless the method declares its own', function () {
    Route::get('api/gadgets', [GroupedController::class, 'index']);
    Route::get('api/gadgets/archive', [GroupedController::class, 'archive']);
    Route::get('api/widgets', [WidgetsController::class, 'index']);
    $spec = $this->specification();
    expect($spec['paths']['/api/gadgets']['get']['tags'])->toBe(['Gadgets'])
        ->and($spec['paths']['/api/gadgets']['get'])->not->toHaveKey('description')
        ->and($spec['paths']['/api/gadgets/archive']['get']['tags'])->toBe(['Archive'])
        ->and($spec['paths']['/api/widgets']['get']['tags'])->toBe(['Widgets']);
});

it('honors configured tag definitions and disables auto generation', function () {
    Route::get('api/widgets', [WidgetsController::class, 'index']);
    $spec = $this->specification(['tags' => ['auto_generate' => false, 'definitions' => ['Z' => 'Last', 'A' => 'First']]]);
    expect($spec['tags'])->toBe([['name' => 'A', 'description' => 'First'], ['name' => 'Z', 'description' => 'Last']]);
});

it('reports progress once per route and counts collected routes', function () {
    Route::match(['PUT', 'PATCH'], 'api/widgets/{widget}', fn () => []);
    $documentator = app(Documentator::class);
    $progress = [];
    $callback = function ($route, $path, $methods) use (&$progress) {
        $progress[] = [$path, $methods];
    };
    $documentator->generate(progress: $callback);
    expect($progress)->toBe([['/api/widgets/{widget}', ['put', 'patch']]])
        ->and($documentator->getProcessedCount())->toBe(1);
});

it('ignores routes whose HTTP methods are not allowed', function () {
    Route::options('api/widgets', fn () => []);
    $spec = $this->specification();
    expect((array) $spec['paths'])->toBe([]);
});

it('keeps valid zero-valued metadata strings', function () {
    $spec = $this->specification(['info' => ['title' => '0', 'version' => '0', 'description' => '0']]);
    expect($spec['info'])->toMatchArray(['title' => '0', 'version' => '0', 'description' => '0']);
    assertValidOpenApi($spec);
});
