<?php

namespace App\Controllers;

use Config\Database;

class MapsController extends BaseController
{
    private string $dataDir = APPPATH . 'Data/wilayah/';

    public function index(): string
    {
        $q             = trim((string) ($this->request->getGet('q') ?? ''));
        $categoryGroup = strtoupper(trim((string) ($this->request->getGet('category_group') ?? '')));
        if (! in_array($categoryGroup, ['YAYASAN', 'SEKOLAH', 'KOMUNITAS', 'MASJID'], true)) {
            $categoryGroup = '';
        }
        $affiliation = strtoupper(trim((string) ($this->request->getGet('affiliation') ?? '')));
        if (! in_array($affiliation, ['INTERNAL', 'INTERNAL_CABANG', 'INTERNAL_MITRA', 'EXTERNAL'], true)) {
            $affiliation = '';
        }
        $province = trim((string) ($this->request->getGet('province') ?? ''));
        $regionId = (int) ($this->request->getGet('region_id') ?? 0);
        $status   = strtoupper(trim((string) ($this->request->getGet('status') ?? '')));
        if (! in_array($status, ['ACTIVE', 'INACTIVE', 'DRAFT', 'SUSPENDED'], true)) {
            $status = '';
        }

        $allowed        = $this->auth->accessibleUnitIds('maps.read');
        $allowedRegions = $this->auth->accessibleRegionIds('maps.read');
        $db             = Database::connect();
        $hasChanTbl     = $db->tableExists('channels');
        $chanSelect     = $hasChanTbl ? ', ch.name AS channel_name' : '';
        $builder        = $db->table('mpz_units u')
            ->select("u.id, u.name, u.region_id, u.affiliation_type, u.internal_type, u.partnership_status, u.address, u.province, u.city, u.regency, u.district, u.subdistrict, u.postal_code, u.pic_name, u.phone, u.latitude, u.longitude, c.code AS category_code, c.name AS category_name, c.entity_group, rg.name AS region_name{$chanSelect}")
            ->join('mpz_categories c', 'c.id = u.category_id')
            ->join('regions rg', 'rg.id = u.region_id', 'left');
        if ($hasChanTbl) {
            $builder->join('channels ch', 'ch.id = u.channel_id', 'left');
        }
        $builder->where('u.deleted_at', null);

        if ($allowed !== null) {
            $builder->whereIn('u.id', $allowed ?: [0]);
        }

        if ($regionId > 0) {
            $builder->where('u.region_id', $regionId);
        }

        if ($q !== '') {
            $builder->groupStart()
                ->like('u.name', $q)
                ->orLike('u.address', $q)
                ->orLike('u.province', $q)
                ->orLike('u.city', $q)
                ->orLike('u.district', $q)
                ->orLike('u.subdistrict', $q)
                ->orLike('u.pic_name', $q)
                ->groupEnd();
        }
        if ($province !== '') {
            $builder->where('u.province', $province);
        }
        if ($status !== '') {
            $builder->where('u.partnership_status', $status);
        }

        $rows = $builder->orderBy('u.name', 'ASC')->get()->getResultArray();

        $provincesData = $this->readJson('provinces.json');
        $regenciesData = $this->readJson('regencies.json');
        $centroids     = $this->readJson('centroids.json');

        $markers        = [];
        $unmapped       = [];
        $byGroup        = ['YAYASAN' => 0, 'SEKOLAH' => 0, 'KOMUNITAS' => 0, 'MASJID' => 0];
        $byVariant      = [
            'SEKOLAH_INTERNAL_CABANG' => 0,
            'SEKOLAH_INTERNAL_MITRA'  => 0,
            'SEKOLAH_INTERNAL'        => 0,
            'SEKOLAH_EXTERNAL'        => 0,
            'MASJID_INTERNAL_CABANG'  => 0,
            'MASJID_INTERNAL_MITRA'   => 0,
            'MASJID_INTERNAL'         => 0,
            'MASJID_EXTERNAL'         => 0,
            'YAYASAN_EXTERNAL'        => 0,
            'KOMUNITAS_EXTERNAL'      => 0,
            'INACTIVE'                => 0,
        ];
        $activeCount    = 0;
        $coordSeenCount = [];

        foreach ($rows as $row) {
            $meta  = mpz_primary_category_meta((string) ($row['category_code'] ?? ''), (string) ($row['entity_group'] ?? ''));
            $group = $meta['group'];
            if ($categoryGroup !== '' && $group !== $categoryGroup) {
                continue;
            }

            $affType      = strtoupper(trim((string) ($row['affiliation_type'] ?? '')));
            $internalType = strtoupper(trim((string) ($row['internal_type'] ?? '')));
            if ($affiliation === 'INTERNAL' && $affType !== 'INTERNAL') {
                continue;
            }
            if ($affiliation === 'INTERNAL_CABANG' && ($affType !== 'INTERNAL' || $internalType !== 'CABANG')) {
                continue;
            }
            if ($affiliation === 'INTERNAL_MITRA' && ($affType !== 'INTERNAL' || $internalType !== 'MITRA')) {
                continue;
            }
            if ($affiliation === 'EXTERNAL' && $affType !== 'EXTERNAL') {
                continue;
            }

            if (isset($byGroup[$group])) {
                $byGroup[$group]++;
            }
            $isActive = strtoupper((string) ($row['partnership_status'] ?? 'ACTIVE')) === 'ACTIVE';
            if ($isActive) {
                $activeCount++;
            }

            $markerStyle = $this->resolveMarkerStyle($group, $affType, $internalType, $isActive);
            if (isset($byVariant[$markerStyle['key']])) {
                $byVariant[$markerStyle['key']]++;
            }

            $resolved = $this->resolveCoordinates($row, $provincesData, $regenciesData, $centroids);
            $locText  = mpz_format_location($row);

            $baseItem = [
                'id'               => (int) $row['id'],
                'name'             => (string) $row['name'],
                'category'         => (string) ($row['category_name'] ?? $meta['label']),
                'category_code'    => (string) ($row['category_code'] ?? $group),
                'group'            => $group,
                'affiliation_type' => $affType,
                'internal_type'    => $internalType,
                'affiliation'      => mpz_affiliation_label($affType, $internalType),
                'region_name'      => (string) ($row['region_name'] ?? ''),
                'channel_name'     => (string) ($row['channel_name'] ?? ''),
                'marker_key'       => $markerStyle['key'],
                'pin_color'        => $markerStyle['pin_color'],
                'badge_color'      => $markerStyle['badge_color'],
                'glyph'            => $markerStyle['glyph'],
                'glyph_color'      => $markerStyle['glyph_color'],
                'is_external'      => $markerStyle['is_external'],
                'aff_pill_class'   => $markerStyle['aff_pill_class'],
                'status'           => (string) ($row['partnership_status'] ?? 'ACTIVE'),
                'is_active'        => $isActive,
                'address'          => (string) ($row['address'] ?? ''),
                'location'         => $locText,
                'pic_name'         => (string) ($row['pic_name'] ?? ''),
                'phone'            => (string) ($row['phone'] ?? ''),
                'detail_url'       => site_url('mpz/' . (int) $row['id']),
                'edit_url'         => site_url('mpz/' . (int) $row['id'] . '/edit'),
            ];

            if ($resolved === null) {
                $unmapped[] = $baseItem;
                continue;
            }

            $lat       = $resolved['lat'];
            $lng       = $resolved['lng'];
            $precision = $resolved['precision'];

            // Gentle deterministic spiral offset when multiple fallback markers share the exact same city/province point.
            if ($precision !== 'exact') {
                $key = sprintf('%.5f,%.5f', $lat, $lng);
                $idx = $coordSeenCount[$key] ?? 0;
                $coordSeenCount[$key] = $idx + 1;
                if ($idx > 0) {
                    $angle  = $idx * 2.399963229728653;
                    $radius = 0.008 * sqrt($idx);
                    $lat    = round($lat + $radius * sin($angle), 5);
                    $lng    = round($lng + $radius * cos($angle), 5);
                }
            }

            $markers[] = $baseItem + [
                'lat'       => $lat,
                'lng'       => $lng,
                'precision' => $precision,
            ];
        }

        $provinceGeo = null;
        if ($province !== '') {
            $selectedProvCode = $this->resolveProvinceCode($province, $provincesData);
            $provinceGeo      = $this->findProvinceGeoJson($selectedProvCode, $province);
        }

        $regionQuery = $db->table('regions')->where('status', 'ACTIVE')->orderBy('name', 'ASC');
        if ($allowedRegions !== null) {
            $regionQuery->whereIn('id', $allowedRegions ?: [0]);
        }
        $regions = $regionQuery->get()->getResultArray();

        return $this->renderView('maps/index', [
            'pageTitle'   => 'Maps Sebaran MPZ',
            'activeMenu'  => 'maps',
            'markers'     => $markers,
            'unmapped'    => $unmapped,
            'regions'     => $regions,
            'provinces'   => mpz_indonesian_provinces(),
            'provinceGeo' => $provinceGeo,
            'stats'       => [
                'total'      => count($markers) + count($unmapped),
                'mapped'     => count($markers),
                'unmapped'   => count($unmapped),
                'active'     => $activeCount,
                'by_group'   => $byGroup,
                'by_variant' => $byVariant,
            ],
            'filters'    => [
                'q'              => $q,
                'category_group' => $categoryGroup,
                'affiliation'    => $affiliation,
                'region_id'      => $regionId,
                'province'       => $province,
                'status'         => $status,
            ],
            'canManage'  => $this->auth->hasPermission('mpz.manage'),
        ]);
    }

    /**
     * Resolve pin color, WCAG-safe badge color, inner glyph (C/M/E/I/–), and ring flag.
     *
     * @return array{key: string, pin_color: string, badge_color: string, glyph: string, glyph_color: string, is_external: bool, aff_pill_class: string}
     */
    private function resolveMarkerStyle(string $group, string $affType, string $internalType, bool $isActive): array
    {
        if (! $isActive) {
            return [
                'key'            => 'INACTIVE',
                'pin_color'      => '#64748b',
                'badge_color'    => '#475569',
                'glyph'          => '–',
                'glyph_color'    => '#475569',
                'is_external'    => $affType === 'EXTERNAL',
                'aff_pill_class' => 'bg-slate-200 text-slate-800',
            ];
        }

        $isExternal = $affType === 'EXTERNAL' || in_array($group, ['YAYASAN', 'KOMUNITAS'], true);

        if ($group === 'SEKOLAH') {
            if ($isExternal) {
                return [
                    'key'            => 'SEKOLAH_EXTERNAL',
                    'pin_color'      => '#4f46e5',
                    'badge_color'    => '#4338ca',
                    'glyph'          => 'E',
                    'glyph_color'    => '#4338ca',
                    'is_external'    => true,
                    'aff_pill_class' => 'bg-indigo-100 text-indigo-900 ring-1 ring-orange-400/70',
                ];
            }
            if ($internalType === 'CABANG') {
                return [
                    'key'            => 'SEKOLAH_INTERNAL_CABANG',
                    'pin_color'      => '#1e40af',
                    'badge_color'    => '#1e40af',
                    'glyph'          => 'C',
                    'glyph_color'    => '#1e40af',
                    'is_external'    => false,
                    'aff_pill_class' => 'bg-blue-100 text-blue-900',
                ];
            }
            if ($internalType === 'MITRA') {
                return [
                    'key'            => 'SEKOLAH_INTERNAL_MITRA',
                    'pin_color'      => '#0ea5e9',
                    'badge_color'    => '#0369a1',
                    'glyph'          => 'M',
                    'glyph_color'    => '#0369a1',
                    'is_external'    => false,
                    'aff_pill_class' => 'bg-sky-100 text-sky-900',
                ];
            }

            return [
                'key'            => 'SEKOLAH_INTERNAL',
                'pin_color'      => '#2563eb',
                'badge_color'    => '#1d4ed8',
                'glyph'          => 'I',
                'glyph_color'    => '#1d4ed8',
                'is_external'    => false,
                'aff_pill_class' => 'bg-soft-blue text-info-ink',
            ];
        }

        if ($group === 'MASJID') {
            if ($isExternal) {
                return [
                    'key'            => 'MASJID_EXTERNAL',
                    'pin_color'      => '#65a30d',
                    'badge_color'    => '#4d7c0f',
                    'glyph'          => 'E',
                    'glyph_color'    => '#4d7c0f',
                    'is_external'    => true,
                    'aff_pill_class' => 'bg-lime-100 text-lime-900 ring-1 ring-orange-400/70',
                ];
            }
            if ($internalType === 'CABANG') {
                return [
                    'key'            => 'MASJID_INTERNAL_CABANG',
                    'pin_color'      => '#14532d',
                    'badge_color'    => '#14532d',
                    'glyph'          => 'C',
                    'glyph_color'    => '#14532d',
                    'is_external'    => false,
                    'aff_pill_class' => 'bg-green-100 text-green-950',
                ];
            }
            if ($internalType === 'MITRA') {
                return [
                    'key'            => 'MASJID_INTERNAL_MITRA',
                    'pin_color'      => '#22c55e',
                    'badge_color'    => '#15803d',
                    'glyph'          => 'M',
                    'glyph_color'    => '#15803d',
                    'is_external'    => false,
                    'aff_pill_class' => 'bg-emerald-100 text-emerald-900',
                ];
            }

            return [
                'key'            => 'MASJID_INTERNAL',
                'pin_color'      => '#15803d',
                'badge_color'    => '#15803d',
                'glyph'          => 'I',
                'glyph_color'    => '#15803d',
                'is_external'    => false,
                'aff_pill_class' => 'bg-ok-bg text-ok-ink',
            ];
        }

        if ($group === 'YAYASAN') {
            return [
                'key'            => 'YAYASAN_EXTERNAL',
                'pin_color'      => '#7c3aed',
                'badge_color'    => '#6d28d9',
                'glyph'          => 'E',
                'glyph_color'    => '#6d28d9',
                'is_external'    => true,
                'aff_pill_class' => 'bg-violet-100 text-violet-900 ring-1 ring-orange-400/70',
            ];
        }

        if ($group === 'KOMUNITAS') {
            return [
                'key'            => 'KOMUNITAS_EXTERNAL',
                'pin_color'      => '#0d9488',
                'badge_color'    => '#0f766e',
                'glyph'          => 'E',
                'glyph_color'    => '#0f766e',
                'is_external'    => true,
                'aff_pill_class' => 'bg-teal-100 text-teal-900 ring-1 ring-orange-400/70',
            ];
        }

        return [
            'key'            => 'INACTIVE',
            'pin_color'      => '#2563eb',
            'badge_color'    => '#1d4ed8',
            'glyph'          => '•',
            'glyph_color'    => '#1d4ed8',
            'is_external'    => $isExternal,
            'aff_pill_class' => 'bg-slate-100 text-slate-700',
        ];
    }

    /**
     * @param array<string, mixed>       $unit
     * @param list<array<string, mixed>> $provinces
     * @param array<string, mixed>       $regenciesMap
     * @param array<string, mixed>       $centroids
     *
     * @return array{lat: float, lng: float, precision: string}|null
     */
    private function resolveCoordinates(array $unit, array $provinces, array $regenciesMap, array $centroids): ?array
    {
        if (isset($unit['latitude'], $unit['longitude']) && is_numeric($unit['latitude']) && is_numeric($unit['longitude'])) {
            $lat = (float) $unit['latitude'];
            $lng = (float) $unit['longitude'];
            if ($lat >= -12 && $lat <= 7 && $lng >= 94 && $lng <= 142) {
                return ['lat' => $lat, 'lng' => $lng, 'precision' => 'exact'];
            }
        }

        $provInput = trim((string) ($unit['province'] ?? ''));
        $cityInput = trim((string) ($unit['city'] ?? ''));
        if ($cityInput === '') {
            $cityInput = trim((string) ($unit['regency'] ?? ''));
        }

        $provCode = $this->resolveProvinceCode($provInput, $provinces);

        if ($cityInput !== '') {
            $regCode = $this->resolveRegencyCode($provCode, $cityInput, $regenciesMap);
            if ($regCode !== null && isset($centroids[$regCode]) && is_array($centroids[$regCode])) {
                return [
                    'lat'       => (float) $centroids[$regCode][0],
                    'lng'       => (float) $centroids[$regCode][1],
                    'precision' => 'city',
                ];
            }
        }

        if ($provCode !== null && isset($centroids[$provCode]) && is_array($centroids[$provCode])) {
            return [
                'lat'       => (float) $centroids[$provCode][0],
                'lng'       => (float) $centroids[$provCode][1],
                'precision' => 'province',
            ];
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $provinces
     */
    private function resolveProvinceCode(string $input, array $provinces): ?string
    {
        $needle = mb_strtolower(trim($input));
        if ($needle === '') {
            return null;
        }
        if (in_array($needle, ['daerah khusus ibukota jakarta', 'd.k.i. jakarta', 'dkijakarta'], true)) {
            return '31';
        }
        if (in_array($needle, ['daerah istimewa yogyakarta', 'd.i. yogyakarta', 'diy'], true)) {
            return '34';
        }
        foreach ($provinces as $prov) {
            if (mb_strtolower((string) ($prov['name'] ?? '')) === $needle) {
                return (string) $prov['code'];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $regenciesMap
     */
    private function resolveRegencyCode(?string $provCode, string $cityInput, array $regenciesMap): ?string
    {
        $candidates = $provCode !== null
            ? [$provCode => $regenciesMap[$provCode] ?? []]
            : $regenciesMap;

        $exactNeedle = mb_strtolower(trim($cityInput));
        $normNeedle  = $this->normalizeName($cityInput);
        $normMatch   = null;

        foreach ($candidates as $rows) {
            if (! is_array($rows)) {
                continue;
            }
            foreach ($rows as $row) {
                $name = (string) ($row['name'] ?? '');
                $code = (string) ($row['code'] ?? '');
                if ($name === '' || $code === '') {
                    continue;
                }
                if (mb_strtolower($name) === $exactNeedle) {
                    return $code;
                }
                if ($normMatch === null && $this->normalizeName($name) === $normNeedle) {
                    $normMatch = $code;
                }
            }
        }

        return $normMatch;
    }

    private function normalizeName(string $raw): string
    {
        $clean = mb_strtolower(trim($raw));
        $clean = preg_replace('/^(kota administrasi|kabupaten administrasi|kota adm\.|kab\. adm\.|kota|kabupaten|kab\.)\s+/u', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Return a single province GeoJSON Feature for highlighter rendering.
     *
     * @return array<string, mixed>|null
     */
    private function findProvinceGeoJson(?string $provCode, string $provinceName): ?array
    {
        $geo = $this->readJson('provinces-geo.json');
        $features = $geo['features'] ?? null;
        if (! is_array($features)) {
            return null;
        }

        $needle = mb_strtolower(trim($provinceName));
        foreach ($features as $feature) {
            if (! is_array($feature)) {
                continue;
            }
            $props = $feature['properties'] ?? [];
            if (! is_array($props)) {
                continue;
            }
            $fCode = trim((string) ($props['KODE_PROV'] ?? ''));
            $fName = mb_strtolower(trim((string) ($props['PROVINSI'] ?? '')));
            if (($provCode !== null && $fCode === $provCode) || ($needle !== '' && $fName === $needle)) {
                return $feature;
            }
        }

        return null;
    }

    /**
     * @return array<mixed>
     */
    private function readJson(string $filename): array
    {
        $path = $this->dataDir . $filename;
        if (! is_file($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
