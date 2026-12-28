<?php

namespace App\Models;

use CodeIgniter\Model;

class AppSettingModel extends Model
{
    public const KEY_ONBOARDING_PUBLIC = 'onboarding_public_enabled';

    protected $table            = 'app_settings';
    protected $primaryKey       = 'setting_key';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $allowedFields    = [
        'setting_key',
        'setting_value',
        'updated_by',
        'updated_at',
    ];

    public function getValue(string $key, ?string $default = null): ?string
    {
        $row = $this->find($key);
        if ($row === null) {
            return $default;
        }

        return $row['setting_value'] !== null ? (string) $row['setting_value'] : $default;
    }

    public function isBoolEnabled(string $key, bool $default = true): bool
    {
        $raw = $this->getValue($key, $default ? '1' : '0');
        if ($raw === null) {
            return $default;
        }

        $normalized = strtolower(trim($raw));
        if (in_array($normalized, ['0', 'false', 'off', 'no', ''], true)) {
            return false;
        }

        return in_array($normalized, ['1', 'true', 'on', 'yes'], true);
    }

    public function setValue(string $key, string $value, ?int $updatedBy = null): void
    {
        $payload = [
            'setting_value' => $value,
            'updated_by'    => $updatedBy,
            'updated_at'    => gmdate('Y-m-d H:i:s'),
        ];

        if ($this->find($key) !== null) {
            $this->update($key, $payload);
            return;
        }

        $payload['setting_key'] = $key;
        $this->insert($payload);
    }
}
