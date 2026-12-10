<?php

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;

return [
    'namespace' => AkubicaUatFixtureContract::NAMESPACE,
    'fixture_version' => AkubicaUatFixtureContract::FIXTURE_VERSION,
    'allowed_environments' => ['testing', 'staging'],
    'operator_id' => (int) env('AKUBICA_UAT_OPERATOR_ID', 0),
    'access_ttl_minutes' => (int) env('AKUBICA_UAT_ACCESS_TTL_MINUTES', 30),
    'ttl_days' => 14,
    'audit_retention_days' => 30,
    'storage' => [
        'disk' => AkubicaUatFixtureContract::STORAGE_DISK,
        'prefix' => AkubicaUatFixtureContract::STORAGE_PREFIX,
    ],
    // Optional release metadata file written by the deploy process; never use
    // the runner checkout HEAD as the deployed SHA source.
    'release_metadata_path' => env('AKUBICA_UAT_RELEASE_METADATA_PATH'),
    // Operator-controlled candidate authorization record.
    'candidate_metadata_path' => env('AKUBICA_UAT_AUTHORIZED_CANDIDATE_PATH'),
    'phone_custody' => [
        // Operator-controlled expected identity. Never derive this from the checkout HEAD.
        'expected_release' => env('AKUBICA_UAT_PHONE_CUSTODY_EXPECTED_RELEASE'),
        'expected_sha' => env('AKUBICA_UAT_PHONE_CUSTODY_EXPECTED_SHA'),
        'release_metadata_path' => env('AKUBICA_UAT_PHONE_CUSTODY_RELEASE_METADATA_PATH', env('AKUBICA_UAT_RELEASE_METADATA_PATH')),
        // Secret value supplied only by QA/Forge; never commit or print it.
        'temporary_phone' => env('AKUBICA_UAT_PHONE_CUSTODY_TEMPORARY_PHONE'),
    ],
    'identities' => [
        'primary' => [
            'email' => env('AKUBICA_UAT_PRIMARY_EMAIL'),
            'phone' => env('AKUBICA_UAT_PRIMARY_PHONE'),
            'country' => env('AKUBICA_UAT_PRIMARY_PHONE_COUNTRY', 'MX'),
        ],
        'foreign' => [
            'email' => env('AKUBICA_UAT_FOREIGN_EMAIL'),
            'phone' => env('AKUBICA_UAT_FOREIGN_PHONE'),
            'country' => env('AKUBICA_UAT_FOREIGN_PHONE_COUNTRY', 'MX'),
        ],
        'disposable' => [
            'email' => env('AKUBICA_UAT_DISPOSABLE_EMAIL'),
            'phone' => env('AKUBICA_UAT_DISPOSABLE_PHONE'),
            'country' => env('AKUBICA_UAT_DISPOSABLE_PHONE_COUNTRY', 'MX'),
        ],
        'membership_none' => ['email' => env('AKUBICA_UAT_MEMBERSHIP_NONE_EMAIL'), 'phone' => env('AKUBICA_UAT_MEMBERSHIP_NONE_PHONE'), 'country' => env('AKUBICA_UAT_MEMBERSHIP_NONE_PHONE_COUNTRY', 'MX')],
        'membership_regular' => ['email' => env('AKUBICA_UAT_MEMBERSHIP_REGULAR_EMAIL'), 'phone' => env('AKUBICA_UAT_MEMBERSHIP_REGULAR_PHONE'), 'country' => env('AKUBICA_UAT_MEMBERSHIP_REGULAR_PHONE_COUNTRY', 'MX')],
        'membership_institutional' => ['email' => env('AKUBICA_UAT_MEMBERSHIP_INSTITUTIONAL_EMAIL'), 'phone' => env('AKUBICA_UAT_MEMBERSHIP_INSTITUTIONAL_PHONE'), 'country' => env('AKUBICA_UAT_MEMBERSHIP_INSTITUTIONAL_PHONE_COUNTRY', 'MX')],
        'membership_expired' => ['email' => env('AKUBICA_UAT_MEMBERSHIP_EXPIRED_EMAIL'), 'phone' => env('AKUBICA_UAT_MEMBERSHIP_EXPIRED_PHONE'), 'country' => env('AKUBICA_UAT_MEMBERSHIP_EXPIRED_PHONE_COUNTRY', 'MX')],
    ],
    // Private identity set for the independent Batch 2 namespace. It never
    // falls back to the legacy identity set.
    'independent_identities' => [
        'primary' => ['email' => env('AKUBICA_UAT_INDEPENDENT_PRIMARY_EMAIL'), 'phone' => env('AKUBICA_UAT_INDEPENDENT_PRIMARY_PHONE'), 'country' => env('AKUBICA_UAT_INDEPENDENT_PRIMARY_PHONE_COUNTRY', 'MX')],
        'foreign' => ['email' => env('AKUBICA_UAT_INDEPENDENT_FOREIGN_EMAIL'), 'phone' => env('AKUBICA_UAT_INDEPENDENT_FOREIGN_PHONE'), 'country' => env('AKUBICA_UAT_INDEPENDENT_FOREIGN_PHONE_COUNTRY', 'MX')],
        'disposable' => ['email' => env('AKUBICA_UAT_INDEPENDENT_DISPOSABLE_EMAIL'), 'phone' => env('AKUBICA_UAT_INDEPENDENT_DISPOSABLE_PHONE'), 'country' => env('AKUBICA_UAT_INDEPENDENT_DISPOSABLE_PHONE_COUNTRY', 'MX')],
        'membership_none' => ['email' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_NONE_EMAIL'), 'phone' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_NONE_PHONE'), 'country' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_NONE_PHONE_COUNTRY', 'MX')],
        'membership_regular' => ['email' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_REGULAR_EMAIL'), 'phone' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_REGULAR_PHONE'), 'country' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_REGULAR_PHONE_COUNTRY', 'MX')],
        'membership_institutional' => ['email' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_INSTITUTIONAL_EMAIL'), 'phone' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_INSTITUTIONAL_PHONE'), 'country' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_INSTITUTIONAL_PHONE_COUNTRY', 'MX')],
        'membership_expired' => ['email' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_EXPIRED_EMAIL'), 'phone' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_EXPIRED_PHONE'), 'country' => env('AKUBICA_UAT_INDEPENDENT_MEMBERSHIP_EXPIRED_PHONE_COUNTRY', 'MX')],
    ],
    // Private identity set for the isolated A4 namespace. It never falls
    // back to the general or independent identity sets.
    'isolated_identities' => [
        'primary' => ['email' => env('AKUBICA_UAT_ISOLATED_PRIMARY_EMAIL'), 'phone' => env('AKUBICA_UAT_ISOLATED_PRIMARY_PHONE'), 'country' => env('AKUBICA_UAT_ISOLATED_PRIMARY_PHONE_COUNTRY', 'MX')],
        'foreign' => ['email' => env('AKUBICA_UAT_ISOLATED_FOREIGN_EMAIL'), 'phone' => env('AKUBICA_UAT_ISOLATED_FOREIGN_PHONE'), 'country' => env('AKUBICA_UAT_ISOLATED_FOREIGN_PHONE_COUNTRY', 'MX')],
        'disposable' => ['email' => env('AKUBICA_UAT_ISOLATED_DISPOSABLE_EMAIL'), 'phone' => env('AKUBICA_UAT_ISOLATED_DISPOSABLE_PHONE'), 'country' => env('AKUBICA_UAT_ISOLATED_DISPOSABLE_PHONE_COUNTRY', 'MX')],
        'membership_none' => ['email' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_NONE_EMAIL'), 'phone' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_NONE_PHONE'), 'country' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_NONE_PHONE_COUNTRY', 'MX')],
        'membership_regular' => ['email' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_REGULAR_EMAIL'), 'phone' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_REGULAR_PHONE'), 'country' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_REGULAR_PHONE_COUNTRY', 'MX')],
        'membership_institutional' => ['email' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_INSTITUTIONAL_EMAIL'), 'phone' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_INSTITUTIONAL_PHONE'), 'country' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_INSTITUTIONAL_PHONE_COUNTRY', 'MX')],
        'membership_expired' => ['email' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_EXPIRED_EMAIL'), 'phone' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_EXPIRED_PHONE'), 'country' => env('AKUBICA_UAT_ISOLATED_MEMBERSHIP_EXPIRED_PHONE_COUNTRY', 'MX')],
    ],
    // Single synthetic identity for the external Brayan integration fixture.
    'brayan_external_identity' => [
        'email' => env('AKUBICA_UAT_BRAYAN_EXTERNAL_EMAIL'),
        'phone' => env('AKUBICA_UAT_BRAYAN_EXTERNAL_PHONE'),
        'country' => env('AKUBICA_UAT_BRAYAN_EXTERNAL_PHONE_COUNTRY', 'MX'),
    ],
];
