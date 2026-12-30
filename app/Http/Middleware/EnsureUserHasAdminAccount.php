<?php

namespace App\Http\Middleware;

use App\Services\CouponAuthorizationInboxService;
use App\Services\LaboratoryPreparation\Admin\LaboratoryPreparationMonitorAccess;
use App\Support\Blog\BlogAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasAdminAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()->administrator) {
            abort(404);
        }

        $administrator = $request->user()->administrator;

        // Cuentas sólo-blog (p. ej. rol Escritor): acceso exclusivo a /admin/blog.
        $isBlogOnlyAdministrator = BlogAccess::isBlogOnlyAdministrator($administrator);
        if ($isBlogOnlyAdministrator && ! str_starts_with((string) Route::currentRouteName(), 'admin.blog.')) {
            if (Route::currentRouteName() === 'admin.admin') {
                return redirect()->route('admin.blog.articles.index');
            }

            abort(403);
        }

        $canViewPreparationMonitor = app(LaboratoryPreparationMonitorAccess::class)->allows($request->user());
        $isAuthorizer = $administrator->hasRole('autorizador');
        $pendingAuthorizationsCount = 0;

        if ($isAuthorizer) {
            $pendingAuthorizationsCount = app(CouponAuthorizationInboxService::class)
                ->actionableCountFor($request->user());
        }

        $personalNavItem = $request->user()->administrator->hasPermissionTo('administrators.manage') ? [
            'label' => 'Personal y permisos',
            'icon' => 'UsersIcon',
            'items' => [
                [
                    'label' => 'Administradores',
                    'url' => route('admin.administrators.index'),
                    'current' => Route::currentRouteName() === 'admin.administrators.index' ||
                        Route::currentRouteName() === 'admin.administrators.create' ||
                        Route::currentRouteName() === 'admin.administrators.edit',
                ],
                [
                    'label' => 'Roles y permisos',
                    'url' => route('admin.roles.index'),
                    'current' => Route::currentRouteName() === 'admin.roles.index' ||
                        Route::currentRouteName() === 'admin.roles.create' ||
                        Route::currentRouteName() === 'admin.roles.edit',
                ],
            ],
        ] : null;

        $operationItems = array_values(array_filter([
            [
                'label' => 'Laboratorios',
                'icon' => 'BeakerIcon',
                'items' => array_values(array_filter([
                    $request->user()->administrator->hasPermissionTo('laboratory-purchases.manage') ? [
                        'label' => 'Pedidos',
                        'url' => route('admin.laboratory-purchases.index'),
                        'current' => Route::currentRouteName() === 'admin.laboratory-purchases.index' ||
                            Route::currentRouteName() === 'admin.laboratory-purchases.chart' ||
                            Route::currentRouteName() === 'admin.laboratory-purchases.show',
                    ] : null,
                    $canViewPreparationMonitor ? [
                        'label' => 'Indicaciones IA',
                        'url' => route('admin.laboratory-preparation.monitor.index'),
                        'current' => str_starts_with((string) Route::currentRouteName(), 'admin.laboratory-preparation.monitor'),
                    ] : null,
                    $request->user()->administrator->laboratoryConcierge ? [
                        'label' => 'Citas',
                        'url' => route('admin.laboratory-appointments.index'),
                        'current' => Route::currentRouteName() === 'admin.laboratory-appointments.index' ||
                            Route::currentRouteName() === 'admin.laboratory-appointments.show',
                    ] : null,
                    $request->user()->administrator->laboratoryConcierge ? [
                        'label' => 'Métricas de citas',
                        'url' => route('admin.laboratory-appointments.metrics'),
                        'current' => Route::currentRouteName() === 'admin.laboratory-appointments.metrics',
                    ] : null,
                    $request->user()->administrator->hasPermissionTo('laboratory-purchases.manage.vendor-payments') ? [
                        'label' => 'Pagos a GDA',
                        'url' => route('admin.laboratory-purchases.vendor-payments.index'),
                        'current' => Route::currentRouteName() === 'admin.laboratory-purchases.vendor-payments.index' ||
                            Route::currentRouteName() === 'admin.laboratory-purchases.vendor-payments.create' ||
                            Route::currentRouteName() === 'admin.laboratory-purchases.vendor-payments.show' ||
                            Route::currentRouteName() === 'admin.laboratory-purchases.vendor-payments.edit',
                    ] : null,
                    app(\App\Services\LaboratoryBilling\LaboratoryBillingAccess::class)->allows($request->user()) ? [
                        'label' => 'Facturación',
                        'url' => route('admin.laboratory-billing.dashboard'),
                        'current' => str_starts_with((string) Route::currentRouteName(), 'admin.laboratory-billing.'),
                        'badge' => 'NEW',
                        'badge_variant' => 'new',
                    ] : null,
                ])),
            ],
            [
                'label' => 'Farmacia',
                'icon' => 'BuildingStorefrontIcon',
                'items' => array_values(array_filter([
                    $request->user()->administrator->hasPermissionTo('online-pharmacy-purchases.manage') ? [
                        'label' => 'Pedidos',
                        'url' => route('admin.online-pharmacy-purchases.index'),
                        'current' => Route::currentRouteName() === 'admin.online-pharmacy-purchases.index' ||
                            Route::currentRouteName() === 'admin.online-pharmacy-purchases.show',
                    ] : null,
                    $request->user()->administrator->hasPermissionTo('online-pharmacy-purchases.manage.vendor-payments') ? [
                        'label' => 'Pagos a Vitau',
                        'url' => route('admin.online-pharmacy-purchases.vendor-payments.index'),
                        'current' => Route::currentRouteName() === 'admin.online-pharmacy-purchases.vendor-payments.index' ||
                            Route::currentRouteName() === 'admin.online-pharmacy-purchases.vendor-payments.create' ||
                            Route::currentRouteName() === 'admin.online-pharmacy-purchases.vendor-payments.show' ||
                            Route::currentRouteName() === 'admin.online-pharmacy-purchases.vendor-payments.edit',
                    ] : null,
                ])),
            ],
            $request->user()->administrator->hasPermissionTo('medical-attention-subscriptions.manage') ? [
                'label' => 'Membresías',
                'url' => route('admin.medical-attention-subscriptions.index'),
                'icon' => 'HeartIcon',
                'current' => Route::currentRouteName() === 'admin.medical-attention-subscriptions.index' ||
                    Route::currentRouteName() === 'admin.medical-attention-subscriptions.show',
            ] : null,
            $this->adminHasPermission($administrator, 'marketing-campaigns.manage') ? [
                'label' => 'Campañas y enlaces',
                'url' => route('admin.marketing-campaigns.index'),
                'icon' => 'MegaphoneIcon',
                'current' => str_starts_with((string) Route::currentRouteName(), 'admin.marketing-campaigns.'),
            ] : null,
            $request->user()->administrator->hasPermissionTo('customers.manage') ? [
                'label' => 'Clientes',
                'icon' => 'UserGroupIcon',
                'items' => [
                    [
                        'label' => 'Todos los clientes',
                        'url' => route('admin.customers.index'),
                        'current' => in_array(Route::currentRouteName(), [
                            'admin.customers.index',
                            'admin.customers.show',
                        ], true),
                    ],
                    [
                        'label' => 'Referenciados',
                        'url' => route('admin.customers.referrals'),
                        'current' => Route::currentRouteName() === 'admin.customers.referrals',
                    ],
                ],
            ] : null,
            ($request->user()->administrator->hasPermissionTo('coupons.manage') || $isAuthorizer) ? [
                'label' => 'Créditos',
                'icon' => 'BanknotesIcon',
                'disabled' => (bool) config('famedic.admin_coupons_navigation_disabled', false),
                'items' => [
                    [
                        'label' => 'Beneficiarios',
                        'url' => route('admin.coupons.beneficiaries.index'),
                        'current' => Route::currentRouteName() === 'admin.coupons.beneficiaries.index'
                            || Route::currentRouteName() === 'admin.coupons.beneficiaries.export',
                    ],
                    [
                        'label' => 'Códigos promocionales',
                        'url' => route('admin.coupons.promo-codes.index'),
                        'current' => str_starts_with((string) Route::currentRouteName(), 'admin.coupons.promo-codes.'),
                    ],
                    ...($isAuthorizer ? [[
                        'label' => $pendingAuthorizationsCount > 0
                            ? "Pendientes de autorización ({$pendingAuthorizationsCount})"
                            : 'Pendientes de autorización',
                        'url' => route('admin.coupons.authorizations.index'),
                        'current' => str_starts_with((string) Route::currentRouteName(), 'admin.coupons.authorizations.'),
                    ]] : []),
                    [
                        'label' => 'Créditos',
                        'url' => route('admin.coupons.index'),
                        'current' => Route::currentRouteName() === 'admin.coupons.index'
                            || Route::currentRouteName() === 'admin.coupons.create'
                            || Route::currentRouteName() === 'admin.coupons.edit'
                            || Route::currentRouteName() === 'admin.coupons.show'
                            || Route::currentRouteName() === 'admin.coupons.assign'
                            || Route::currentRouteName() === 'admin.coupons.import',
                    ],
                    [
                        'label' => 'Crear crédito',
                        'url' => route('admin.coupons.create'),
                        'current' => Route::currentRouteName() === 'admin.coupons.create',
                    ],
                    [
                        'label' => 'Configuración',
                        'url' => route('admin.coupons.settings'),
                        'current' => Route::currentRouteName() === 'admin.coupons.settings'
                            && $request->query('tab') !== 'concepts',
                    ],
                    [
                        'label' => 'Conceptos',
                        'url' => route('admin.coupons.settings', ['tab' => 'concepts']),
                        'current' => Route::currentRouteName() === 'admin.coupons.settings'
                            && $request->query('tab') === 'concepts',
                    ],
                    [
                        'label' => 'Historial',
                        'url' => route('admin.coupons.logs'),
                        'current' => Route::currentRouteName() === 'admin.coupons.logs',
                    ],
                ],
            ] : null,
        ]));

        // Quitar grupos vacíos (sin items y sin url).
        $operationItems = array_values(array_filter(
            $operationItems,
            fn (array $item) => ! empty($item['url']) || ! empty($item['items'])
        ));

        $blogRoute = (string) Route::currentRouteName();
        $blogRouteIs = fn (string ...$prefixes): bool => collect($prefixes)
            ->contains(fn (string $prefix) => $prefix === $blogRoute || str_starts_with($blogRoute, $prefix));
        $blogManageAll = BlogAccess::canManageAll($request->user());
        $blogPendingComments = $blogManageAll && str_starts_with($blogRoute, 'admin.blog.')
            ? \App\Models\BlogComment::query()->where('status', \App\Models\BlogComment::STATUS_PENDING)->count()
            : 0;

        // Educación en Salud: navegación agrupada (Resumen, Contenido, Home / Banners, Comunidad y Boletín, Analítica).
        $blogNavItem = BlogAccess::canAccess($request->user()) ? [
            'label' => 'Educación en Salud',
            'icon' => 'NewspaperIcon',
            'items' => array_values(array_filter([
                [
                    'label' => 'Resumen',
                    'url' => route('admin.blog.dashboard'),
                    'current' => $blogRoute === 'admin.blog.dashboard',
                ],
                [
                    'label' => 'Contenido',
                    'url' => route('admin.blog.articles.index'),
                    'current' => $blogRouteIs('admin.blog.articles.', 'admin.blog.categories.', 'admin.blog.authors.', 'admin.blog.profile'),
                ],
                $blogManageAll ? [
                    'label' => 'Home / Banners',
                    'url' => route('admin.blog.home.edit'),
                    'current' => $blogRouteIs('admin.blog.home.'),
                ] : null,
                $blogManageAll ? array_filter([
                    'label' => 'Comunidad y Boletín',
                    'url' => route('admin.blog.comments.index'),
                    'current' => $blogRouteIs('admin.blog.comments.', 'admin.blog.subscribers.', 'admin.blog.newsletter-emails.'),
                    'badge' => $blogPendingComments > 0 ? (string) $blogPendingComments : null,
                    'badge_variant' => $blogPendingComments > 0 ? 'warning' : null,
                ], fn ($value) => $value !== null) : null,
                $blogManageAll ? [
                    'label' => 'Analítica',
                    'url' => route('admin.blog.analytics.index'),
                    'current' => $blogRouteIs('admin.blog.analytics.', 'admin.blog.search-analytics.'),
                ] : null,
            ])),
        ] : null;

        // Educación en Salud vive en su propia sección CONTENIDO (ver $sections).

        $currentRoute = (string) Route::currentRouteName();
        $workspaceActive = str_starts_with($currentRoute, 'admin.workspace.')
            || str_starts_with($currentRoute, 'admin.intelligence.')
            || str_starts_with($currentRoute, 'admin.customer-intelligence.')
            || $currentRoute === 'admin.customers.dormant'
            || str_starts_with($currentRoute, 'admin.activecampaign.')
            || str_starts_with($currentRoute, 'admin.integrations.')
            || str_starts_with($currentRoute, 'admin.automation')
            || str_starts_with($currentRoute, 'admin.clinical-interpreter.')
            || str_starts_with($currentRoute, 'admin.monitoring-ai.')
            || str_starts_with($currentRoute, 'admin.marketing-campaigns.');

        $canOpenWorkspace = $this->adminHasPermission($administrator, 'customers.manage')
            || $this->adminHasPermission($administrator, 'marketing-campaigns.manage')
            || $this->adminHasPermission($administrator, 'activecampaign.manage')
            || $this->adminHasPermission($administrator, 'automation.manage')
            || $this->adminHasPermission($administrator, 'clinical-interpreter.manage')
            || $this->adminHasPermission($administrator, 'monitoring-ai.manage')
            || $this->adminHasPermission($administrator, 'administrators.manage')
            || $this->adminHasPermission($administrator, 'logs-general.manage')
            || $this->adminHasPermission($administrator, 'view_config_monitor');
        $canViewOdessaReconciliation = $this->adminHasPermission($administrator, 'odessa-reconciliation.view')
            || $this->adminHasPermission($administrator, 'odessa-reconciliation.manage')
            || $this->adminHasPermission($administrator, 'odessa-reconciliation.review')
            || $request->user()->administrator->roles()->where('roles.id', 1)->exists();
        $canViewOdessaPreEnrollments = $this->adminHasPermission($administrator, 'odessa-pre-enrollments.view')
            || $this->adminHasPermission($administrator, 'odessa-pre-enrollments.manage')
            || $request->user()->administrator->roles()->where('roles.id', 1)->exists();

        $workspaceNavItem = $canOpenWorkspace ? [
            'label' => 'Workspace',
            'icon' => 'CpuChipIcon',
            'emoji' => '🧠',
            'badge' => 'BETA',
            'badge_variant' => 'beta',
            'url' => route('admin.workspace.index'),
            'current' => $workspaceActive,
        ] : null;

        $legalDocumentationNavItem = $request->user()->administrator->hasPermissionTo('documentation.manage') ? [
            'label' => 'Documentación legal',
            'url' => route('admin.documentation'),
            'icon' => 'BookOpenIcon',
            'current' => Route::currentRouteName() === 'admin.documentation',
        ] : null;

        $simulatorsNavItem = $request->user()->administrator->hasPermissionTo('simulators.manage') ? [
            'label' => 'Simuladores',
            'icon' => 'PlayCircleIcon',
            'items' => [
                [
                    'label' => 'Todos los simuladores',
                    'url' => route('admin.simulators.index'),
                    'icon' => 'Squares2X2Icon',
                    'current' => Route::currentRouteName() === 'admin.simulators.index',
                ],
                [
                    'label' => 'Simulador OTP',
                    'url' => route('admin.simulators.otp'),
                    'icon' => 'ShieldCheckIcon',
                    'current' => str_starts_with((string) Route::currentRouteName(), 'admin.simulators.otp'),
                ],
                [
                    'label' => 'Simulador de correos',
                    'url' => route('admin.simulators.emails'),
                    'icon' => 'EnvelopeIcon',
                    'current' => str_starts_with((string) Route::currentRouteName(), 'admin.simulators.emails'),
                ],
                [
                    'label' => 'Simulador GDA',
                    'url' => route('admin.simulators.gda'),
                    'icon' => 'BellAlertIcon',
                    'current' => str_starts_with((string) Route::currentRouteName(), 'admin.simulators.gda'),
                ],
            ],
        ] : null;

        $monitoringTopItems = array_values(array_filter([
            $request->user()->administrator->hasPermissionTo('logs-general.manage') ? [
                'label' => 'Logs generales',
                'url' => route('admin.logs-general.manage'),
                'current' => Route::currentRouteName() === 'admin.logs-general.manage',
            ] : null,
            $request->user()->administrator->hasPermissionTo('logs-general.manage') ? [
                'label' => 'Jobs fallidos',
                'url' => route('admin.failed-jobs.index'),
                'current' => Route::currentRouteName() === 'admin.failed-jobs.index',
            ] : null,
            ($this->adminHasPermission($administrator, 'activecampaign.manage')
                || $this->adminHasPermission($administrator, 'logs-general.manage')) ? [
                'label' => 'Jobs ActiveCampaign',
                'url' => route('admin.activecampaign-jobs.index'),
                'current' => Route::currentRouteName() === 'admin.activecampaign-jobs.index',
            ] : null,
            $this->adminHasPermission($administrator, 'activecampaign.manage') ? [
                'label' => 'Monitor ActiveCampaign',
                'url' => route('admin.active-campaign-monitor.index'),
                'current' => str_starts_with((string) Route::currentRouteName(), 'admin.active-campaign-monitor'),
            ] : null,
            $request->user()->administrator->hasPermissionTo('laboratory-notifications.monitor') ? [
                'label' => 'Monitor de notificaciones',
                'url' => route('admin.laboratory-notifications-monitor.index'),
                'current' => Route::currentRouteName() === 'admin.laboratory-notifications-monitor.index'
                    || Route::currentRouteName() === 'admin.laboratory-notifications-monitor.show',
            ] : null,
            $request->user()->administrator->hasPermissionTo('view_config_monitor') ? [
                'label' => 'Config Monitor',
                'url' => route('admin.config-monitor.index'),
                'current' => str_starts_with((string) Route::currentRouteName(), 'admin.config-monitor'),
            ] : null,
            $request->user()->administrator->hasPermissionTo('efevoo-tokens.manage') ? [
                'label' => 'Tokens Efevoo',
                'url' => route('admin.efevoo-tokens.index'),
                'current' => Route::currentRouteName() === 'admin.efevoo-tokens.index'
                    || Route::currentRouteName() === 'admin.efevoo-tokens.show',
            ] : null,
            $request->user()->administrator->hasPermissionTo('tax-profiles.manage') ? [
                'label' => 'Perfiles fiscales',
                'url' => route('admin.tax-profiles.index'),
                'current' => Route::currentRouteName() === 'admin.tax-profiles.index'
                    || Route::currentRouteName() === 'admin.tax-profiles.show',
            ] : null,
            $request->user()->administrator->hasPermissionTo('payment-attempts.manage') ? [
                'label' => 'Intentos de pago',
                'url' => route('admin.payment-attempts.index'),
                'current' => Route::currentRouteName() === 'admin.payment-attempts.index'
                    || Route::currentRouteName() === 'admin.payment-attempts.show',
            ] : null,
            ($this->adminHasPermission($administrator, 'efevoo-audit.manage')
                || $this->adminHasPermission($administrator, 'payment-attempts.manage')
                || $this->adminHasPermission($administrator, 'efevoo-tokens.manage')) ? [
                'label' => 'Auditoría cobros Efevoo',
                'url' => route('admin.efevoo-audit.index'),
                'current' => Route::currentRouteName() === 'admin.efevoo-audit.index'
                    || Route::currentRouteName() === 'admin.efevoo-audit.show',
            ] : null,
        ]));

        $monitoringSidebarItems = array_values(array_filter([
            $request->user()->administrator->hasPermissionTo('users.manage') ? [
                'label' => 'Usuarios',
                'url' => route('admin.users.index'),
                'current' => Route::currentRouteName() === 'admin.users.index'
                    || Route::currentRouteName() === 'admin.users.show',
            ] : null,
            $request->user()->administrator->hasPermissionTo('view carts') ? [
                'label' => 'Carritos',
                'url' => route('admin.carts.index'),
                'current' => Route::currentRouteName() === 'admin.carts.index'
                    || Route::currentRouteName() === 'admin.carts.show',
            ] : null,
            $this->adminHasPermission($administrator, 'laboratory-notifications.monitor') ? [
                'label' => 'Shadow QA resultados',
                'url' => route('admin.laboratory-results.shadow-qa'),
                'current' => Route::currentRouteName() === 'admin.laboratory-results.shadow-qa',
            ] : null,
        ]));

        $adminMembershipsNavItem = ($request->user()->administrator->roles()->where('roles.id', 1)->exists() || $canViewOdessaReconciliation || $canViewOdessaPreEnrollments) ? [
            'label' => 'Admin Membresías',
            'icon' => 'IdentificationIcon',
            'items' => [
                [
                    'label' => 'Murguía — dashboard',
                    'url' => route('admin.murguia-dashboard.index'),
                    'current' => Route::currentRouteName() === 'admin.murguia-dashboard.index',
                ],
                [
                    'label' => 'Murguía — reportes',
                    'url' => route('admin.murguia-reports.index'),
                    'current' => str_starts_with((string) Route::currentRouteName(), 'admin.murguia-reports'),
                ],
                [
                    'label' => 'Murguía — conciliación',
                    'url' => route('admin.murguia-reconciliation.index'),
                    'current' => str_starts_with((string) Route::currentRouteName(), 'admin.murguia-reconciliation'),
                ],
                [
                    'label' => 'Murguía — monitor',
                    'url' => route('admin.murguia-monitor.index'),
                    'current' => in_array(Route::currentRouteName(), [
                        'admin.murguia-monitor.index',
                        'admin.murguia-monitor.show',
                        'admin.murguia.upload',
                        'admin.murguia.logs',
                    ], true),
                ],
                ...($canViewOdessaReconciliation ? [[
                    'label' => 'ODESSA — conciliación',
                    'url' => route('admin.odessa.reconciliations.index'),
                    'current' => str_starts_with((string) Route::currentRouteName(), 'admin.odessa.reconciliation.')
                        || str_starts_with((string) Route::currentRouteName(), 'admin.odessa.reconciliations.'),
                ]] : []),
                ...($canViewOdessaPreEnrollments ? [[
                    'label' => 'ODESSA — preafiliaciones',
                    'url' => route('admin.odessa.pre-enrollments.index'),
                    'current' => str_starts_with((string) Route::currentRouteName(), 'admin.odessa.pre-enrollments.'),
                ]] : []),
            ],
        ] : null;

        $adminItems = array_values(array_filter([
            $monitoringSidebarItems !== [] ? [
                'label' => 'Monitoreo',
                'icon' => 'ClipboardDocumentListIcon',
                'items' => $monitoringSidebarItems,
            ] : null,
        ]));

        $adminItems = array_values(array_filter(
            $adminItems,
            fn (array $item) => ! empty($item['url']) || ! empty($item['items'])
        ));

        $integrationsItems = array_values(array_filter([
            $this->adminHasPermission($administrator, 'activecampaign.manage') ? [
                'label' => 'ActiveCampaign',
                'url' => route('admin.integrations.activecampaign'),
                'icon' => 'SignalIcon',
                'current' => str_starts_with($currentRoute, 'admin.integrations.activecampaign'),
            ] : null,
            $this->adminHasPermission($administrator, 'automation.manage') ? [
                'label' => 'Automation Platform',
                'url' => route('admin.automation'),
                'icon' => 'BoltIcon',
                'current' => str_starts_with($currentRoute, 'admin.automation'),
            ] : null,
        ]));

        $laboratoryTopItems = array_values(array_filter([
            $request->user()->administrator->hasPermissionTo('laboratory-tests.manage') ? [
                'label' => 'Catálogo de estudios',
                'url' => route('admin.laboratory-tests.index'),
                'icon' => 'ClipboardDocumentListIcon',
                'current' => Route::currentRouteName() === 'admin.laboratory-tests.index' ||
                    Route::currentRouteName() === 'admin.laboratory-tests.create' ||
                    Route::currentRouteName() === 'admin.laboratory-tests.edit',
            ] : null,
            $this->adminHasPermission($administrator, 'laboratory-stores.manage') ? [
                'label' => 'Sucursales',
                'url' => route('admin.laboratory-stores.index'),
                'icon' => 'BuildingStorefrontIcon',
                'current' => str_starts_with((string) Route::currentRouteName(), 'admin.laboratory-stores.'),
            ] : null,
            $request->user()->administrator->hasPermissionTo('laboratory-purchases.manage') ? [
                'label' => 'Errores GDA',
                'url' => route('admin.laboratory-gda-failure-logs.index'),
                'icon' => 'ExclamationTriangleIcon',
                'current' => str_starts_with((string) Route::currentRouteName(), 'admin.laboratory-gda-failure-logs.'),
            ] : null,
        ]));

        $sections = array_values(array_filter([
            [
                'type' => 'section',
                'label' => null,
                'items' => [[
                    'label' => 'Resumen',
                    'url' => route('admin.admin'),
                    'icon' => 'PresentationChartLineIcon',
                    'current' => Route::currentRouteName() === 'admin.admin',
                ]],
            ],
            $operationItems !== [] ? [
                'type' => 'section',
                'label' => 'OPERACIÓN',
                'items' => $operationItems,
            ] : null,
            $blogNavItem ? [
                'type' => 'section',
                'label' => 'CONTENIDO',
                'items' => [$blogNavItem],
            ] : null,
            $adminItems !== [] ? [
                'type' => 'section',
                'label' => 'ADMINISTRACIÓN',
                'items' => $adminItems,
            ] : null,
        ]));

        if ($isBlogOnlyAdministrator) {
            $sections = $blogNavItem ? [[
                'type' => 'section',
                'label' => 'CONTENIDO',
                'items' => [$blogNavItem],
            ]] : [];
            $workspaceNavItem = null;
            $integrationsItems = [];
            $laboratoryTopItems = [];
            $simulatorsNavItem = null;
            $personalNavItem = null;
            $legalDocumentationNavItem = null;
            $monitoringTopItems = [];
        }

        Inertia::share([
            'couponAuthorizerNav' => [
                'is_authorizer' => $isAuthorizer,
                'pending_actionable_count' => $pendingAuthorizationsCount,
                'inbox_url' => $isAuthorizer ? route('admin.coupons.authorizations.index') : null,
            ],
            'adminTopNavigation' => [
                'integrations' => array_values(array_filter([
                    $workspaceNavItem,
                    ...$integrationsItems,
                ])),
                'laboratory' => $laboratoryTopItems,
                'simulators' => $simulatorsNavItem,
                'personal' => $personalNavItem,
                'configuration' => array_values(array_filter([
                    $legalDocumentationNavItem,
                    $this->adminHasPermission($administrator, 'payment-gateways.manage') ? [
                        'label' => 'Configuración de pasarelas',
                        'url' => route('admin.payment-gateways.index'),
                        'icon' => 'CreditCardIcon',
                        'current' => in_array(Route::currentRouteName(), ['admin.payment-gateways.index', 'admin.payment-gateways.update'], true),
                    ] : null,
                    $this->adminHasPermission($administrator, 'payment-gateways.manage') ? [
                        'label' => 'Pruebas EfevooPay',
                        'url' => route('admin.payment-gateways.test'),
                        'icon' => 'CreditCardIcon',
                        'current' => str_starts_with((string) Route::currentRouteName(), 'admin.payment-gateways.test'),
                    ] : null,
                    $this->adminHasPermission($administrator, 'activecampaign.manage') ? [
                        'label' => 'Configuración ActiveCampaign',
                        'url' => route('admin.activecampaign.settings'),
                        'icon' => 'SignalIcon',
                        'current' => Route::currentRouteName() === 'admin.activecampaign.settings',
                    ] : null,
                ])),
                'memberships' => $adminMembershipsNavItem,
                'monitoring' => $monitoringTopItems,
                'notifications' => array_values(array_filter([
                    $this->adminHasPermission($administrator, 'activecampaign.manage') ? [
                        'label' => 'Centro ActiveCampaign',
                        'url' => route('admin.activecampaign.notifications'),
                        'icon' => 'SignalIcon',
                        'current' => Route::currentRouteName() === 'admin.activecampaign.notifications',
                    ] : null,
                    $isAuthorizer ? [
                        'label' => $pendingAuthorizationsCount > 0
                            ? "Autorizaciones ({$pendingAuthorizationsCount})"
                            : 'Autorizaciones',
                        'url' => route('admin.coupons.authorizations.index'),
                        'icon' => 'BanknotesIcon',
                        'current' => str_starts_with((string) Route::currentRouteName(), 'admin.coupons.authorizations.'),
                    ] : null,
                ])),
            ],
            'adminNavigation' => $sections,
            'adminUserNavigation' => [
                [
                    'label' => 'Regresar a Famedic',
                    'url' => route('home'),
                    'icon' => 'ArrowLeftEndOnRectangleIcon',
                    'current' => false,
                ],
            ],
        ]);

        return $next($request);
    }

    private function adminHasPermission(mixed $administrator, string $permission): bool
    {
        try {
            return $administrator->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
