<?php

namespace Laxmidhar\LogLens\Tests\Feature;

use Laxmidhar\LogLens\Tests\TestCase;

class DisabledTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        $app['config']->set('loglens.enabled', false);
    }

    public function test_no_routes_are_registered_when_disabled(): void
    {
        $this->get('/logs')->assertNotFound();
        $this->assertFalse($this->app['router']->has('loglens.index'));
    }
}
