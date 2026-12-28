<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class IndonesiaRegionController extends BaseController
{
    private string $dataDir = APPPATH . 'Data/wilayah/';

    public function regencies(): ResponseInterface
    {
        $provinceParam = trim((string) ($this->request->getGet('province') ?? ''));
        $provinces     = $this->readJson('provinces.json');
        $regenciesMap  = $this->readJson('regencies.json');

        $provNamesByCode = [];
        foreach ($provinces as $prov) {
            if (isset($prov['code'], $prov['name'])) {
                $provNamesByCode[(string) $prov['code']] = (string) $prov['name'];
            }
        }

        if ($provinceParam !== '') {
            $provCode = $this->resolveProvinceCode($provinceParam, $provinces);
            if ($provCode === null) {
                return $this->jsonPayload([
                    'ok'            => true,
                    'province'      => $provinceParam,
                    'province_code' => null,
                    'items'         => [],
                ]);
            }

            $provName = $provNamesByCode[$provCode] ?? $provinceParam;
            $rawItems = is_array($regenciesMap[$provCode] ?? null) ? $regenciesMap[$provCode] : [];
            $items    = [];
            foreach ($rawItems as $row) {
                if (isset($row['code'], $row['name'])) {
                    $items[] = [
                        'code'          => (string) $row['code'],
                        'name'          => (string) $row['name'],
                        'province'      => $provName,
                        'province_code' => $provCode,
                    ];
                }
            }

            return $this->jsonPayload([
                'ok'            => true,
                'province'      => $provName,
                'province_code' => $provCode,
                'items'         => $items,
            ]);
        }

        // No province filter: return all regencies/cities so users can search directly by city name.
        $items = [];
        foreach ($regenciesMap as $provCode => $rows) {
            if (! is_array($rows)) {
                continue;
            }
            $provCodeStr = (string) $provCode;
            $provName    = $provNamesByCode[$provCodeStr] ?? '';
            foreach ($rows as $row) {
                if (isset($row['code'], $row['name'])) {
                    $items[] = [
                        'code'          => (string) $row['code'],
                        'name'          => (string) $row['name'],
                        'province'      => $provName,
                        'province_code' => $provCodeStr,
                    ];
                }
            }
        }

        usort($items, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $this->jsonPayload([
            'ok'            => true,
            'province'      => '',
            'province_code' => null,
            'items'         => $items,
        ]);
    }

    public function districts(): ResponseInterface
    {
        $regencyCode = trim((string) ($this->request->getGet('regency_code') ?? ''));

        if ($regencyCode !== '') {
            if (preg_match('/^\d{2}\.\d{2}$/D', $regencyCode) !== 1) {
                return $this->jsonPayload([
                    'ok'           => false,
                    'regency_code' => null,
                    'items'        => [],
                ], 400);
            }
        } else {
            $provinceParam = trim((string) ($this->request->getGet('province') ?? ''));
            $cityParam     = trim((string) ($this->request->getGet('city') ?? ''));
            $regencyCode   = $this->resolveRegencyCodeByName($provinceParam, $cityParam) ?? '';
            if ($regencyCode === '') {
                return $this->jsonPayload([
                    'ok'           => true,
                    'regency_code' => null,
                    'items'        => [],
                ]);
            }
        }

        $provCode = substr($regencyCode, 0, 2);
        $distMap  = $this->readJson('districts/' . $provCode . '.json');
        $rawList  = is_array($distMap[$regencyCode] ?? null) ? $distMap[$regencyCode] : [];

        $items = [];
        foreach ($rawList as $pair) {
            if (is_array($pair) && isset($pair[0], $pair[1])) {
                $items[] = [
                    'code' => (string) $pair[0],
                    'name' => (string) $pair[1],
                ];
            }
        }

        return $this->jsonPayload([
            'ok'           => true,
            'regency_code' => $regencyCode,
            'items'        => $items,
        ]);
    }

    public function villages(): ResponseInterface
    {
        $districtCode = trim((string) ($this->request->getGet('district_code') ?? ''));

        if ($districtCode !== '') {
            if (preg_match('/^\d{2}\.\d{2}\.\d{2}$/D', $districtCode) !== 1) {
                return $this->jsonPayload([
                    'ok'            => false,
                    'district_code' => null,
                    'items'         => [],
                ], 400);
            }
        } else {
            $regencyCode   = trim((string) ($this->request->getGet('regency_code') ?? ''));
            $provinceParam = trim((string) ($this->request->getGet('province') ?? ''));
            $cityParam     = trim((string) ($this->request->getGet('city') ?? ''));
            $districtParam = trim((string) ($this->request->getGet('district') ?? ''));

            if ($regencyCode !== '' && preg_match('/^\d{2}\.\d{2}$/D', $regencyCode) !== 1) {
                return $this->jsonPayload([
                    'ok'            => false,
                    'district_code' => null,
                    'items'         => [],
                ], 400);
            }

            if ($regencyCode === '' && $cityParam !== '') {
                $regencyCode = $this->resolveRegencyCodeByName($provinceParam, $cityParam) ?? '';
            }

            if ($regencyCode === '' || $districtParam === '') {
                return $this->jsonPayload([
                    'ok'            => true,
                    'district_code' => null,
                    'items'         => [],
                ]);
            }

            $districtCode = $this->resolveDistrictCodeByName($regencyCode, $districtParam) ?? '';
            if ($districtCode === '') {
                return $this->jsonPayload([
                    'ok'            => true,
                    'district_code' => null,
                    'items'         => [],
                ]);
            }
        }

        $provCode = substr($districtCode, 0, 2);
        $villMap  = $this->readJson('villages/' . $provCode . '.json');
        $rawList  = is_array($villMap[$districtCode] ?? null) ? $villMap[$districtCode] : [];

        $items = [];
        foreach ($rawList as $pair) {
            if (is_array($pair) && isset($pair[0], $pair[1])) {
                $items[] = [
                    'code' => (string) $pair[0],
                    'name' => (string) $pair[1],
                ];
            }
        }

        return $this->jsonPayload([
            'ok'            => true,
            'district_code' => $districtCode,
            'items'         => $items,
        ]);
    }

    /**
     * @return array<mixed>
     */
    private function readJson(string $relativePath): array
    {
        $fullPath = $this->dataDir . $relativePath;
        if (! is_file($fullPath)) {
            return [];
        }

        $raw = file_get_contents($fullPath);
        if ($raw === false || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param list<array<string, mixed>> $provinces
     */
    private function resolveProvinceCode(string $input, array $provinces): ?string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^\d{2}$/D', $trimmed) === 1) {
            foreach ($provinces as $prov) {
                if ((string) ($prov['code'] ?? '') === $trimmed) {
                    return $trimmed;
                }
            }

            return null;
        }

        $needle = mb_strtolower($trimmed);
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

    private function resolveRegencyCodeByName(string $provinceInput, string $cityInput): ?string
    {
        $cityTrim = trim($cityInput);
        if ($cityTrim === '') {
            return null;
        }

        $provinces    = $this->readJson('provinces.json');
        $regenciesMap = $this->readJson('regencies.json');
        $provCode     = $provinceInput !== '' ? $this->resolveProvinceCode($provinceInput, $provinces) : null;

        $candidateGroups = $provCode !== null
            ? [$provCode => $regenciesMap[$provCode] ?? []]
            : $regenciesMap;

        $exactNeedle = mb_strtolower($cityTrim);
        $normNeedle  = $this->normalizeRegionName($cityTrim);
        $normMatch   = null;

        foreach ($candidateGroups as $rows) {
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
                if ($normMatch === null && $this->normalizeRegionName($name) === $normNeedle) {
                    $normMatch = $code;
                }
            }
        }

        return $normMatch;
    }

    private function resolveDistrictCodeByName(string $regencyCode, string $districtInput): ?string
    {
        $needle = mb_strtolower(trim($districtInput));
        if ($needle === '') {
            return null;
        }

        $provCode = substr($regencyCode, 0, 2);
        $distMap  = $this->readJson('districts/' . $provCode . '.json');
        $rawList  = is_array($distMap[$regencyCode] ?? null) ? $distMap[$regencyCode] : [];

        foreach ($rawList as $pair) {
            if (is_array($pair) && isset($pair[0], $pair[1]) && mb_strtolower((string) $pair[1]) === $needle) {
                return (string) $pair[0];
            }
        }

        return null;
    }

    private function normalizeRegionName(string $name): string
    {
        $clean = mb_strtolower(trim($name));
        $clean = preg_replace('/^(kota administrasi|kabupaten administrasi|kota adm\.|kab\. adm\.|kota|kabupaten|kab\.)\s+/u', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonPayload(array $payload, int $status = 200): ResponseInterface
    {
        return $this->response
            ->setStatusCode($status)
            ->setHeader('Content-Type', 'application/json; charset=UTF-8')
            ->setHeader('Cache-Control', 'private, max-age=86400')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setJSON($payload);
    }
}
