<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class WidgetApiResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'widget';
    }

    public function toAttributes(Request $request): array
    {
        return ['name' => fn () => $this->name, 'price' => $this->price, 'is_active' => $this->is_active];
    }

    public function toRelationships(Request $request): array
    {
        return [
            'children' => WidgetApiResource::class,
            'parent' => WidgetApiResource::class,
            'tags' => WidgetApiResource::class,
            'siblings' => match (true) {
                $request->boolean('flat') => fn () => [],
                default => WidgetApiResource::class,
            },
        ];
    }
}
