<?php

date_default_timezone_set('Africa/Accra');

$session = get_session();
$userId = (int)($session->id ?? 0);
$postdata = (new \Core\Request)->post();
$db = new \Core\Database;
$isBackofficeEmbed = (string)(URL(1) ?? '') === 'back_office'
    && (string)(URL(2) ?? '') === 'list';
$isOperationsView = (string)(URL(1) ?? '') === 'vaults'
    && (string)(URL(2) ?? '') === 'operations';
$action = trim((string)($postdata['action'] ?? ''));
$returnSection = match ($action) {
    'initiate_transfer', 'edit_transfer', 'cancel_transfer', 'first_party_submit', 'recipient_review' => 'transfers',
    'retry_notification' => in_array((string)($postdata['notification_section'] ?? ''), ['transfers', 'reconciliation'], true)
        ? (string)$postdata['notification_section']
        : 'transfers',
    'submit_reconciliation', 'review_reconciliation', 'close_reconciliation' => 'reconciliation',
    default => 'overview',
};
$returnUrl = $isBackofficeEmbed
    ? 'admin/back_office/list?vault_section=momopay&momopay_section=' . $returnSection . '#vaults'
    : 'admin/vaults' . ($isOperationsView ? '/operations' : '') . '?tab=momopay&section=' . $returnSection;
if ($action === 'create_branch_vault') {
    $returnUrl = 'admin/vaults/operations?tab=momopay';
}
$now = date('Y-m-d H:i:s');
$branchId = \Vaults\Momopay\branchIdForUser($userId);
$requestedBranchId = (int)($postdata['momopay_branch_id'] ?? 0);

$uploadMomopayProof = static function (\Core\Request $request, string $field): string {
    if (empty($_FILES[$field]['name'])) {
        throw new \InvalidArgumentException('Upload the required transaction photo.');
    }
    if ((int)($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new \InvalidArgumentException('The transaction photo could not be uploaded. Choose the file again.');
    }
    if ((int)($_FILES[$field]['size'] ?? 0) <= 0 || (int)($_FILES[$field]['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new \InvalidArgumentException('Transaction photos must be 5MB or smaller.');
    }
    $image = @getimagesize((string)($_FILES[$field]['tmp_name'] ?? ''));
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    $mime = is_array($image) ? (string)($image['mime'] ?? '') : '';
    if (!isset($extensions[$mime])) {
        throw new \InvalidArgumentException('Upload a valid JPEG, PNG, WebP, or GIF image.');
    }
    $_FILES[$field]['type'] = $mime;
    $_FILES[$field]['name'] = 'momopay-proof.' . $extensions[$mime];
    $request->upload_max_size = 5;
    $request->upload_folder = 'uploads/vaults/momopay';
    $path = $request->upload_files($field);
    if (empty($path)) {
        throw new \RuntimeException('The transaction photo could not be uploaded.');
    }
    return (string)$path;
};

if (!csrf_verify($postdata)) {
    message_fail('Form expired. Refresh the page and try again.');
    redirect($returnUrl);
    exit;
}

if ($requestedBranchId > 0 && $requestedBranchId !== $branchId) {
    if (!$isOperationsView || !\Vaults\canManage()) {
        message_fail('You do not have permission to access that branch Momopay e-Vault.');
        redirect($returnUrl);
        exit;
    }
    $branchId = $requestedBranchId;
}
if ($isOperationsView && $branchId > 0 && $action !== 'create_branch_vault') {
    $returnUrl .= '&branch_id=' . $branchId;
}

try {
    if ($action === 'setup_vault') {
        if ($branchId <= 0) {
            throw new \RuntimeException('Your account must be assigned to a branch to set up its Momopay e-Vault.');
        }
        if (!\Vaults\canManage()) {
            throw new \RuntimeException('Only a higher-role user can set up a Momopay e-Vault.');
        }
        $targetBranchId = (int)($postdata['branch_id'] ?? $branchId);
        if ($targetBranchId !== $branchId) {
            throw new \RuntimeException('You can set up only the Momopay e-Vault assigned to your own branch here. Use Vaults Operations to create another branch e-Vault.');
        }
        \Vaults\Momopay\createVault($targetBranchId, $userId);
        message_success('Momopay e-Vault is ready for your branch.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'create_branch_vault') {
        if (!\Vaults\canManage() || !$isOperationsView) {
            throw new \RuntimeException('Only a higher-role user in Vaults Operations can create a branch Momopay e-Vault.');
        }
        $targetBranchId = (int)($postdata['branch_id'] ?? 0);
        \Vaults\Momopay\createVault($targetBranchId, $userId);
        message_success('Momopay e-Vault created and assigned to the selected branch.');
        redirect($returnUrl);
        exit;
    }

    if ($branchId <= 0) {
        throw new \RuntimeException('Your account must be assigned to a branch to use Momopay e-Vault.');
    }

    $vault = \Vaults\Momopay\vaultForBranch($branchId);
    if (!$vault) {
        throw new \RuntimeException('The Momopay e-Vault has not been set up for your branch yet.');
    }
    $vaultId = (int)$vault->id;

    if ($action === 'retry_notification') {
        $attemptId = (int)($postdata['notification_attempt_id'] ?? 0);
        $attempt = \Vaults\Momopay\notificationAttempt($branchId, $attemptId);
        if (!$attempt) {
            throw new \RuntimeException('The WhatsApp notification attempt was not found in this branch.');
        }
        if ((int)$attempt->recipient_id !== $userId && !\Vaults\canManage()) {
            throw new \RuntimeException('Only the assigned recipient or a higher-role user can resend this notification.');
        }
        if (!\Vaults\Momopay\notificationRetryIsCurrent($branchId, $attemptId, (int)$attempt->recipient_id)) {
            throw new \RuntimeException('This notification is no longer actionable, so it cannot be resent.');
        }
        $details = json_decode((string)$attempt->details_json, true);
        if (!is_array($details)) {
            throw new \RuntimeException('The saved notification details are invalid; contact an administrator.');
        }
        \Vaults\Momopay\notifyActionRequired(
            (int)$attempt->recipient_id,
            (string)$attempt->record_type,
            (int)$attempt->record_id,
            (string)$attempt->next_action,
            $details,
            (string)$attempt->section,
            $branchId,
            $attemptId
        );
        message_success('WhatsApp retry attempt recorded. Review the delivery result.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'initiate_transfer') {
        if (!\Vaults\canManage()) {
            throw new \RuntimeException('Only a manager, operations manager, or admin can initiate a Momopay transfer.');
        }
        $amount = round((float)($postdata['amount'] ?? 0), 2);
        $firstPartyId = (int)($postdata['first_party_id'] ?? 0);
        $simAssignmentId = (int)($postdata['recipient_sim_assignment_id'] ?? 0);
        $notes = trim((string)($postdata['notes'] ?? ''));
        if (!is_finite($amount) || $amount <= 0 || $firstPartyId <= 0 || $simAssignmentId <= 0) {
            throw new \InvalidArgumentException('Enter a positive amount and assign both branch staff members, including the recipient’s MTN SIM.');
        }
        $simRows = $db->query(
            "SELECT id, user_id, phone_number FROM user_sim_assignments
             WHERE id = :id AND UPPER(TRIM(network)) = 'MTN'
               AND TRIM(COALESCE(phone_number, '')) <> ''
               AND deleted = 0 AND (disabled IS NULL OR disabled = 0)
             LIMIT 1",
            ['id' => $simAssignmentId]
        ) ?: [];
        if (!$simRows) {
            throw new \InvalidArgumentException('Choose an active MTN SIM assigned to the selected recipient.');
        }
        $recipientUserId = (int)$simRows[0]->user_id;
        if ($recipientUserId <= 0) {
            throw new \InvalidArgumentException('Choose an active MTN SIM assigned to the selected recipient.');
        }
        if (count(array_unique([$userId, $firstPartyId, $recipientUserId])) !== 3) {
            throw new \InvalidArgumentException('The initiator, first party, and recipient must be three different people.');
        }
        foreach ([$firstPartyId, $recipientUserId] as $staffId) {
            if (\Vaults\userHasHigherRole($staffId)) {
                throw new \InvalidArgumentException('The first party and recipient must be branch staff, not higher-role approvers.');
            }
        }
        $staffRows = $db->query(
            'SELECT id, branch_id FROM users
             WHERE id IN (:first_party_id, :recipient_user_id)
               AND (disabled IS NULL OR disabled = 0) AND deleted = 0',
            ['first_party_id' => $firstPartyId, 'recipient_user_id' => $recipientUserId]
        ) ?: [];
        $staffById = [];
        foreach ($staffRows as $staffRow) {
            $staffById[(int)$staffRow->id] = $staffRow;
        }
        if (count($staffById) !== 2
            || (int)$staffById[$firstPartyId]->branch_id !== $branchId
            || (int)$staffById[$recipientUserId]->branch_id !== $branchId) {
            throw new \InvalidArgumentException('Both assigned staff members must be active and assigned to your branch.');
        }
        if (!\Vaults\Momopay\hasTodayCashdrawer($firstPartyId)
            || !\Vaults\Momopay\hasTodayCashdrawer($recipientUserId)) {
            throw new \InvalidArgumentException('Both assigned staff members must have created a cashdrawer today.');
        }
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('Unable to start the Momopay transfer request.');
        }
        $db->query('SELECT id FROM momopay_vaults WHERE id = :id FOR UPDATE', ['id' => $vaultId]);
        $balanceRows = $db->query(
            'SELECT COALESCE(SUM(amount), 0) AS balance FROM momopay_movements WHERE vault_id = :vault_id',
            ['vault_id' => $vaultId]
        ) ?: [];
        $reservedRows = $db->query(
            "SELECT COALESCE(SUM(amount), 0) AS reserved
             FROM momopay_transfers
             WHERE vault_id = :vault_id AND status IN ('Pending First Party', 'Pending Second Party')",
            ['vault_id' => $vaultId]
        ) ?: [];
        $available = round((float)($balanceRows[0]->balance ?? 0) - (float)($reservedRows[0]->reserved ?? 0), 2);
        if ($amount > $available + 0.001) {
            throw new \InvalidArgumentException('The request exceeds available Momopay funds after pending transfers are reserved.');
        }
        $db->query(
            "INSERT INTO momopay_transfers
                (vault_id, branch_id, amount, first_party_id, recipient_user_id, recipient_sim_assignment_id,
                 recipient_mtn_number, status, initiated_by, notes, date_created)
             VALUES
                (:vault_id, :branch_id, :amount, :first_party_id, :recipient_user_id, :sim_id,
                 :mtn_number, 'Pending First Party', :initiated_by, :notes, :date_created)",
            [
                'vault_id' => $vaultId,
                'branch_id' => $branchId,
                'amount' => $amount,
                'first_party_id' => $firstPartyId,
                'recipient_user_id' => $recipientUserId,
                'sim_id' => $simAssignmentId,
                'mtn_number' => trim((string)$simRows[0]->phone_number),
                'initiated_by' => $userId,
                'notes' => $notes,
                'date_created' => $now,
            ]
        );
        $transferId = (int)$db->insert_id;
        if ($db->has_error || $transferId <= 0) {
            throw new \RuntimeException('Unable to save the Momopay transfer request: ' . $db->error);
        }
        \Vaults\Momopay\appendAuditEvent($db, $branchId, 'transfer', $transferId, 'transfer_initiated', $userId, [
            'amount' => $amount,
            'first_party_id' => $firstPartyId,
            'recipient_user_id' => $recipientUserId,
            'recipient_mtn_number' => trim((string)$simRows[0]->phone_number),
        ]);
        if (!$db->commit()) {
            throw new \RuntimeException('Unable to save the Momopay transfer request.');
        }
        \Vaults\Momopay\notifyActionRequired(
            $firstPartyId,
            'transfer',
            $transferId,
            'Send the funds to the assigned MTN account and upload the transaction proof.',
            [
                'Amount' => 'GH₵ ' . number_format($amount, 2),
                'MTN recipient' => trim((string)$simRows[0]->phone_number),
            ],
            'transfers',
            $branchId
        );
        message_success('Transfer request assigned to the first party.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'edit_transfer') {
        $transferId = (int)($postdata['transfer_id'] ?? 0);
        if (!\Vaults\canManage() || !$db->beginTransaction()) {
            throw new \RuntimeException('Only the initiating higher-role user can edit a pending transfer.');
        }
        $db->query('SELECT id FROM momopay_vaults WHERE id = :id FOR UPDATE', ['id' => $vaultId]);
        if ($db->has_error) {
            throw new \RuntimeException('Unable to lock the e-Vault while editing the reserved transfer amount.');
        }
        $transferRows = $db->query(
            "SELECT * FROM momopay_transfers
             WHERE id = :id AND branch_id = :branch_id AND initiated_by = :initiated_by
               AND status = 'Pending First Party'
             LIMIT 1 FOR UPDATE",
            ['id' => $transferId, 'branch_id' => $branchId, 'initiated_by' => $userId]
        ) ?: [];
        $transfer = $transferRows[0] ?? null;
        if (!$transfer) {
            throw new \RuntimeException('Only the initiating higher-role user can edit a request awaiting the first party.');
        }
        $amount = round((float)($postdata['amount'] ?? 0), 2);
        $firstPartyId = (int)($postdata['first_party_id'] ?? 0);
        $simAssignmentId = (int)($postdata['recipient_sim_assignment_id'] ?? 0);
        if (!is_finite($amount) || $amount <= 0 || $firstPartyId <= 0 || $simAssignmentId <= 0) {
            throw new \InvalidArgumentException('Enter a positive amount and select two different branch staff members.');
        }
        $simRows = $db->query(
            "SELECT s.user_id, s.phone_number
             FROM user_sim_assignments s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.id = :sim_id AND UPPER(TRIM(s.network)) = 'MTN'
               AND s.deleted = 0 AND (s.disabled IS NULL OR s.disabled = 0)
               AND u.branch_id = :branch_id AND u.deleted = 0 AND (u.disabled IS NULL OR u.disabled = 0)
             LIMIT 1",
            ['sim_id' => $simAssignmentId, 'branch_id' => $branchId]
        ) ?: [];
        if (!$simRows) {
            throw new \InvalidArgumentException('Choose an active MTN SIM assigned to a staff member in this branch.');
        }
        $recipientUserId = (int)$simRows[0]->user_id;
        if ($recipientUserId <= 0) {
            throw new \InvalidArgumentException('Choose an active MTN SIM assigned to a staff member in this branch.');
        }
        if (count(array_unique([$userId, $firstPartyId, $recipientUserId])) !== 3) {
            throw new \InvalidArgumentException('The initiator, first party, and recipient must be three different people.');
        }
        if (\Vaults\userHasHigherRole($firstPartyId) || \Vaults\userHasHigherRole($recipientUserId)) {
            throw new \InvalidArgumentException('The first party and MTN recipient must be branch staff.');
        }
        $staffRows = $db->query(
            'SELECT id, branch_id FROM users
             WHERE id IN (:first_party_id, :recipient_user_id)
               AND (disabled IS NULL OR disabled = 0) AND deleted = 0',
            ['first_party_id' => $firstPartyId, 'recipient_user_id' => $recipientUserId]
        ) ?: [];
        $staffById = [];
        foreach ($staffRows as $staffRow) {
            $staffById[(int)$staffRow->id] = $staffRow;
        }
        if (count($staffById) !== 2
            || (int)$staffById[$firstPartyId]->branch_id !== $branchId
            || (int)$staffById[$recipientUserId]->branch_id !== $branchId) {
            throw new \InvalidArgumentException('Both assigned staff members must be active and assigned to your branch.');
        }
        if (!\Vaults\Momopay\hasTodayCashdrawer($firstPartyId)
            || !\Vaults\Momopay\hasTodayCashdrawer($recipientUserId)) {
            throw new \InvalidArgumentException('Both assigned staff members must have created a cashdrawer today.');
        }
        $balanceRows = $db->query(
            'SELECT COALESCE(SUM(amount), 0) AS balance FROM momopay_movements WHERE vault_id = :vault_id',
            ['vault_id' => $vaultId]
        ) ?: [];
        $reservedRows = $db->query(
            "SELECT COALESCE(SUM(amount), 0) AS reserved FROM momopay_transfers
             WHERE vault_id = :vault_id AND id <> :id AND status IN ('Pending First Party', 'Pending Second Party')",
            ['vault_id' => $vaultId, 'id' => $transferId]
        ) ?: [];
        if ($amount > (float)($balanceRows[0]->balance ?? 0) - (float)($reservedRows[0]->reserved ?? 0) + 0.001) {
            throw new \InvalidArgumentException('The updated amount exceeds the available Momopay balance.');
        }
        $db->query(
            'UPDATE momopay_transfers
             SET amount = :amount, first_party_id = :first_party_id, recipient_user_id = :recipient_user_id,
                 recipient_sim_assignment_id = :sim_id, recipient_mtn_number = :mtn_number,
                 notes = :notes, date_updated = :date_updated
             WHERE id = :id AND status = \'Pending First Party\'',
            [
                'amount' => $amount,
                'first_party_id' => $firstPartyId,
                'recipient_user_id' => $recipientUserId,
                'sim_id' => $simAssignmentId,
                'mtn_number' => trim((string)$simRows[0]->phone_number),
                'notes' => trim((string)($postdata['notes'] ?? '')),
                'date_updated' => $now,
                'id' => $transferId,
            ]
        );
        if ($db->has_error || $db->affected_rows !== 1) {
            throw new \RuntimeException('The transfer request could not be updated. Refresh and retry.');
        }
        \Vaults\Momopay\appendAuditEvent($db, $branchId, 'transfer', $transferId, 'transfer_edited', $userId, [
            'previous_amount' => (float)$transfer->amount,
            'amount' => $amount,
            'previous_first_party_id' => (int)$transfer->first_party_id,
            'first_party_id' => $firstPartyId,
            'previous_recipient_user_id' => (int)$transfer->recipient_user_id,
            'recipient_user_id' => $recipientUserId,
            'recipient_mtn_number' => trim((string)$simRows[0]->phone_number),
        ]);
        if (!$db->commit()) {
            throw new \RuntimeException('Unable to commit the updated transfer request.');
        }
        \Vaults\Momopay\notifyActionRequired(
            $firstPartyId,
            'transfer',
            $transferId,
            'Review the updated request, send the funds to the assigned MTN account, and upload the transaction proof.',
            [
                'Amount' => 'GH₵ ' . number_format($amount, 2),
                'MTN recipient' => trim((string)$simRows[0]->phone_number),
            ],
            'transfers',
            $branchId
        );
        message_success('Pending transfer request updated.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'cancel_transfer') {
        $transferId = (int)($postdata['transfer_id'] ?? 0);
        $reason = trim((string)($postdata['reason'] ?? ''));
        if (!\Vaults\canManage()) {
            throw new \RuntimeException('Only the initiating higher-role user can reject a pending request.');
        }
        if ($reason === '') {
            throw new \InvalidArgumentException('Enter a reason before rejecting this request.');
        }
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('Unable to start the transfer rejection.');
        }
        $transferRows = $db->query(
            "SELECT id FROM momopay_transfers
             WHERE id = :id AND branch_id = :branch_id AND initiated_by = :initiated_by
               AND status = 'Pending First Party'
             LIMIT 1 FOR UPDATE",
            ['id' => $transferId, 'branch_id' => $branchId, 'initiated_by' => $userId]
        ) ?: [];
        if (!$transferRows) {
            throw new \RuntimeException('Only the initiating higher-role user can reject a request before the first party acts.');
        }
        $db->query(
            "UPDATE momopay_transfers
             SET status = 'Rejected', reject_reason = :reason, date_updated = :date_updated
             WHERE id = :id AND branch_id = :branch_id AND initiated_by = :initiated_by
               AND status = 'Pending First Party'",
            [
                'reason' => $reason,
                'date_updated' => $now,
                'id' => $transferId,
                'branch_id' => $branchId,
                'initiated_by' => $userId,
            ]
        );
        if ($db->has_error || $db->affected_rows !== 1) {
            throw new \RuntimeException('The transfer request changed before rejection was recorded.');
        }
        \Vaults\Momopay\appendAuditEvent($db, $branchId, 'transfer', $transferId, 'transfer_rejected_before_sender_action', $userId, [
            'reason' => $reason,
        ]);
        if (!$db->commit()) {
            throw new \RuntimeException('Unable to save the transfer rejection.');
        }
        message_success('Transfer request rejected before first-party action.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'first_party_submit') {
        $transferId = (int)($postdata['transfer_id'] ?? 0);
        $choice = trim((string)($postdata['choice'] ?? 'submit'));
        $reason = trim((string)($postdata['reason'] ?? ''));
        $transferRows = $db->query(
            'SELECT * FROM momopay_transfers
             WHERE id = :id AND branch_id = :branch_id AND first_party_id = :first_party_id
               AND status IN (\'Pending First Party\', \'Pending Second Party\')
             LIMIT 1',
            ['id' => $transferId, 'branch_id' => $branchId, 'first_party_id' => $userId]
        ) ?: [];
        $transfer = $transferRows[0] ?? null;
        if (!$transfer) {
            throw new \RuntimeException('This transfer is not assigned to you for first-party action.');
        }
        if ($choice === 'reject') {
            if ($reason === '') {
                throw new \InvalidArgumentException('Enter a reason before rejecting this request.');
            }
            if (!$db->beginTransaction()) {
                throw new \RuntimeException('Unable to start the transfer rejection.');
            }
            $db->query(
                'UPDATE momopay_transfers SET status = \'Rejected\', reject_reason = :reason, date_updated = :date_updated
                 WHERE id = :id AND first_party_id = :first_party_id AND status IN (\'Pending First Party\', \'Pending Second Party\')',
                ['reason' => $reason, 'date_updated' => $now, 'id' => $transferId, 'first_party_id' => $userId]
            );
            if ($db->has_error || $db->affected_rows !== 1) {
                throw new \RuntimeException('This transfer request changed before your decision was recorded.');
            }
            \Vaults\Momopay\appendAuditEvent($db, $branchId, 'transfer', $transferId, 'transfer_rejected_by_sender', $userId, [
                'reason' => $reason,
            ]);
            if (!$db->commit()) {
                throw new \RuntimeException('The transfer rejection could not be saved.');
            }
            message_success('Transfer request rejected.');
            redirect($returnUrl);
            exit;
        }
        if (!in_array($choice, ['submit', 'update'], true)) {
            throw new \InvalidArgumentException('Choose a valid first-party action.');
        }
        $request = new \Core\Request;
        $proof = $uploadMomopayProof($request, 'first_party_proof');
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('Unable to start the proof submission.');
        }
        $db->query(
            "UPDATE momopay_transfers
             SET first_party_proof = :proof, status = 'Pending Second Party',
                 first_party_submitted_at = :submitted_at, date_updated = :date_updated
             WHERE id = :id AND first_party_id = :first_party_id
               AND status IN ('Pending First Party', 'Pending Second Party')",
            [
                'proof' => $proof,
                'submitted_at' => $now,
                'date_updated' => $now,
                'id' => $transferId,
                'first_party_id' => $userId,
            ]
        );
        if ($db->has_error || $db->affected_rows !== 1) {
            throw new \RuntimeException('The transaction proof could not be saved. Refresh and retry.');
        }
        \Vaults\Momopay\appendAuditEvent($db, $branchId, 'transfer', $transferId, 'sender_proof_uploaded', $userId, [
            'proof' => basename($proof),
            'uploaded_at' => $now,
        ]);
        if (!$db->commit()) {
            throw new \RuntimeException('The transaction proof could not be committed.');
        }
        \Vaults\Momopay\notifyActionRequired(
            (int)$transfer->recipient_user_id,
            'transfer',
            $transferId,
            'Confirm the MTN credit and upload proof of receipt.',
            [
                'Amount' => 'GH₵ ' . number_format((float)$transfer->amount, 2),
                'MTN number' => trim((string)$transfer->recipient_mtn_number),
            ],
            'transfers',
            $branchId
        );
        message_success('Transfer proof submitted to the recipient for confirmation.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'recipient_review') {
        $transferId = (int)($postdata['transfer_id'] ?? 0);
        $choice = trim((string)($postdata['choice'] ?? ''));
        $reason = trim((string)($postdata['reason'] ?? ''));
        if (!in_array($choice, ['approve', 'reject'], true) || ($choice === 'reject' && $reason === '')) {
            throw new \InvalidArgumentException('Choose approve or provide a reason for rejection.');
        }
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('Unable to start recipient review.');
        }
        $db->query('SELECT id FROM momopay_vaults WHERE id = :id FOR UPDATE', ['id' => $vaultId]);
        if ($db->has_error) {
            throw new \RuntimeException('Unable to lock the e-Vault while reviewing this transfer.');
        }
        $transferRows = $db->query(
            'SELECT * FROM momopay_transfers
             WHERE id = :id AND branch_id = :branch_id AND recipient_user_id = :recipient_id
               AND status = \'Pending Second Party\'
             LIMIT 1 FOR UPDATE',
            ['id' => $transferId, 'branch_id' => $branchId, 'recipient_id' => $userId]
        ) ?: [];
        $transfer = $transferRows[0] ?? null;
        if (!$transfer || trim((string)$transfer->first_party_proof) === '') {
            throw new \RuntimeException('The transfer has no first-party proof or is no longer awaiting your review.');
        }
        if ($choice === 'reject') {
            $db->query(
                'UPDATE momopay_transfers
                 SET status = \'Rejected\', reviewed_by = :reviewed_by, reviewed_at = :reviewed_at,
                     reject_reason = :reason, date_updated = :date_updated
                 WHERE id = :id AND status = \'Pending Second Party\'',
                [
                    'reviewed_by' => $userId,
                    'reviewed_at' => $now,
                    'reason' => $reason,
                    'date_updated' => $now,
                    'id' => $transferId,
                ]
            );
            if ($db->has_error || $db->affected_rows !== 1) {
                throw new \RuntimeException('The rejection could not be saved.');
            }
            \Vaults\Momopay\appendAuditEvent($db, $branchId, 'transfer', $transferId, 'transfer_rejected_by_recipient', $userId, [
                'reason' => $reason,
            ]);
            if (!$db->commit()) {
                throw new \RuntimeException('The rejection could not be committed.');
            }
            message_success('Transfer request rejected; the vault balance is unchanged.');
            redirect($returnUrl);
            exit;
        }
        $request = new \Core\Request;
        $recipientProof = $uploadMomopayProof($request, 'recipient_proof');
        $balanceRows = $db->query(
            'SELECT COALESCE(SUM(amount), 0) AS balance FROM momopay_movements WHERE vault_id = :vault_id',
            ['vault_id' => (int)$transfer->vault_id]
        ) ?: [];
        if ((float)($balanceRows[0]->balance ?? 0) + 0.001 < (float)$transfer->amount) {
            throw new \RuntimeException('The e-Vault balance is now below this transfer amount. Contact a manager before approving.');
        }
        $db->query(
            "INSERT INTO momopay_movements
                (vault_id, branch_id, movement_type, source_type, source_id, amount, memo, created_by, date_created)
             VALUES
                (:vault_id, :branch_id, 'transfer', 'transfer', :source_id, :amount, :memo, :created_by, :date_created)",
            [
                'vault_id' => (int)$transfer->vault_id,
                'branch_id' => $branchId,
                'source_id' => $transferId,
                'amount' => -(float)$transfer->amount,
                'memo' => 'Approved transfer to ' . trim((string)$transfer->recipient_mtn_number),
                'created_by' => $userId,
                'date_created' => $now,
            ]
        );
        if ($db->has_error) {
            throw new \RuntimeException('Unable to post the approved transfer to the ledger: ' . $db->error);
        }
        $db->query(
            "UPDATE momopay_transfers
             SET status = 'Approved', recipient_proof = :proof, reviewed_by = :reviewed_by,
                 reviewed_at = :reviewed_at, date_updated = :date_updated
             WHERE id = :id AND status = 'Pending Second Party'",
            [
                'proof' => $recipientProof,
                'reviewed_by' => $userId,
                'reviewed_at' => $now,
                'date_updated' => $now,
                'id' => $transferId,
            ]
        );
        if ($db->has_error || $db->affected_rows !== 1) {
            throw new \RuntimeException('The transfer approval could not be completed.');
        }
        \Vaults\Momopay\appendAuditEvent($db, $branchId, 'transfer', $transferId, 'transfer_approved', $userId, [
            'amount' => (float)$transfer->amount,
            'recipient_mtn_number' => trim((string)$transfer->recipient_mtn_number),
            'proof' => basename($recipientProof),
            'approved_at' => $now,
        ]);
        if (!$db->commit()) {
            throw new \RuntimeException('The transfer approval could not be committed.');
        }
        message_success('Recipient confirmed the MTN credit and approved the transfer. The e-Vault balance has been updated.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'submit_reconciliation') {
        $countedBalanceRaw = $postdata['counted_balance'] ?? null;
        $countedBalance = is_numeric($countedBalanceRaw) ? round((float)$countedBalanceRaw, 2) : -1;
        $secondPartyId = (int)($postdata['second_party_id'] ?? 0);
        $higherRoleId = (int)($postdata['assigned_higher_role_id'] ?? 0);
        $notes = trim((string)($postdata['notes'] ?? ''));
        if (!is_numeric($countedBalanceRaw) || !is_finite($countedBalance) || $countedBalance < 0 || $secondPartyId <= 0 || $higherRoleId <= 0) {
            throw new \InvalidArgumentException('Enter the counted MTN balance and assign a second party and higher-role reviewer.');
        }
        if (count(array_unique([$userId, $secondPartyId, $higherRoleId])) !== 3) {
            throw new \InvalidArgumentException('The submitter, second party, and higher-role reviewer must be different people.');
        }
        if (\Vaults\userHasHigherRole($secondPartyId)
            || !\Vaults\userHasHigherRole($higherRoleId)
            || \Vaults\Momopay\branchIdForUser($secondPartyId) !== $branchId
            || \Vaults\Momopay\branchIdForUser($higherRoleId) !== $branchId) {
            throw new \InvalidArgumentException('Assign a different branch staff member and a higher-role reviewer from this branch.');
        }
        $proof = $uploadMomopayProof(new \Core\Request, 'reconciliation_proof');
        $reconciliationDate = date('Y-m-d');
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('Unable to start the end-of-day reconciliation.');
        }
        $db->query('SELECT id FROM momopay_vaults WHERE id = :id FOR UPDATE', ['id' => $vaultId]);
        $systemBalance = \Vaults\Momopay\balance($vaultId);
        $existingRows = $db->query(
            'SELECT * FROM momopay_reconciliations
             WHERE branch_id = :branch_id AND reconciliation_date = :reconciliation_date
             LIMIT 1 FOR UPDATE',
            ['branch_id' => $branchId, 'reconciliation_date' => $reconciliationDate]
        ) ?: [];
        $existing = $existingRows[0] ?? null;
        if ($existing && !in_array((string)$existing->status, ['Rejected'], true)) {
            throw new \RuntimeException('Today’s reconciliation is already submitted or closed.');
        }
        $variance = abs($countedBalance - $systemBalance) > 0.01;
        if ($variance && $notes === '') {
            throw new \InvalidArgumentException('Explain the balance difference in the reconciliation notes before submitting.');
        }
        if ($existing) {
            $db->query(
                "UPDATE momopay_reconciliations
                 SET vault_id = :vault_id, system_balance = :system_balance, counted_balance = :counted_balance,
                     proof_image = :proof, proof_uploaded_by = :proof_uploaded_by,
                     proof_uploaded_at = :proof_uploaded_at, notes = :notes, variance_reason = NULL,
                     status = 'Pending Second Party',
                     submitted_by = :submitted_by, second_party_id = :second_party,
                     second_party_confirmed_by = NULL, second_party_confirmed_at = NULL,
                     assigned_higher_role_id = :higher_role, closed_by = NULL, closed_at = NULL,
                     reject_reason = NULL, date_updated = :date_updated
                 WHERE id = :id AND status = 'Rejected'",
                [
                    'vault_id' => $vaultId,
                    'system_balance' => $systemBalance,
                    'counted_balance' => $countedBalance,
                    'proof' => $proof,
                    'proof_uploaded_by' => $userId,
                    'proof_uploaded_at' => $now,
                    'notes' => $notes,
                    'submitted_by' => $userId,
                    'second_party' => $secondPartyId,
                    'higher_role' => $higherRoleId,
                    'date_updated' => $now,
                    'id' => (int)$existing->id,
                ]
            );
            if ($db->has_error || $db->affected_rows !== 1) {
                throw new \RuntimeException('Unable to resubmit the Momopay reconciliation: ' . $db->error);
            }
        } else {
            $db->query(
                "INSERT INTO momopay_reconciliations
                    (vault_id, branch_id, reconciliation_date, system_balance, counted_balance, proof_image,
                     proof_uploaded_by, proof_uploaded_at, notes,
                     status, submitted_by, second_party_id, assigned_higher_role_id, date_created)
                 VALUES
                    (:vault_id, :branch_id, :reconciliation_date, :system_balance, :counted_balance, :proof,
                     :proof_uploaded_by, :proof_uploaded_at, :notes,
                     'Pending Second Party', :submitted_by, :second_party, :higher_role, :date_created)",
                [
                    'vault_id' => $vaultId,
                    'branch_id' => $branchId,
                    'reconciliation_date' => $reconciliationDate,
                    'system_balance' => $systemBalance,
                    'counted_balance' => $countedBalance,
                    'proof' => $proof,
                    'proof_uploaded_by' => $userId,
                    'proof_uploaded_at' => $now,
                    'notes' => $notes,
                    'submitted_by' => $userId,
                    'second_party' => $secondPartyId,
                    'higher_role' => $higherRoleId,
                    'date_created' => $now,
                ]
            );
        }
        if ($db->has_error) {
            throw new \RuntimeException('Unable to submit the Momopay reconciliation: ' . $db->error);
        }
        $reconciliationId = $existing
            ? (int)$existing->id
            : (int)$db->insert_id;
        if ($reconciliationId > 0) {
            \Vaults\Momopay\appendAuditEvent(
                $db,
                $branchId,
                'reconciliation',
                $reconciliationId,
                $existing ? 'reconciliation_resubmitted' : 'reconciliation_submitted',
                $userId,
                [
                    'reconciliation_date' => $reconciliationDate,
                    'system_balance' => $systemBalance,
                    'counted_balance' => $countedBalance,
                    'variance' => round($countedBalance - $systemBalance, 2),
                    'notes' => $notes,
                    'proof' => basename($proof),
                ]
            );
        }
        if (!$db->commit()) {
            throw new \RuntimeException('Unable to commit the Momopay reconciliation.');
        }
        if ($reconciliationId <= 0) {
            error_log('[momopay-whatsapp] Reconciliation saved without a record ID; second-party notification skipped.');
        } else {
            \Vaults\Momopay\notifyActionRequired(
                $secondPartyId,
                'end-of-day reconciliation',
                $reconciliationId,
                'Review the submitted balance and photo, then confirm or reject the reconciliation.',
                [
                    'Date' => $reconciliationDate,
                    'System balance' => 'GH₵ ' . number_format($systemBalance, 2),
                    'Counted balance' => 'GH₵ ' . number_format($countedBalance, 2),
                ],
                'reconciliation',
                $branchId
            );
        }
        message_success('End-of-day balance submitted to the second party.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'review_reconciliation') {
        $reconciliationId = (int)($postdata['reconciliation_id'] ?? 0);
        $choice = trim((string)($postdata['choice'] ?? ''));
        $reason = trim((string)($postdata['reason'] ?? ''));
        if (!in_array($choice, ['confirm', 'reject'], true) || ($choice === 'reject' && $reason === '')) {
            throw new \InvalidArgumentException('Choose confirm or provide a reason for rejecting reconciliation.');
        }
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('Unable to start reconciliation review.');
        }
        $reconciliationRows = $db->query(
            "SELECT * FROM momopay_reconciliations
             WHERE id = :id AND branch_id = :branch_id AND second_party_id = :second_party_id
               AND status = 'Pending Second Party'
             LIMIT 1 FOR UPDATE",
            ['id' => $reconciliationId, 'branch_id' => $branchId, 'second_party_id' => $userId]
        ) ?: [];
        $reconciliation = $reconciliationRows[0] ?? null;
        if (!$reconciliation) {
            throw new \RuntimeException('This reconciliation is not assigned to you for second-party confirmation.');
        }
        if ($choice === 'confirm'
            && abs((float)$reconciliation->counted_balance - (float)$reconciliation->system_balance) > 0.01
            && trim((string)$reconciliation->notes) === '') {
            throw new \RuntimeException('This reconciliation has a balance difference but no staff explanation. Return it for correction.');
        }
        $confirmed = $choice === 'confirm' ? $userId : null;
        $status = $choice === 'confirm' ? 'Pending Higher Role' : 'Rejected';
        $db->query(
            "UPDATE momopay_reconciliations
             SET status = :status, second_party_confirmed_by = :confirmed_by,
                 second_party_confirmed_at = :confirmed_at, reject_reason = :reason, date_updated = :date_updated
             WHERE id = :id AND status = 'Pending Second Party'",
            [
                'status' => $status,
                'confirmed_by' => $confirmed,
                'confirmed_at' => $confirmed ? $now : null,
                'reason' => $choice === 'reject' ? $reason : null,
                'date_updated' => $now,
                'id' => $reconciliationId,
            ]
        );
        if ($db->has_error || $db->affected_rows !== 1) {
            throw new \RuntimeException('The reconciliation changed before your decision was recorded.');
        }
        \Vaults\Momopay\appendAuditEvent(
            $db,
            $branchId,
            'reconciliation',
            $reconciliationId,
            $choice === 'confirm' ? 'reconciliation_confirmed_by_second_party' : 'reconciliation_rejected_by_second_party',
            $userId,
            ['reason' => $choice === 'reject' ? $reason : null, 'status' => $status]
        );
        if (!$db->commit()) {
            throw new \RuntimeException('The second-party reconciliation decision could not be committed.');
        }
        if ($choice === 'confirm') {
            \Vaults\Momopay\notifyActionRequired(
                (int)$reconciliation->assigned_higher_role_id,
                'end-of-day reconciliation',
                $reconciliationId,
                'Review the confirmed end-of-day count and close the day or return it for correction.',
                [
                    'Date' => (string)$reconciliation->reconciliation_date,
                    'System balance' => 'GH₵ ' . number_format((float)$reconciliation->system_balance, 2),
                    'Counted balance' => 'GH₵ ' . number_format((float)$reconciliation->counted_balance, 2),
                ],
                'reconciliation',
                $branchId
            );
        } else {
            \Vaults\Momopay\notifyActionRequired(
                (int)$reconciliation->submitted_by,
                'end-of-day reconciliation',
                $reconciliationId,
                'Review the rejection reason, correct the reconciliation, and submit it again.',
                [
                    'Date' => (string)$reconciliation->reconciliation_date,
                    'Reason' => $reason,
                ],
                'reconciliation',
                $branchId
            );
        }
        message_success($choice === 'confirm' ? 'Second-party confirmation saved for higher-role closure.' : 'Reconciliation rejected.');
        redirect($returnUrl);
        exit;
    }

    if ($action === 'close_reconciliation') {
        $reconciliationId = (int)($postdata['reconciliation_id'] ?? 0);
        $choice = trim((string)($postdata['choice'] ?? ''));
        $reason = trim((string)($postdata['reason'] ?? ''));
        if (!\Vaults\canManage() || !in_array($choice, ['close', 'reject'], true)) {
            throw new \RuntimeException('Only a higher-role reviewer can close or reject this reconciliation.');
        }
        if ($choice === 'reject' && $reason === '') {
            throw new \InvalidArgumentException('Enter a reason before rejecting this reconciliation.');
        }
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('Unable to start higher-role reconciliation review.');
        }
        $rows = $db->query(
            "SELECT * FROM momopay_reconciliations
             WHERE id = :id AND branch_id = :branch_id AND assigned_higher_role_id = :reviewer_id
               AND status = 'Pending Higher Role'
             LIMIT 1 FOR UPDATE",
            ['id' => $reconciliationId, 'branch_id' => $branchId, 'reviewer_id' => $userId]
        ) ?: [];
        $reconciliation = $rows[0] ?? null;
        if (!$reconciliation || (int)$reconciliation->second_party_confirmed_by !== (int)$reconciliation->second_party_id) {
            throw new \RuntimeException('The second party must confirm this reconciliation before it can be closed.');
        }
        if (trim((string)$reconciliation->proof_image) === '' || (float)$reconciliation->counted_balance < 0) {
            throw new \RuntimeException('A valid counted balance and transaction photo are required before closing.');
        }
        if ($choice === 'close'
            && abs((float)$reconciliation->counted_balance - (float)$reconciliation->system_balance) > 0.01
            && $reason === '') {
            throw new \InvalidArgumentException('Record the higher-role variance explanation before closing an unreconciled balance.');
        }
        $db->query(
            "UPDATE momopay_reconciliations
             SET status = :status, closed_by = :closed_by, closed_at = :closed_at,
                 reject_reason = :reject_reason, variance_reason = :variance_reason,
                 date_updated = :date_updated
             WHERE id = :id AND status = 'Pending Higher Role'",
            [
                'status' => $choice === 'close' ? 'Closed' : 'Rejected',
                'closed_by' => $userId,
                'closed_at' => $now,
                'reject_reason' => $choice === 'reject' ? $reason : null,
                'variance_reason' => $choice === 'close'
                    && abs((float)$reconciliation->counted_balance - (float)$reconciliation->system_balance) > 0.01
                    ? $reason
                    : null,
                'date_updated' => $now,
                'id' => $reconciliationId,
            ]
        );
        if ($db->has_error || $db->affected_rows !== 1) {
            throw new \RuntimeException('The reconciliation could not be closed. Refresh and try again.');
        }
        \Vaults\Momopay\appendAuditEvent(
            $db,
            $branchId,
            'reconciliation',
            $reconciliationId,
            $choice === 'close' ? 'reconciliation_closed' : 'reconciliation_returned_by_higher_role',
            $userId,
            [
                'reason' => $reason !== '' ? $reason : null,
                'variance' => round((float)$reconciliation->counted_balance - (float)$reconciliation->system_balance, 2),
            ]
        );
        if (!$db->commit()) {
            throw new \RuntimeException('The higher-role reconciliation decision could not be committed.');
        }
        if ($choice === 'reject') {
            \Vaults\Momopay\notifyActionRequired(
                (int)$reconciliation->submitted_by,
                'end-of-day reconciliation',
                $reconciliationId,
                'Review the higher-role feedback, correct the reconciliation, and submit it again.',
                [
                    'Date' => (string)$reconciliation->reconciliation_date,
                    'Reason' => $reason,
                ],
                'reconciliation',
                $branchId
            );
        }
        message_success($choice === 'close' ? 'Momopay end-of-day reconciliation closed.' : 'Reconciliation returned for correction.');
        redirect($returnUrl);
        exit;
    }

    throw new \InvalidArgumentException('Unknown Momopay e-Vault action.');
} catch (\Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[momopay-vault] ' . $e->getMessage());
    message_fail($e instanceof \InvalidArgumentException || $e instanceof \RuntimeException
        ? $e->getMessage()
        : 'Momopay e-Vault action failed. Try again or contact an administrator.');
    redirect($returnUrl);
    exit;
}
