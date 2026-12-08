<?php

namespace Tests\Unit;

use Tests\TestCase;

class DinasRouteContractTest extends TestCase
{
    public function test_configuration_routes_have_specific_permissions_and_real_controller_actions(): void
    {
        $prefix = config('dinas.access_prefix');
        $routes = app('router')->getRoutes();
        foreach (['target_access', 'golden_ticket'] as $resource) {
            foreach ([['GET', '', 'view'], ['POST', '', 'create'], ['GET', '/{id}', 'view'], ['PUT', '/{id}', 'edit'], ['DELETE', '/{id}', 'delete']] as [$method, $suffix, $action]) {
                $uri = 'dinas_'.$resource.$suffix;
                $this->assertSame($prefix.'.dinas_'.$resource.'.'.$action, config('access_routes.'.$method.' '.$uri));
                $found = false;
                foreach ($routes as $route) {
                    if ($route->uri() === 'api/'.$uri && in_array($method, $route->methods(), true)) {
                        [$class, $name] = explode('@', $route->getActionName());
                        $this->assertTrue(method_exists($class, $name));
                        $found = true;
                    }
                }
                $this->assertTrue($found, $method.' '.$uri.' is not registered');
            }
        }
    }

    public function test_employee_routes_are_registered_without_om_access_keys(): void
    {
        $expected = ['GET employee_option', 'POST dinas_request', 'GET dinas_request', 'GET dinas_request/detail', 'GET dinas_request/file', 'PUT dinas_request/header'];
        foreach (['types', 'locations', 'operators', 'hotels', 'companies'] as $lookup) {
            $expected[] = 'GET dinas_request/'.$lookup;
        }
        $map = config('access_routes');
        $routes = app('router')->getRoutes();
        foreach ($expected as $key) {
            $this->assertArrayHasKey($key, $map);
            $this->assertNull($map[$key]);
            [$method, $uri] = explode(' ', $key, 2);
            $found = false;
            foreach ($routes as $route) {
                if ($route->uri() === 'api/'.$uri && in_array($method, $route->methods(), true)) {
                    [$class, $name] = explode('@', $route->getActionName());
                    $this->assertTrue(method_exists($class, $name));
                    $found = true;
                }
            }
            $this->assertTrue($found, $key.' is not registered');
        }
    }
}
