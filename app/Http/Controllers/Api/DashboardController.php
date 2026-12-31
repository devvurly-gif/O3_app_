<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->restrictTo($request->user(), $this->dashboard->getKpis()));
    }

    /**
     * Les chiffres sont mis en cache pour tous ; chacun n'en reçoit que ce que
     * son rôle permet de consulter.
     *
     * @param array<string, mixed> $kpis
     * @return array<string, mixed>
     */
    private function restrictTo(User $user, array $kpis): array
    {
        $types = $user->visibleDocumentTypes();
        $purchases = (bool) array_intersect(['InvoicePurchase', 'ReceiptNotePurchase'], $types);

        $hidden = [];
        if (! $purchases) {
            $hidden = ['purchases_month', 'suppliers'];
            $kpis['sales_purchases_chart'] = [];
        }
        if (! $user->isAdmin() && ! $user->hasPermission('third_partners.view_suppliers')) {
            $hidden[] = 'suppliers';
        }
        if (! $user->isAdmin() && ! $user->hasPermission('payments.view')) {
            array_push($hidden, 'payments_month', 'outstanding');
            $kpis['payment_methods'] = [];
        }
        if (! $user->isAdmin() && ! $user->hasPermission('products.view_cost')) {
            array_push($hidden, 'margin_today', 'margin_month');
        }

        $kpis['cards'] = array_values(array_filter(
            $kpis['cards'],
            fn (array $card) => ! in_array($card['key'], $hidden, true),
        ));
        $kpis['recent_documents'] = array_values(array_filter(
            $kpis['recent_documents'],
            fn (array $document) => in_array($document['document_type'], $types, true),
        ));

        return $kpis;
    }
}
