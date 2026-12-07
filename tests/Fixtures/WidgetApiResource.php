<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class WidgetApiResource extends JsonApiResource
{
    public function toAttributes(Request $request): array
    {
        return ['name' => fn () => $this->name, 'price' => $this->price, 'is_active' => $this->is_active];
    }
}
