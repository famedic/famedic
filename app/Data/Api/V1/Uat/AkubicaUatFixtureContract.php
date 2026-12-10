<?php

namespace App\Data\Api\V1\Uat;

final class AkubicaUatFixtureContract
{
    public const NAMESPACE = 'akubica-uat-v1';

    public const DEDICATED_NAMESPACE = 'akubica-uat-batch2-a4-v1';

    /** Namespace for independent Batch 2 fixture runs; never reuse the A4/B10-B15 namespace. */
    public const INDEPENDENT_NAMESPACE = 'akubica-uat-batch2-independent-v1';

    public const ISOLATED_NAMESPACE = 'akubica-uat-batch2-a4-isolated-v1';

    public const BRAYAN_EXTERNAL_NAMESPACE = 'akubica-qa-brayan-external-v1';

    public const A4_NAMESPACES = [
        self::DEDICATED_NAMESPACE,
        self::ISOLATED_NAMESPACE,
    ];

    public const ALLOWED_NAMESPACES = [
        self::NAMESPACE,
        self::DEDICATED_NAMESPACE,
        self::INDEPENDENT_NAMESPACE,
        self::ISOLATED_NAMESPACE,
    ];

    public const FIXTURE_VERSION = 1;

    public const STORAGE_DISK = 'local';

    public const STORAGE_PREFIX = self::NAMESPACE.'/';

    public const STATUS_PREPARING = 'preparing';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_RESETTING = 'resetting';

    public const STATUS_FAILED = 'failed';

    public const ALLOWED_STATUSES = [
        self::STATUS_PREPARING,
        self::STATUS_ACTIVE,
        self::STATUS_RESETTING,
        self::STATUS_FAILED,
    ];

    public const STORAGE_DOCUMENTS = [
        'results/result-ready.pdf',
        'results/foreign-order.pdf',
        'invoices/invoice-ready.pdf',
        'invoices/invoice-ready.xml',
        'invoices/foreign-order.pdf',
        'invoices/foreign-order.xml',
        'tax/fiscal-certificate.pdf',
    ];

    public static function isAllowedNamespace(string $namespace): bool
    {
        return in_array($namespace, self::ALLOWED_NAMESPACES, true);
    }

    public static function isA4Namespace(string $namespace): bool
    {
        return in_array($namespace, self::A4_NAMESPACES, true);
    }

    public static function storagePrefix(string $namespace = self::NAMESPACE): string
    {
        if (! self::isAllowedNamespace($namespace) && $namespace !== self::BRAYAN_EXTERNAL_NAMESPACE) {
            throw new \InvalidArgumentException('Unsupported UAT namespace.');
        }

        return $namespace.'/';
    }

    public static function storagePath(string $relativeDocument, string $namespace = self::NAMESPACE): string
    {
        return self::storagePrefix($namespace).$relativeDocument;
    }
}
