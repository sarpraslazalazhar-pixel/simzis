<?php

namespace App\Libraries;

use App\Models\AuditEventModel;
use Config\Services;

class AuditService
{
    private const REDACTED_KEY_PATTERN = '/(password|pass|token|secret|account_number|rekening|enc|authorization|cookie)/i';

    private AuditEventModel $model;

    public function __construct(?AuditEventModel $model = null)
    {
        $this->model = $model ?? new AuditEventModel();
    }

    /**
     * Record an append-only audit event with sensitive keys redacted.
     *
     * @param array<string, mixed>|null $actor
     * @param array<string, mixed>      $metadata
     */
    public function log(
        string $action,
        string $entityType,
        ?string $entityId = null,
        string $result = 'SUCCESS',
        ?string $reason = null,
        array $metadata = [],
        ?array $actor = null
    ): void {
        $request = Services::request();
        $ip      = null;
        $agent   = null;

        if ($request !== null && method_exists($request, 'getIPAddress')) {
            $ip = substr((string) $request->getIPAddress(), 0, 64);
        }
        if ($request !== null && method_exists($request, 'getUserAgent')) {
            $agent = substr((string) $request->getUserAgent()->getAgentString(), 0, 255);
        }

        if ($actor === null) {
            $actor = session()->get('user_id') ? (new AuthService($this))->snapshotActor() : null;
        }

        $roles = $actor['role_codes'] ?? [];
        $sanitized = $this->sanitize($metadata);

        $this->model->insert([
            'occurred_at'     => gmdate('Y-m-d H:i:s'),
            'actor_user_id'   => $actor['id'] ?? null,
            'actor_email'     => $actor['email'] ?? null,
            'effective_roles' => ! empty($roles) ? implode(',', $roles) : null,
            'action'          => substr($action, 0, 80),
            'entity_type'     => substr($entityType, 0, 80),
            'entity_id'       => $entityId !== null ? substr($entityId, 0, 80) : null,
            'result'          => substr($result, 0, 30),
            'reason'          => $reason,
            'ip_address'      => $ip,
            'user_agent'      => $agent,
            'metadata_json'   => ! empty($sanitized) ? json_encode($sanitized, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function sanitize(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::REDACTED_KEY_PATTERN, $key) === 1) {
                $out[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $out[$key] = $this->sanitize($value);
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }
}
