<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Foundation\Http\FormRequest;

class CastedBoundRequest extends FormRequest
{
    public function rules(): array
    {
        $widget = $this->route('widget');

        return [
            ...$this->labelRules(required: $widget->enabled),
            'score' => ['numeric', 'max:'.(100 - $widget->score)],
        ];
    }

    protected function labelRules(bool $required): array
    {
        return ['label' => [$required ? 'required' : 'nullable', 'string']];
    }
}
