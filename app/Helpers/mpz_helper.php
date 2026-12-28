<?php

function mpz_rupiah(int|string|null $amount): string
{
    return $amount === null ? 'Belum ditetapkan' : 'Rp' . number_format((int) $amount, 0, ',', '.');
}

function mpz_deposit_status(string $status): string
{
    $labels = \App\Libraries\CollectionPolicy::STATUS + \App\Libraries\CollectionPolicy::REFUND_STATUS;

    return '<span class="col-status col-' . esc(strtolower($status)) . '">' .
        esc($labels[$status] ?? $status) . '</span>';
}

function mpz_refund_status(string $status): string
{
    return '<span class="col-status col-' . esc(strtolower($status)) . '">' .
        esc(\App\Libraries\CollectionPolicy::REFUND_STATUS[$status] ?? $status) . '</span>';
}

function mpz_unit_location(array $unit): string
{
    $city     = trim((string) ($unit['city'] ?? ''));
    $province = trim((string) ($unit['province'] ?? ''));
    if ($city !== '' && $province !== '' && strcasecmp($city, $province) !== 0) {
        return $city . ', ' . $province;
    }

    return $city !== '' ? $city : $province;
}

function mpz_unit_label(array $unit): string
{
    $name = trim((string) ($unit['name'] ?? $unit['unit_name'] ?? ''));
    $loc  = mpz_unit_location($unit);

    return $loc !== '' ? ($name . ' · ' . $loc) : $name;
}

if (! function_exists('mpz_entity_groups')) {
    /**
     * @return array<string, string>
     */
    function mpz_entity_groups(): array
    {
        return [
            'PENDIDIKAN_AL_AZHAR' => 'Pendidikan Al Azhar',
            'YAYASAN_LEMBAGA'     => 'Yayasan dan Lembaga',
            'RUMAH_IBADAH'        => 'Rumah Ibadah dan Majelis',
            'KOMUNITAS_UMUM'      => 'Komunitas dan Relawan',
            'KORPORASI'           => 'Korporasi dan CSR',
        ];
    }
}

if (! function_exists('mpz_group_types')) {
    /**
     * @return array<string, string>
     */
    function mpz_group_types(): array
    {
        return [
            'KAMPUS'           => 'Kampus Pendidikan',
            'KONSORSIUM'       => 'Konsorsium Gabungan',
            'JARINGAN_YAYASAN' => 'Jaringan Yayasan',
            'LAINNYA'          => 'Kelompok Lainnya',
        ];
    }
}

if (! function_exists('mpz_partnership_statuses')) {
    /**
     * @return array<string, array{label: string, badge: string}>
     */
    function mpz_partnership_statuses(): array
    {
        return [
            'DRAFT'     => ['label' => 'Draf', 'badge' => 'info'],
            'ACTIVE'    => ['label' => 'Aktif', 'badge' => 'success'],
            'SUSPENDED' => ['label' => 'Ditangguhkan', 'badge' => 'warning'],
            'INACTIVE'  => ['label' => 'Nonaktif', 'badge' => 'danger'],
        ];
    }
}

if (! function_exists('mpz_badge_html')) {
    function mpz_badge_html(string $status): string
    {
        $map = [
            'ACTIVE'             => ['Aktif', 'success'],
            'APPROVED'           => ['Disetujui', 'success'],
            'VERIFIED'           => ['Terverifikasi', 'success'],
            'ACCEPTED'           => ['Diterima', 'success'],
            'OPEN'               => ['Dibuka', 'success'],
            'SUCCESS'            => ['Berhasil', 'success'],
            'PENDING'            => ['Menunggu Verifikasi', 'warning'],
            'SUBMITTED'          => ['Diajukan', 'warning'],
            'REVISION_REQUESTED' => ['Perlu Revisi', 'warning'],
            'SENT'               => ['Terkirim', 'warning'],
            'SUSPENDED'          => ['Ditangguhkan', 'warning'],
            'CLOSED'             => ['Ditutup', 'warning'],
            'DRAFT'              => ['Draf', 'info'],
            'ARCHIVED'           => ['Diarsipkan', 'info'],
            'CABANG'             => ['Cabang', 'info'],
            'MITRA'              => ['Mitra', 'success'],
            'INTERNAL'           => ['Internal', 'success'],
            'EXTERNAL'           => ['Eksternal', 'external'],
            'INACTIVE'           => ['Nonaktif', 'danger'],
            'REJECTED'           => ['Ditolak', 'danger'],
            'REVOKED'            => ['Dicabut', 'danger'],
            'EXPIRED'            => ['Kedaluwarsa', 'danger'],
            'DENIED'             => ['Ditolak Akses', 'danger'],
            'FAILURE'            => ['Gagal', 'danger'],
        ];

        $entry = $map[$status] ?? [$status, 'info'];
        return '<span class="status-badge status-' . esc($entry[1]) . '">' . esc($entry[0]) . '</span>';
    }
}

if (! function_exists('mpz_format_date')) {
    function mpz_format_date(?string $date, bool $withTime = false): string
    {
        if ($date === null || trim($date) === '') {
            return 'Belum ditentukan';
        }
        $ts = strtotime($date);
        if ($ts === false) {
            return esc($date);
        }

        return $withTime ? date('d/m/Y H:i', $ts) : date('d/m/Y', $ts);
    }
}

if (! function_exists('mpz_bps_label')) {
    function mpz_bps_label(int $bps): string
    {
        return \App\Libraries\FinancialCalculator::formatBpsPercent($bps);
    }
}

if (! function_exists('mpz_entity_group_label')) {
    function mpz_entity_group_label(string $group): string
    {
        $groups = mpz_entity_groups();
        return $groups[$group] ?? $group;
    }
}

if (! function_exists('mpz_category_badge_class')) {
    /**
     * Soft pastel tonal badge classes (Material 3 style) with high-contrast dark text.
     */
    function mpz_category_badge_class(string $categoryCode, ?string $entityGroup = null): string
    {
        $code  = strtoupper(trim($categoryCode));
        $group = strtoupper(trim((string) $entityGroup));

        return match ($code) {
            'TKIA'    => 'bg-amber-100 text-amber-950',
            'SDIA'    => 'bg-blue-100 text-slate-900',
            'SMPIA'   => 'bg-indigo-100 text-indigo-950',
            'SMAIA'   => 'bg-violet-100 text-violet-950',
            'SEKOLAH' => 'bg-sky-100 text-sky-950',
            'YAYASAN' => 'bg-purple-100 text-purple-950',
            'MASJID'  => 'bg-emerald-100 text-emerald-950',
            'KOMUNITAS' => 'bg-teal-100 text-teal-950',
            default   => match ($group) {
                'PENDIDIKAN_AL_AZHAR' => 'bg-sky-100 text-sky-950',
                'YAYASAN_LEMBAGA'     => 'bg-purple-100 text-purple-950',
                'RUMAH_IBADAH'        => 'bg-emerald-100 text-emerald-950',
                'KOMUNITAS_UMUM'      => 'bg-teal-100 text-teal-950',
                'KORPORASI'           => 'bg-orange-100 text-orange-950',
                default               => 'bg-slate-100 text-slate-900',
            },
        };
    }
}

if (! function_exists('mpz_region_accents')) {
    /**
     * @return array<string, array{label: string, bar: string, bg: string, ink: string}>
     */
    function mpz_region_accents(): array
    {
        return [
            'blue'    => ['label' => 'Biru Utama', 'bar' => '#2563EB', 'bg' => '#EFF6FF', 'ink' => '#1E3A8A'],
            'sky'     => ['label' => 'Biru Langit', 'bar' => '#0284C7', 'bg' => '#F0F9FF', 'ink' => '#0C4A6E'],
            'teal'    => ['label' => 'Toska', 'bar' => '#0D9488', 'bg' => '#F0FDFA', 'ink' => '#134E4A'],
            'emerald' => ['label' => 'Hijau Zamrud', 'bar' => '#059669', 'bg' => '#ECFDF5', 'ink' => '#064E3B'],
            'amber'   => ['label' => 'Kuning Emas', 'bar' => '#D97706', 'bg' => '#FEFCE8', 'ink' => '#78350F'],
            'rose'    => ['label' => 'Merah Mawar', 'bar' => '#E11D48', 'bg' => '#FFF1F2', 'ink' => '#881337'],
            'violet'  => ['label' => 'Ungu Lembut', 'bar' => '#7C3AED', 'bg' => '#F5F3FF', 'ink' => '#4C1D95'],
            'slate'   => ['label' => 'Abu Netral', 'bar' => '#475569', 'bg' => '#F8FAFC', 'ink' => '#1E293B'],
        ];
    }
}

if (! function_exists('mpz_region_accent_meta')) {
    /**
     * @return array{label: string, bar: string, bg: string, ink: string}
     */
    function mpz_region_accent_meta(?string $key, int $fallbackIndex = 0): array
    {
        $presets = mpz_region_accents();
        if ($key !== null && isset($presets[$key])) {
            return $presets[$key];
        }

        $values = array_values($presets);
        $count  = count($values);
        $idx    = $count > 0 ? (($fallbackIndex % $count) + $count) % $count : 0;

        return $values[$idx];
    }
}

if (! function_exists('mpz_entity_icon')) {
    function mpz_entity_icon(string $entityGroup): string
    {
        $map = [
            'PENDIDIKAN_AL_AZHAR' => 'school',
            'YAYASAN_LEMBAGA'     => 'account_balance',
            'RUMAH_IBADAH'        => 'mosque',
            'KOMUNITAS_UMUM'      => 'groups',
            'KORPORASI'           => 'business',
        ];

        return $map[$entityGroup] ?? 'apartment';
    }
}

if (! function_exists('mpz_region_option_label')) {
    function mpz_region_option_label(array $region): string
    {
        $relRaw   = strtoupper((string) ($region['relationship_type'] ?? ''));
        $relLabel = $relRaw === 'CABANG' ? 'Cabang' : ($relRaw === 'MITRA' ? 'Mitra' : ucfirst(strtolower($relRaw)));
        $label    = (string) ($region['name'] ?? '');

        if ($relLabel !== '') {
            $label .= ' (' . $relLabel . ')';
        }

        $foundation = trim((string) ($region['foundation_name'] ?? ''));
        if ($foundation !== '') {
            $label .= ' | ' . $foundation;
        }

        return $label;
    }
}

if (! function_exists('mpz_affiliation_types')) {
    /**
     * @return array<string, string>
     */
    function mpz_affiliation_types(): array
    {
        return [
            'INTERNAL' => 'Internal',
            'EXTERNAL' => 'Eksternal',
        ];
    }
}

if (! function_exists('mpz_internal_types')) {
    /**
     * @return array<string, string>
     */
    function mpz_internal_types(): array
    {
        return [
            'MITRA'  => 'Mitra',
            'CABANG' => 'Cabang',
        ];
    }
}

if (! function_exists('mpz_affiliation_label')) {
    function mpz_affiliation_label(?string $affiliationType, ?string $internalType = null): string
    {
        $aff = strtoupper(trim((string) ($affiliationType ?? '')));
        if ($aff === '') {
            return 'Belum ditentukan';
        }
        if ($aff === 'EXTERNAL') {
            return 'Eksternal';
        }
        $sub = strtoupper(trim((string) ($internalType ?? '')));
        if ($sub === 'CABANG') {
            return 'Internal · Cabang';
        }
        if ($sub === 'MITRA') {
            return 'Internal · Mitra';
        }

        return 'Internal';
    }
}

if (! function_exists('mpz_indonesian_provinces')) {
    /**
     * Official list of 38 Indonesian provinces sorted alphabetically.
     *
     * @return list<string>
     */
    function mpz_indonesian_provinces(): array
    {
        return [
            'Aceh',
            'Bali',
            'Banten',
            'Bengkulu',
            'DI Yogyakarta',
            'DKI Jakarta',
            'Gorontalo',
            'Jambi',
            'Jawa Barat',
            'Jawa Tengah',
            'Jawa Timur',
            'Kalimantan Barat',
            'Kalimantan Selatan',
            'Kalimantan Tengah',
            'Kalimantan Timur',
            'Kalimantan Utara',
            'Kepulauan Bangka Belitung',
            'Kepulauan Riau',
            'Lampung',
            'Maluku',
            'Maluku Utara',
            'Nusa Tenggara Barat',
            'Nusa Tenggara Timur',
            'Papua',
            'Papua Barat',
            'Papua Barat Daya',
            'Papua Pegunungan',
            'Papua Selatan',
            'Papua Tengah',
            'Riau',
            'Sulawesi Barat',
            'Sulawesi Selatan',
            'Sulawesi Tengah',
            'Sulawesi Tenggara',
            'Sulawesi Utara',
            'Sumatera Barat',
            'Sumatera Selatan',
            'Sumatera Utara',
        ];
    }
}

if (! function_exists('mpz_primary_category_meta')) {
    /**
     * Maps a category code/entity_group to the 4 primary MPZ types (Yayasan, Sekolah, Komunitas, Masjid)
     * and the corresponding dynamic name label.
     *
     * @return array{group: string, label: string, name_label: string, name_placeholder: string}
     */
    function mpz_primary_category_meta(string $categoryCode, string $entityGroup = ''): array
    {
        $code  = strtoupper(trim($categoryCode));
        $group = strtoupper(trim($entityGroup));

        if ($code === 'YAYASAN' || ($group === 'YAYASAN_LEMBAGA' && ! str_contains($code, 'KOMUNITAS'))) {
            return [
                'group'            => 'YAYASAN',
                'label'            => 'Yayasan',
                'name_label'       => 'Nama Yayasan',
                'name_placeholder' => 'Contoh: Yayasan Al Azhar Kemandoran',
            ];
        }

        if (in_array($code, ['SEKOLAH', 'TKIA', 'SDIA', 'SMPIA', 'SMAIA'], true) || $group === 'PENDIDIKAN_AL_AZHAR') {
            return [
                'group'            => 'SEKOLAH',
                'label'            => 'Sekolah',
                'name_label'       => 'Nama Sekolah',
                'name_placeholder' => 'Contoh: SD Islam Al Azhar 36 Bandung',
            ];
        }

        if ($code === 'KOMUNITAS' || $group === 'KOMUNITAS_UMUM') {
            return [
                'group'            => 'KOMUNITAS',
                'label'            => 'Komunitas',
                'name_label'       => 'Nama Komunitas',
                'name_placeholder' => 'Contoh: Komunitas Relawan Zakat Nusantara',
            ];
        }

        if (in_array($code, ['MASJID', 'MAJELIS_TAKLIM'], true) || $group === 'RUMAH_IBADAH') {
            return [
                'group'            => 'MASJID',
                'label'            => 'Masjid',
                'name_label'       => 'Nama Masjid',
                'name_placeholder' => 'Contoh: Masjid Agung Al Azhar',
            ];
        }

        return [
            'group'            => 'LAINNYA',
            'label'            => 'Lainnya',
            'name_label'       => 'Nama MPZ',
            'name_placeholder' => 'Nama resmi mitra / lembaga',
        ];
    }
}

if (! function_exists('mpz_format_location')) {
    /**
     * @param array<string, mixed> $unit
     */
    function mpz_format_location(array $unit): string
    {
        $cityOrRegency = trim((string) ($unit['city'] ?? ''));
        if ($cityOrRegency === '') {
            $cityOrRegency = trim((string) ($unit['regency'] ?? ''));
        }

        $parts = array_filter([
            trim((string) ($unit['subdistrict'] ?? '')),
            trim((string) ($unit['district'] ?? '')),
            $cityOrRegency,
            trim((string) ($unit['province'] ?? '')),
        ], static fn (string $v): bool => $v !== '');

        $text = implode(', ', $parts);
        $pos  = trim((string) ($unit['postal_code'] ?? ''));
        if ($pos !== '') {
            $text .= ($text !== '' ? ' ' : '') . $pos;
        }

        return $text;
    }
}

if (! function_exists('mpz_phone_pattern')) {
    /**
     * Pattern for optional phone numbers: digits, spaces, +, -, dots, parentheses.
     */
    function mpz_phone_pattern(): string
    {
        return '\+?[0-9 \(\)\.\-]*[0-9][0-9 \(\)\.\-]*';
    }
}

if (! function_exists('mpz_phone_is_valid')) {
    function mpz_phone_is_valid(string $phone): bool
    {
        $phone = trim($phone);

        return $phone === '' || preg_match('/^' . mpz_phone_pattern() . '$/D', $phone) === 1;
    }
}

if (! function_exists('mpz_build_category_form_meta')) {
    /**
     * Groups categories into the 4 primary MPZ cards (Yayasan, Sekolah, Komunitas, Masjid)
     * plus dynamic name labels/placeholders used by both Data MPZ and Gabung MPZ forms.
     *
     * @param list<array<string, mixed>> $categories
     *
     * @return array{
     *     primary_ids: array<string, int>,
     *     school_categories: list<array<string, mixed>>,
     *     other_categories: list<array<string, mixed>>,
     *     by_id: array<int, array<string, mixed>>
     * }
     */
    function mpz_build_category_form_meta(array $categories): array
    {
        $primaryIds       = ['YAYASAN' => 0, 'SEKOLAH' => 0, 'KOMUNITAS' => 0, 'MASJID' => 0];
        $schoolCategories = [];
        $otherCategories  = [];
        $byId             = [];

        foreach ($categories as $cat) {
            $id    = (int) $cat['id'];
            $code  = strtoupper((string) ($cat['code'] ?? ''));
            $group = strtoupper((string) ($cat['entity_group'] ?? ''));
            $meta  = mpz_primary_category_meta($code, $group);

            if (array_key_exists($code, $primaryIds)) {
                $primaryIds[$code] = $id;
            }
            if (in_array($code, ['SEKOLAH', 'TKIA', 'SDIA', 'SMPIA', 'SMAIA'], true)) {
                $schoolCategories[] = $cat;
            } elseif (! in_array($code, ['YAYASAN', 'KOMUNITAS', 'MASJID'], true)) {
                $otherCategories[] = $cat;
            }

            $byId[$id] = [
                'id'               => $id,
                'code'             => $code,
                'name'             => (string) ($cat['name'] ?? ''),
                'primary_group'    => $meta['group'],
                'name_label'       => $meta['name_label'],
                'name_placeholder' => $meta['name_placeholder'],
                'leader_title'     => (string) ($cat['default_leader_title'] ?? 'Pimpinan Lembaga'),
                'entity_group'     => $group,
            ];
        }

        if ($primaryIds['SEKOLAH'] === 0 && $schoolCategories !== []) {
            $primaryIds['SEKOLAH'] = (int) $schoolCategories[0]['id'];
        }

        return [
            'primary_ids'       => $primaryIds,
            'school_categories' => $schoolCategories,
            'other_categories'  => $otherCategories,
            'by_id'             => $byId,
        ];
    }
}

if (! function_exists('mpz_resolve_affiliation_input')) {
    /**
     * Resolves and validates Internal (Mitra/Cabang) vs External affiliation inputs.
     * Yayasan and Komunitas are always External; Sekolah and Masjid may be Internal or External.
     *
     * @param array<string, mixed>      $post
     * @param array<string, mixed>|null $existingUnit
     * @param array<string, mixed>|null $category
     *
     * @return array{ok: bool, error: ?string, affiliation_type: string, internal_type: ?string}
     */
    function mpz_resolve_affiliation_input(array $post, ?array $existingUnit = null, ?array $category = null): array
    {
        $rawAff         = $post['affiliation_type'] ?? null;
        $rawInternal    = $post['internal_type'] ?? null;
        $wasSubmitted   = ($post['affiliation_submitted'] ?? '') === '1';
        $primaryGroup   = $category !== null
            ? mpz_primary_category_meta((string) ($category['code'] ?? ''), (string) ($category['entity_group'] ?? ''))['group']
            : '';
        $forcesExternal = $wasSubmitted && in_array($primaryGroup, ['YAYASAN', 'KOMUNITAS'], true);

        if ($forcesExternal) {
            return [
                'ok'               => true,
                'error'            => null,
                'affiliation_type' => 'EXTERNAL',
                'internal_type'    => null,
            ];
        }

        if ($rawAff === null || trim((string) $rawAff) === '') {
            $defaultAff      = strtoupper((string) ($existingUnit['affiliation_type'] ?? 'INTERNAL'));
            $defaultInternal = $existingUnit['internal_type'] ?? null;
            if (! in_array($defaultAff, ['INTERNAL', 'EXTERNAL'], true)) {
                $defaultAff = 'INTERNAL';
            }

            return [
                'ok'               => true,
                'error'            => null,
                'affiliation_type' => $defaultAff,
                'internal_type'    => $defaultAff === 'EXTERNAL' ? null : ($defaultInternal ?: null),
            ];
        }

        $aff = strtoupper(trim((string) $rawAff));
        if (! in_array($aff, ['INTERNAL', 'EXTERNAL'], true)) {
            return [
                'ok'               => false,
                'error'            => 'Pilihan afiliasi harus Internal atau Eksternal.',
                'affiliation_type' => 'INTERNAL',
                'internal_type'    => null,
            ];
        }

        if ($aff === 'EXTERNAL') {
            return [
                'ok'               => true,
                'error'            => null,
                'affiliation_type' => 'EXTERNAL',
                'internal_type'    => null,
            ];
        }

        $internal = strtoupper(trim((string) ($rawInternal ?? '')));
        if ($internal === '') {
            if ($wasSubmitted) {
                return [
                    'ok'               => false,
                    'error'            => 'Pilih jenis afiliasi Internal: Mitra atau Cabang.',
                    'affiliation_type' => 'INTERNAL',
                    'internal_type'    => null,
                ];
            }

            return [
                'ok'               => true,
                'error'            => null,
                'affiliation_type' => 'INTERNAL',
                'internal_type'    => null,
            ];
        }

        if (! in_array($internal, ['MITRA', 'CABANG'], true)) {
            return [
                'ok'               => false,
                'error'            => 'Jenis afiliasi Internal harus Mitra atau Cabang.',
                'affiliation_type' => 'INTERNAL',
                'internal_type'    => null,
            ];
        }

        return [
            'ok'               => true,
            'error'            => null,
            'affiliation_type' => 'INTERNAL',
            'internal_type'    => $internal,
        ];
    }
}
