<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RouteBoundRequest extends FormRequest
{
    protected Widget $widget;

    protected function prepareForValidation(): void
    {
        $this->widget = $this->route('widget');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', Rule::unique('widgets')->ignore($this->widget->id)],
            'owner_id' => ['integer', Rule::in([$this->route('widget')->owner_id])],
        ];
    }
}
