<?php

namespace Tests;

abstract class MultiRoleTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['access.superadmin_only' => false]);
    }
}
