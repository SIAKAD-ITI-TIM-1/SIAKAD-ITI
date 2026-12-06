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
     * How many operations `docs/openapi.yaml` lists that no route answers yet.
     *
     * The contract is written ahead of the code (113 operations in contract v1.13), so the
     * two lists never match exactly while modules are still arriving. Pinning the gap turns
     * "how far along are we" into something CI answers on every pull request instead of a
     * number someone re-measures by hand:
     *
     *  - an operation lands        -> the gap drops below this number, this constant goes down by one
     *  - an operation is added     -> the gap rises above it, this constant goes up by one
     *  - a route disappears        -> the gap rises, and it was not supposed to
     *
     * Every change to this line is therefore deliberate. Do not raise it to make a red build
     * green: a route that vanished still passes the other test in this file.
     */
    private const OPERATIONS_STILL_MISSING = 41;

    /**
     * Every route the application registers must exist in the contract, because the
     * frontend builds its pages against docs/openapi.yaml.
     */
    public function test_every_registered_api_route_exists_in_the_contract(): void
    {
        $contract = $this->contractOperations();

        $missing = array_keys(array_diff_key($this->registeredOperations(), $contract));
        sort($missing);

        $this->assertSame([], $missing, 'Routes absent from docs/openapi.yaml: '.implode(', ', $missing));
    }

    /**
     * The other direction: the operations the contract promises and the application still owes.
     *
     * Without this, a route deleted by accident leaves the contract promising an endpoint nobody
     * can tell is gone, and a contract operation added without an issue drifts away from the
     * backlog silently.
     */
    public function test_the_contract_only_lists_the_operations_the_application_still_owes(): void
    {
        $missing = array_keys(array_diff_key($this->contractOperations(), $this->registeredOperations()));
        sort($missing);

        $this->assertCount(
            self::OPERATIONS_STILL_MISSING,
            $missing,
            'docs/openapi.yaml and the routes disagree. Operations in the contract with no route: '
                .implode(', ', $missing)
                .'. If one of them just landed, lower ApiContractTest::OPERATIONS_STILL_MISSING.',
        );
    }

    /**
     * Every operation the contract declares, keyed as `METHOD /path`.
     *
     * @return array<string, true>
     */
    private function contractOperations(): array
    {
        $operations = [];

        foreach (Yaml::parseFile(base_path('docs/openapi.yaml'))['paths'] as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                if (in_array($method, self::METHODS, true)) {
                    $operations[strtoupper($method).' '.$path] = true;
                }
            }
        }

        return $operations;
    }

    /**
     * Every API operation the application answers right now, keyed the same way.
     *
     * @return array<string, true>
     */
    private function registeredOperations(): array
    {
        $operations = [];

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

                $operations[$method.' '.$path] = true;
            }
        }

        return $operations;
    }
}
