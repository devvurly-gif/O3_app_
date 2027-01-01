<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Routing\Route;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

class RouteProtectionTest extends TestCase
{
    use RefreshTenantDatabase;

    /** Routes volontairement ouvertes à tout compte connecté : son propre compte, ou du référentiel sans montant. */
    private const OPEN_TO_ANY_USER = [
        '#^(GET|PUT|POST|DELETE) api/auth/#',
        '#^(GET|PUT) api/dashboard(/widgets)?$#',
        '#api/(notifications|push-subscriptions)#',
        '#^GET api/(tax-settings|settings|package-info|feature/\{feature\}/enabled|subscription)$#',
        '#^GET api/(brands|categories|products|price-lists-resolve|storage/products)($|/)#',
        '#^POST api/(products/reprice|labels/tspl|labels/print)$#',
    ];

    /** Contrôle fait par la requête ou le contrôleur plutôt que par la route. */
    private const GUARDED_ELSEWHERE = [
        '#api/documents#',   // DocumentHeaderPolicy + document.access
    ];

    public function test_every_authenticated_route_declares_a_right(): void
    {
        $unguarded = collect(app('router')->getRoutes())
            ->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/'))
            ->filter(function (Route $route) {
                $middleware = implode('|', array_filter($route->gatherMiddleware(), 'is_string'));

                return str_contains($middleware, 'auth:sanctum')
                    && ! preg_match('#(^|\|)(permission:|role:|document\.access)|CheckPermission|CheckRole|CheckDocumentAccess#', $middleware);
            })
            ->map(fn (Route $route) => $route->methods()[0] . ' ' . $route->uri())
            ->reject(fn (string $key) => collect([...self::OPEN_TO_ANY_USER, ...self::GUARDED_ELSEWHERE])
                ->contains(fn (string $pattern) => (bool) preg_match($pattern, $key)))
            ->unique()->values()->all();

        $this->assertSame([], $unguarded, "Routes sans droit déclaré :\n" . implode("\n", $unguarded));
    }

    public function test_document_workflows_stay_closed_to_the_warehouse_keeper(): void
    {
        $keeper = User::factory()->warehouse()->create();

        foreach (['achats/ocr/confirm', 'ventes/documents/regrouper-bls', 'achats/documents/regrouper-bons'] as $uri) {
            $this->actingAs($keeper, 'sanctum')->postJson("/api/{$uri}", [])->assertForbidden();
        }
    }

    public function test_whoever_creates_documents_can_list_their_numbering(): void
    {
        foreach (['manager', 'cashier', 'warehouse'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create(), 'sanctum')
                ->getJson('/api/document-incrementors')->assertOk();
        }
    }

    public function test_cashier_rights_match_what_the_roles_screen_says(): void
    {
        $cashier = User::factory()->cashier()->create();
        $as = fn () => $this->actingAs($cashier, 'sanctum');

        $as()->getJson('/api/reports/sales')->assertForbidden();
        $as()->getJson('/api/export/products')->assertForbidden();
        $as()->postJson('/api/import/run')->assertForbidden();
        $this->assertFalse($cashier->hasPermission('treasury.delete'));
        $as()->getJson('/api/price-lists')->assertForbidden();
        $as()->getJson('/api/promotions')->assertForbidden();
    }

    public function test_an_anonymous_request_without_json_header_is_refused_cleanly(): void
    {
        $this->get('/api/settings')->assertUnauthorized();
    }
}
