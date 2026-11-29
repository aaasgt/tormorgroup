<?php

namespace Vaults\Momopay;

use Core\Database;

function ensureSchema(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $db = new Database;
    $statements = [
        "CREATE TABLE IF NOT EXISTS momopay_vaults (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            branch_id INT UNSIGNED NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_by BIGINT UNSIGNED NOT NULL,
            date_created DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_momopay_vault_branch (branch_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS momopay_movements (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            vault_id BIGINT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            movement_type VARCHAR(40) NOT NULL,
            source_type VARCHAR(40) NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(14,2) NOT NULL,
            memo VARCHAR(255) NULL,
            created_by BIGINT UNSIGNED NOT NULL,
            date_created DATETIME NOT NULL,
            date_updated DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_momopay_source (source_type, source_id),
            KEY idx_momopay_vault_date (vault_id, date_created),
            KEY idx_momopay_branch_date (branch_id, date_created)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS momopay_transfers (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            vault_id BIGINT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            amount DECIMAL(14,2) NOT NULL,
            first_party_id BIGINT UNSIGNED NOT NULL,
            recipient_user_id BIGINT UNSIGNED NOT NULL,
            recipient_sim_assignment_id BIGINT UNSIGNED NOT NULL,
            recipient_mtn_number VARCHAR(30) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'Pending First Party',
            first_party_proof VARCHAR(255) NULL,
            recipient_proof VARCHAR(255) NULL,
            initiated_by BIGINT UNSIGNED NOT NULL,
            first_party_submitted_at DATETIME NULL,
            reviewed_by BIGINT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            reject_reason TEXT NULL,
            notes TEXT NULL,
            date_created DATETIME NOT NULL,
            date_updated DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_momopay_transfer_branch_status (branch_id, status, date_created),
            KEY idx_momopay_transfer_parties (first_party_id, recipient_user_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS momopay_reconciliations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            vault_id BIGINT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            reconciliation_date DATE NOT NULL,
            system_balance DECIMAL(14,2) NOT NULL,
            counted_balance DECIMAL(14,2) NOT NULL,
            proof_image VARCHAR(255) NOT NULL,
            notes TEXT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'Pending Second Party',
            submitted_by BIGINT UNSIGNED NOT NULL,
            second_party_id BIGINT UNSIGNED NOT NULL,
            second_party_confirmed_by BIGINT UNSIGNED NULL,
            second_party_confirmed_at DATETIME NULL,
            assigned_higher_role_id BIGINT UNSIGNED NOT NULL,
            closed_by BIGINT UNSIGNED NULL,
            closed_at DATETIME NULL,
            reject_reason TEXT NULL,
            date_created DATETIME NOT NULL,
            date_updated DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_momopay_reconciliation_day (branch_id, reconciliation_date),
            KEY idx_momopay_reconciliation_status (branch_id, status, reconciliation_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS momopay_audit_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            branch_id INT UNSIGNED NOT NULL,
            entity_type VARCHAR(40) NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(60) NOT NULL,
            actor_id BIGINT UNSIGNED NOT NULL,
            details_json LONGTEXT NOT NULL,
            date_created DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_momopay_audit_branch_date (branch_id, date_created),
            KEY idx_momopay_audit_entity (entity_type, entity_id, date_created)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS momopay_notification_attempts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            branch_id INT UNSIGNED NOT NULL,
            record_type VARCHAR(50) NOT NULL,
            record_id BIGINT UNSIGNED NOT NULL,
            recipient_id BIGINT UNSIGNED NOT NULL,
            recipient_label VARCHAR(100) NOT NULL,
            notification_label VARCHAR(60) NOT NULL,
            next_action TEXT NOT NULL,
            details_json LONGTEXT NOT NULL,
            section VARCHAR(32) NOT NULL,
            result_status VARCHAR(16) NOT NULL,
            sent_count INT UNSIGNED NOT NULL DEFAULT 0,
            ready_count INT UNSIGNED NOT NULL DEFAULT 0,
            failed_count INT UNSIGNED NOT NULL DEFAULT 0,
            skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
            links_json LONGTEXT NULL,
            reasons_json LONGTEXT NULL,
            retry_of BIGINT UNSIGNED NULL,
            created_by BIGINT UNSIGNED NOT NULL,
            date_created DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_momopay_notification_branch_date (branch_id, date_created),
            KEY idx_momopay_notification_record (record_type, record_id, date_created),
            KEY idx_momopay_notification_retry (retry_of)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($statements as $statement) {
        $db->query($statement);
        if ($db->has_error) {
            throw new \RuntimeException('Unable to prepare Momopay e-Vault storage: ' . $db->error);
        }
    }
    ensureColumn($db, 'momopay_reconciliations', 'variance_reason', 'TEXT NULL');
    ensureColumn($db, 'momopay_reconciliations', 'proof_uploaded_by', 'BIGINT UNSIGNED NULL');
    ensureColumn($db, 'momopay_reconciliations', 'proof_uploaded_at', 'DATETIME NULL');
    $ready = true;
}

function ensureColumn(Database $db, string $table, string $column, string $definition): void
{
    $rows = $db->query(
        'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name
         LIMIT 1',
        ['table_name' => $table, 'column_name' => $column]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to inspect Momopay schema: ' . $db->error);
    }
    if ($rows) {
        return;
    }

    $db->query("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
    if ($db->has_error) {
        throw new \RuntimeException('Unable to update Momopay schema: ' . $db->error);
    }
}

function appendAuditEvent(
    Database $db,
    int $branchId,
    string $entityType,
    int $entityId,
    string $eventType,
    int $actorId,
    array $details = []
): void {
    if ($branchId <= 0 || $entityId <= 0 || $actorId <= 0 || trim($entityType) === '' || trim($eventType) === '') {
        throw new \InvalidArgumentException('A valid branch, record, event, and actor are required for Momopay audit history.');
    }
    $detailsJson = json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($detailsJson)) {
        throw new \RuntimeException('Unable to encode Momopay audit details.');
    }
    $db->query(
        'INSERT INTO momopay_audit_events
            (branch_id, entity_type, entity_id, event_type, actor_id, details_json, date_created)
         VALUES
            (:branch_id, :entity_type, :entity_id, :event_type, :actor_id, :details_json, :date_created)',
        [
            'branch_id' => $branchId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'details_json' => $detailsJson,
            'date_created' => date('Y-m-d H:i:s'),
        ]
    );
    if ($db->has_error) {
        throw new \RuntimeException('Unable to record Momopay audit history: ' . $db->error);
    }
}

function branchIdForUser(int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }
    $db = new Database;
    $rows = $db->query('SELECT branch_id FROM users WHERE id = :id LIMIT 1', ['id' => $userId]) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load your branch for Momopay e-Vault access: ' . $db->error);
    }
    return (int)($rows[0]->branch_id ?? 0);
}

function attentionCount(int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }

    ensureSchema();
    $isHigherRole = \user_can('is_admin') || \Vaults\userHasHigherRole($userId);
    $transferParams = [
        'first_party_id' => $userId,
        'recipient_id' => $userId,
    ];
    $initiatorClause = '';
    if ($isHigherRole) {
        $initiatorClause = " OR (initiated_by = :initiator_id AND status = 'Pending First Party')";
        $transferParams['initiator_id'] = $userId;
    }

    $db = new Database;
    $transferRows = $db->query(
        "SELECT COUNT(*) AS c
         FROM momopay_transfers
         WHERE (first_party_id = :first_party_id AND status = 'Pending First Party')
            OR (recipient_user_id = :recipient_id AND status = 'Pending Second Party')"
            . $initiatorClause,
        $transferParams
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to count Momopay transfer actions: ' . $db->error);
    }

    $reconciliationRows = $db->query(
        "SELECT COUNT(*) AS c
         FROM momopay_reconciliations
         WHERE (second_party_id = :second_party_id AND status = 'Pending Second Party')
            OR (assigned_higher_role_id = :higher_role_id AND status = 'Pending Higher Role')",
        ['second_party_id' => $userId, 'higher_role_id' => $userId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to count Momopay reconciliation actions: ' . $db->error);
    }

    return (int)($transferRows[0]->c ?? 0) + (int)($reconciliationRows[0]->c ?? 0);
}

function notifyActionRequired(
    int $recipientId,
    string $recordType,
    int $recordId,
    string $nextAction,
    array $details = [],
    string $section = 'transfers',
    int $branchId = 0,
    int $retryOf = 0
): void {
    if ($recipientId <= 0 || $recordId <= 0 || trim($nextAction) === '') {
        return;
    }

    $summary = [
        'sent' => 0,
        'ready' => 0,
        'failed' => 0,
        'skipped' => 0,
        'recipient_label' => 'assigned staff member',
        'links' => [],
        'reasons' => [],
    ];
    $details['Next action'] = $nextAction;

    try {
        $helperPath = realpath(__DIR__ . '/../../backoffice/helpers/whatsapp-notifications.php');
        if (!$helperPath || !is_file($helperPath)) {
            throw new \RuntimeException('The WhatsApp notification helper is unavailable.');
        }
        require_once $helperPath;
        if (!function_exists('backoffice_whatsapp_notify_transaction')
            || !function_exists('backoffice_whatsapp_flash_result')) {
            throw new \RuntimeException('The WhatsApp notification service is unavailable.');
        }

        $recipientBranchId = branchIdForUser($recipientId);
        $canOpenOperations = \Vaults\userHasHigherRole($recipientId);
        $viewUrl = $branchId > 0 && $recipientBranchId !== $branchId && $canOpenOperations
            ? rtrim(ROOT, '/') . '/admin/vaults/operations?tab=momopay&branch_id=' . $branchId
            : rtrim(ROOT, '/') . '/admin/back_office/list?vault_section=momopay&momopay_section='
                . rawurlencode($section) . '#vaults';
        $result = \backoffice_whatsapp_notify_transaction([
            'type' => 'Momopay e-Vault ' . $recordType,
            'id' => $recordId,
            'status' => 'Action required',
            'details' => $details,
            'view_url' => $viewUrl,
            'recipient_id' => $recipientId,
            'recipient_label' => 'assigned staff member',
            'notification_label' => 'ACTION REQUIRED',
            'flash' => false,
            'auto_send' => true,
        ]);
        \backoffice_whatsapp_flash_result($result);
        if ($branchId > 0) {
            try {
                $attemptId = recordNotificationAttempt(
                    $branchId,
                    $recordType,
                    $recordId,
                    $recipientId,
                    $nextAction,
                    $details,
                    $section,
                    $result,
                    $retryOf
                );
                if ($attemptId > 0) {
                    $status = notificationResultStatus($result);
                    $auditDb = new Database;
                    appendAuditEvent(
                        $auditDb,
                        $branchId,
                        'notification',
                        $attemptId,
                        'notification_' . $status,
                        (int)(\get_session()->id ?? 0),
                        ['record_type' => $recordType, 'record_id' => $recordId, 'recipient_id' => $recipientId]
                    );
                }
            } catch (\Throwable $e) {
                error_log('[momopay-whatsapp] Unable to persist notification attempt: ' . $e->getMessage());
            }
        }
        if ((int)($result['sent'] ?? 0) < 1) {
            error_log(
                '[momopay-whatsapp] Action notification was not delivered for '
                . $recordType . ' #' . $recordId
                . ' (ready=' . (int)($result['ready'] ?? 0)
                . ', failed=' . (int)($result['failed'] ?? 0)
                . ', skipped=' . (int)($result['skipped'] ?? 0) . ').'
            );
        }
    } catch (\Throwable $e) {
        error_log('[momopay-whatsapp] Unable to notify action recipient for ' . $recordType . ' #' . $recordId . ': ' . $e->getMessage());
        $summary['failed'] = 1;
        $summary['reasons'][] = 'WhatsApp notification could not be prepared.';
        if ($branchId > 0) {
            try {
                $attemptId = recordNotificationAttempt(
                    $branchId,
                    $recordType,
                    $recordId,
                    $recipientId,
                    $nextAction,
                    $details,
                    $section,
                    $summary,
                    $retryOf
                );
                if ($attemptId > 0) {
                    appendAuditEvent(
                        new Database,
                        $branchId,
                        'notification',
                        $attemptId,
                        'notification_failed',
                        (int)(\get_session()->id ?? 0),
                        ['record_type' => $recordType, 'record_id' => $recordId, 'recipient_id' => $recipientId]
                    );
                }
            } catch (\Throwable $loggingError) {
                error_log('[momopay-whatsapp] Unable to persist failed notification attempt: ' . $loggingError->getMessage());
            }
        }
        if (function_exists('backoffice_whatsapp_flash_result')) {
            \backoffice_whatsapp_flash_result($summary);
        }
    }
}

function notificationResultStatus(array $result): string
{
    $sent = (int)($result['sent'] ?? 0);
    $ready = (int)($result['ready'] ?? 0);
    $failed = (int)($result['failed'] ?? 0);
    $skipped = (int)($result['skipped'] ?? 0);
    if ($sent > 0 && $ready === 0 && $failed === 0 && $skipped === 0) {
        return 'sent';
    }
    if ($ready > 0) {
        return 'ready';
    }
    if ($failed > 0 && ($sent > 0 || $skipped > 0)) {
        return 'partial';
    }
    if ($failed > 0) {
        return 'failed';
    }
    return 'skipped';
}

function recordNotificationAttempt(
    int $branchId,
    string $recordType,
    int $recordId,
    int $recipientId,
    string $nextAction,
    array $details,
    string $section,
    array $result,
    int $retryOf = 0
): int {
    $actorId = (int)(\get_session()->id ?? 0);
    if ($branchId <= 0 || $recordId <= 0 || $recipientId <= 0 || $actorId <= 0) {
        throw new \InvalidArgumentException('A valid branch, record, recipient, and actor are required to log a WhatsApp attempt.');
    }
    $detailsJson = json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $linksJson = json_encode($result['links'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $reasonsJson = json_encode($result['reasons'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($detailsJson) || !is_string($linksJson) || !is_string($reasonsJson)) {
        throw new \RuntimeException('Unable to encode WhatsApp attempt details.');
    }

    $db = new Database;
    $db->query(
        'INSERT INTO momopay_notification_attempts
            (branch_id, record_type, record_id, recipient_id, recipient_label, notification_label,
             next_action, details_json, section, result_status, sent_count, ready_count, failed_count,
             skipped_count, links_json, reasons_json, retry_of, created_by, date_created)
         VALUES
            (:branch_id, :record_type, :record_id, :recipient_id, :recipient_label, :notification_label,
             :next_action, :details_json, :section, :result_status, :sent_count, :ready_count, :failed_count,
             :skipped_count, :links_json, :reasons_json, :retry_of, :created_by, :date_created)',
        [
            'branch_id' => $branchId,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'recipient_id' => $recipientId,
            'recipient_label' => (string)($result['recipient_label'] ?? 'assigned staff member'),
            'notification_label' => 'ACTION REQUIRED',
            'next_action' => $nextAction,
            'details_json' => $detailsJson,
            'section' => $section,
            'result_status' => notificationResultStatus($result),
            'sent_count' => (int)($result['sent'] ?? 0),
            'ready_count' => (int)($result['ready'] ?? 0),
            'failed_count' => (int)($result['failed'] ?? 0),
            'skipped_count' => (int)($result['skipped'] ?? 0),
            'links_json' => $linksJson,
            'reasons_json' => $reasonsJson,
            'retry_of' => $retryOf > 0 ? $retryOf : null,
            'created_by' => $actorId,
            'date_created' => date('Y-m-d H:i:s'),
        ]
    );
    if ($db->has_error) {
        throw new \RuntimeException('Unable to save the WhatsApp attempt: ' . $db->error);
    }
    return (int)$db->insert_id;
}

function notificationRows(int $branchId, int $limit = 30): array
{
    ensureSchema();
    $limit = max(1, min(100, $limit));
    $db = new Database;
    $rows = $db->query(
        "SELECT n.*, u.first_name AS recipient_first_name, u.last_name AS recipient_last_name,
                CASE
                    WHEN n.result_status <> 'sent' AND n.sent_count = 0
                     AND NOT EXISTS (
                         SELECT 1 FROM momopay_notification_attempts newer
                         WHERE newer.branch_id = n.branch_id
                           AND newer.record_type = n.record_type
                           AND newer.record_id = n.record_id
                           AND (newer.date_created > n.date_created
                             OR (newer.date_created = n.date_created AND newer.id > n.id))
                     )
                     AND n.record_type = 'transfer'
                     AND ((t.status = 'Pending First Party' AND n.recipient_id = t.first_party_id)
                       OR (t.status = 'Pending Second Party' AND n.recipient_id = t.recipient_user_id))
                    THEN 1
                    WHEN n.result_status <> 'sent' AND n.sent_count = 0
                     AND NOT EXISTS (
                         SELECT 1 FROM momopay_notification_attempts newer
                         WHERE newer.branch_id = n.branch_id
                           AND newer.record_type = n.record_type
                           AND newer.record_id = n.record_id
                           AND (newer.date_created > n.date_created
                             OR (newer.date_created = n.date_created AND newer.id > n.id))
                     )
                     AND n.record_type = 'end-of-day reconciliation'
                     AND ((r.status = 'Pending Second Party' AND n.recipient_id = r.second_party_id)
                       OR (r.status = 'Pending Higher Role' AND n.recipient_id = r.assigned_higher_role_id)
                       OR (r.status = 'Rejected' AND n.recipient_id = r.submitted_by))
                    THEN 1
                    ELSE 0
                END AS retry_available
         FROM momopay_notification_attempts n
         LEFT JOIN users u ON u.id = n.recipient_id
         LEFT JOIN momopay_transfers t
           ON n.record_type = 'transfer' AND t.id = n.record_id AND t.branch_id = n.branch_id
         LEFT JOIN momopay_reconciliations r
           ON n.record_type = 'end-of-day reconciliation' AND r.id = n.record_id AND r.branch_id = n.branch_id
         WHERE n.branch_id = :branch_id
         ORDER BY n.date_created DESC, n.id DESC
         LIMIT {$limit}",
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load Momopay WhatsApp history: ' . $db->error);
    }
    return $rows;
}

function notificationAttempt(int $branchId, int $attemptId)
{
    if ($branchId <= 0 || $attemptId <= 0) {
        return null;
    }
    ensureSchema();
    $db = new Database;
    $rows = $db->query(
        'SELECT * FROM momopay_notification_attempts
         WHERE branch_id = :branch_id AND id = :id LIMIT 1',
        ['branch_id' => $branchId, 'id' => $attemptId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load the WhatsApp retry request: ' . $db->error);
    }
    return $rows[0] ?? null;
}

function auditRows(int $branchId, int $limit = 50): array
{
    ensureSchema();
    $limit = max(1, min(100, $limit));
    $db = new Database;
    $rows = $db->query(
        "SELECT a.*, u.first_name, u.last_name
         FROM momopay_audit_events a
         LEFT JOIN users u ON u.id = a.actor_id
         WHERE a.branch_id = :branch_id
         ORDER BY a.date_created DESC, a.id DESC
         LIMIT {$limit}",
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load Momopay audit history: ' . $db->error);
    }
    return $rows;
}

function notificationRetryIsCurrent(int $branchId, int $attemptId, int $recipientId): bool
{
    if ($branchId <= 0 || $attemptId <= 0 || $recipientId <= 0) {
        return false;
    }
    $db = new Database;
    $rows = $db->query(
        "SELECT CASE
            WHEN n.result_status <> 'sent' AND n.sent_count = 0
             AND NOT EXISTS (
                 SELECT 1 FROM momopay_notification_attempts newer
                 WHERE newer.branch_id = n.branch_id
                   AND newer.record_type = n.record_type
                   AND newer.record_id = n.record_id
                   AND (newer.date_created > n.date_created
                     OR (newer.date_created = n.date_created AND newer.id > n.id))
             )
             AND n.record_type = 'transfer'
             AND ((t.status = 'Pending First Party' AND n.recipient_id = t.first_party_id)
               OR (t.status = 'Pending Second Party' AND n.recipient_id = t.recipient_user_id))
            THEN 1
            WHEN n.result_status <> 'sent' AND n.sent_count = 0
             AND NOT EXISTS (
                 SELECT 1 FROM momopay_notification_attempts newer
                 WHERE newer.branch_id = n.branch_id
                   AND newer.record_type = n.record_type
                   AND newer.record_id = n.record_id
                   AND (newer.date_created > n.date_created
                     OR (newer.date_created = n.date_created AND newer.id > n.id))
             )
             AND n.record_type = 'end-of-day reconciliation'
             AND ((r.status = 'Pending Second Party' AND n.recipient_id = r.second_party_id)
               OR (r.status = 'Pending Higher Role' AND n.recipient_id = r.assigned_higher_role_id)
               OR (r.status = 'Rejected' AND n.recipient_id = r.submitted_by))
            THEN 1
            ELSE 0
         END AS retry_available
         FROM momopay_notification_attempts n
         LEFT JOIN momopay_transfers t
           ON n.record_type = 'transfer' AND t.id = n.record_id AND t.branch_id = n.branch_id
         LEFT JOIN momopay_reconciliations r
           ON n.record_type = 'end-of-day reconciliation' AND r.id = n.record_id AND r.branch_id = n.branch_id
         WHERE n.id = :attempt_id AND n.branch_id = :branch_id AND n.recipient_id = :recipient_id
           AND n.result_status <> 'sent' AND n.sent_count = 0
         LIMIT 1",
        ['attempt_id' => $attemptId, 'branch_id' => $branchId, 'recipient_id' => $recipientId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to validate the WhatsApp retry: ' . $db->error);
    }
    return (int)($rows[0]->retry_available ?? 0) === 1;
}

function canAccessBranch(int $userId, int $branchId): bool
{
    if ($userId <= 0 || $branchId <= 0) {
        return false;
    }
    return \user_can('is_admin') || branchIdForUser($userId) === $branchId;
}

function vaultForBranch(int $branchId)
{
    ensureSchema();
    if ($branchId <= 0) {
        return null;
    }
    $db = new Database;
    $rows = $db->query(
        'SELECT v.*, b.name AS branch_name
         FROM momopay_vaults v
         LEFT JOIN branches b ON b.id = v.branch_id
         WHERE v.branch_id = :branch_id AND v.active = 1
         LIMIT 1',
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load the branch Momopay e-Vault: ' . $db->error);
    }
    return $rows[0] ?? null;
}

function branchVaultRows(): array
{
    ensureSchema();
    $db = new Database;
    $rows = $db->query(
        "SELECT b.id AS branch_id, b.name AS branch_name,
                v.id AS vault_id, v.active AS vault_active, v.date_created AS vault_created_at,
                COALESCE(SUM(m.amount), 0) AS balance
         FROM branches b
         LEFT JOIN momopay_vaults v ON v.branch_id = b.id
         LEFT JOIN momopay_movements m ON m.vault_id = v.id
         WHERE b.active = 1 AND b.deleted = 0
         GROUP BY b.id, b.name, v.id, v.active, v.date_created
         ORDER BY b.name, b.id"
    );
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load branch Momopay e-Vaults: ' . $db->error);
    }
    return $rows ?: [];
}

function createVault(int $branchId, int $actorId)
{
    ensureSchema();
    if ($branchId <= 0 || $actorId <= 0) {
        throw new \InvalidArgumentException('Select a branch and a valid staff member to create its Momopay e-Vault.');
    }
    $db = new Database;
    $branches = $db->query(
        'SELECT id FROM branches WHERE id = :branch_id AND active = 1 AND deleted = 0 LIMIT 1',
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to validate the selected branch: ' . $db->error);
    }
    if (!$branches) {
        throw new \InvalidArgumentException('Choose an active branch to create its Momopay e-Vault.');
    }
    $existing = $db->query(
        'SELECT id, active FROM momopay_vaults WHERE branch_id = :branch_id LIMIT 1',
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to check whether this branch already has a Momopay e-Vault: ' . $db->error);
    }
    if ($existing) {
        throw new \InvalidArgumentException('This branch already has a Momopay e-Vault.');
    }
    $db->query(
        'INSERT INTO momopay_vaults (branch_id, active, created_by, date_created)
         VALUES (:branch_id, 1, :created_by, :date_created)',
        [
            'branch_id' => $branchId,
            'created_by' => $actorId,
            'date_created' => date('Y-m-d H:i:s'),
        ]
    );
    if ($db->has_error || $db->insert_id <= 0) {
        throw new \RuntimeException('Unable to create the branch Momopay e-Vault: ' . ((string)$db->error ?: 'the database did not return a generated vault ID.'));
    }
    $vault = vaultForBranch($branchId);
    if (!$vault) {
        throw new \RuntimeException('The Momopay e-Vault was created but could not be loaded.');
    }
    return $vault;
}

function balance(int $vaultId): float
{
    ensureSchema();
    if ($vaultId <= 0) {
        return 0.0;
    }
    $db = new Database;
    $rows = $db->query(
        'SELECT COALESCE(SUM(amount), 0) AS balance FROM momopay_movements WHERE vault_id = :vault_id',
        ['vault_id' => $vaultId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to calculate the Momopay e-Vault balance: ' . $db->error);
    }
    return round((float)($rows[0]->balance ?? 0), 2);
}

function branchSummary(int $branchId): ?array
{
    $vault = vaultForBranch($branchId);
    if (!$vault) {
        return null;
    }
    $db = new Database;
    $rows = $db->query(
        "SELECT
            COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) AS total_credits,
            COALESCE(SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END), 0) AS total_debits,
            COALESCE(SUM(CASE WHEN date_created >= :credits_month_start AND amount > 0 THEN amount ELSE 0 END), 0) AS month_credits,
            COALESCE(SUM(CASE WHEN date_created >= :debits_month_start AND amount < 0 THEN -amount ELSE 0 END), 0) AS month_debits
         FROM momopay_movements WHERE vault_id = :vault_id",
        [
            'credits_month_start' => date('Y-m-01 00:00:00'),
            'debits_month_start' => date('Y-m-01 00:00:00'),
            'vault_id' => (int)$vault->id,
        ]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load Momopay e-Vault metrics: ' . $db->error);
    }
    $workflowRows = $db->query(
        "SELECT
            (SELECT COALESCE(SUM(amount), 0) FROM momopay_transfers
             WHERE vault_id = :reserved_vault_id AND status IN ('Pending First Party', 'Pending Second Party')) AS reserved_balance,
            (SELECT COUNT(*) FROM momopay_transfers
             WHERE branch_id = :first_branch_id AND status = 'Pending First Party') AS pending_first_party,
            (SELECT COUNT(*) FROM momopay_transfers
             WHERE branch_id = :second_branch_id AND status = 'Pending Second Party') AS pending_second_party,
            (SELECT AVG(TIMESTAMPDIFF(MINUTE, date_created, reviewed_at)) FROM momopay_transfers
             WHERE branch_id = :completed_branch_id AND status = 'Approved'
               AND reviewed_at >= :completed_since AND reviewed_at IS NOT NULL) AS avg_completion_minutes",
        [
            'reserved_vault_id' => (int)$vault->id,
            'first_branch_id' => $branchId,
            'second_branch_id' => $branchId,
            'completed_branch_id' => $branchId,
            'completed_since' => date('Y-m-d H:i:s', strtotime('-30 days')),
        ]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load Momopay workflow metrics: ' . $db->error);
    }
    $varianceRows = $db->query(
        "SELECT COUNT(*) AS reconciliation_count,
                COALESCE(SUM(ABS(counted_balance - system_balance)), 0) AS total_abs_variance
         FROM momopay_reconciliations
         WHERE branch_id = :branch_id AND status = 'Closed'
           AND reconciliation_date >= :month_start",
        ['branch_id' => $branchId, 'month_start' => date('Y-m-01')]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load Momopay reconciliation metrics: ' . $db->error);
    }
    $balance = balance((int)$vault->id);
    $reserved = (float)($workflowRows[0]->reserved_balance ?? 0);
    return [
        'vault' => $vault,
        'balance' => $balance,
        'reserved_balance' => $reserved,
        'available_balance' => max(0, round($balance - $reserved, 2)),
        'total_credits' => (float)($rows[0]->total_credits ?? 0),
        'total_debits' => (float)($rows[0]->total_debits ?? 0),
        'month_credits' => (float)($rows[0]->month_credits ?? 0),
        'month_debits' => (float)($rows[0]->month_debits ?? 0),
        'pending_first_party' => (int)($workflowRows[0]->pending_first_party ?? 0),
        'pending_second_party' => (int)($workflowRows[0]->pending_second_party ?? 0),
        'avg_completion_minutes' => (float)($workflowRows[0]->avg_completion_minutes ?? 0),
        'month_closed_reconciliations' => (int)($varianceRows[0]->reconciliation_count ?? 0),
        'month_abs_variance' => (float)($varianceRows[0]->total_abs_variance ?? 0),
    ];
}

function monthlyVarianceTrend(int $branchId, int $months = 6): array
{
    if ($branchId <= 0) {
        return [];
    }
    ensureSchema();
    $months = max(1, min(24, $months));
    $currentMonth = strtotime(date('Y-m-01'));
    $startMonth = date('Y-m-01', strtotime('-' . ($months - 1) . ' months', $currentMonth));
    $db = new Database;
    $rows = $db->query(
        "SELECT DATE_FORMAT(reconciliation_date, '%Y-%m') AS month_key,
                COUNT(*) AS reconciliation_count,
                COALESCE(SUM(ABS(counted_balance - system_balance)), 0) AS total_abs_variance,
                COALESCE(SUM(counted_balance - system_balance), 0) AS net_variance
         FROM momopay_reconciliations
         WHERE branch_id = :branch_id AND status = 'Closed'
           AND reconciliation_date >= :start_month
         GROUP BY DATE_FORMAT(reconciliation_date, '%Y-%m')
         ORDER BY month_key",
        ['branch_id' => $branchId, 'start_month' => $startMonth]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load Momopay reconciliation variance trend: ' . $db->error);
    }

    $byMonth = [];
    foreach ($rows as $row) {
        $byMonth[(string)$row->month_key] = $row;
    }
    $trend = [];
    for ($offset = $months - 1; $offset >= 0; $offset--) {
        $monthKey = date('Y-m', strtotime('-' . $offset . ' months', $currentMonth));
        $row = $byMonth[$monthKey] ?? null;
        $trend[] = (object)[
            'month_key' => $monthKey,
            'month_label' => date('M Y', strtotime($monthKey . '-01')),
            'reconciliation_count' => (int)($row->reconciliation_count ?? 0),
            'total_abs_variance' => (float)($row->total_abs_variance ?? 0),
            'net_variance' => (float)($row->net_variance ?? 0),
        ];
    }
    return $trend;
}

function recordSourceAmount(int $branchId, string $sourceType, int $sourceId, float $amount, int $actorId, string $memo): void
{
    if ($branchId <= 0 || $sourceId <= 0 || $actorId <= 0 || !is_finite($amount)) {
        throw new \InvalidArgumentException('A valid branch, source, amount, and user are required for a Momopay ledger entry.');
    }
    if (!in_array($sourceType, ['ezwich_transfer', 'ezwich_withdrawal', 'commission'], true)) {
        throw new \InvalidArgumentException('Unsupported Momopay credit source.');
    }
    $amount = round(max(0, $amount), 2);
    $vault = vaultForBranch($branchId);
    if (!$vault) {
        throw new \RuntimeException('This branch does not have an active Momopay e-Vault yet. Create it from Vaults Operations before posting funds.');
    }
    $db = new Database;
    $db->query(
        'INSERT INTO momopay_movements
            (vault_id, branch_id, movement_type, source_type, source_id, amount, memo, created_by, date_created)
         VALUES
            (:vault_id, :branch_id, :movement_type, :source_type, :source_id, :amount, :memo, :created_by, :date_created)
         ON DUPLICATE KEY UPDATE
            vault_id = VALUES(vault_id), branch_id = VALUES(branch_id), movement_type = VALUES(movement_type),
            amount = VALUES(amount), memo = VALUES(memo), date_updated = VALUES(date_created)',
        [
            'vault_id' => (int)$vault->id,
            'branch_id' => $branchId,
            'movement_type' => $sourceType,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'amount' => $amount,
            'memo' => substr($memo, 0, 255),
            'created_by' => $actorId,
            'date_created' => date('Y-m-d H:i:s'),
        ]
    );
    if ($db->has_error) {
        throw new \RuntimeException('Unable to record the Momopay e-Vault credit: ' . $db->error);
    }
}

function staffMtnAccounts(int $branchId): array
{
    ensureSchema();
    $db = new Database;
    $rows = $db->query(
        "SELECT s.id AS sim_assignment_id, s.user_id, s.phone_number,
                u.first_name, u.last_name, u.branch_id
         FROM user_sim_assignments s
         INNER JOIN users u ON u.id = s.user_id
         WHERE u.branch_id = :branch_id
           AND u.deleted = 0 AND (u.disabled IS NULL OR u.disabled = 0)
           AND UPPER(TRIM(s.network)) = 'MTN'
           AND TRIM(COALESCE(s.phone_number, '')) <> ''
           AND s.deleted = 0 AND (s.disabled IS NULL OR s.disabled = 0)
         ORDER BY u.first_name, u.last_name, s.id",
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load branch staff MTN SIM assignments: ' . $db->error);
    }
    return $rows;
}

function branchStaff(int $branchId): array
{
    $db = new Database;
    $rows = $db->query(
        'SELECT id, first_name, last_name
         FROM users
         WHERE branch_id = :branch_id AND deleted = 0 AND (disabled IS NULL OR disabled = 0)
         ORDER BY first_name, last_name',
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load active staff in your branch: ' . $db->error);
    }
    return $rows;
}

function branchStaffWithTodayCashdrawer(int $branchId): array
{
    $db = new Database;
    $today = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Accra')))->format('Y-m-d');
    $rows = $db->query(
        'SELECT DISTINCT u.id, u.first_name, u.last_name
         FROM users u
         INNER JOIN cashdrawers c ON c.user_id = u.id AND DATE(c.date_created) = :today
         WHERE u.branch_id = :branch_id AND u.deleted = 0 AND (u.disabled IS NULL OR u.disabled = 0)
         ORDER BY u.first_name, u.last_name',
        ['today' => $today, 'branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load branch staff with today’s cashdrawer: ' . $db->error);
    }
    return $rows;
}

function staffMtnAccountsWithTodayCashdrawer(int $branchId): array
{
    ensureSchema();
    $db = new Database;
    $today = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Accra')))->format('Y-m-d');
    $rows = $db->query(
        "SELECT DISTINCT s.id AS sim_assignment_id, s.user_id, s.phone_number,
                u.first_name, u.last_name, u.branch_id
         FROM user_sim_assignments s
         INNER JOIN users u ON u.id = s.user_id
         INNER JOIN cashdrawers c ON c.user_id = u.id AND DATE(c.date_created) = :today
         WHERE u.branch_id = :branch_id
           AND u.deleted = 0 AND (u.disabled IS NULL OR u.disabled = 0)
           AND UPPER(TRIM(s.network)) = 'MTN'
           AND TRIM(COALESCE(s.phone_number, '')) <> ''
           AND s.deleted = 0 AND (s.disabled IS NULL OR s.disabled = 0)
         ORDER BY u.first_name, u.last_name, s.id",
        ['today' => $today, 'branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load today’s branch staff MTN SIM assignments: ' . $db->error);
    }
    return $rows;
}

function hasTodayCashdrawer(int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    $db = new Database;
    $today = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Accra')))->format('Y-m-d');
    $rows = $db->query(
        'SELECT id FROM cashdrawers
         WHERE user_id = :user_id AND DATE(date_created) = :today
         ORDER BY id DESC LIMIT 1',
        ['user_id' => $userId, 'today' => $today]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to verify today’s staff cashdrawer: ' . $db->error);
    }
    return !empty($rows);
}

function cashdrawerPanelHtml(int $branchId): string
{
    $summary = branchSummary($branchId);
    if (!$summary) {
        return '';
    }
    $escape = static function ($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };
    $movements = movementRows((int)$summary['vault']->id, 4);
    $html = '<section class="momopay-cashdrawer-panel card border-0 shadow-sm my-3"><div class="card-body">';
    $html .= '<div class="d-flex flex-wrap justify-content-between align-items-center gap-3">';
    $html .= '<div><div class="small text-uppercase fw-semibold text-muted"><i class="fa fa-mobile-screen-button me-1" aria-hidden="true"></i> Branch Momopay e-Vault</div>';
    $html .= '<div class="h4 mb-0 mt-1">GH₵ ' . number_format((float)$summary['balance'], 2) . '</div>';
    $html .= '<div class="small text-muted">Shared balance for ' . $escape($summary['vault']->branch_name ?? 'this branch') . '</div></div>';
    $html .= '<a class="btn btn-outline-primary btn-sm" href="' . $escape(ROOT . '/admin/vaults?tab=momopay') . '">Open e-Vault statement <i class="fa fa-arrow-up-right-from-square ms-1" aria-hidden="true"></i></a>';
    $html .= '</div>';
    if ($movements) {
        $html .= '<div class="table-responsive mt-3"><table class="table table-sm mb-0"><thead><tr><th>Recent activity</th><th>Date</th><th class="text-end">Amount</th></tr></thead><tbody>';
        foreach ($movements as $movement) {
            $label = match ((string)$movement->movement_type) {
                'ezwich_transfer' => 'eZwich transfer',
                'ezwich_withdrawal' => 'eZwich withdrawal',
                'commission' => 'Approved commission',
                'transfer' => 'MTN payout',
                default => ucwords(str_replace('_', ' ', (string)$movement->movement_type)),
            };
            $amount = (float)$movement->amount;
            $html .= '<tr><td>' . $escape($label) . ' · #' . (int)$movement->source_id . '</td>';
            $html .= '<td>' . $escape(date('j M Y H:i', strtotime((string)$movement->date_created))) . '</td>';
            $html .= '<td class="text-end fw-semibold ' . ($amount < 0 ? 'text-danger' : 'text-success') . '">' . ($amount < 0 ? '−' : '+') . 'GH₵ ' . number_format(abs($amount), 2) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
    } else {
        $html .= '<div class="small text-muted mt-3">No e-Vault movements recorded yet.</div>';
    }
    return $html . '</div></section>';
}

function movementRows(int $vaultId, int $limit = 50, int $offset = 0, array $filters = []): array
{
    ensureSchema();
    $limit = max(1, min(100, $limit));
    $offset = max(0, $offset);
    [$where, $params] = movementGridWhere($vaultId, $filters);
    $db = new Database;
    $rows = $db->query(
        "SELECT m.*, u.first_name, u.last_name,
                t.first_party_proof AS transfer_first_party_proof,
                t.recipient_proof AS transfer_recipient_proof,
                t.recipient_mtn_number AS transfer_mtn_number,
                f.first_name AS transfer_first_party_first_name,
                f.last_name AS transfer_first_party_last_name,
                r.first_name AS transfer_recipient_first_name,
                r.last_name AS transfer_recipient_last_name
         FROM momopay_movements m
         LEFT JOIN users u ON u.id = m.created_by
         LEFT JOIN momopay_transfers t
           ON m.movement_type = 'transfer' AND m.source_type = 'transfer' AND t.id = m.source_id
         LEFT JOIN users f ON f.id = t.first_party_id
         LEFT JOIN users r ON r.id = t.recipient_user_id
         WHERE {$where}
         ORDER BY m.date_created DESC, m.id DESC
         LIMIT {$limit} OFFSET {$offset}",
        $params
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load Momopay e-Vault activity: ' . $db->error);
    }
    return $rows;
}

function movementRowsCount(int $vaultId, array $filters = []): int
{
    ensureSchema();
    [$where, $params] = movementGridWhere($vaultId, $filters);
    $db = new Database;
    $rows = $db->query(
        "SELECT COUNT(*) AS total
         FROM momopay_movements m
         LEFT JOIN users u ON u.id = m.created_by
         WHERE {$where}",
        $params
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to count Momopay e-Vault activity: ' . $db->error);
    }
    return (int)($rows[0]->total ?? 0);
}

function movementGridWhere(int $vaultId, array $filters): array
{
    $where = ['m.vault_id = :vault_id', 'm.amount <> 0'];
    $params = ['vault_id' => $vaultId];
    $search = trim(substr((string)($filters['search'] ?? ''), 0, 100));
    if ($search !== '') {
        $where[] = "(CAST(m.id AS CHAR) LIKE :search_id
            OR CAST(m.source_id AS CHAR) LIKE :search_source
            OR m.memo LIKE :search_memo
            OR m.movement_type LIKE :search_type
            OR CONCAT_WS(' ', u.first_name, u.last_name) LIKE :search_user)";
        foreach (['id', 'source', 'memo', 'type', 'user'] as $searchField) {
            $params['search_' . $searchField] = '%' . $search . '%';
        }
    }
    $type = trim((string)($filters['type'] ?? ''));
    if (in_array($type, ['ezwich_transfer', 'ezwich_withdrawal', 'commission', 'transfer'], true)) {
        $where[] = 'm.movement_type = :movement_type';
        $params['movement_type'] = $type;
    }
    $direction = trim((string)($filters['direction'] ?? ''));
    if ($direction === 'in') {
        $where[] = 'm.amount > 0';
    } elseif ($direction === 'out') {
        $where[] = 'm.amount < 0';
    }
    $dateFrom = validMomopayGridDate($filters['date_from'] ?? '');
    if ($dateFrom !== '') {
        $where[] = 'm.date_created >= :date_from';
        $params['date_from'] = $dateFrom . ' 00:00:00';
    }
    $dateTo = validMomopayGridDate($filters['date_to'] ?? '');
    if ($dateTo !== '') {
        $where[] = 'm.date_created < :date_to';
        $params['date_to'] = date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00';
    }
    return [implode(' AND ', $where), $params];
}

function transferRows(int $branchId, int $limit = 25, int $offset = 0, array $filters = []): array
{
    ensureSchema();
    $limit = max(1, min(100, $limit));
    $offset = max(0, $offset);
    [$where, $params] = transferGridWhere($branchId, $filters);
    $db = new Database;
    $rows = $db->query(
        "SELECT t.*,
                CASE
                    WHEN t.status = 'Pending First Party'
                        THEN TIMESTAMPDIFF(HOUR, t.date_created, NOW())
                    WHEN t.status = 'Pending Second Party'
                        THEN TIMESTAMPDIFF(HOUR, COALESCE(t.first_party_submitted_at, t.date_created), NOW())
                    ELSE NULL
                END AS waiting_hours,
                i.first_name AS initiator_first_name, i.last_name AS initiator_last_name,
                f.first_name AS first_party_first_name, f.last_name AS first_party_last_name,
                r.first_name AS recipient_first_name, r.last_name AS recipient_last_name,
                reviewer.first_name AS reviewer_first_name, reviewer.last_name AS reviewer_last_name
         FROM momopay_transfers t
         LEFT JOIN users i ON i.id = t.initiated_by
         LEFT JOIN users f ON f.id = t.first_party_id
         LEFT JOIN users r ON r.id = t.recipient_user_id
         LEFT JOIN users reviewer ON reviewer.id = t.reviewed_by
         WHERE {$where}
         ORDER BY CASE WHEN t.status IN ('Pending First Party', 'Pending Second Party') THEN 0 ELSE 1 END,
                  waiting_hours DESC, t.date_created DESC, t.id DESC
         LIMIT {$limit} OFFSET {$offset}",
        $params
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load branch Momopay transfers: ' . $db->error);
    }
    return $rows;
}

function transferRowsCount(int $branchId, array $filters = []): int
{
    ensureSchema();
    [$where, $params] = transferGridWhere($branchId, $filters);
    $db = new Database;
    $rows = $db->query(
        "SELECT COUNT(*) AS total
         FROM momopay_transfers t
         LEFT JOIN users i ON i.id = t.initiated_by
         LEFT JOIN users f ON f.id = t.first_party_id
         LEFT JOIN users r ON r.id = t.recipient_user_id
         WHERE {$where}",
        $params
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to count branch Momopay transfers: ' . $db->error);
    }
    return (int)($rows[0]->total ?? 0);
}

function transferGridWhere(int $branchId, array $filters): array
{
    $where = ['t.branch_id = :branch_id'];
    $params = ['branch_id' => $branchId];
    $search = trim(substr((string)($filters['search'] ?? ''), 0, 100));
    if ($search !== '') {
        $where[] = "(CAST(t.id AS CHAR) LIKE :search_id
            OR CAST(t.amount AS CHAR) LIKE :search_amount
            OR t.recipient_mtn_number LIKE :search_phone
            OR t.notes LIKE :search_notes
            OR CONCAT_WS(' ', i.first_name, i.last_name) LIKE :search_initiator
            OR CONCAT_WS(' ', f.first_name, f.last_name) LIKE :search_sender
            OR CONCAT_WS(' ', r.first_name, r.last_name) LIKE :search_recipient)";
        foreach (['id', 'amount', 'phone', 'notes', 'initiator', 'sender', 'recipient'] as $searchField) {
            $params['search_' . $searchField] = '%' . $search . '%';
        }
    }
    $status = trim((string)($filters['status'] ?? ''));
    if (in_array($status, ['Pending First Party', 'Pending Second Party', 'Approved', 'Rejected'], true)) {
        $where[] = 't.status = :status';
        $params['status'] = $status;
    }
    $dateFrom = validMomopayGridDate($filters['date_from'] ?? '');
    if ($dateFrom !== '') {
        $where[] = 't.date_created >= :date_from';
        $params['date_from'] = $dateFrom . ' 00:00:00';
    }
    $dateTo = validMomopayGridDate($filters['date_to'] ?? '');
    if ($dateTo !== '') {
        $where[] = 't.date_created < :date_to';
        $params['date_to'] = date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00';
    }
    return [implode(' AND ', $where), $params];
}

function validMomopayGridDate($value): string
{
    $value = trim((string)$value);
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : '';
}

function gridResponseFragment(string $html, string $grid): string
{
    if (!in_array($grid, ['transfers', 'statement'], true) || !class_exists(\DOMDocument::class)) {
        throw new \RuntimeException('Unable to build the Momopay list response.');
    }

    $document = new \DOMDocument('1.0', 'UTF-8');
    $previousErrorMode = libxml_use_internal_errors(true);
    try {
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);
    }
    if (!$loaded) {
        throw new \RuntimeException('Unable to parse the Momopay list response.');
    }

    $xpath = new \DOMXPath($document);
    $tables = $xpath->query('//table[@data-momopay-grid="' . $grid . '"]');
    $table = $tables ? $tables->item(0) : null;
    if (!$table) {
        throw new \RuntimeException('The Momopay list response did not contain its table.');
    }

    $fragment = $document->saveHTML($table);
    $modalPrefix = $grid === 'transfers' ? 'transfer-' : 'statement-';
    $modals = $xpath->query('//*[@data-momopay-modal]');
    if ($modals) {
        foreach ($modals as $modal) {
            if ($modal instanceof \DOMElement
                && str_starts_with($modal->getAttribute('data-momopay-modal'), $modalPrefix)) {
                $fragment .= $document->saveHTML($modal);
            }
        }
    }
    return $fragment;
}

function pendingTransferCount(int $branchId): int
{
    ensureSchema();
    $db = new Database;
    $rows = $db->query(
        "SELECT COUNT(*) AS total
         FROM momopay_transfers
         WHERE branch_id = :branch_id AND status IN ('Pending First Party', 'Pending Second Party')",
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to count pending branch Momopay transfers: ' . $db->error);
    }
    return (int)($rows[0]->total ?? 0);
}

function reconciliationRows(int $branchId): array
{
    ensureSchema();
    $db = new Database;
    $rows = $db->query(
        "SELECT r.*,
                s.first_name AS submitter_first_name, s.last_name AS submitter_last_name,
                p.first_name AS second_party_first_name, p.last_name AS second_party_last_name,
                h.first_name AS higher_first_name, h.last_name AS higher_last_name,
                proof_user.first_name AS proof_uploader_first_name,
                proof_user.last_name AS proof_uploader_last_name
         FROM momopay_reconciliations r
         LEFT JOIN users s ON s.id = r.submitted_by
         LEFT JOIN users p ON p.id = r.second_party_id
         LEFT JOIN users h ON h.id = r.assigned_higher_role_id
         LEFT JOIN users proof_user ON proof_user.id = COALESCE(r.proof_uploaded_by, r.submitted_by)
         WHERE r.branch_id = :branch_id
         ORDER BY r.reconciliation_date DESC, r.id DESC
         LIMIT 30",
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load Momopay reconciliations: ' . $db->error);
    }
    return $rows;
}

function higherRoleUsers(int $branchId): array
{
    $db = new Database;
    $rows = $db->query(
        "SELECT DISTINCT u.id, u.first_name, u.last_name
         FROM users u
         INNER JOIN user_roles_map m ON m.user_id = u.id AND (m.disabled IS NULL OR m.disabled = 0)
         INNER JOIN user_roles r ON r.id = m.role_id AND (r.disabled IS NULL OR r.disabled = 0)
         WHERE u.branch_id = :branch_id AND u.deleted = 0 AND (u.disabled IS NULL OR u.disabled = 0)
           AND LOWER(REPLACE(TRIM(r.role), '_', ' ')) IN
             ('admin', 'manager', 'operations manager', 'op manager')
         ORDER BY u.first_name, u.last_name",
        ['branch_id' => $branchId]
    ) ?: [];
    if ($db->has_error) {
        throw new \RuntimeException('Unable to load branch higher-role reviewers: ' . $db->error);
    }
    return $rows;
}
