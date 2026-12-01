<?php

namespace Jurager\Documentator\Tests\Fixtures;

use Illuminate\Foundation\Http\FormRequest;
use Jurager\Documentator\OpenApi\TypeResolver;

class ConstructedRequest extends FormRequest
{
    public function __construct(protected TypeResolver $types)
    {
        parent::__construct();
    }

    public function rules(): array
    {
        return ['count' => [$this->types->fromValidationRule('integer')]];
    }
}
