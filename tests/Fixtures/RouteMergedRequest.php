<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Foundation\Http\FormRequest;

class RouteMergedRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'widget_id' => $this->route('widget')?->id,
            'archived_widget_id' => $this->widget()->id,
            'name' => strtolower((string) $this->input('name')),
        ]);
    }

    public function rules(): array
    {
        return [
            'widget_id' => ['required', 'integer'],
            'archived_widget_id' => ['integer'],
            'name' => ['required', 'string'],
        ];
    }

    protected function widget(): Widget
    {
        return $this->route('widget');
    }
}
