<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserBoundRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', Rule::unique('widgets')->ignore($this->user()->id)],
        ];
    }
}
