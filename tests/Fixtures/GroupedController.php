<?php

namespace Jurager\Documentator\Tests\Fixtures;

/**
 * Gadget endpoints.
 *
 * @group Gadgets
 */
class GroupedController
{
    public function index(): void {}

    /**
     * @group Archive
     */
    public function archive(): void {}
}
