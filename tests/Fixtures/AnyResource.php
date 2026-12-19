<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->attributesToArray();
    }
}
