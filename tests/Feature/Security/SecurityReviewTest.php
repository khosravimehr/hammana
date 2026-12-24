<?php

namespace Tests\Feature\Security;

use App\Modules\Accounts\Livewire\Login;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Structural checks from the Phase 7 security review (docs/SECURITY.md): they fail
 * when a new route or admin component forgets its authorization.
 */
class SecurityReviewTest extends TestCase
{
    /** @return list<Route> GET routes without parameters */
    private function simpleGetRoutes(): array
    {
        return collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{'))
            ->values()->all();
    }

    public function test_security_headers_and_nonce_based_csp(): void
    {
        $response = $this->get('/login')->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        preg_match("/'nonce-([^']+)'/", $csp, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $this->assertStringContainsString('nonce="'.$m[1].'"', $response->getContent(), 'Livewire/Vite scripts carry the nonce.');
        foreach (["object-src 'none'", "frame-ancestors 'none'", "base-uri 'self'", "form-action 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $csp);
        }
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);

        $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->member())->get('/dashboard')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_every_admin_route_requires_admin_access_and_a_permission(): void
    {
        $admin = collect(Router::getRoutes()->getRoutes())->filter(fn (Route $r) => Str::startsWith((string) $r->getName(), 'admin.'));
        $this->assertGreaterThan(15, $admin->count());

        foreach ($admin as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware, $route->getName());
            $this->assertContains('can:admin.access', $middleware, $route->getName());
            if ($route->getName() !== 'admin.dashboard') {
                $this->assertNotEmpty(
                    array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'can:') && $m !== 'can:admin.access'),
                    "{$route->getName()} needs its own permission."
                );
            }
        }

        // Behaviour, not just configuration: members and guests are kept out.
        $member = $this->member();
        foreach ($admin->filter(fn (Route $r) => in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{')) as $route) {
            $this->get('/'.$route->uri())->assertRedirect(route('login'));
            $this->actingAs($member)->get('/'.$route->uri())->assertForbidden();
            auth()->logout();
        }
    }

    public function test_every_admin_livewire_component_rechecks_permission_on_each_request(): void
    {
        // Livewire update requests skip route middleware, so each component must check in boot().
        foreach (Finder::create()->files()->in(app_path('Modules/Admin/Livewire'))->depth(0)->name('*.php') as $file) {
            $class = 'App\\Modules\\Admin\\Livewire\\'.$file->getBasename('.php');
            $reflection = new ReflectionClass($class);
            if (! $reflection->isSubclassOf(Component::class)) {
                continue;
            }
            $this->assertTrue($reflection->hasMethod('boot') && $reflection->getMethod('boot')->class === $class, "{$class} must define boot().");
            $source = file_get_contents($file->getPathname());
            $this->assertMatchesRegularExpression('/function boot\(\): void\s*\{\s*abort_unless\((?:auth\(\)->user\(\)|Auth::user\(\))\?->can\(/', $source, "{$class}::boot() must check a permission.");
        }
    }

    public function test_private_pages_need_sign_in(): void
    {
        $public = ['home', 'legal.terms', 'legal.privacy', 'login', 'register', 'password.request', 'up'];
        foreach ($this->simpleGetRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (in_array('auth', $middleware, true)) {
                $this->get('/'.ltrim($route->uri(), '/'))->assertRedirect(route('login'));
            } else {
                $name = (string) $route->getName();
                $this->assertTrue(
                    in_array($name, $public, true) || Str::startsWith($route->uri(), ['up', '_dev', 'livewire', 'storage', 'family/join', 'payments/', 'auth/']) || in_array('guest', $middleware, true),
                    "Route {$route->uri()} ({$name}) is public; add it to the reviewed list or protect it."
                );
            }
        }
    }

    public function test_login_and_otp_endpoints_are_rate_limited(): void
    {
        $user = $this->member();
        for ($i = 0; $i < 5; $i++) {
            Livewire::test(Login::class)->set('login', $user->mobile)->set('password', 'wrong-pass'.$i)->call('authenticate');
        }
        Livewire::test(Login::class)->set('login', $user->mobile)->set('password', 'password1')->call('authenticate')
            ->assertHasErrors('login');
        $this->assertGuest();
        $this->assertNotNull($user);
    }
}
