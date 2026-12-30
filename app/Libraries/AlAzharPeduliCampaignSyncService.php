<?php

namespace App\Libraries;

use App\Models\CampaignModel;
use Config\Database;
use Config\Services;
use RuntimeException;

/**
 * Syncs public donation campaigns from https://donasi.alazharpeduli.or.id/donasi
 * via its unauthenticated public JSON endpoint into the local `campaigns` table.
 *
 * Upserts safely by `external_id` (or `external_slug`) without overwriting local
 * admin choices (`service_code`, `akad_group`, `akad_item_id`, `description`, `status`).
 */
final class AlAzharPeduliCampaignSyncService
{
    public const BASE_URL  = 'https://donasi.alazharpeduli.or.id';
    public const MAX_PAGES = 20;

    /** @var callable|null */
    private $fetcher;

    /**
     * @param callable(int): array<string, mixed>|null $fetcher Optional injected page fetcher for unit tests
     */
    public function __construct(
        private AuditService $audit,
        private ?array $actor = null,
        ?callable $fetcher = null
    ) {
        $this->fetcher = $fetcher;
    }

    /**
     * Fetch all active pages from donasi.alazharpeduli.or.id and upsert into `campaigns`.
     *
     * @return array{fetched: int, created: int, updated: int, skipped: int}
     */
    public function sync(): array
    {
        $items = $this->fetchAllPages();
        $db    = Database::connect();
        $model = new CampaignModel();
        $now   = gmdate('Y-m-d H:i:s');

        $validServiceCodes = array_keys(CollectionPolicy::serviceLabels(false));
        $created           = 0;
        $updated           = 0;
        $skipped           = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                $skipped++;
                continue;
            }

            $externalId = (int) ($item['id'] ?? 0);
            $title      = trim((string) ($item['judul'] ?? $item['nama'] ?? ''));
            $rawPath    = trim((string) ($item['path'] ?? ''));
            $slug       = $this->extractSlug($rawPath, $externalId);

            if ($externalId <= 0 || $title === '') {
                $skipped++;
                continue;
            }

            $title       = mb_substr($title, 0, 160);
            $extCategory = trim((string) ($item['kategori'] ?? ''));
            $extCategory = $extCategory !== '' ? mb_substr($extCategory, 0, 100) : null;
            $extUrl      = $this->buildPublicUrl($rawPath, $slug);
            $endsAt      = $this->parseEndDate($item['tanggal_berakhir'] ?? null, (string) ($item['unlimited'] ?? ''));

            $existing = $db->table('campaigns')
                ->groupStart()
                    ->where('external_id', $externalId)
                    ->orWhere('external_slug', $slug)
                ->groupEnd()
                ->get(1)
                ->getRowArray();

            if ($existing !== null) {
                $model->update((int) $existing['id'], [
                    'name'              => $title,
                    'source'            => 'ALAZHAR_PEDULI',
                    'external_id'       => $externalId,
                    'external_slug'     => $slug,
                    'external_url'      => $extUrl,
                    'external_category' => $extCategory,
                    'ends_at'           => $endsAt,
                    'last_synced_at'    => $now,
                ]);
                $updated++;
                continue;
            }

            [$suggestedService, $suggestedGroup] = $this->suggestMapping($extCategory, $validServiceCodes);
            $code = $this->allocateUniqueCode($db, $slug, $externalId);

            $model->insert([
                'code'              => $code,
                'name'              => $title,
                'source'            => 'ALAZHAR_PEDULI',
                'external_id'       => $externalId,
                'external_slug'     => $slug,
                'external_url'      => $extUrl,
                'external_category' => $extCategory,
                'akad_group'        => $suggestedGroup,
                'akad_item_id'      => null,
                'service_code'      => $suggestedService,
                'target_amount_rp'  => null,
                'starts_at'         => null,
                'ends_at'           => $endsAt,
                'description'       => null,
                'status'            => 'ACTIVE',
                'last_synced_at'    => $now,
                'created_by'        => (int) ($this->actor['id'] ?? 0) ?: null,
            ]);
            $created++;
        }

        $summary = [
            'fetched' => count($items),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];

        $this->audit->log(
            'CAMPAIGN_SYNC',
            'CAMPAIGN',
            null,
            'SUCCESS',
            'Sinkronisasi campaign dari donasi.alazharpeduli.or.id',
            $summary,
            $this->actor
        );

        return $summary;
    }

    /**
     * Suggest initial local `service_code` and `akad_group` from portal category name.
     *
     * @param list<string> $validServiceCodes
     *
     * @return array{0: ?string, 1: ?string} [service_code, akad_group]
     */
    public function suggestMapping(?string $portalCategory, array $validServiceCodes): array
    {
        $cat = mb_strtolower(trim((string) $portalCategory));
        $has = static fn (string $code): bool => in_array($code, $validServiceCodes, true);

        if ($cat === '') {
            return [null, null];
        }
        if (str_contains($cat, 'ramadan') || str_contains($cat, 'ramadhan')) {
            return [$has('RAMADAN') ? 'RAMADAN' : null, null];
        }
        if (str_contains($cat, 'kurban') || str_contains($cat, 'qurban')) {
            return [$has('QURBAN') ? 'QURBAN' : null, 'QURBAN'];
        }
        if (str_contains($cat, 'wakaf')) {
            return [$has('ZISWAF') ? 'ZISWAF' : null, 'WAKAF'];
        }
        if (str_contains($cat, 'kemanusiaan') || str_contains($cat, 'bencana')) {
            return [$has('ZISWAF') ? 'ZISWAF' : null, 'KEMANUSIAAN'];
        }
        if (str_contains($cat, 'zakat')) {
            return [$has('ZISWAF') ? 'ZISWAF' : null, 'ZAKAT'];
        }
        if (str_contains($cat, 'sedekah') || str_contains($cat, 'infaq') || str_contains($cat, 'infak') || str_contains($cat, 'yatim')) {
            return [$has('ZISWAF') ? 'ZISWAF' : null, 'INFAK'];
        }

        return [null, null];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchAllPages(): array
    {
        $all     = [];
        $seenIds = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $payload = $this->fetchPage($page);
            $rows    = $payload['result'] ?? null;
            if (! is_array($rows) || $rows === []) {
                break;
            }

            $newOnPage = 0;
            foreach ($rows as $row) {
                $eid = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
                if ($eid > 0 && isset($seenIds[$eid])) {
                    continue;
                }
                if ($eid > 0) {
                    $seenIds[$eid] = true;
                }
                $all[] = $row;
                $newOnPage++;
            }

            if ($newOnPage === 0) {
                break;
            }
        }

        return $all;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchPage(int $page): array
    {
        if ($this->fetcher !== null) {
            $data = ($this->fetcher)($page);
            if (! is_array($data)) {
                throw new RuntimeException('Respons sinkronisasi tidak valid.');
            }

            return $data;
        }

        $url = self::BASE_URL . '/api/public/donasi/?page=' . $page . '&kategori=0';
        try {
            $client = Services::curlrequest([
                'timeout'         => 10,
                'connect_timeout' => 5,
                'verify'          => true,
                'http_errors'     => false,
                'headers'         => [
                    'Accept'     => 'application/json',
                    'User-Agent' => 'SistemLayananMPZ/1.0 (+https://lazwaf-alazhar)',
                ],
            ]);
            $response = $client->get($url);
        } catch (\Throwable $e) {
            $this->audit->log('CAMPAIGN_SYNC', 'CAMPAIGN', null, 'FAILURE', 'Gagal menghubungi portal donasi', [
                'page'  => $page,
                'error' => mb_substr($e->getMessage(), 0, 200),
            ], $this->actor);
            throw new RuntimeException('Tidak dapat terhubung ke donasi.alazharpeduli.or.id. Periksa koneksi internet server lalu coba lagi.');
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $this->audit->log('CAMPAIGN_SYNC', 'CAMPAIGN', null, 'FAILURE', 'Status HTTP portal donasi tidak berhasil', [
                'page'   => $page,
                'status' => $status,
            ], $this->actor);
            throw new RuntimeException("Portal donasi.alazharpeduli.or.id merespons status HTTP {$status}.");
        }

        $decoded = json_decode((string) $response->getBody(), true);
        if (! is_array($decoded) || empty($decoded['success'])) {
            throw new RuntimeException('Format data dari portal donasi.alazharpeduli.or.id tidak sesuai.');
        }

        return $decoded;
    }

    private function extractSlug(string $rawPath, int $externalId): string
    {
        $clean = trim(preg_replace('#^https?://[^/]+#i', '', $rawPath) ?? '', '/');
        if (str_starts_with(strtolower($clean), 'donasi/')) {
            $clean = substr($clean, 7);
        }
        $clean = trim($clean, '/');
        $slug  = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $clean) ?? '';
        $slug  = trim($slug, '-');

        return $slug !== '' ? mb_substr($slug, 0, 120) : ('id-' . $externalId);
    }

    private function buildPublicUrl(string $rawPath, string $slug): string
    {
        $trimmed = trim($rawPath);
        if ($trimmed !== '' && preg_match('#^https?://#i', $trimmed)) {
            return mb_substr($trimmed, 0, 255);
        }
        if ($trimmed !== '' && str_starts_with($trimmed, '/')) {
            return mb_substr(self::BASE_URL . $trimmed, 0, 255);
        }

        return mb_substr(self::BASE_URL . '/donasi/' . rawurlencode($slug), 0, 255);
    }

    private function parseEndDate(mixed $raw, string $unlimited): ?string
    {
        if (strtoupper(trim($unlimited)) === 'Y') {
            return null;
        }
        $text = trim((string) ($raw ?? ''));
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $text, $m)) {
            return $m[1];
        }
        $ts = strtotime($text);

        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    private function allocateUniqueCode($db, string $slug, int $externalId): string
    {
        $cleanSlug = strtoupper(preg_replace('/[^A-Za-z0-9_-]+/', '-', $slug) ?? '');
        $cleanSlug = trim($cleanSlug, '-');
        $base      = mb_substr('AAP-' . ($cleanSlug !== '' ? $cleanSlug : (string) $externalId), 0, 44);
        $candidate = $base;
        $suffix    = 1;

        while ($db->table('campaigns')->where('code', $candidate)->countAllResults() > 0) {
            $suffix++;
            $candidate = mb_substr($base, 0, 42) . '-' . $suffix;
        }

        return $candidate;
    }
}
