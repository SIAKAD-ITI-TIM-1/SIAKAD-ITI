<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class ApiContractTest extends TestCase
{
    private const PREFIX = 'api/v1';

    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /**
     * Every route the application registers must exist in the contract, because the
     * frontend builds its pages against docs/openapi.yaml.
     *
     * The other direction — contract paths with no route yet — is deliberately not
     * enforced: the contract lists 73 paths and the modules are still arriving. Once
     * the last module lands, the reverse assertion belongs here too.
     */
    public function test_every_registered_api_route_exists_in_the_contract(): void
    {
        $contract = [];

        foreach (Yaml::parseFile(base_path('docs/openapi.yaml'))['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                if (in_array($method, self::METHODS, true)) {
                    $contract[strtoupper($method).' '.$path] = true;
                }
            }
        }

        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, self::PREFIX.'/')) {
                continue;
            }

            $path = substr($uri, strlen(self::PREFIX));

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                if (! isset($contract[$method.' '.$path])) {
                    $missing[] = $method.' '.$path;
                }
            }
        }

        $this->assertSame([], $missing, 'Routes absent from docs/openapi.yaml: '.implode(', ', $missing));
    }
}
