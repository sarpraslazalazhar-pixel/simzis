<?php

namespace App\Libraries;

use App\Models\InvitationModel;
use App\Models\UserModel;
use App\Models\UserRoleAssignmentModel;
use Config\Database;
use RuntimeException;

class InvitationService
{
    private const EXPIRY_HOURS = 72;

    private InvitationModel $invitations;
    private AuditService $audit;

    public function __construct(?AuditService $audit = null)
    {
        $this->invitations = new InvitationModel();
        $this->audit       = $audit ?? new AuditService();
    }

    /**
     * Creates a single-use invitation storing only the SHA-256 hash of the token.
     *
     * @param array<string, mixed> $payload
     * @return array{invitation: array<string, mixed>, token: string}
     */
    public function create(array $payload, ?array $actor = null): array
    {
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash  = hash('sha256', $plainToken);
        $expiresAt  = gmdate('Y-m-d H:i:s', time() + (self::EXPIRY_HOURS * 3600));

        $insert = [
            'email'           => strtolower(trim((string) $payload['email'])),
            'full_name'       => trim((string) $payload['full_name']),
            'phone'           => ! empty($payload['phone']) ? trim((string) $payload['phone']) : null,
            'role_id'         => (int) $payload['role_id'],
            'scope_type'      => (string) ($payload['scope_type'] ?? 'GLOBAL'),
            'scope_unit_id'   => ! empty($payload['scope_unit_id']) ? (int) $payload['scope_unit_id'] : null,
            'scope_region_id' => ! empty($payload['scope_region_id']) ? (int) $payload['scope_region_id'] : null,
            'token_hash'      => $tokenHash,
            'status'          => 'SENT',
            'expires_at'      => $expiresAt,
            'reason'          => ! empty($payload['reason']) ? trim((string) $payload['reason']) : null,
            'invited_by'      => $actor['id'] ?? null,
        ];

        $id = $this->invitations->insert($insert, true);
        $row = $this->invitations->find($id);

        $this->audit->log(
            'INVITATION_CREATE',
            'INVITATION',
            (string) $id,
            'SUCCESS',
            $insert['reason'] ?? 'Undangan aktivasi akun dibuat',
            ['email' => $insert['email'], 'scope_type' => $insert['scope_type'], 'role_id' => $insert['role_id']],
            $actor
        );

        return ['invitation' => $row, 'token' => $plainToken];
    }

    /**
     * Returns valid invitation details if token is SENT and unexpired.
     *
     * @return array<string, mixed>|null
     */
    public function findValidByToken(string $plainToken): ?array
    {
        if (! ctype_xdigit($plainToken) || strlen($plainToken) !== 64) {
            return null;
        }

        $tokenHash = hash('sha256', $plainToken);
        $db        = Database::connect();
        $row       = $db->table('invitations i')
            ->select('i.*, r.name AS role_name, r.code AS role_code, u.name AS unit_name, rg.name AS region_name')
            ->join('roles r', 'r.id = i.role_id')
            ->join('mpz_units u', 'u.id = i.scope_unit_id', 'left')
            ->join('regions rg', 'rg.id = i.scope_region_id', 'left')
            ->where('i.token_hash', $tokenHash)
            ->get()
            ->getRowArray();

        if ($row === null || $row['status'] !== 'SENT') {
            return null;
        }

        if ($row['expires_at'] < gmdate('Y-m-d H:i:s')) {
            $this->invitations->update($row['id'], ['status' => 'EXPIRED']);
            return null;
        }

        return $row;
    }

    /**
     * Accepts a single-use token, creates the user with a hashed password, and grants the scoped role.
     *
     * @return array<string, mixed>
     */
    public function accept(string $plainToken, string $password, string $fullName): array
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $invitation = $this->findValidByToken($plainToken);
            if ($invitation === null) {
                throw new RuntimeException('Tautan undangan tidak valid, sudah digunakan, atau telah kedaluwarsa.');
            }

            $userModel = new UserModel();
            $existing  = $userModel->where('email', $invitation['email'])->first();
            if ($existing !== null) {
                throw new RuntimeException('Email ini sudah terdaftar sebagai akun. Minta Super Admin menambahkan penugasan peran langsung.');
            }

            $nowUtc = gmdate('Y-m-d H:i:s');
            $userId = $userModel->insert([
                'email'                 => $invitation['email'],
                'full_name'             => trim($fullName) !== '' ? trim($fullName) : $invitation['full_name'],
                'phone'                 => $invitation['phone'],
                'password_hash'         => password_hash($password, PASSWORD_DEFAULT),
                'status'                => 'ACTIVE',
                'email_verified_at'     => $nowUtc,
                'failed_login_attempts' => 0,
            ], true);

            $username = 'user-' . $userId;
            if ($userId === false || ! $userModel->update($userId, ['username' => $username])) {
                throw new RuntimeException('Gagal menyimpan akun baru.');
            }

            (new UserRoleAssignmentModel())->insert([
                'user_id'         => (int) $userId,
                'role_id'         => (int) $invitation['role_id'],
                'scope_type'      => $invitation['scope_type'],
                'scope_unit_id'   => $invitation['scope_unit_id'] ?: null,
                'scope_region_id' => $invitation['scope_region_id'] ?: null,
                'valid_from'      => date('Y-m-d'),
                'assigned_reason' => 'Aktivasi undangan #' . $invitation['id'],
                'assigned_by'     => $invitation['invited_by'] ?: null,
            ]);

            $this->invitations->update($invitation['id'], [
                'status'           => 'ACCEPTED',
                'accepted_at'      => $nowUtc,
                'accepted_user_id' => (int) $userId,
            ]);

            if ($db->transStatus() === false) {
                throw new RuntimeException('Gagal menyimpan aktivasi akun.');
            }

            $db->transCommit();

            $this->audit->log(
                'INVITATION_ACCEPT',
                'USER',
                (string) $userId,
                'SUCCESS',
                'Aktivasi akun melalui undangan terverifikasi',
                ['invitation_id' => (int) $invitation['id'], 'email' => $invitation['email']],
                ['id' => (int) $userId, 'email' => $invitation['email'], 'role_codes' => [$invitation['role_code']]]
            );

            return [
                'user_id'  => (int) $userId,
                'email'    => $invitation['email'],
                'username' => $username,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    public function revoke(int $invitationId, array $actor, string $reason): void
    {
        $invitation = $this->invitations->find($invitationId);
        if ($invitation === null || $invitation['status'] !== 'SENT') {
            throw new RuntimeException('Undangan tidak ditemukan atau sudah tidak aktif.');
        }

        $this->invitations->update($invitationId, [
            'status' => 'REVOKED',
            'reason' => trim($reason) !== '' ? trim($reason) : $invitation['reason'],
        ]);

        $this->audit->log(
            'INVITATION_REVOKE',
            'INVITATION',
            (string) $invitationId,
            'SUCCESS',
            $reason,
            ['email' => $invitation['email']],
            $actor
        );
    }
}
