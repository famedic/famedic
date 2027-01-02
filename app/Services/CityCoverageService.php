<?php

namespace App\Services;

use App\Enums\LaboratoryBrand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CityCoverageService
{
    public const COOKIE_NAME = 'famedic_city';
    public const COORDS_COOKIE_NAME = 'famedic_coords';

    /**
     * Canonical covered zones matching laboratory_stores.state values.
     */
    private const CITY_DEFINITIONS = [
        'cdmx' => [
            'slug' => 'cdmx',
            'name' => 'Ciudad de México',
            'displayName' => 'Ciudad de México (CDMX)',
            'shortName' => 'CDMX',
            'state' => 'CIUDAD DE MEXICO',
            'stateCode' => 'DF',
            'mapKey' => 'cdmx',
            'lat' => 19.4326,
            'lng' => -99.1332,
            'defaultBrands' => ['olab', 'azteca', 'jenner'],
            'fallbackBranch' => 'Roma Norte',
        ],
        'edomex' => [
            'slug' => 'edomex',
            'name' => 'Estado de México',
            'displayName' => 'Estado de México',
            'shortName' => 'Edo. de México',
            'state' => 'ESTADO DE MEXICO',
            'stateCode' => 'EM',
            'mapKey' => 'cdmx',
            'lat' => 19.4969,
            'lng' => -99.2397,
            'defaultBrands' => ['olab', 'azteca', 'jenner'],
            'fallbackBranch' => 'Satélite',
        ],
        'monterrey' => [
            'slug' => 'monterrey',
            'name' => 'Monterrey, Nuevo León',
            'displayName' => 'Monterrey, Nuevo León',
            'shortName' => 'Monterrey',
            'state' => 'NUEVO LEON',
            'stateCode' => 'NL',
            'mapKey' => 'monterrey',
            'lat' => 25.6866,
            'lng' => -100.3161,
            'defaultBrands' => ['swisslab'],
            'fallbackBranch' => 'San Pedro Garza García',
        ],
        'chihuahua' => [
            'slug' => 'chihuahua',
            'name' => 'Chihuahua',
            'displayName' => 'Chihuahua',
            'shortName' => 'Chihuahua',
            'state' => 'CHIHUAHUA',
            'stateCode' => 'CH',
            'mapKey' => 'chihuahua',
            'lat' => 28.6330,
            'lng' => -106.0691,
            'defaultBrands' => ['liacsa'],
            'fallbackBranch' => 'Zona Centro',
        ],
        'queretaro' => [
            'slug' => 'queretaro',
            'name' => 'Querétaro',
            'displayName' => 'Querétaro',
            'shortName' => 'Querétaro',
            'state' => 'QUERETARO',
            'stateCode' => 'QT',
            'mapKey' => 'queretaro',
            'lat' => 20.5888,
            'lng' => -100.3899,
            'defaultBrands' => ['olab'],
            'fallbackBranch' => 'Juriquilla',
        ],
    ];

    public const BRAND_META = [
        'olab' => ['value' => 'olab', 'label' => 'Olab', 'fullName' => 'Olab Diagnósticos', 'color' => '#2A9BD8'],
        'azteca' => ['value' => 'azteca', 'label' => 'Azteca', 'fullName' => 'Laboratorios Azteca', 'color' => '#1F1B4D'],
        'jenner' => ['value' => 'jenner', 'label' => 'Jenner', 'fullName' => 'Laboratorios Jenner', 'color' => '#15803D'],
        'swisslab' => ['value' => 'swisslab', 'label' => 'Swiss Lab', 'fullName' => 'Swiss Lab', 'color' => '#0284C7'],
        'liacsa' => ['value' => 'liacsa', 'label' => 'LIACSA', 'fullName' => 'LIACSA', 'color' => '#6D28D9'],
    ];

    public static function brandMetaMap(): array
    {
        $out = [];
        foreach (self::BRAND_META as $key => $meta) {
            $enum = LaboratoryBrand::tryFrom($key);
            $out[$key] = [
                ...$meta,
                'logoUrl' => $enum ? $enum->logoUrl() : null,
            ];
        }
        return $out;
    }

    private ?array $cachedCities = null;
    private ?array $cachedStoresByStateBrand = null;

    public static function normalizeState(?string $state): string
    {
        return Str::upper(Str::ascii(trim((string) $state)));
    }

    public static function formatBranchName(string $raw): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($raw));
        if ($clean === '') {
            return '';
        }
        $lowerWords = ['de', 'del', 'la', 'las', 'los', 'el', 'en', 'y', 'a', 'con'];
        $parts = explode(' ', mb_strtolower($clean, 'UTF-8'));
        foreach ($parts as $idx => $word) {
            if ($idx > 0 && in_array($word, $lowerWords, true)) {
                $parts[$idx] = $word;
            } else {
                $parts[$idx] = mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($word, 1, null, 'UTF-8');
            }
        }
        return implode(' ', $parts);
    }

    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1.0, sqrt($a)));
    }

    private function loadStoresByStateBrand(): array
    {
        if ($this->cachedStoresByStateBrand !== null) {
            return $this->cachedStoresByStateBrand;
        }

        $grouped = [];
        if (Schema::hasTable('laboratory_stores')) {
            $rows = DB::table('laboratory_stores')
                ->where('is_active', 1)
                ->whereNull('deleted_at')
                ->select(['state', 'brand', 'name', 'latitude', 'longitude'])
                ->orderBy('name')
                ->get();

            foreach ($rows as $row) {
                $st = self::normalizeState($row->state ?? '');
                $br = strtolower(trim((string) ($row->brand ?? '')));
                if ($st === '' || $br === '') {
                    continue;
                }
                $lat = is_numeric($row->latitude) && (float) $row->latitude !== 0.0 ? (float) $row->latitude : null;
                $lng = is_numeric($row->longitude) && (float) $row->longitude !== 0.0 ? (float) $row->longitude : null;
                $grouped[$st][$br][] = [
                    'name' => self::formatBranchName((string) $row->name),
                    'lat' => $lat,
                    'lng' => $lng,
                ];
            }
        }

        return $this->cachedStoresByStateBrand = $grouped;
    }

    public function nearestBranchForBrand(string $citySlug, string $brand, ?float $userLat = null, ?float $userLng = null): string
    {
        $def = self::CITY_DEFINITIONS[$citySlug] ?? null;
        if (! $def) {
            return '';
        }

        $grouped = $this->loadStoresByStateBrand();
        $stores = $grouped[$def['state']][strtolower(trim($brand))] ?? [];
        if (empty($stores)) {
            return $def['fallbackBranch'];
        }

        $refLat = ($userLat !== null && $userLng !== null) ? $userLat : (float) $def['lat'];
        $refLng = ($userLat !== null && $userLng !== null) ? $userLng : (float) $def['lng'];

        $bestName = null;
        $bestDist = PHP_FLOAT_MAX;

        foreach ($stores as $store) {
            if ($store['lat'] !== null && $store['lng'] !== null) {
                $d = self::haversineKm($refLat, $refLng, $store['lat'], $store['lng']);
                if ($d < $bestDist) {
                    $bestDist = $d;
                    $bestName = $store['name'];
                }
            }
        }

        return $bestName ?: ($stores[0]['name'] ?: $def['fallbackBranch']);
    }

    public function resolveCoords(Request $request): array
    {
        $qLat = $request->query('lat');
        $qLng = $request->query('lng');
        if (is_numeric($qLat) && is_numeric($qLng)) {
            $lat = (float) $qLat;
            $lng = (float) $qLng;
            if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                return ['lat' => $lat, 'lng' => $lng];
            }
        }

        $cookie = $request->cookie(self::COORDS_COOKIE_NAME);
        if (is_string($cookie) && str_contains($cookie, ',')) {
            [$cLat, $cLng] = array_pad(explode(',', $cookie, 2), 2, null);
            if (is_numeric($cLat) && is_numeric($cLng)) {
                $lat = (float) $cLat;
                $lng = (float) $cLng;
                if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                    return ['lat' => $lat, 'lng' => $lng];
                }
            }
        }

        return ['lat' => null, 'lng' => null];
    }

    public function getCities(): array
    {
        if ($this->cachedCities !== null) {
            return $this->cachedCities;
        }

        $grouped = $this->loadStoresByStateBrand();
        $storeCounts = [];
        $brandStoreCounts = [];

        foreach ($grouped as $st => $brandsMap) {
            foreach ($brandsMap as $br => $stores) {
                $cnt = count($stores);
                $storeCounts[$st] = ($storeCounts[$st] ?? 0) + $cnt;
                $brandStoreCounts[$st][$br] = $cnt;
            }
        }

        $cities = [];
        foreach (self::CITY_DEFINITIONS as $slug => $def) {
            $st = $def['state'];
            $byBrand = $brandStoreCounts[$st] ?? [];
            if (empty($byBrand)) {
                foreach ($def['defaultBrands'] as $b) {
                    $byBrand[$b] = 0;
                }
            }
            arsort($byBrand);
            $brands = array_keys($byBrand);
            $metaMap = self::brandMetaMap();
            $brandLabels = array_map(
                fn (string $b) => $metaMap[$b]['label'] ?? ucfirst($b),
                $brands
            );
            $brandDetails = array_map(fn (string $b) => [
                'value' => $b,
                'label' => $metaMap[$b]['label'] ?? ucfirst($b),
                'fullName' => $metaMap[$b]['fullName'] ?? ucfirst($b),
                'color' => $metaMap[$b]['color'] ?? '#2A9BD8',
                'logoUrl' => $metaMap[$b]['logoUrl'] ?? null,
                'storeCount' => $byBrand[$b] ?? 0,
            ], $brands);

            $sampleBranches = [];
            $storesByBrand = [];
            foreach ($brands as $b) {
                $sampleBranches[$b] = $this->nearestBranchForBrand($slug, $b);
                $storesByBrand[$b] = $grouped[$st][$b] ?? [];
            }

            $cities[] = [
                'slug' => $slug,
                'name' => $def['name'],
                'displayName' => $def['displayName'],
                'shortName' => $def['shortName'],
                'state' => $st,
                'stateCode' => $def['stateCode'],
                'mapKey' => $def['mapKey'],
                'lat' => $def['lat'],
                'lng' => $def['lng'],
                'storeCount' => $storeCounts[$st] ?? 0,
                'brands' => $brands,
                'brandLabels' => $brandLabels,
                'brandDetails' => $brandDetails,
                'brandStoreCounts' => $byBrand,
                'sampleBranches' => $sampleBranches,
                'storesByBrand' => $storesByBrand,
                'fallbackBranch' => $def['fallbackBranch'],
            ];
        }

        return $this->cachedCities = $cities;
    }

    public function findCity(?string $slugOrAlias): ?array
    {
        if (! $slugOrAlias) {
            return null;
        }

        $needle = Str::slug($slugOrAlias);
        $aliases = [
            'ciudad-de-mexico' => 'cdmx',
            'df' => 'cdmx',
            'mexico-city' => 'cdmx',
            'estado-de-mexico' => 'edomex',
            'edo-de-mexico' => 'edomex',
            'em' => 'edomex',
            'nuevo-leon' => 'monterrey',
            'nl' => 'monterrey',
            'mty' => 'monterrey',
            'ch' => 'chihuahua',
            'qt' => 'queretaro',
            'qro' => 'queretaro',
        ];

        $resolved = $aliases[$needle] ?? $needle;

        foreach ($this->getCities() as $city) {
            if ($city['slug'] === $resolved) {
                return $city;
            }
        }

        return null;
    }

    public function citySlugFromStateCode(?string $stateCode): ?string
    {
        if (! $stateCode) {
            return null;
        }
        $code = strtoupper(trim($stateCode));
        foreach (self::CITY_DEFINITIONS as $slug => $def) {
            if ($def['stateCode'] === $code || $def['state'] === $code) {
                return $slug;
            }
        }

        return null;
    }

    public function stateCodeForCity(string $slug): ?string
    {
        return self::CITY_DEFINITIONS[$slug]['stateCode'] ?? null;
    }

    public function resolveSelectedCitySlug(Request $request): ?string
    {
        $queryCity = $request->query('ciudad');
        if (is_string($queryCity) && $queryCity !== '') {
            if (in_array(strtolower($queryCity), ['todas', 'todos', 'all', 'mexico', 'none'], true)) {
                return null;
            }
            $matched = $this->findCity($queryCity);
            if ($matched) {
                return $matched['slug'];
            }
        }

        // Usuario con sesión: su ciudad preferida (users.preferred_city) manda sobre la cookie.
        $user = $request->user();
        if ($user && ! empty($user->preferred_city)) {
            $preferred = $this->findCity($user->preferred_city);
            if ($preferred) {
                return $preferred['slug'];
            }
        }

        $cookieVal = $request->cookie(self::COOKIE_NAME);
        if (is_string($cookieVal) && $cookieVal !== '') {
            if ($cookieVal === 'none') {
                return null;
            }
            $matched = $this->findCity($cookieVal);
            if ($matched) {
                return $matched['slug'];
            }
        }

        return null;
    }

    public function getNearestCities(?float $lat = null, ?float $lng = null, int $limit = 2): array
    {
        $cities = $this->getCities();
        if ($lat === null || $lng === null) {
            // Default to Querétaro and CDMX for central Mexico fallback
            $preferred = ['queretaro', 'cdmx', 'monterrey'];
            usort($cities, function ($a, $b) use ($preferred) {
                $ia = array_search($a['slug'], $preferred, true);
                $ib = array_search($b['slug'], $preferred, true);
                return ($ia === false ? 99 : $ia) <=> ($ib === false ? 99 : $ib);
            });

            return array_slice($cities, 0, $limit);
        }

        usort($cities, function ($a, $b) use ($lat, $lng) {
            return $this->haversineKm($lat, $lng, $a['lat'], $a['lng'])
                <=> $this->haversineKm($lat, $lng, $b['lat'], $b['lng']);
        });

        return array_slice($cities, 0, $limit);
    }

    

    public function getSharedPayload(Request $request): array
    {
        $selectedSlug = $this->resolveSelectedCitySlug($request);

        return [
            'selectedCity' => $selectedSlug,
            'cities' => $this->getCities(),
            'brands' => self::brandMetaMap(),
            'cookieName' => self::COOKIE_NAME,
        ];
    }
}
