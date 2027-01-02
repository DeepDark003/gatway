<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

/**
 * Guards the promise that every permission and limit offered on the roles
 * page really does something: nothing decorative, nothing unknown.
 */
class PermissionCoverageTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private function appSource(): string
    {
        $code = '';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
            if (str_ends_with((string) $file, '.php')) {
                $code .= file_get_contents((string) $file);
            }
        }

        return $code;
    }

    /** @return array<string, list<string>> admin route name => permissions gating it */
    private function gatedRoutes(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'perm:')) {
                    $out[$route->getName() ?? $route->uri()] = explode(',', substr($middleware, 5));
                }
            }
        }

        return $out;
    }

    public function test_every_permission_on_the_roles_page_is_enforced_somewhere(): void
    {
        $routePerms = array_merge(...array_values($this->gatedRoutes()));
        $code = $this->appSource();

        foreach (Permissions::all() as $key) {
            $checked = in_array($key, $routePerms, true)
                || str_contains($code, "hasPermission('{$key}')")
                || preg_match("/hasAnyPermission\\([^)]*'".preg_quote($key, '/')."'/", $code);

            $this->assertTrue((bool) $checked, "Permission {$key} is offered but never checked.");
        }
    }

    public function test_routes_only_use_permissions_that_exist(): void
    {
        foreach ($this->gatedRoutes() as $name => $perms) {
            foreach ($perms as $perm) {
                $this->assertContains($perm, Permissions::all(), "Route {$name} uses unknown permission {$perm}.");
            }
        }
    }

    public function test_every_limit_is_enforced_somewhere(): void
    {
        $code = $this->appSource();

        foreach (Permissions::limitKeys() as $key) {
            $this->assertStringContainsString("limit('{$key}')", $code, "Limit {$key} is offered but never enforced.");
        }
    }

    public function test_a_role_with_nothing_is_refused_and_a_role_with_the_permission_gets_in(): void
    {
        $nothing = User::factory()->staff('agent', [])->create(['is_active' => true]);
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || ! str_starts_with($name, 'admin.') || ! in_array('GET', $route->methods(), true)
                || preg_match('/\{[a-z_]+\}/', $route->uri())) {
                continue; // pages with a required id are covered by their own tests
            }
            $perms = $this->gatedRoutes()[$name] ?? null;
            if (! $perms) {
                continue;
            }

            $url = route($name);
            $this->actingAs($nothing)->get($url)->assertForbidden();

            $allowed = User::factory()->staff('agent', [$perms[0]])->create(['is_active' => true]);
            $status = $this->actingAs($allowed)->get($url)->baseResponse->getStatusCode();
            $this->assertNotSame(403, $status, "{$name} refuses staff holding {$perms[0]}.");
            $this->assertLessThan(500, $status, "{$name} errors for staff holding {$perms[0]}.");
            $checked++;
        }

        $this->assertGreaterThan(15, $checked);
    }
}
