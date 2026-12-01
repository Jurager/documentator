<?php

namespace Jurager\Documentator\Tests\Fixtures;

class InvokableController
{
    /**
     * Handle a widget callback.
     */
    public function __invoke(UserBoundRequest $request): void {}
}
