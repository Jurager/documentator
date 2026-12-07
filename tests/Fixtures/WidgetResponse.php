<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;

class WidgetResponse implements Responsable
{
    public function __construct(protected mixed $resource) {}

    public function toResponse($request): JsonResponse
    {
        return new JsonResponse($this->resource);
    }
}
