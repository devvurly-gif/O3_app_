<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DocumentFooterController;
use App\Http\Controllers\Api\DocumentHeaderController;
use App\Http\Controllers\Api\DocumentImportController;
use App\Http\Controllers\Api\DocumentIncrementorController;
use App\Http\Controllers\Api\DocumentLigneController;
use App\Http\Controllers\Api\LabelPrintController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PriceListController;
use App\Http\Controllers\Api\ProductBulkPriceController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductImageController;
use App\Http\Controllers\Api\ProductVideoController;
use App\Http\Controllers\Api\ProductDocumentController;
use App\Http\Controllers\Api\ProductSupplierController;
use App\Http\Controllers\Api\PackageInfoController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\StockMouvementController;
use App\Http\Controllers\Api\StockOperationController;
use App\Http\Controllers\Api\StructureIncrementorController;
use App\Http\Controllers\Api\TaxSettingsController;
use App\Http\Controllers\Api\ThirdPartnerController;
use App\Http\Controllers\Api\WarehouseController;
use App\Http\Controllers\Api\WarehouseStockController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\TwoFactorController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\Achats\DocumentAchatController;
use App\Http\Controllers\Api\Ventes\DocumentVenteController;
use App\Http\Controllers\Api\Stock\DocumentStockController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DashboardWidgetController;
use App\Http\Controllers\Api\DocumentPdfController;
use App\Http\Controllers\Api\DocumentTemplateController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\Pos\PosProductController;
use App\Http\Controllers\Api\Pos\PosSessionController;
use App\Http\Controllers\Api\Pos\PosTerminalController;
use App\Http\Controllers\Api\Pos\PosCustomerController;
use App\Http\Controllers\Api\Pos\PosTicketController;
use App\Http\Controllers\Api\WarehouseTransferController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\SlideController;
use App\Http\Controllers\Api\VariantOptionController;
use App\Http\Controllers\Api\ProductVariantController;
use App\Http\Controllers\Api\Ecom\EcomCatalogueController;
use App\Http\Controllers\Api\Ecom\EcomPromotionController;
use App\Http\Controllers\Api\Ecom\EcomOrderController;
use App\Http\Controllers\Api\Ecom\EcomSlideController;
use App\Http\Controllers\Api\Ecom\EcomConfigController;
use App\Http\Controllers\Api\StorageGalleryController;
use App\Http\Controllers\Api\Treasury\CashAccountController;
use App\Http\Controllers\Api\Treasury\CashCategoryController;
use App\Http\Controllers\Api\Treasury\CashRecurrenceController;
use App\Http\Controllers\Api\Treasury\CashTransactionController;
use App\Http\Controllers\Api\Treasury\TreasuryController;
use App\Services\CacheService;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Role permissions:
|   admin     – full access to everything
|   manager   – catalogue, documents, stock (no users/settings/structures)
|   cashier   – POS tickets & payments, catalogue & stock read-only
|   warehouse – stock read/write, catalogue & documents read-only
|
*/

// ── Public ────────────────────────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    // SECURITY: 5 attempts per IP per minute. Blocks credential-stuffing
    // without hurting legitimate typos. AuthController re-checks creds,
    // so a throttle hit just returns 429 — no side-channel leak about
    // whether the email exists.
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1');
});

// ── Protected (any authenticated user) ────────────────────────────────────
//
// `tenant.active` applique le statut commercial : essai terminé, échéance
// dépassée, compte désactivé. Il est posé ici ET sur le groupe de
// routes/tenant.php, pour deux raisons distinctes — le groupe de tenant.php
// couvre automatiquement toute route ajoutée plus tard sur un domaine tenant,
// tandis que ce groupe-ci est celui qui répond sur le domaine central, où
// routes/api.php est monté une seconde fois par routes/web.php. Le middleware
// passe sans rien faire quand aucun tenant n'est résolu, donc la double
// application est sans effet de bord.
Route::middleware(['auth:sanctum', 'tenant.active'])->group(function () {

    // Auth
    Route::prefix('auth')->group(function () {
        Route::get('/me',      [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/verify-password', [AuthController::class, 'verifyPassword'])->middleware('throttle:5,1');
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::put('/profile/password', [AuthController::class, 'updatePassword']);
        Route::post('/two-factor', [TwoFactorController::class, 'setup'])->middleware('throttle:5,1');
        Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1');
        Route::delete('/two-factor', [TwoFactorController::class, 'destroy'])->middleware('throttle:5,1');
    });

    // ── Dashboard ────────────────────────────────────────────────────────
    Route::get('dashboard', [DashboardController::class, 'index']);
    Route::get('dashboard/widgets', [DashboardWidgetController::class, 'index']);
    Route::put('dashboard/widgets', [DashboardWidgetController::class, 'update']);
    Route::get("tax-settings", [TaxSettingsController::class, "index"]);

    // ── Notifications ──────────────────────────────────────────────────
    Route::get('notifications',                [NotificationController::class, 'index']);
    Route::get('notifications/unread',         [NotificationController::class, 'unread']);
    Route::patch('notifications/{id}/read',    [NotificationController::class, 'markAsRead']);
    Route::post('notifications/mark-all-read', [NotificationController::class, 'markAllAsRead']);

    // ── Notifications push (navigateur / téléphone) ────────────────────
    Route::get('push-subscriptions/vapid-key', [PushSubscriptionController::class, 'vapidKey']);
    Route::post('push-subscriptions',          [PushSubscriptionController::class, 'store']);
    Route::delete('push-subscriptions',        [PushSubscriptionController::class, 'destroy']);

    // ── Read-only routes (all authenticated users) ────────────────────────
    Route::get('brands',                             [BrandController::class, 'index']);
    Route::get('brands/{brand}',                     [BrandController::class, 'show']);
    Route::get('categories',                         [CategoryController::class, 'index']);
    Route::get('categories/{category}',              [CategoryController::class, 'show']);
    Route::get('products',                           [ProductController::class, 'index']);
    // Resolve unit prices for (product, quantity) pairs against the
    // channel-aware PriceResolver (sales-document form, quick quotes, etc.).
    Route::post('products/reprice',                  [ProductController::class, 'reprice']);
    // Must stay ahead of GET products/{product}: implicit route-model
    // binding would otherwise try (and fail) to resolve "trashed" as an id.
    Route::get('products/trashed',                   [ProductController::class, 'trashed'])->middleware('permission:products.delete');
    Route::post('products/{id}/restore',             [ProductController::class, 'restore'])->middleware('permission:products.delete');
    Route::delete('products/{id}/definitif',         [ProductController::class, 'forceDestroy'])->middleware('role:admin');
    Route::get('products/{product}',                 [ProductController::class, 'show']);
    Route::get('products/{product}/statistics',      [ProductController::class, 'statistics']);
    Route::get('products/{product}/stock-history',   [ProductController::class, 'stockHistory']);
    Route::get('products/{product}/price-lists',     [ProductController::class, 'priceLists']);
    Route::get('products/{product}/images',          [ProductImageController::class, 'index']);
    Route::get('products/{product}/videos',          [ProductVideoController::class, 'index']);
    Route::get('products/{product}/documents',       [ProductDocumentController::class, 'index']);
    Route::get('products/{product}/suppliers',       [ProductSupplierController::class, 'index'])->middleware('permission:third_partners.view_suppliers');
    Route::get('third-partners',                     [ThirdPartnerController::class, 'index'])->middleware('permission:third_partners.view,pos.access');
    Route::get('third-partners/{thirdPartner}',      [ThirdPartnerController::class, 'show'])->middleware('permission:third_partners.view,pos.access');
    Route::get('warehouses',                         [WarehouseController::class, 'index'])->middleware('permission:warehouses.view,pos.access');
    Route::get('warehouses/{warehouse}',             [WarehouseController::class, 'show'])->middleware('permission:warehouses.view,pos.access');
    Route::get('warehouse-stocks',                   [WarehouseStockController::class, 'index'])->middleware('permission:stock.view');
    Route::get('warehouse-stocks/{warehouseHasStock}',[WarehouseStockController::class, 'show'])->middleware('permission:stock.view');
    Route::get('warehouse-transfers',                [WarehouseTransferController::class, 'index'])->middleware('permission:stock.view');
    Route::get('warehouse-transfers/{warehouseTransfer}', [WarehouseTransferController::class, 'show'])->middleware('permission:stock.view');
    Route::get('stock-mouvements',                   [StockMouvementController::class, 'index'])->middleware('permission:stock.view');
    Route::get('stock-mouvements/{stockMouvement}',  [StockMouvementController::class, 'show'])->middleware('permission:stock.view');
    // Ventes, achats et stock : droits par domaine (voir CheckDocumentAccess).
    Route::middleware('document.access')->group(function () {
        Route::get('documents',                          [DocumentHeaderController::class, 'index']);
        Route::get('documents/{documentHeader}',         [DocumentHeaderController::class, 'show']);
        Route::get('documents/{documentHeader}/lines',   [DocumentLigneController::class, 'index']);
        Route::get('documents/{documentHeader}/footer',  [DocumentFooterController::class, 'show']);
        Route::get('documents/{documentHeader}/pdf/download', [DocumentPdfController::class, 'download']);
        Route::get('documents/{documentHeader}/pdf/stream',   [DocumentPdfController::class, 'stream']);
        Route::get('payments',                           [PaymentController::class, 'index']);
        Route::get('payments/{payment}',                 [PaymentController::class, 'show']);
    });
    Route::get('settings',                           [SettingController::class, 'index']);

    // ── Trésorerie : lecture (droit treasury.view) ──────────────
    Route::get('treasury/summary',                   [TreasuryController::class, 'summary'])->middleware('permission:treasury.view');
    Route::get('treasury/journal',                   [TreasuryController::class, 'journal'])->middleware('permission:treasury.view');
    Route::get('cash-accounts',                      [CashAccountController::class, 'index'])->middleware('permission:treasury.view');
    Route::get('cash-accounts/{cashAccount}',        [CashAccountController::class, 'show'])->middleware('permission:treasury.view');
    Route::get('cash-categories',                    [CashCategoryController::class, 'index'])->middleware('permission:treasury.view');
    Route::get('cash-categories/{cashCategory}',     [CashCategoryController::class, 'show'])->middleware('permission:treasury.view');
    Route::get('cash-transactions',                  [CashTransactionController::class, 'index'])->middleware('permission:treasury.view');
    Route::get('cash-transactions/{cashTransaction}',[CashTransactionController::class, 'show'])->middleware('permission:treasury.view');
    Route::get('cash-recurrences',                   [CashRecurrenceController::class, 'index'])->middleware('permission:treasury.view');
    Route::get('cash-recurrences/{cashRecurrence}',  [CashRecurrenceController::class, 'show'])->middleware('permission:treasury.view');
    Route::get('storage/products',                   [StorageGalleryController::class, 'products']);

    // ── Label printing (TSPL) ────────────────────────────────────────────
    // Not admin-gated: printing price labels is shop-floor work. Only the
    // printer *configuration* (in the labels settings domain) is admin-only.
    Route::post('labels/tspl',  [LabelPrintController::class, 'payload']);
    Route::post('labels/print', [LabelPrintController::class, 'print']);

    // ── Exports (admin, manager) ─────────────────────────────────────────
    //
    // Un export sort la table entière dans un fichier qui quitte
    // l'application : le fichier clients, tous les règlements, tout
    // l'historique de stock. Ce n'est pas la même chose que consulter une
    // fiche à l'écran, et ça mérite le même garde-fou que les rapports
    // équivalents juste en dessous — qui, eux, étaient déjà restreints.
    // ── Trésorerie : paramétrage (admin, manager) ────────────────────────
    // Comptes, postes de dépense et récurrences décident de la lecture des
    // chiffres : un caissier saisit des écritures, il ne redéfinit pas le plan.
    Route::middleware('permission:treasury.manage')->group(function () {
        Route::post('cash-accounts',                       [CashAccountController::class, 'store']);
        Route::put('cash-accounts/{cashAccount}',          [CashAccountController::class, 'update']);
        Route::delete('cash-accounts/{cashAccount}',       [CashAccountController::class, 'destroy']);

        Route::post('cash-categories',                     [CashCategoryController::class, 'store']);
        Route::put('cash-categories/{cashCategory}',       [CashCategoryController::class, 'update']);
        Route::delete('cash-categories/{cashCategory}',    [CashCategoryController::class, 'destroy']);

        Route::post('cash-recurrences',                    [CashRecurrenceController::class, 'store']);
        Route::put('cash-recurrences/{cashRecurrence}',    [CashRecurrenceController::class, 'update']);
        Route::delete('cash-recurrences/{cashRecurrence}', [CashRecurrenceController::class, 'destroy']);
    });

    Route::middleware('permission:exports.access')->prefix('export')->group(function () {
        Route::get('products',         [ExportController::class, 'products']);
        Route::get('documents',        [ExportController::class, 'documents']);
        Route::get('third-partners',   [ExportController::class, 'thirdPartners']);
        Route::get('stock-mouvements', [ExportController::class, 'stockMouvements']);
        Route::get('payments',         [ExportController::class, 'payments']);
    });

    // ── Reports (admin, manager) ───────────────────────────────────────────
    Route::middleware('permission:reports.access')->prefix('reports')->group(function () {
        Route::get('sales',         [ReportController::class, 'sales']);
        Route::get('sales/pdf',     [ReportController::class, 'salesPdf']);
        Route::get('purchases',     [ReportController::class, 'purchases']);
        Route::get('purchases/pdf', [ReportController::class, 'purchasesPdf']);
        Route::get('stock',         [ReportController::class, 'stock']);
        Route::get('stock/pdf',     [ReportController::class, 'stockPdf']);
        Route::get('credit-clients',[ReportController::class, 'creditClients']);
    });

    // ── Catalogue write (admin, manager) ──────────────────────────────────
    Route::group([], function () {
        Route::post('brands',                        [BrandController::class, 'store'])->middleware('permission:brands.create');
        Route::put('brands/{brand}',                 [BrandController::class, 'update'])->middleware('permission:brands.update');
        Route::patch('brands/{brand}',               [BrandController::class, 'update'])->middleware('permission:brands.update');
        Route::delete('brands/{brand}',              [BrandController::class, 'destroy'])->middleware('permission:brands.delete');

        Route::post('categories',                    [CategoryController::class, 'store'])->middleware('permission:categories.create');
        Route::put('categories/{category}',          [CategoryController::class, 'update'])->middleware('permission:categories.update');
        Route::patch('categories/{category}',        [CategoryController::class, 'update'])->middleware('permission:categories.update');
        Route::delete('categories/{category}',       [CategoryController::class, 'destroy'])->middleware('permission:categories.delete');

        Route::post('products',                      [ProductController::class, 'store'])->middleware('permission:products.create');
        Route::put('products/{product}',             [ProductController::class, 'update'])->middleware('permission:products.update');
        Route::patch('products/{product}',           [ProductController::class, 'update'])->middleware('permission:products.update');
        Route::delete('products/{product}',          [ProductController::class, 'destroy'])->middleware('permission:products.delete');
        Route::post('products/{product}/duplicate',  [ProductController::class, 'duplicate'])->middleware('permission:products.create');

        Route::post('products/{product}/images',                     [ProductImageController::class, 'store'])->middleware('permission:products.update');
        Route::patch('products/{product}/images/{image}/set-primary',[ProductImageController::class, 'setPrimary'])->middleware('permission:products.update');
        Route::delete('products/{product}/images/{image}',           [ProductImageController::class, 'destroy'])->middleware('permission:products.update');

        Route::post('products/{product}/videos',                     [ProductVideoController::class, 'store'])->middleware('permission:products.update');
        Route::delete('products/{product}/videos/{video}',           [ProductVideoController::class, 'destroy'])->middleware('permission:products.update');

        Route::post('products/{product}/documents',                  [ProductDocumentController::class, 'store'])->middleware('permission:products.update');
        Route::delete('products/{product}/documents/{document}',     [ProductDocumentController::class, 'destroy'])->middleware('permission:products.update');

        Route::post('products/{product}/suppliers',                  [ProductSupplierController::class, 'store'])->middleware('permission:products.update');
        Route::put('products/{product}/suppliers/{supplier}',        [ProductSupplierController::class, 'update'])->middleware('permission:products.update');
        Route::delete('products/{product}/suppliers/{supplier}',     [ProductSupplierController::class, 'destroy'])->middleware('permission:products.update');

        Route::post('storage/products/upload',                       [StorageGalleryController::class, 'upload'])->middleware('permission:products.update');
        Route::post('storage/products/assign',                       [StorageGalleryController::class, 'assign'])->middleware('permission:products.update');

        Route::post('third-partners',                     [ThirdPartnerController::class, 'store'])->middleware('permission:third_partners.create');
        Route::put('third-partners/{thirdPartner}',       [ThirdPartnerController::class, 'update'])->middleware('permission:third_partners.update');
        Route::patch('third-partners/{thirdPartner}',     [ThirdPartnerController::class, 'update'])->middleware('permission:third_partners.update');
        Route::delete('third-partners/{thirdPartner}',    [ThirdPartnerController::class, 'destroy'])->middleware('permission:third_partners.delete');
        Route::post('third-partners/{thirdPartner}/order-pin', [ThirdPartnerController::class, 'regenerateOrderPin'])
            ->middleware('throttle:20,1,order-pin')->middleware('permission:third_partners.update');

        // ── Imports ─────────────────────────────────────────────────────
        Route::post('import/products',       [ImportController::class, 'products'])->middleware('permission:imports.access');
        Route::post('import/third-partners', [ImportController::class, 'thirdPartners'])->middleware('permission:imports.access');
        Route::post('import/categories',     [ImportController::class, 'categories'])->middleware('permission:imports.access');
        Route::post('import/brands',         [ImportController::class, 'brands'])->middleware('permission:imports.access');
        Route::post('import/preview',        [ImportController::class, 'preview'])->middleware('permission:imports.access');
        Route::post('import/run',            [ImportController::class, 'import'])->middleware('permission:imports.access');
        Route::get('import/template/{entity}', [ImportController::class, 'template'])->middleware('permission:imports.access');
    });

    // ── Prix de vente : revision en masse ─────────────────────────────────
    //
    // Garde par `products.update`, la permission que l'operation exerce : elle
    // couvre l'admin et le gestionnaire comme l'edition unitaire, et l'ecran
    // Roles reste la commande du droit. L'ecriture passe par un chiffrage que
    // l'utilisateur voit avant d'appliquer.
    Route::middleware('permission:products.update')->group(function () {
        Route::post('products/bulk-price/preview', [ProductBulkPriceController::class, 'preview']);
        Route::post('products/bulk-price/apply',   [ProductBulkPriceController::class, 'apply']);
        Route::post('products/bulk-price/export',  [ProductBulkPriceController::class, 'export']);
    });

    // ── Entrepots : ecriture pilotee par la permission ────────────────────
    //
    // Ces quatre routes vivaient dans le groupe `role:admin,manager`, alors que
    // RolePermissionSeeder accorde `warehouses.create/update/delete` au role
    // Magasinier. Le droit existait, la route ne le regardait pas : un
    // magasinier voyait l'ecran des depots et se faisait refuser l'action.
    //
    // Le garde lit maintenant la permission, pas le role, pour deux raisons :
    // l'ecran Roles devient la commande reelle de ce droit (le cocher le
    // donne, le decocher le retire), et un role personnalise qui detient la
    // permission n'est plus exclu par une liste de roles figee — c'etait deja
    // le cas de `manager_remises` chez les trois tenants.
    //
    // Contrepartie : le droit depend des lignes presentes dans chaque base
    // tenant. `tenants:sync-permissions` cree les permissions manquantes ; les
    // attributions, elles, sont verifiees avant chaque deploiement.
    Route::middleware('permission:warehouses.create')->group(function () {
        Route::post('warehouses',                    [WarehouseController::class, 'store']);
    });

    Route::middleware('permission:warehouses.update')->group(function () {
        Route::put('warehouses/{warehouse}',         [WarehouseController::class, 'update']);
        Route::patch('warehouses/{warehouse}',       [WarehouseController::class, 'update']);
    });

    Route::middleware('permission:warehouses.delete')->group(function () {
        Route::delete('warehouses/{warehouse}',      [WarehouseController::class, 'destroy']);
    });

    // ── Écriture des documents et règlements : domaine + action ───────────
    Route::middleware('document.access')->group(function () {
        Route::post('documents',                                      [DocumentHeaderController::class, 'store']);
        Route::put('documents/{documentHeader}',                      [DocumentHeaderController::class, 'update']);
        Route::patch('documents/{documentHeader}',                    [DocumentHeaderController::class, 'update']);
        Route::delete('documents/{documentHeader}',                   [DocumentHeaderController::class, 'destroy']);

        Route::post('documents/{documentHeader}/lines',               [DocumentLigneController::class, 'store']);
        Route::patch('documents/{documentHeader}/lines/{documentLigne}',[DocumentLigneController::class, 'update']);
        Route::delete('documents/{documentHeader}/lines/{documentLigne}',[DocumentLigneController::class, 'destroy']);
        Route::post('documents/{documentHeader}/import-lines',        [DocumentImportController::class, 'importLines']);

        Route::put('documents/{documentHeader}/footer',               [DocumentFooterController::class, 'upsert']);

        Route::post('payments',                                       [PaymentController::class, 'store']);
        Route::delete('payments/{payment}',                           [PaymentController::class, 'destroy']);
    });

    // ── Saisie courante (admin, manager, cashier) ─────────────────────────
    Route::group([], function () {
        Route::post('third-partners/{thirdPartner}/bulk-payment',     [ThirdPartnerController::class, 'bulkPayment'])->middleware('permission:payments.create');

        // ── Trésorerie : saisie (dépenses, recettes, virements) ───────
        Route::post('cash-transactions',                       [CashTransactionController::class, 'store'])->middleware('permission:treasury.create');
        Route::post('cash-transactions/{cashTransaction}',     [CashTransactionController::class, 'update'])->middleware('permission:treasury.update');
        Route::put('cash-transactions/{cashTransaction}',      [CashTransactionController::class, 'update'])->middleware('permission:treasury.update');
        Route::delete('cash-transactions/{cashTransaction}',   [CashTransactionController::class, 'destroy'])->middleware('permission:treasury.delete');
        Route::post('cash-transfers',                          [CashTransactionController::class, 'transfer'])->middleware('permission:treasury.create');
        Route::post('cash-recurrences/run',                    [CashRecurrenceController::class, 'run'])->middleware('permission:treasury.create');

        Route::middleware('permission:'.implode(',', array_map(fn ($t) => "doc_{$t}.create", array_keys(\App\Models\DocumentHeader::TYPE_LABELS))))->group(function () {
        // La liste sert à tout formulaire de document, pas seulement aux réglages.
        Route::get('document-incrementors', [DocumentIncrementorController::class, 'index']);
        Route::get('document-incrementors/{documentIncrementor}/reserve',  [DocumentIncrementorController::class, 'reserveNext']);
        Route::post('document-incrementors/{documentIncrementor}/confirm', [DocumentIncrementorController::class, 'confirmNext']);
        });

        Route::middleware('document.access')->group(function () {
            // ── Sales workflow (Ventes) ───────────────────────────────────
            Route::post('ventes/documents/{devis}/generer-bc',         [DocumentVenteController::class, 'generer_bc']);
            Route::post('ventes/documents/{bc}/generer-bl',            [DocumentVenteController::class, 'generer_bl']);
            Route::put('ventes/documents/{bl}/confirmer-bl',           [DocumentVenteController::class, 'confirmer_bl']);
            Route::put('ventes/documents/{bl}/confirmer',              [DocumentVenteController::class, 'confirmer_reception']);
            Route::post('ventes/documents/{bl}/annuler',               [DocumentVenteController::class, 'annuler_bl']);
            Route::post('ventes/documents/{document}/retour-client',   [DocumentVenteController::class, 'retour_client']);
            // Plusieurs bons de livraison coches dans la liste -> une facture unique.
            Route::post('ventes/documents/regrouper-bls',              [DocumentVenteController::class, 'regrouper_bls']);

            // ── Purchase workflow (Achats) ───────────────────────────────
            Route::post('achats/documents/{commande}/generer-reception',       [DocumentAchatController::class, 'generer_reception']);
            Route::put('achats/documents/{br}/confirmer-br',                   [DocumentAchatController::class, 'confirmer_br']);
            Route::put('achats/documents/{br}/confirmer-facture',              [DocumentAchatController::class, 'confirmer_facture']);
            Route::put('achats/documents/{facture}/confirmer-facture-achat',   [DocumentAchatController::class, 'confirmer_facture_achat']);
            Route::post('achats/documents/{br}/annuler',                       [DocumentAchatController::class, 'annuler_br']);
            Route::post('achats/documents/{document}/retour-fournisseur',      [DocumentAchatController::class, 'retour_fournisseur']);
            // Plusieurs bons de reception coches dans la liste -> une facture unique.
            Route::post('achats/documents/regrouper-bons',                     [DocumentAchatController::class, 'regrouper_bons']);

            // ── OCR Invoice Import ──────────────────────────────────────
            Route::post('achats/ocr/parse',   [\App\Http\Controllers\Api\Achats\OcrInvoiceController::class, 'parse']);
            Route::post('achats/ocr/confirm', [\App\Http\Controllers\Api\Achats\OcrInvoiceController::class, 'confirm']);
        });

        // Pas de ->name() dans ce fichier : il est enregistré une fois par domaine
        // central et une fois pour les tenants, et `route:cache` refuse les doublons
        // (voir tests/Feature/RouteNamesTest.php).

        // ── Import API — agent de saisie des achats (factures fournisseurs\CLAUDE.md) ──
        // Jeton dédié requis avec l'ability "achats:import" (PurchaseImportRequest::authorize()).
        // Comptes de service des agents (rôle caissier) : jeton à ability dédiée, rôle inchangé.
        Route::middleware(['role:admin,manager,cashier', 'throttle:60,1'])->group(function () {
            Route::post('achats/import', [\App\Http\Controllers\Api\PurchaseImportController::class, 'store']);
            Route::get('achats/import/{externalId}', [\App\Http\Controllers\Api\PurchaseImportController::class, 'show'])
                ->where('externalId', '[A-Za-z0-9\-_]+');
            // Contrôle en lecture seule des documents d'achat O3 — ability "achats:audit" (PurchaseAuditController).
            Route::get('achats/audit', [\App\Http\Controllers\Api\PurchaseAuditController::class, 'index']);
        });

        // ── Import API — agent de facturation client (facturation clients\CLAUDE.md) ──
        // Jeton dédié requis avec l'ability "ventes:whatsapp-import" (WhatsAppOrderImportRequest::authorize()).
        Route::middleware(['role:admin,manager,cashier', 'throttle:60,1'])->group(function () {
            Route::post('ventes/whatsapp-import', [\App\Http\Controllers\Api\Ventes\WhatsAppOrderController::class, 'store']);
            Route::get('ventes/whatsapp-import/{externalId}', [\App\Http\Controllers\Api\Ventes\WhatsAppOrderController::class, 'show'])
                ->where('externalId', '[A-Za-z0-9\-_]+');
        });

        // ── Messagerie commandes — chat équipe (BL brouillon depuis un texte libre) ──
        Route::middleware(['permission:doc_DeliveryNote.create', 'throttle:60,1,messagerie'])->prefix('messagerie')->group(function () {
            Route::post('commandes',     [\App\Http\Controllers\Api\Messaging\OrderMessagingController::class, 'send']);
            Route::get('conversations',  [\App\Http\Controllers\Api\Messaging\OrderMessagingController::class, 'conversations']);
            Route::get('fil',            [\App\Http\Controllers\Api\Messaging\OrderMessagingController::class, 'thread']);
        });

        // ── Activité des agents IA (lecture seule : événements routés, agents, dossiers) ──
        Route::middleware(['agents', 'permission:settings.manage', 'throttle:60,1'])
            ->get('agents/activite', [\App\Http\Controllers\Api\Agents\AgentActivityController::class, 'index']);

        // Gestion directe d'un agent depuis sa carte (activer / désactiver, créer son compte), sans l'orchestrateur.
        Route::middleware(['agents', 'permission:settings.manage', 'throttle:30,1,agent-management'])->group(function () {
            $c = \App\Http\Controllers\Api\Agents\AgentManagementController::class;
            Route::put('agents/{agent}/etat', [$c, 'toggle'])->whereNumber('agent');
            Route::post('agents/{agent}/compte', [$c, 'createAccount'])->whereNumber('agent');
        });

        // Ordres donnés aux agents (ex. préparer un inventaire) : brouillon produit, rien n'est modifié.
        Route::middleware(['agents', 'permission:settings.manage', 'throttle:20,1,agent-orders'])->group(function () {
            Route::post('agents/ordres', [\App\Http\Controllers\Api\Agents\AgentOrderController::class, 'store']);
            Route::get('agents/ordres/{event}/fichier', [\App\Http\Controllers\Api\Agents\AgentOrderController::class, 'file'])
                ->whereNumber('event');
        });

        // Session administrateur ↔ orchestrateur des agents (règles, sans modèle de langage).
        Route::middleware(['agents', 'permission:settings.manage', 'throttle:30,1,orchestrateur'])->prefix('agents/orchestrateur')->group(function () {
            $c = \App\Http\Controllers\Api\Agents\OrchestratorController::class;
            Route::get('/',    [$c, 'index']);
            Route::post('/',   [$c, 'send']);
            Route::delete('/', [$c, 'clear']);
            Route::put('ia',   [$c, 'toggleAi']);
            Route::get('exports/{uuid}', [$c, 'export'])->where('uuid', '[0-9a-f\-]{36}');
            // Dépôt de photos / PDF : lus par l'IA (coûteux), donc limités plus strictement.
            Route::post('fichiers', [$c, 'upload'])->middleware('throttle:10,1,orchestrateur-fichiers');
        });

        // Aperçus de photos du chat : une requête par vignette, à l'ouverture de la page (un lot en compte des dizaines).
        // Ils ne partagent donc pas la limite du chat (30/min), sinon la page se remplit d'erreurs « Trop de requêtes ».
        Route::middleware(['agents', 'permission:settings.manage', 'throttle:600,1,orchestrateur-photos'])
            ->get('agents/orchestrateur/photos/{event}/{product}', [\App\Http\Controllers\Api\Agents\OrchestratorController::class, 'photo'])
            ->whereNumber(['event', 'product']);

        // Relances de paiement : contrôle des encaissements par l'agent Recouvrement, brouillons validés par un humain.
        Route::middleware(['permission:reminders.manage', 'throttle:30,1,relances'])->prefix('ventes/relances')->group(function () {
            $c = \App\Http\Controllers\Api\Ventes\PaymentReminderController::class;
            Route::get('/',                          [$c, 'index']);
            Route::post('controle',                  [$c, 'control']);
            Route::put('{reminder}',                 [$c, 'update'])->whereNumber('reminder');
            Route::post('{reminder}/valider',        [$c, 'validateReminder'])->whereNumber('reminder');
            Route::post('{reminder}/rejeter',        [$c, 'reject'])->whereNumber('reminder');
        });
    });

    // ── Stock write (admin, manager, warehouse) ───────────────────────────
    Route::group([], function () {
        Route::patch('warehouse-stocks/{warehouseHasStock}', [WarehouseStockController::class, 'update'])->middleware('permission:stock.manage');

        // Transfers
        Route::post('warehouse-transfers',                                            [WarehouseTransferController::class, 'store'])->middleware('permission:stock.transfer');
        Route::put('warehouse-transfers/{warehouseTransfer}',                         [WarehouseTransferController::class, 'update'])->middleware('permission:stock.transfer');
        Route::post('warehouse-transfers/{warehouseTransfer}/execute',                [WarehouseTransferController::class, 'execute'])->middleware('permission:stock.transfer');
        Route::post('warehouse-transfers/{warehouseTransfer}/cancel',                 [WarehouseTransferController::class, 'cancel'])->middleware('permission:stock.transfer');
        Route::delete('warehouse-transfers/{warehouseTransfer}',                      [WarehouseTransferController::class, 'destroy'])->middleware('permission:stock.transfer');

        // Stock operations (manual entry, exit, adjustment)
        Route::post('stock/entree',                                                   [StockOperationController::class, 'entree'])->middleware('permission:stock.manage');
        Route::post('stock/sortie',                                                   [StockOperationController::class, 'sortie'])->middleware('permission:stock.manage');
        Route::post('stock/ajustement',                                               [StockOperationController::class, 'ajustement'])->middleware('permission:stock.adjust');

        // Inventaire : feuilles préparées par l'agent Stocks, comptage, application des écarts (par un humain).
        Route::middleware(['permission:stock.adjust', 'throttle:30,1,inventaire'])->prefix('stock/inventaires')->group(function () {
            $c = \App\Http\Controllers\Api\Stock\InventoryController::class;
            Route::get('/',                         [$c, 'index']);
            Route::post('/',                        [$c, 'store']);
            Route::get('{event}',                   [$c, 'show'])->whereNumber('event');
            Route::post('{event}/appliquer',        [$c, 'apply'])->whereNumber('event');
            Route::get('{event}/fichier',           [$c, 'file'])->whereNumber('event');
        });

        Route::middleware('document.access')->group(function () {
            // Stock document workflow (StockEntry, StockExit, StockAdjustment, StockTransfer)
            Route::post('stock/documents/{document}/appliquer',                           [DocumentStockController::class, 'appliquer']);
            Route::post('stock/documents/{document}/annuler',                             [DocumentStockController::class, 'annuler']);
        });

        Route::post('stock-mouvements',                                               [StockMouvementController::class, 'store'])->middleware('permission:stock.manage');
    });

    // ── POS (gated on tenant feature flag) ─────────────────────────────────
    Route::middleware(['feature:pos', 'permission:pos.access'])->prefix('pos')->group(function () {
        // Terminals (admin/manager)
        Route::group([], function () {
            Route::get('terminals',              [PosTerminalController::class, 'index']);
            Route::post('terminals',             [PosTerminalController::class, 'store'])->middleware('permission:pos.manage_terminals');
            Route::get('terminals/{terminal}',   [PosTerminalController::class, 'show']);
            Route::put('terminals/{terminal}',   [PosTerminalController::class, 'update'])->middleware('permission:pos.manage_terminals');
            Route::delete('terminals/{terminal}',[PosTerminalController::class, 'destroy'])->middleware('permission:pos.manage_terminals');
        });

        // Sessions
        Route::get('sessions',                  [PosSessionController::class, 'index'])->middleware('permission:pos.supervise');
        Route::post('sessions/open',           [PosSessionController::class, 'open'])->middleware('permission:pos.open_session');
        Route::post('sessions/{session}/close', [PosSessionController::class, 'close'])->middleware('permission:pos.close_session');
        Route::post('sessions/{session}/force-close', [PosSessionController::class, 'forceClose'])->middleware('permission:pos.supervise');
        // La validation du comptage fait entrer l'argent de la caisse en
        // tresorerie : elle est reservee a un responsable, jamais au caissier
        // qui a compte.
        Route::post('sessions/{session}/valider', [PosSessionController::class, 'validate_session'])->middleware('permission:pos.supervise');
        Route::get('sessions/current',          [PosSessionController::class, 'current']);

        // Live session stats (sales by payment method, refreshed during the session)
        Route::get('sessions/{session}/live-stats', [PosSessionController::class, 'liveStats']);

        // Tickets
        Route::post('tickets',                 [PosTicketController::class, 'store']);
        Route::get('tickets',                  [PosTicketController::class, 'index']);
        Route::post('tickets/{ticket}/void',   [PosTicketController::class, 'void'])->middleware('permission:pos.void_ticket');
        Route::post('tickets/{document}/retour', [PosTicketController::class, 'retour'])->middleware('permission:pos.void_ticket');
        Route::get('tickets/{ticket}/print',   [PosTicketController::class, 'print']);
        Route::get('tickets/{ticket}/print-html', [PosTicketController::class, 'printHtml']);

        // Session closing report
        Route::get('sessions/{session}/report', [PosSessionController::class, 'closingReport']);

        // Daily consolidated POS report
        Route::get('report/daily',              [PosSessionController::class, 'dailyReport']);

        // Customers (search + quick-create from POS)
        Route::get('customers',                [PosCustomerController::class, 'index']);
        Route::post('customers',               [PosCustomerController::class, 'store']);

        // Products (optimized search)
        Route::get('products',                 [PosProductController::class, 'index']);
        Route::post('products/reprice',        [PosProductController::class, 'reprice']);
    });

    // ── Admin-only (users, settings, structures, incrementors, roles) ─────
    Route::middleware('role:admin')->group(function () {
        Route::get('users',              [UserController::class, 'index']);
        Route::post('users',             [UserController::class, 'store']);
        Route::get('users/{user}',       [UserController::class, 'show']);
        Route::put('users/{user}',       [UserController::class, 'update']);
        Route::delete('users/{user}',    [UserController::class, 'destroy']);
        Route::delete('users/{user}/two-factor', [UserController::class, 'disableTwoFactor']);

        // Suppression DÉFINITIVE d'un document (pas de corbeille) : admin seulement, stock contrepassé, règlements supprimés.
        Route::delete('documents/{documentHeader}/definitif', [DocumentHeaderController::class, 'forceDestroy']);
        // Idem pour un client / fournisseur : refusé tant que la fiche porte un historique.
        Route::delete('third-partners/{id}/definitif',        [ThirdPartnerController::class, 'forceDestroy']);

        Route::get('roles',              [RoleController::class, 'index']);
        Route::post('roles',             [RoleController::class, 'store']);
        Route::get('roles/{role}',       [RoleController::class, 'show']);
        Route::put('roles/{role}',       [RoleController::class, 'update']);
        Route::delete('roles/{role}',    [RoleController::class, 'destroy']);
        Route::get('permissions',                   [PermissionController::class, 'index']);
        Route::get('permissions/grouped',           [PermissionController::class, 'grouped']);
        Route::get('structures',                         [StructureIncrementorController::class, 'index']);
        Route::post('structures',                        [StructureIncrementorController::class, 'store']);
        Route::get('structures/{structureIncrementor}',             [StructureIncrementorController::class, 'show']);
        Route::put('structures/{structureIncrementor}',             [StructureIncrementorController::class, 'update']);
        Route::delete('structures/{structureIncrementor}',          [StructureIncrementorController::class, 'destroy']);

        Route::post('document-incrementors',                             [DocumentIncrementorController::class, 'store']);
        Route::get('document-incrementors/{document_incrementor}',       [DocumentIncrementorController::class, 'show']);
        Route::put('document-incrementors/{document_incrementor}',       [DocumentIncrementorController::class, 'update']);
        Route::delete('document-incrementors/{document_incrementor}',    [DocumentIncrementorController::class, 'destroy']);

        // Modeles de documents imprimes : chaque tenant regle sa facture,
        // son bon de livraison, etc. (cf. DocumentTemplateService).
        Route::get('document-templates',                     [DocumentTemplateController::class, 'index']);
        Route::put('document-templates/{type}',              [DocumentTemplateController::class, 'update']);
        Route::delete('document-templates/{type}',           [DocumentTemplateController::class, 'destroy']);
        Route::post('document-templates/{type}/preview',     [DocumentTemplateController::class, 'preview']);

        Route::post('settings',   [SettingController::class, 'upsert']);
        Route::delete('settings', [SettingController::class, 'destroy']);
        Route::post('settings/logo',          [SettingController::class, 'uploadLogo']);
        Route::delete('settings/logo',        [SettingController::class, 'deleteLogo']);
        Route::post('settings/test-email',    [SettingController::class, 'testEmail']);
        Route::post('settings/test-whatsapp', [SettingController::class, 'testWhatsapp']);
        Route::post('settings/reset-data',    [SettingController::class, 'resetTenantData']);

        Route::post('cache/flush', [SettingController::class, 'flushCache']);

        // Activity Log (audit trail)
        Route::get('activity-log',              [ActivityLogController::class, 'index']);
        Route::get('activity-log/{activity}',   [ActivityLogController::class, 'show']);
    });

    // ── Price resolver (all authenticated: POS + ecom internal consumers) ─
    // Product variants
    Route::get('products/{id}/variants',          [ProductVariantController::class, 'index']);
    Route::middleware('permission:products.update')->group(function () {
        Route::post('products/{id}/variants/sync',    [ProductVariantController::class, 'sync']);
        Route::delete('products/{id}/variants/{vid}', [ProductVariantController::class, 'destroy']);
    });

    Route::get('price-lists-resolve', [PriceListController::class, 'resolve']);

    // ── Price Lists / Tarifs (admin, manager) ────────────────────────────
    Route::middleware('permission:pricing.manage')->group(function () {
        Route::get('price-lists',                        [PriceListController::class, 'index']);
        Route::get('price-lists/{id}',                   [PriceListController::class, 'show']);
        Route::post('price-lists',                       [PriceListController::class, 'store']);
        Route::put('price-lists/{id}',                   [PriceListController::class, 'update']);
        Route::patch('price-lists/{id}',                 [PriceListController::class, 'update']);
        Route::delete('price-lists/{id}',                [PriceListController::class, 'destroy']);
        Route::post('price-lists/{id}/items',            [PriceListController::class, 'upsertItems']);
        Route::delete('price-lists/{id}/items/{itemId}', [PriceListController::class, 'destroyItem']);
    });

    // ── Marketing & Promotions (admin, manager) ──────────────────────────
    Route::group([], function () {
        Route::get('promotions',                   [PromotionController::class, 'index'])->middleware('permission:marketing.manage');
        Route::post('promotions',                  [PromotionController::class, 'store'])->middleware('permission:marketing.manage');
        Route::get('promotions/{promotion}',       [PromotionController::class, 'show'])->middleware('permission:marketing.manage');
        Route::put('promotions/{promotion}',       [PromotionController::class, 'update'])->middleware('permission:marketing.manage');
        Route::delete('promotions/{promotion}',    [PromotionController::class, 'destroy'])->middleware('permission:marketing.manage');

        Route::get('slides',                 [SlideController::class, 'index'])->middleware('permission:marketing.manage');
        Route::get('slides/{slide}',         [SlideController::class, 'show'])->middleware('permission:marketing.manage');
        Route::post('slides',                [SlideController::class, 'store'])->middleware('permission:marketing.manage');
        Route::put('slides/{slide}',         [SlideController::class, 'update'])->middleware('permission:marketing.manage');
        Route::patch('slides/{slide}',       [SlideController::class, 'update'])->middleware('permission:marketing.manage');
        Route::delete('slides/{slide}',      [SlideController::class, 'destroy'])->middleware('permission:marketing.manage');
        Route::post('slides/reorder',        [SlideController::class, 'reorder'])->middleware('permission:marketing.manage');

        // Variant Options
        Route::get('variant-options',                             [VariantOptionController::class, 'index'])->middleware('permission:products.update');
        Route::post('variant-options',                            [VariantOptionController::class, 'store'])->middleware('permission:products.update');
        Route::put('variant-options/{id}',                        [VariantOptionController::class, 'update'])->middleware('permission:products.update');
        Route::delete('variant-options/{id}',                     [VariantOptionController::class, 'destroy'])->middleware('permission:products.update');
        Route::post('variant-options/{id}/values',                [VariantOptionController::class, 'storeValue'])->middleware('permission:products.update');
        Route::put('variant-options/{id}/values/{valueId}',       [VariantOptionController::class, 'updateValue'])->middleware('permission:products.update');
        Route::delete('variant-options/{id}/values/{valueId}',    [VariantOptionController::class, 'destroyValue'])->middleware('permission:products.update');
    });
});

// ── eCom Config (public, no API key required) ─────────────────────────────
Route::get('ecom/config', EcomConfigController::class)->middleware('throttle:30,1');

// ── eCom Public API (API Key auth, no session) ────────────────────────────
// La boutique en ligne est un service rendu au client : elle s'arrête avec
// l'abonnement, comme le reste. Sans `tenant.active` ici, un compte impayé
// continuerait d'encaisser des commandes en ligne.
Route::prefix('ecom')->middleware(['ecom.key', 'throttle:60,1', 'tenant.active'])->group(function () {
    // Catalogue
    Route::get('products',           [EcomCatalogueController::class, 'products']);
    Route::get('products/{slug}',    [EcomCatalogueController::class, 'product']);
    Route::get('categories',         [EcomCatalogueController::class, 'categories']);
    Route::get('brands',             [EcomCatalogueController::class, 'brands']);

    // Promotions
    Route::get('promotions',         [EcomPromotionController::class, 'index']);
    Route::get('promotions/{slug}',  [EcomPromotionController::class, 'show']);

    // Slides / Banners
    Route::get('slides',             [EcomSlideController::class, 'index']);

    // Orders
    Route::post('orders',            [EcomOrderController::class, 'store']);
    Route::get('customers/lookup',   [EcomOrderController::class, 'lookupCustomer']);

    // Chat « commande rapide » : code reçu sur le téléphone de la fiche client,
    // puis commande en texte libre -> BL brouillon (EcomChatController).
    // Préfixe de throttle propre à chaque route : sans lui, le compteur est
    // partagé par IP avec toute la boutique.
    Route::prefix('chat')->group(function () {
        Route::post('code',     [\App\Http\Controllers\Api\Ecom\EcomChatController::class, 'requestCode'])->middleware('throttle:5,10,chat-code');
        Route::post('verify',   [\App\Http\Controllers\Api\Ecom\EcomChatController::class, 'verify'])->middleware('throttle:10,10,chat-verify');
        Route::post('messages', [\App\Http\Controllers\Api\Ecom\EcomChatController::class, 'send'])->middleware('throttle:10,1,chat-send');
        Route::get('messages',  [\App\Http\Controllers\Api\Ecom\EcomChatController::class, 'history']);
        Route::post('logout',   [\App\Http\Controllers\Api\Ecom\EcomChatController::class, 'logout']);
    });
});

// ── Messagerie commandes : WhatsApp / SMS reçus sur un numéro Twilio ──────
// Pas de jeton possible côté Twilio : l'authenticité repose sur la signature
// X-Twilio-Signature (VerifyTwilioSignature). Le BL créé reste un brouillon.
Route::post('webhooks/twilio/inbound', \App\Http\Controllers\Api\Messaging\TwilioInboundController::class)
    ->middleware(['twilio.signature', 'throttle:120,1,twilio', 'tenant.active']);

// Même chose via Infobip (fournisseur au choix : whatsapp.provider). Infobip ne
// signe pas ces renvois : l'adresse porte un secret propre au tenant.
Route::post('webhooks/infobip/inbound/{secret}', \App\Http\Controllers\Api\Messaging\InfobipInboundController::class)
    ->where('secret', '[A-Za-z0-9]{32,64}')
    ->middleware(['throttle:120,1,infobip', 'tenant.active']);

// ── Formule et capacités du tenant ────────────────────────────────────────
// Étaient publiques : n'importe qui pouvait lire la formule d'un client en
// appelant l'URL sans jeton.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/package-info',              [PackageInfoController::class, 'getPackageInfo']);
    Route::get('/feature/{feature}/enabled', [PackageInfoController::class, 'isFeatureEnabled']);
});

// ── Abonnement ────────────────────────────────────────────────────────────
// Volontairement hors du filtre `tenant.active` (voir sa liste ALWAYS_ALLOWED) :
// un compte échu doit pouvoir consulter son état et choisir une formule, sinon
// il n'a aucun moyen de régulariser.
Route::middleware('auth:sanctum')->prefix('subscription')->group(function () {
    Route::get('/',        [SubscriptionController::class, 'show']);
    // L'état de l'abonnement est affiché à tous ; la facturation est à l'administrateur.
    Route::middleware('role:admin')->group(function () {
        Route::post('request', [SubscriptionController::class, 'requestPlan']);
        Route::get('invoices',             [SubscriptionController::class, 'invoices']);
        Route::get('invoices/{invoice}/pdf', [SubscriptionController::class, 'invoicePdf']);
    });
});
