<?php if(!user_can('view_cashpickup')): ?>
	<div class="alert alert-danger text-center">Access denied.</div>
<?php else: ?>

<?php if(empty($row)): ?>
	<div class="alert alert-warning text-center">Record not found.</div>
<?php else: ?>

<?php
	$side = strtolower(trim((string)($row->transaction_side ?? '')));
	$isCreditPayout = $side === 'receive' && strtolower(trim((string)($row->credit_mode ?? ''))) === 'credit';
	$badgeClass = $side === 'receive' ? 'bg-success' : ($side === 'pay' ? 'bg-warning text-dark' : 'bg-secondary');
	$isModal = ((string)($_GET['modal'] ?? '') === '1');
	$approvalStatus = strtolower(trim((string)($row->approval_status ?? 'pending')));
	if ($approvalStatus === '') $approvalStatus = 'pending';
	$cancelStatuses = $approvalStatus . ' ' . strtolower(trim((string)($row->transaction_status ?? '')));
	$isCancelledCashpickup = preg_match('/cancelled|canceled/i', $cancelStatuses) === 1;
	$isTerminalCashpickup = preg_match('/denied|deny|rejected|reject|declined|decline|cancelled|canceled|reversed/i', $cancelStatuses) === 1;
	$canCancelCashpickup = !$isModal && user_can('is_admin')
		&& !$isCancelledCashpickup
		&& preg_match('/denied|deny|rejected|reject|declined|decline/i', $cancelStatuses) !== 1;
	$canRepairCashpickup = !$isModal
		&& user_can('is_admin')
		&& $isCancelledCashpickup
		&& strtolower(trim((string)($row->source ?? ''))) !== 'customer_transfer'
		&& strtolower(trim((string)($row->payment_method ?? ''))) !== 'customer_transfer'
		&& !($side === 'receive' && strtolower(trim((string)($row->source ?? ''))) === 'credit')
		&& (!empty($row->approved_at) || (int)($row->approved_by ?? 0) > 0);
	$displayApprovalStatus = $approvalStatus;
	$displayApprovalText = ucfirst($approvalStatus);
	$approvedByName = '';
	$approvalAssigneeName = '';
	$denosRaw = $row->denos_json ?? '';
	$denos = [];
	if (is_string($denosRaw) && trim($denosRaw) !== '') {
		$tmp = json_decode($denosRaw, true);
		if (is_array($tmp)) {
			$denos = $tmp;
		}
	}
	$session = get_session();
	$user_id = (int)($session->id ?? 0);
	$approvalAssigneeId = (int)($row->approval_assigned_to ?? 0);
	$isAssignedApprover = $approvalAssigneeId > 0 && $approvalAssigneeId === $user_id;
	require_once plugin_path('helpers/customer-ledger.php');
	$transferHelperPath = realpath(__DIR__ . '/../../helpers/transfer-allocation.php');
	if ($transferHelperPath && file_exists($transferHelperPath)) {
		require_once $transferHelperPath;
	}
	$isGeneralManager = false;
	$isOperationsManager = false;
	$roleNames = [];
	try {
		$dbRole = new \Core\Database;
		$roleRows = $dbRole->query(
			"SELECT LOWER(TRIM(ur.role)) AS role_name
			 FROM user_roles_map urm
			 JOIN user_roles ur ON ur.id = urm.role_id
			 WHERE urm.disabled = 0
			 AND urm.user_id = :uid",
			['uid' => $user_id]
		) ?: [];
		if (is_array($roleRows)) {
			foreach ($roleRows as $roleRow) {
				$roleName = strtolower(trim((string)($roleRow->role_name ?? '')));
				if ($roleName !== '') {
					$roleNames[] = $roleName;
				}
			}
		}
	} catch (\Throwable $e) {
		error_log('[cashpickup] Unable to load transaction approver roles: ' . $e->getMessage());
	}
	$isGeneralManager = !empty(array_intersect($roleNames, ['general manager', 'general_manager', 'generalmanager', 'gm', 'is_general_manager']));
	$isOperationsManager = !empty(array_intersect($roleNames, ['operations manager', 'operations_manager', 'operationsmanager', 'ops manager', 'ops_manager', 'opsmanager', 'is_operations_manager']));
	$canApproveDeny = (user_can('is_admin')
		|| user_can('is_general_manager')
		|| user_can('is_operations_manager')
		|| $isGeneralManager
		|| $isOperationsManager);
	$isPendingApprovalTask = in_array($approvalStatus, ['pending', 'draft'], true)
		|| str_starts_with(strtolower(trim((string)($row->transaction_status ?? ''))), 'pending');
	$isCreditApprovalTask = $isCreditPayout
		&& in_array($approvalStatus, ['pending', 'draft'], true)
		&& $isAssignedApprover;
	$canApproveCashpickup = !$isModal
		&& $canApproveDeny
		&& ($isCreditApprovalTask || ($isAssignedApprover || ($approvalAssigneeId <= 0 && $isPendingApprovalTask)))
		&& in_array($approvalStatus, ['pending', 'draft'], true)
		&& (!$isCreditPayout || $isCreditApprovalTask)
		&& preg_match('/denied|deny|rejected|reject|declined|decline|cancelled|canceled|reversed/i', $cancelStatuses) !== 1;
	$canRejectCashpickup = $canApproveCashpickup;
	$canEditCashpickup = (user_can('is_admin') || user_can('is_manager'));
	$customerLedgerId = (int)($row->customer_id ?? 0);
	if ($side === 'receive' && !$isCreditPayout && $customerLedgerId <= 0) {
		$customerLookupDb = new \Core\Database;
		$customerLedgerId = \CashpickupLedger\find_customer_id_for_cashpickup($customerLookupDb, $row);
	}
	$isPooledCustomerAssignment = $side === 'receive' && !$isCreditPayout && $customerLedgerId > 0;
	$backUrl = ROOT . '/' . $admin_route . '/' . $plugin_route;
	if ((user_can('is_admin') || $isGeneralManager || $isOperationsManager) && $customerLedgerId > 0) {
		$backUrl = ROOT . '/' . $admin_route . '/' . $plugin_route . '/customer/' . $customerLedgerId;
	}
	$csrfField = '';
	if(!$isModal){
		$csrfField = csrf();
	}
	$cancelCsrfField = csrf();
	$denosTotal = 0.0;
	foreach ($denos as $d) {
		$denosTotal += (float)($d['volume'] ?? 0);
	}

	$payouts = [];
	$approvalTimeline = [];
	$approvalTimelineError = '';
	$alreadyPaid = 0.0;
	$pendingReserved = 0.0;
	$pendingParts = 0;
	$totalPaidOut = 0.0;
	$totalCharge = 0.0;
	$totalTransferred = 0.0;
	$remaining_balance = 0.0;
	$overage = 0.0;
	$fullyPaid = false;
	$canTransfer = false;
	$eligibleAgents = [];
	$assignedName = '';
	$createdByName = '';
	$originalSourceLabel = '';
	$transferredAsLabel = '';
	$alreadyTransferredToAgents = 0.0;
	$remaining_transferable = 0.0;
	$assignedPayoutGross = 0.0;
	$assignedPayoutCharge = 0.0;
	$assignedPayoutPayable = 0.0;
	$assignedPayoutRemaining = 0.0;
	$currentUserAllocationRemaining = 0.0;
	$receivedHistory = [];
	$historyReceiveIds = [];
	$transferHistory = [];
	$activeTransferSources = [];
	$photoItems = [];
	$requestPath = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
	$requestBasePath = '';
	$adminRouteForPaths = trim((string)($admin_route ?? 'admin'), '/');
	if ($requestPath !== '' && $adminRouteForPaths !== '') {
		$marker = '/' . $adminRouteForPaths . '/';
		$markerPos = stripos($requestPath, $marker);
		if ($markerPos !== false) {
			$requestBasePath = rtrim(substr($requestPath, 0, $markerPos), '/');
		}
	}
	$rootPath = trim((string)parse_url((string)ROOT, PHP_URL_PATH), '/');
	$rootBasePath = $rootPath !== '' ? '/' . $rootPath : '';
	$basePath = $requestBasePath !== '' ? $requestBasePath : $rootBasePath;
	$buildPhotoUrl = function(string $path) use ($basePath): string {
		$normalized = str_replace('\\', '/', trim($path));
		$normalized = ltrim($normalized, '/');
		if ($normalized === '') {
			return '';
		}

		if ($basePath !== '') {
			$baseTrimmed = ltrim($basePath, '/');
			if (strpos($normalized, $baseTrimmed . '/') === 0) {
				$normalized = ltrim(substr($normalized, strlen($baseTrimmed)), '/');
			}
		}

		$segments = array_values(array_filter(explode('/', $normalized), static function($segment) {
			return $segment !== '';
		}));
		if (empty($segments)) {
			return '';
		}

		$encodedSegments = array_map(static function($segment) {
			return rawurlencode(rawurldecode((string)$segment));
		}, $segments);

		return ($basePath !== '' ? $basePath : '') . '/' . implode('/', $encodedSegments);
	};
	$imgUrl = function($path) use ($buildPhotoUrl) {
		$p = trim((string)($path ?? ''));
		if ($p === '') return '';
		if (preg_match('/^https?:\/\//i', $p)) {
			$urlPath = parse_url($p, PHP_URL_PATH);
			if (is_string($urlPath) && $urlPath !== '') {
				$uploadsPos = stripos(str_replace('\\', '/', $urlPath), '/uploads/');
				if ($uploadsPos !== false) {
					$p = ltrim(substr(str_replace('\\', '/', $urlPath), $uploadsPos + 1), '/');
				} else {
					return $p;
				}
			} else {
				return $p;
			}
		}
		$p = str_replace('\\', '/', $p);
		$p = ltrim($p, '/');
		$uploadsPos = stripos($p, 'uploads/');
		if ($uploadsPos !== false) {
			$p = substr($p, $uploadsPos);
		}
		if (preg_match('/^[a-zA-Z]:\//', $p)) {
			$uploadsPos2 = stripos($p, '/uploads/');
			if ($uploadsPos2 !== false) {
				$p = ltrim(substr($p, $uploadsPos2 + 1), '/');
			}
		}
		return $buildPhotoUrl($p);
	};
	$appendPhotoItems = function(array &$items, $photoRow, array $onlyTypes = []) {
		if (!is_object($photoRow) && !is_array($photoRow)) {
			return;
		}

		$getValue = function($key) use ($photoRow) {
			if (is_object($photoRow)) {
				return $photoRow->{$key} ?? null;
			}
			return $photoRow[$key] ?? null;
		};

		$recordId = (int)($getValue('id') ?? 0);
		$dateCreated = trim((string)($getValue('date_created') ?? ''));
		$rowSide = strtolower(trim((string)($getValue('transaction_side') ?? '')));
		$paymentMethod = strtolower(trim((string)($getValue('payment_method') ?? '')));
		$idPhotoLabel = ($rowSide === 'pay' && $paymentMethod === 'transfer') ? 'Transfer Receipt' : 'ID Card Photo';
		$push = function(string $type, string $label, $path) use (&$items, $recordId, $dateCreated, $onlyTypes) {
			if (!empty($onlyTypes) && !in_array($type, $onlyTypes, true)) {
				return;
			}

			$rawPath = trim((string)($path ?? ''));
			if ($rawPath === '') {
				return;
			}

			$pathKey = strtolower(str_replace('\\', '/', $rawPath));
			$key = $type . '|' . $pathKey;
			if (isset($items[$key])) {
				return;
			}

			$items[$key] = [
				'type' => $type,
				'label' => $label,
				'path' => $rawPath,
				'record_id' => $recordId,
				'date_created' => $dateCreated,
			];
		};

		$push('idcard_photo', $idPhotoLabel, $getValue('idcard_photo'));
		$push('receive_proof_photo', 'Cash received proof photo', $getValue('receive_proof_photo'));
		$push('customer_photo', 'Customer Photo', $getValue('customer_photo'));
	};
	if ($side === 'receive') {
		$appendPhotoItems($photoItems, $row, ['idcard_photo', 'receive_proof_photo']);
	} else {
		$appendPhotoItems($photoItems, $row, ['idcard_photo', 'customer_photo']);
	}
	try {
		$dbP = $dbP ?? new \Core\Database;

		$createdByVal = (string)($row->created_by ?? '');
		$createdById = (int)$createdByVal;
		if ($createdById > 0) {
			$cbRow = $dbP->query("SELECT first_name, last_name FROM users WHERE deleted = 0 AND id = :id LIMIT 1", ['id' => $createdById]);
			if(!empty($cbRow)){
				$createdByName = trim(($cbRow[0]->first_name ?? '').' '.($cbRow[0]->last_name ?? ''));
			}
		}
		if ($createdByName === '' && $createdByVal !== '') {
			$createdByName = $createdByVal;
		}

		$assignedId = (int)($row->assigned_user_id ?? 0);
		if($assignedId > 0){
			$assignedRow = $dbP->query("SELECT first_name, last_name FROM users WHERE deleted = 0 AND id = :id LIMIT 1", ['id'=>$assignedId]);
			if(!empty($assignedRow)){
				$assignedName = trim(($assignedRow[0]->first_name ?? '').' '.($assignedRow[0]->last_name ?? ''));
			}
		}
		if ($approvalAssigneeId > 0) {
			$approvalAssigneeRow = $dbP->query(
				"SELECT first_name, last_name FROM users WHERE deleted = 0 AND id = :id LIMIT 1",
				['id' => $approvalAssigneeId]
			);
			if (!empty($approvalAssigneeRow)) {
				$approvalAssigneeName = trim(($approvalAssigneeRow[0]->first_name ?? '') . ' ' . ($approvalAssigneeRow[0]->last_name ?? ''));
			}
			if ($approvalAssigneeName === '') {
				$approvalAssigneeName = 'User #' . $approvalAssigneeId;
			}
		}
		$approvedById = (int)($row->approved_by ?? 0);
		if ($approvedById > 0) {
			$abRow = $dbP->query("SELECT first_name, last_name FROM users WHERE deleted = 0 AND id = :id LIMIT 1", ['id' => $approvedById]);
			if(!empty($abRow)){
			$approvedByName = trim(($abRow[0]->first_name ?? '').' '.($abRow[0]->last_name ?? ''));
			}
		}
	} catch (\Throwable $e) {
		error_log('[cashpickup] Unable to load transaction participant names: ' . $e->getMessage());
	}
	if ($side === 'pay') {
		$pm = strtolower(trim((string)($row->payment_method ?? '')));
		if ($pm === 'cash') {
			$transferredAsLabel = 'Cash';
		} elseif ($pm === 'transfer') {
			$pc = strtoupper(trim((string)($row->payout_channel ?? '')));
			if ($pc !== '') {
				$transferredAsLabel = 'Transfer - ' . $pc;
			} else {
				$transferredAsLabel = 'Transfer';
			}
		}
	}
	if ($side === 'receive') {
		try {
			$dbP = $dbP ?? new \Core\Database;
			// Credit payouts can stay re-assignable while awaiting actual payout completion.
			$isPrivileged = (user_can('is_manager') || user_can('is_admin'));
			$canTransfer = $isPrivileged && ($approvalStatus === 'approved' || $isCreditPayout);

			$src = strtolower(trim((string)($row->source ?? '')));
			if ($src === 'bank') {
				$bank = trim((string)($row->account_paid_to ?? ''));
				$originalSourceLabel = $bank !== '' ? ('Bank - ' . $bank) : 'Bank';
			} elseif ($src !== '') {
				$originalSourceLabel = strtoupper($src);
			}

			$tMode = strtolower(trim((string)($row->transfer_mode ?? '')));
			$tChan = strtolower(trim((string)($row->transfer_channel ?? '')));
			$tBank = trim((string)($row->transfer_bank ?? ''));
			if ($tMode === 'cash' || $tChan === 'cash') {
				$transferredAsLabel = 'Cash';
			} elseif ($tChan === 'bank') {
				$transferredAsLabel = $tBank !== '' ? ('Bank - ' . $tBank) : 'Bank';
			} elseif ($tChan !== '') {
				$transferredAsLabel = strtoupper($tChan);
			}
			$trackingId = trim((string)($row->tracking_id ?? ''));
			$receivedWhere = 'm.id = :rid';
			$receivedParams = ['rid' => (int)($row->id ?? 0)];
			if ($trackingId !== '') {
				$receivedWhere = "(m.id = :rid OR LOWER(TRIM(COALESCE(m.tracking_id,''))) = :tracking_id)";
				$receivedParams['tracking_id'] = strtolower($trackingId);
			}
			$receivedHistory = $dbP->query(
				"SELECT m.id, m.transaction_side, m.credit_mode, m.payment_method, m.date_created, m.source, m.account_paid_to, m.amount_involved, m.approval_status, m.transaction_status, m.created_by,
				        m.idcard_photo, m.customer_photo, m.receive_proof_photo,
				        u.first_name AS created_first_name, u.last_name AS created_last_name
				 FROM cashpickups m
				 LEFT JOIN users u ON u.id = m.created_by
				 WHERE (m.deleted IS NULL OR m.deleted = 0)
				 AND LOWER(m.transaction_side) = 'receive'
				 AND {$receivedWhere}
				 ORDER BY m.date_created ASC, m.id ASC",
				$receivedParams
			) ?? [];
			if (!is_array($receivedHistory)) {
				$receivedHistory = [];
			}
			foreach ($receivedHistory as $rx) {
				$appendPhotoItems($photoItems, $rx, ['idcard_photo', 'receive_proof_photo']);
				$rxId = (int)($rx->id ?? 0);
				if ($rxId > 0) {
					$historyReceiveIds[$rxId] = $rxId;
				}
			}
			if (empty($historyReceiveIds) && (int)($row->id ?? 0) > 0) {
				$historyReceiveIds[(int)$row->id] = (int)$row->id;
			}
			$receiveHasIdCardPhoto = false;
			foreach ($photoItems as $photoItem) {
				if (($photoItem['type'] ?? '') === 'idcard_photo') {
					$receiveHasIdCardPhoto = true;
					break;
				}
			}
			if($canTransfer){
				$eligibleAgents = $dbP->query(
					"SELECT u.id, u.first_name, u.last_name
					 FROM users u
					 JOIN (
						SELECT DISTINCT a.user_id
						FROM attendance a
						WHERE a.deleted = 0
						AND a.date = CURDATE()
						AND UPPER(a.remarks) IN ('PRESENT','LATE')
					 ) present_today ON present_today.user_id = u.id
					 LEFT JOIN (
						SELECT DISTINCT urm.user_id
						FROM user_roles_map urm
						JOIN user_roles ur ON ur.id = urm.role_id
						WHERE urm.disabled = 0
						AND LOWER(ur.role) IN (
							'manager','admin','is_manager','is_admin',
							'general manager','general_manager','generalmanager','gm','is_general_manager'
						)
					 ) blocked_roles ON blocked_roles.user_id = u.id
					 WHERE u.deleted = 0
					 AND u.id != :actor_id
					 AND blocked_roles.user_id IS NULL
					 ORDER BY u.first_name ASC"
				, ['actor_id' => (int)($session->id ?? 0)]) ?? [];
			}
			$payoutMatchSql = 'receive_id = :rid';
			$payoutMatchParams = ['rid' => (int)($row->id ?? 0)];
			if ($trackingId !== '') {
				$payoutMatchSql = "(receive_id = :rid OR LOWER(TRIM(COALESCE(tracking_id,''))) = :tracking_id)";
				$payoutMatchParams['tracking_id'] = strtolower($trackingId);
			}
			$transferIds = array_values(array_unique(array_map('intval', array_values($historyReceiveIds))));
			if (empty($transferIds) && (int)($row->id ?? 0) > 0) {
				$transferIds = [(int)$row->id];
			}
			$transferMatchParams = [];
			$transferPlaceholders = [];
			foreach ($transferIds as $idx => $rxId) {
				if ($rxId <= 0) {
					continue;
				}
				$key = 'trid' . $idx;
				$transferPlaceholders[] = ':' . $key;
				$transferMatchParams[$key] = $rxId;
			}
			if (empty($transferPlaceholders)) {
				$transferPlaceholders[] = ':trid0';
				$transferMatchParams['trid0'] = (int)($row->id ?? 0);
			}
			$transferMatchSql = 'receive_id IN (' . implode(',', $transferPlaceholders) . ')';
			$transferMatchSqlAlias = 't.receive_id IN (' . implode(',', $transferPlaceholders) . ')';
			$paidGrossExpr = "(COALESCE(amount_paid_out,0) + COALESCE(pickup_charge,0))";
			$payouts = $dbP->query(
				"SELECT id, receive_id, date_created, amount_requested, pickup_charge, amount_paid_out, amount_transferred, payment_method, confirmed_by, approval_status, approval_assigned_to, transaction_status, denial_reason
				 FROM cashpickups
				 WHERE (deleted IS NULL OR deleted = 0)
				 AND LOWER(transaction_side) = 'pay'
				 AND {$payoutMatchSql}
				 ORDER BY date_created DESC, id DESC",
				$payoutMatchParams
			) ?? [];
			if (!is_array($payouts)) {
				$payouts = [];
			}
			if ($isCreditPayout) {
				$timelineDb = new \Core\Database;
				$acknowledgementRows = [];
				try {
					$acknowledgementRows = $timelineDb->query(
						"SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(u.first_name, ''), NULLIF(u.last_name, ''))), ''), l.user_name) AS user_name,
						        l.date_created
						 FROM logs l
						 LEFT JOIN users u ON u.id = l.user_id
						 WHERE l.table_name = 'cashpickups'
						 AND l.action = 'acknowledged'
						 AND l.description = :acknowledgement_description
						 ORDER BY l.date_created ASC",
						['acknowledgement_description' => 'Credit payout #' . (int)($row->id ?? 0) . ' acknowledged by its assigned higher-role approver.']
					);
					if ($timelineDb->has_error) {
						throw new \RuntimeException('Acknowledgement activity lookup failed.');
					}
				} catch (\Throwable $e) {
					$approvalTimelineError = 'Some historical timeline events may be unavailable.';
					error_log('[cashpickup] Unable to load credit payout acknowledgement history: ' . $e->getMessage());
					$acknowledgementRows = [];
				}
				if ($acknowledgementRows === false) {
					$acknowledgementRows = [];
				}

				$createdByLabel = trim((string)$createdByName);
				if ($createdByLabel === '') {
					$creatorId = (int)($row->created_by ?? 0);
					$createdByLabel = $creatorId > 0 ? 'User #' . $creatorId : 'Unknown';
				}
				$approvalTimeline[] = [
					'title' => 'Credit request initiated',
					'detail' => 'Request #' . (int)($row->id ?? 0) . ' · GH₵ ' . number_format((float)($row->amount_involved ?? 0), 2),
					'actor' => $createdByLabel,
					'timestamp' => (string)($row->date_created ?? ''),
					'status' => 'complete',
				];

				$acknowledgement = $acknowledgementRows[0] ?? null;
				if ($acknowledgement) {
					$approvalTimeline[] = [
						'title' => 'Higher role approved the request',
						'detail' => 'The assigned higher-role approval is complete.',
						'actor' => trim((string)($acknowledgement->user_name ?? '')) ?: 'Approver',
						'timestamp' => (string)($acknowledgement->date_created ?? ''),
						'status' => 'complete',
					];
				} elseif ($approvalStatus === 'acknowledged' && !empty($row->approved_at)) {
					$approvalTimeline[] = [
						'title' => 'Higher role approved the request',
						'detail' => 'The assigned higher-role approval is complete.',
						'actor' => $approvedByName !== '' ? $approvedByName : 'Approver',
						'timestamp' => (string)$row->approved_at,
						'status' => 'complete',
					];
				} elseif ($approvalStatus === 'approved') {
					$approvalTimeline[] = [
						'title' => 'Higher-role acknowledgement',
						'detail' => $approvalTimelineError !== ''
							? 'Historical acknowledgement details are unavailable.'
							: 'Acknowledgement is not present in the activity history.',
						'actor' => '',
						'timestamp' => '',
						'status' => $approvalTimelineError !== '' ? 'unavailable' : 'not-recorded',
					];
				} else {
					$approvalTimeline[] = [
						'title' => 'Higher-role acknowledgement',
						'detail' => in_array($approvalStatus, ['denied','reversed'], true)
							? 'The receive request did not proceed.'
							: 'Waiting for the assigned higher-role approver.',
						'actor' => '',
						'timestamp' => '',
						'status' => in_array($approvalStatus, ['denied','reversed'], true) ? 'not-applicable' : 'pending',
					];
				}

				usort($approvalTimeline, static function(array $left, array $right): int {
					$leftTime = strtotime((string)($left['timestamp'] ?? '')) ?: PHP_INT_MAX;
					$rightTime = strtotime((string)($right['timestamp'] ?? '')) ?: PHP_INT_MAX;
					return $leftTime <=> $rightTime;
				});
			}
			if (!$receiveHasIdCardPhoto) {
				$fallbackPayRows = $dbP->query(
					"SELECT id, transaction_side, payment_method, date_created, idcard_photo
					 FROM cashpickups
					 WHERE (deleted IS NULL OR deleted = 0)
					 AND LOWER(transaction_side) = 'pay'
					 AND COALESCE(idcard_photo,'') <> ''
					 AND {$payoutMatchSql}
					 ORDER BY
						CASE
							WHEN LOWER(COALESCE(approval_status,'')) = 'approved' THEN 0
							WHEN LOWER(COALESCE(approval_status,'')) = 'pending' THEN 1
							ELSE 2
						END,
						date_created DESC,
						id DESC
					 LIMIT 1",
					$payoutMatchParams
				) ?? [];
				if (!empty($fallbackPayRows)) {
					$appendPhotoItems($photoItems, $fallbackPayRows[0], ['idcard_photo']);
				}
			}
			$alreadyPaid = 0.0;
			$pendingReserved = 0.0;
			$pendingParts = 0;
			$totalCharge = 0.0;
			$totalPaidOut = 0.0;
			$totalTransferred = 0.0;
			foreach ($payouts as $payoutRow) {
				$pApproval = strtolower(trim((string)($payoutRow->approval_status ?? '')));
				$pTxStatus = strtolower(trim((string)($payoutRow->transaction_status ?? '')));
				$pConfirmedBy = trim((string)($payoutRow->confirmed_by ?? ''));
				$pPaidOut = (float)($payoutRow->amount_paid_out ?? 0);
				$pGross = $pPaidOut + (float)($payoutRow->pickup_charge ?? 0);
				$isActivePayout = ($pApproval === '' || in_array($pApproval, ['approved', 'pending'], true))
					&& $pTxStatus === 'approved'
					&& $pConfirmedBy !== ''
					&& $pPaidOut > 0;
				if (!$isActivePayout) {
					continue;
				}
				$alreadyPaid += $pGross;
				$totalCharge += (float)($payoutRow->pickup_charge ?? 0);
				$totalPaidOut += $pPaidOut;
				$totalTransferred += (float)($payoutRow->amount_transferred ?? 0);
				if ($pApproval === 'pending') {
					$pendingReserved += $pGross;
					$pendingParts++;
				}
			}
			try {
				$hasLedger = $dbP->table_exists(['cashpickup_transfers']);
				if($hasLedger){
					$trSum = $dbP->query(
						"SELECT COALESCE(SUM(amount),0) AS transferred
						 FROM cashpickup_transfers
						 WHERE {$transferMatchSql}
						 AND (
							approval_status IS NULL
							OR approval_status = ''
							OR LOWER(approval_status) IN ('approved','pending')
						 )",
						$transferMatchParams
					);
					$alreadyTransferredToAgents = !empty($trSum) ? (float)($trSum[0]->transferred ?? 0) : 0.0;
				}else{
					$alreadyTransferredToAgents = (float)($row->amount_transferred ?? 0);
				}
			} catch (\Throwable $e) { $alreadyTransferredToAgents = (float)($row->amount_transferred ?? 0); }
			$totalReceivedForTracking = 0.0;
			foreach ((is_array($receivedHistory) ? $receivedHistory : []) as $rx) {
				$totalReceivedForTracking += (float)($rx->amount_involved ?? 0);
			}
			if ($totalReceivedForTracking <= 0.00001) {
				$totalReceivedForTracking = (float)($row->amount_involved ?? 0);
			}
			$rawRemaining = (float)$totalReceivedForTracking - $alreadyPaid;
			$remaining_balance = max(0, (float)$rawRemaining);
			$overage = max(0, (float)(-$rawRemaining));
			$activeTransferRemaining = 0.0;
			try {
				$activeTransferRemaining = function_exists('CashpickupTransferAllocation\\get_total_active_transfer_remaining')
					? \CashpickupTransferAllocation\get_total_active_transfer_remaining($dbP, (int)($row->id ?? 0))
					: (float)$alreadyTransferredToAgents;
			} catch (\Throwable $e) {
				$activeTransferRemaining = (float)$alreadyTransferredToAgents;
			}
			$remaining_transferable = max(0, (float)$remaining_balance - (float)$activeTransferRemaining);
			$fullyPaid = $remaining_balance <= 0.00001;
			if ($isCreditPayout && in_array($approvalStatus, ['pending', 'draft'], true)) {
				$displayApprovalStatus = 'pending';
				$displayApprovalText = 'Awaiting higher-role approval';
			} elseif ($isCreditPayout && $approvalStatus === 'acknowledged') {
				$displayApprovalStatus = 'approved';
				$displayApprovalText = 'Higher-role approved';
			}
			if (function_exists('CashpickupTransferAllocation\\get_transfer_allocation')) {
				$allocation = \CashpickupTransferAllocation\get_transfer_allocation($dbP, (int)($row->id ?? 0), (int)$assignedId);
				$assignedPayoutGross = (float)($allocation['gross'] ?? 0);
				$assignedPayoutCharge = (float)($allocation['charge'] ?? 0);
				$assignedPayoutPayable = (float)($allocation['payable'] ?? 0);
				$assignedPayoutRemaining = $assignedPayoutGross > 0.00001
					? $assignedPayoutGross
					: $remaining_transferable;
			} else {
				$assignedPayoutRemaining = $remaining_transferable;
			}
			try {
					if (function_exists('CashpickupTransferAllocation\\ensure_cashpickup_transfer_schema')) {
						\CashpickupTransferAllocation\ensure_cashpickup_transfer_schema($dbP);
					}
					$hasLedger = $dbP->table_exists(['cashpickup_transfers']);
				if($hasLedger){
					$transferHistory = $dbP->query(
							"SELECT t.id, t.source_user_id, t.to_user_id, t.created_by, t.amount, t.transfer_charge, t.approval_status, t.transfer_mode, t.transfer_channel, t.transfer_bank, t.date_created, t.cancelled_by, t.date_cancelled,
							su.first_name AS source_first_name, su.last_name AS source_last_name,
								tu.first_name AS to_first_name, tu.last_name AS to_last_name,
								au.first_name AS assigner_first_name, au.last_name AS assigner_last_name,
								cu.first_name AS cancelled_first_name, cu.last_name AS cancelled_last_name
						 FROM cashpickup_transfers t
						 LEFT JOIN users su ON su.id = t.source_user_id
						 LEFT JOIN users tu ON tu.id = t.to_user_id
							 LEFT JOIN users au ON au.id = t.created_by
							 LEFT JOIN users cu ON cu.id = t.cancelled_by
						 WHERE {$transferMatchSqlAlias}
						 ORDER BY t.id DESC, t.date_created DESC",
						$transferMatchParams
					);
					if (!is_array($transferHistory)) {
						$transferHistory = [];
					}
					$activeTransferSources = [];
					foreach ($transferHistory as $tr) {
						$trStatus = strtolower(trim((string)($tr->approval_status ?? 'approved')));
						if ($trStatus !== '' && !in_array($trStatus, ['approved', 'pending'], true)) {
							continue;
						}
						$uid = (int)($tr->to_user_id ?? 0);
						if ($uid <= 0) {
							continue;
						}
						$uName = trim(((string)($tr->to_first_name ?? '')).' '.((string)($tr->to_last_name ?? '')));
						if ($uName === '') {
							$uName = 'User #' . $uid;
						}
						if (!isset($activeTransferSources[$uid])) {
							$activeTransferSources[$uid] = [
								'id' => $uid,
								'name' => $uName,
								'remaining' => 0.0,
							];
						}
					}
					$remainingUserIds = array_map('intval', array_keys($activeTransferSources));
					if ((int)$user_id > 0) {
						$remainingUserIds[] = (int)$user_id;
					}
					$remainingByUser = function_exists('CashpickupTransferAllocation\\get_transfer_remaining_amounts')
						? \CashpickupTransferAllocation\get_transfer_remaining_amounts($dbP, (int)($row->id ?? 0), $remainingUserIds)
						: [];
					$currentUserAllocationRemaining = (float)($remainingByUser[(int)$user_id] ?? 0);
					foreach ($activeTransferSources as $uid => &$srcInfo) {
						$srcInfo['remaining'] = (float)($remainingByUser[(int)$uid] ?? 0);
						if ($srcInfo['remaining'] <= 0.00001) {
							unset($activeTransferSources[$uid]);
						}
					}
					unset($srcInfo);
					$defaultSourceUserId = 0;
					$defaultSourceRemaining = (float)$remaining_transferable;
					if (!empty($activeTransferSources)) {
						if ($assignedId > 0 && isset($activeTransferSources[$assignedId])) {
							$defaultSourceUserId = $assignedId;
						} elseif ((float)$remaining_transferable <= 0.00001) {
							$firstSource = reset($activeTransferSources);
							if (is_array($firstSource) && !empty($firstSource['id'])) {
								$defaultSourceUserId = (int)$firstSource['id'];
							}
						}
						if ($defaultSourceUserId > 0 && isset($activeTransferSources[$defaultSourceUserId])) {
							$defaultSourceRemaining = (float)($activeTransferSources[$defaultSourceUserId]['remaining'] ?? 0);
						}
					}
				}
			} catch (\Throwable $e) { $transferHistory = []; $activeTransferSources = []; }
		} catch(\Throwable $e) {
			$payouts = [];
			$alreadyPaid = 0.0;
			$pendingReserved = 0.0;
			$pendingParts = 0;
			$totalPaidOut = 0.0;
			$totalCharge = 0.0;
			$totalTransferred = 0.0;
			$remaining_balance = (float)($row->amount_involved ?? 0);
			$overage = 0.0;
			$fullyPaid = false;
			$canTransfer = false;
			$eligibleAgents = [];
			$assignedName = '';
			$createdByName = '';
			$originalSourceLabel = '';
			$transferredAsLabel = '';
			$alreadyTransferredToAgents = 0.0;
			$remaining_transferable = 0.0;
			$transferHistory = [];
		}
	}
	if (!$isCreditPayout) {
		$transactionId = (int)($row->id ?? 0);
		$pairId = (int)($row->ledger_transfer_pair_id ?? 0);
		$timelineIds = [$transactionId];
		if ($pairId > 0) {
			$timelineIds[] = $pairId;
		}
		$timelineIds = array_values(array_unique(array_filter($timelineIds, static function(int $id): bool {
			return $id > 0;
		})));
		$timelineActivities = [];
		if (!empty($timelineIds)) {
			try {
				$timelineDb = new \Core\Database;
				$timelineConditions = [];
				$timelineParams = [];
				foreach ($timelineIds as $index => $timelineId) {
					$key = 'timeline_id_' . $index;
					$timelineConditions[] = 'l.description LIKE :' . $key;
					$timelineParams[$key] = '%#' . $timelineId . '%';
				}
				$activityRows = $timelineDb->query(
					"SELECT l.action,
					        COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(u.first_name, ''), NULLIF(u.last_name, ''))), ''), l.user_name) AS user_name,
					        l.description, l.date_created
					 FROM logs l
					 LEFT JOIN users u ON u.id = l.user_id
					 WHERE l.table_name IN ('cashpickups', 'cashpickup_transfers')
					 AND (" . implode(' OR ', $timelineConditions) . ")
					 ORDER BY l.date_created ASC",
					$timelineParams
				);
				if ($timelineDb->has_error) {
					throw new \RuntimeException('Unable to load transaction activity history.');
				}
				foreach (is_array($activityRows) ? $activityRows : [] as $activityRow) {
					$description = trim((string)($activityRow->description ?? ''));
					$description = preg_replace_callback('/\buser\s+#(\d+)\b/i', static function(array $matches): string {
						return \CashpickupActivity\user_display_name((int)$matches[1]);
					}, $description) ?? $description;
					$action = strtolower(trim((string)($activityRow->action ?? '')));
					$matchedId = 0;
					foreach ($timelineIds as $timelineId) {
						$idPattern = preg_quote((string)$timelineId, '/');
						$entityReference = preg_match('/(?:cashpickup\s+)?(?:transaction(?:\(s\))?(?:\s+pair)?|payout|withdrawal|funds\s+transfer)\s+#\s*' . $idPattern . '(?!\d)/i', $description) === 1;
						$batchCancellationReference = $action === 'cancelled'
							&& preg_match('/^cashpickup\s+transaction\(s\)\s+#\d+(?:\s*,\s*#\d+)*\s+cancelled\b/i', $description) === 1
							&& preg_match('/(?:^|,\s*)#' . $idPattern . '(?!\d)/i', $description) === 1;
						if ($entityReference || $batchCancellationReference) {
							$matchedId = $timelineId;
							break;
						}
					}
					if ($matchedId <= 0) {
						continue;
					}
					if ($side === 'receive'
						&& !in_array($action, ['approved', 'acknowledged', 'denied', 'cancelled', 'deleted', 'transfer submitted'], true)) {
						continue;
					}
					if ($side === 'receive' && $action === 'cancelled' && stripos($description, 'payout assignment') !== false) {
						continue;
					}
					$timelineActivities[] = [
						'action' => $action,
						'actor' => trim((string)($activityRow->user_name ?? '')),
						'detail' => $description,
						'timestamp' => trim((string)($activityRow->date_created ?? '')),
						'matched_id' => $matchedId,
					];
				}
			} catch (\Throwable $e) {
				$approvalTimelineError = 'Some transaction activity may be unavailable.';
				error_log('[cashpickup] Unable to load transaction timeline for #' . $transactionId . ': ' . $e->getMessage());
			}
		}

		$mainTimelineIds = array_values(array_filter([$transactionId, $pairId]));
		$creationActivity = null;
		foreach ($timelineActivities as $activity) {
			if (in_array((int)$activity['matched_id'], $mainTimelineIds, true)
				&& in_array($activity['action'], ['withdrawal submitted', 'transfer submitted'], true)) {
				$creationActivity = $activity;
				break;
			}
		}
		$creatorLabel = trim((string)$createdByName);
		if ($creatorLabel === '') {
			$creatorId = (int)($row->created_by ?? 0);
			$creatorLabel = $creatorId > 0 ? 'User #' . $creatorId : '';
		}
		$creationTitle = $side === 'receive' ? 'Cash pickup received' : 'Payout submitted';
		if (($creationActivity['action'] ?? '') === 'withdrawal submitted') {
			$creationTitle = 'Customer withdrawal submitted';
		} elseif (($creationActivity['action'] ?? '') === 'transfer submitted') {
			$creationTitle = 'Customer funds transfer submitted';
		}
		$approvalTimeline[] = [
			'title' => $creationTitle,
			'detail' => !empty($creationActivity['detail'])
				? (string)$creationActivity['detail']
				: 'Transaction #' . $transactionId . ' was recorded.',
			'actor' => trim((string)($creationActivity['actor'] ?? '')) ?: $creatorLabel,
			'timestamp' => trim((string)($creationActivity['timestamp'] ?? '')) ?: (string)($row->date_created ?? ''),
			'status' => 'complete',
		];

		$hasCurrentApprovalActivity = false;
		foreach ($timelineActivities as $activity) {
			if (in_array((int)$activity['matched_id'], $mainTimelineIds, true)
				&& in_array($activity['action'], ['approved', 'acknowledged', 'denied'], true)) {
				$hasCurrentApprovalActivity = true;
			}
			if (in_array($activity['action'], ['added', 'withdrawal submitted', 'transfer submitted'], true)
				&& in_array((int)$activity['matched_id'], $mainTimelineIds, true)) {
				continue;
			}
			$action = (string)$activity['action'];
			$actionTitles = [
				'approved' => 'Approved',
				'acknowledged' => 'Higher-role approval completed',
				'denied' => 'Not approved',
				'assigned' => 'Assigned',
				'cancelled' => 'Cancelled or released',
				'deleted' => 'Deleted',
				'edited' => 'Updated',
				'updated' => 'Updated',
			];
			$actionStatus = match ($action) {
				'denied' => 'denied',
				'cancelled' => 'cancelled',
				'deleted' => 'deleted',
				default => 'complete',
			};
			$approvalTimeline[] = [
				'title' => $actionTitles[$action] ?? ($action !== '' ? ucfirst($action) : 'Workflow update'),
				'detail' => (string)$activity['detail'],
				'actor' => (string)$activity['actor'],
				'timestamp' => (string)$activity['timestamp'],
				'status' => $actionStatus,
			];
		}

		if (!$hasCurrentApprovalActivity) {
			if ($approvalStatus === 'approved') {
				$approvalTimeline[] = [
					'title' => 'Approval recorded',
					'detail' => 'The current transaction status is approved.',
					'actor' => $approvedByName !== '' ? $approvedByName : ((int)($row->approved_by ?? 0) > 0 ? 'User #' . (int)$row->approved_by : ''),
					'timestamp' => (string)($row->approved_at ?? ''),
					'status' => 'complete',
				];
			} elseif (in_array($approvalStatus, ['pending', 'draft'], true)) {
				$approvalTimeline[] = [
					'title' => 'Awaiting transaction approval',
					'detail' => $approvalAssigneeName !== ''
						? 'Waiting for ' . $approvalAssigneeName . '.'
						: 'Waiting for an eligible approver.',
					'actor' => '',
					'timestamp' => '',
					'status' => 'pending',
				];
			} elseif ($approvalStatus === 'denied') {
				$approvalTimeline[] = [
					'title' => 'Transaction not approved',
					'detail' => trim((string)($row->denial_reason ?? 'The current transaction status is denied.')),
					'actor' => $approvedByName,
					'timestamp' => '',
					'status' => 'denied',
				];
			} elseif (in_array($approvalStatus, ['cancelled', 'canceled', 'reversed'], true)) {
				$approvalTimeline[] = [
					'title' => 'Transaction cancelled',
					'detail' => 'The current transaction status is ' . $approvalStatus . '.',
					'actor' => '',
					'timestamp' => '',
					'status' => 'cancelled',
				];
			}
		}

		usort($approvalTimeline, static function(array $left, array $right): int {
			$leftTime = strtotime((string)($left['timestamp'] ?? '')) ?: PHP_INT_MAX;
			$rightTime = strtotime((string)($right['timestamp'] ?? '')) ?: PHP_INT_MAX;
			return $leftTime <=> $rightTime;
		});
	}
?>

<?php require_once plugin_path('views/admin/select-badges.php'); ?>

<style>
	.cashpickup-view-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;align-items:center;gap:.5rem}
	.cashpickup-view-actions form{margin:0}
	.cashpickup-view-export{width:2.75rem;min-width:2.75rem;text-align:center}
	.cashpickup-history-table{min-width:640px}
	.cashpickup-history-table thead th{background:var(--bs-tertiary-bg);color:var(--bs-secondary-color);font-size:.75rem;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}
	.cashpickup-history-table td{padding:.85rem 1rem}
	.cashpickup-history-table tbody tr:last-child td{border-bottom:0}
	.cashpickup-history-amount{min-width:10rem}
	.cashpickup-history-actions{display:grid;gap:.45rem;min-width:8rem}
	.cashpickup-history-actions .btn{width:100%;white-space:nowrap}
	.cashpickup-payout-view-modal .modal-content{border:0;border-radius:1rem;overflow:hidden;box-shadow:0 1.5rem 4rem rgba(15,23,42,.22)}
	.cashpickup-payout-view-modal .modal-header{padding:1.15rem 1.35rem;color:#fff;background:linear-gradient(120deg,#0f172a,#1d4ed8)}
	.cashpickup-payout-view-modal .modal-title-icon{display:grid;width:2.6rem;height:2.6rem;place-items:center;border:1px solid rgba(255,255,255,.25);border-radius:.8rem;background:rgba(255,255,255,.12)}
	.cashpickup-payout-view-modal .modal-header .btn-close{filter:invert(1);opacity:.85}
	.cashpickup-payout-view-modal .modal-body{padding:clamp(1rem,2.5vw,1.75rem);background:var(--bs-tertiary-bg)}
	.cashpickup-approval-timeline{padding:clamp(.85rem,2vw,1.25rem);border:1px solid var(--bs-border-color);border-radius:1rem;background:var(--bs-tertiary-bg)}
	.cashpickup-timeline{display:grid;gap:.15rem;margin:0;padding:0;list-style:none}
	.cashpickup-timeline__step{--timeline-accent:var(--bs-secondary);position:relative;padding:.15rem 0 1rem 2.7rem}
	.cashpickup-timeline__step::before{position:absolute;top:1.55rem;bottom:-.05rem;left:.88rem;width:2px;background:var(--timeline-accent);opacity:.48;content:""}
	.cashpickup-timeline__step:last-child{padding-bottom:.15rem}
	.cashpickup-timeline__step:last-child::before{display:none}
	.cashpickup-timeline__step--complete{--timeline-accent:var(--bs-success)}
	.cashpickup-timeline__step--pending{--timeline-accent:var(--bs-warning)}
	.cashpickup-timeline__step--denied{--timeline-accent:var(--bs-danger)}
	.cashpickup-timeline__step--cancelled,.cashpickup-timeline__step--deleted{--timeline-accent:var(--bs-secondary)}
	.cashpickup-timeline__step--unavailable{--timeline-accent:var(--bs-info)}
	.cashpickup-timeline__marker{position:absolute;top:.2rem;left:.2rem;display:grid;width:1.4rem;height:1.4rem;place-items:center;border:2px solid var(--bs-body-bg);border-radius:50%;background:var(--timeline-accent);color:#fff;font-size:.62rem;box-shadow:0 0 0 3px color-mix(in srgb,var(--timeline-accent) 18%,transparent)}
	.cashpickup-timeline__card{padding:.8rem 1rem;border:1px solid var(--bs-border-color);border-left:4px solid var(--timeline-accent);border-radius:.8rem;background:var(--bs-body-bg);box-shadow:0 .25rem .8rem rgba(15,23,42,.06);transition:box-shadow .18s ease,transform .18s ease}
	.cashpickup-timeline__card:hover{transform:translateY(-1px);box-shadow:0 .5rem 1.2rem rgba(15,23,42,.1)}
	.cashpickup-timeline__detail{overflow-wrap:anywhere}
	.cashpickup-timeline__meta{display:flex;flex-wrap:wrap;justify-content:space-between;gap:.35rem .8rem;margin-top:.65rem}
	.cashpickup-timeline__badge--neutral,.cashpickup-timeline__count-badge{border:1px solid var(--bs-border-color)!important;background:var(--bs-secondary-bg)!important;color:var(--bs-secondary-color)!important}
	@media(max-width:575.98px){.cashpickup-timeline__step{padding-left:2.25rem}.cashpickup-timeline__step::before{left:.68rem}.cashpickup-timeline__marker{left:0}.cashpickup-timeline__card{padding:.75rem}}
	.cashpickup-payout-view-modal .modal-footer{padding:.85rem 1.35rem;background:#fff}
	.cashpickup-modal-loading{display:grid;min-height:280px;place-items:center}
	.cashpickup-modal-loading-card{max-width:22rem;text-align:center}
	.cashpickup-modal-loading .spinner-border{width:2.25rem;height:2.25rem}
	.cashpickup-modal-error{max-width:32rem;margin:2rem auto}
	@media(max-width:991.98px){
		.cashpickup-view-actions{justify-content:flex-start;width:100%;padding-top:.25rem}
		.cashpickup-view-actions>.btn,
		.cashpickup-view-actions>form>.btn{min-height:2.75rem;max-width:100%}
		.cashpickup-view-actions>form{display:flex;min-width:0}
	}
	@media(max-width:575.98px){
		.cashpickup-view-actions>.btn:not(.cashpickup-view-export),
		.cashpickup-view-actions>form{flex:1 1 calc(50% - .5rem);min-width:0}
		.cashpickup-view-actions>.btn:not(.cashpickup-view-export),
		.cashpickup-view-actions>form>.btn{width:100%;white-space:normal}
		.cashpickup-view-actions>.cashpickup-view-export{flex:0 0 2.75rem}
		.cashpickup-history-table td{padding:.7rem .65rem}
		.cashpickup-history-actions{min-width:7rem}
		.cashpickup-payout-view-modal .modal-header{padding:1rem}
	}
</style>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
	<div>
		<div class="d-flex align-items-center gap-2">
			<h4 class="mb-0">Cash Pickup</h4>
			<span class="badge <?=$badgeClass?>"><?=esc(strtoupper((string)($row->transaction_side ?? '')))?></span>
		</div>
		<div class="text-muted small">#<?=esc($row->id)?> | <?=esc((string)($row->date_created ?? $row->date ?? ''))?></div>
	</div>
	<div class="cashpickup-view-actions">
	<?php if(!$isModal && $side === 'receive' && (int)($row->created_by ?? 0) === $user_id && (int)($row->assigned_user_id ?? 0) > 0): ?>
		<?php
			$assignmentWhatsAppLink = \cashpickup_whatsapp_assignment_link(
				(int)$row->assigned_user_id,
				(array)$row,
				$admin_route.'/'.$plugin_route.'/view/'.(int)$row->id,
				'Contact the customer and complete the assigned payout.'
			);
		?>
		<?php if($assignmentWhatsAppLink['url'] !== ''): ?>
			<a class="btn btn-success" href="<?=esc($assignmentWhatsAppLink['url'])?>" target="_blank" rel="noopener">
				<i class="fa-brands fa-whatsapp me-1" aria-hidden="true"></i>Message assigned agent
			</a>
		<?php else: ?>
			<span class="text-muted small align-self-center"><?=esc($assignmentWhatsAppLink['reason'])?></span>
		<?php endif; ?>
	<?php endif; ?>
	<?php if($canApproveCashpickup): ?>
		<form method="post" action="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/approve/<?=esc((string)($row->id ?? 0))?>" class="d-inline">
			<?=$csrfField?>
			<input type="hidden" name="return_to_view" value="1">
			<?php if($customerLedgerId > 0): ?>
				<input type="hidden" name="customer_id" value="<?=$customerLedgerId?>">
			<?php endif; ?>
			<button class="btn btn-success" type="submit"><i class="fa fa-check me-1" aria-hidden="true"></i><?=$isCreditApprovalTask ? 'Approve & release to agent' : 'Approve'?></button>
		</form>
	<?php endif; ?>
	<?php if($canRejectCashpickup): ?>
		<button class="btn btn-outline-danger" type="button" data-cashpickup-deny
			data-deny-url="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/deny/<?=esc((string)($row->id ?? 0))?>"
			data-transaction-id="<?=esc((string)($row->id ?? 0))?>">
			<i class="fa fa-times me-1" aria-hidden="true"></i>Reject
		</button>
	<?php endif; ?>
	<?php if($canCancelCashpickup): ?>
		<button class="btn btn-outline-danger" type="button" data-cashpickup-cancel data-cancel-url="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/cancel/<?=esc((string)($row->id ?? 0))?>" data-transaction-id="<?=esc((string)($row->id ?? 0))?>">
			<i class="fa fa-ban me-1" aria-hidden="true"></i> Cancel transaction
		</button>
	<?php endif; ?>
	<?php if($canRepairCashpickup): ?>
		<form method="post" action="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/cancel/<?=esc((string)($row->id ?? 0))?>" class="d-inline">
			<?=csrf()?>
			<input type="hidden" name="repair_cashdrawer" value="1">
			<button class="btn btn-outline-warning" type="submit">
				<i class="fa-solid fa-rotate-left me-1" aria-hidden="true"></i> Verify cashdrawer reversal
			</button>
		</form>
	<?php endif; ?>
	<?php if(!$isModal): ?>
		<a class="btn btn-outline-secondary cashpickup-view-export" title="Export PDF" aria-label="Export PDF" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/export?<?=http_build_query(['resource' => 'view', 'id' => (int)($row->id ?? 0), 'format' => 'pdf'])?>"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i></a>
		<a class="btn btn-outline-success cashpickup-view-export" title="Export Excel" aria-label="Export Excel" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/export?<?=http_build_query(['resource' => 'view', 'id' => (int)($row->id ?? 0), 'format' => 'xlsx'])?>"><i class="fa-solid fa-file-excel" aria-hidden="true"></i></a>
		<a class="btn btn-outline-primary cashpickup-view-export" title="Export CSV" aria-label="Export CSV" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/export?<?=http_build_query(['resource' => 'view', 'id' => (int)($row->id ?? 0), 'format' => 'csv'])?>"><i class="fa-solid fa-file-csv" aria-hidden="true"></i></a>
	<?php endif; ?>
	<a class="btn btn-outline-secondary" href="<?=esc($backUrl)?>" data-cashpickup-return-link><i class="fa fa-chevron-left"></i> Back</a>
	<?php if(!$isModal && $canEditCashpickup && !$isTerminalCashpickup && !($side === 'receive' && $fullyPaid)): ?>
		<a class="btn btn-danger" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/edit/<?=$row->id?>"><i class="fa fa-pen"></i> Edit</a>
	<?php endif; ?>
	</div>
</div>
<?php if($canCancelCashpickup): ?>
	<?php require plugin_path('views/admin/cancel-modal.php'); ?>
<?php endif; ?>
<?php if($canRejectCashpickup): ?>
	<div class="modal fade" id="cashpickupDenyModal" tabindex="-1" aria-labelledby="cashpickupDenyTitle" aria-hidden="true">
		<div class="modal-dialog modal-dialog-centered">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="cashpickupDenyTitle">Reject transaction</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<form method="post" id="cashpickupDenyForm">
					<div class="modal-body">
						<?=csrf()?>
						<input type="hidden" name="return_to_view" value="1">
						<?php if($customerLedgerId > 0): ?>
							<input type="hidden" name="customer_id" value="<?=$customerLedgerId?>">
						<?php endif; ?>
						<div class="small text-muted mb-2">Transaction <span class="fw-semibold" id="cashpickupDenyTransactionId"></span></div>
						<label class="form-label" for="cashpickupDenialReason">Reason for rejection <span class="text-danger">*</span></label>
						<textarea class="form-control" id="cashpickupDenialReason" name="denial_reason" rows="3" maxlength="500" required></textarea>
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep transaction</button>
						<button type="submit" class="btn btn-danger"><i class="fa fa-times me-1" aria-hidden="true"></i>Reject transaction</button>
					</div>
				</form>
			</div>
		</div>
	</div>
	<script>
		(function(){
			const modalEl = document.getElementById('cashpickupDenyModal');
			const formEl = document.getElementById('cashpickupDenyForm');
			const reasonEl = document.getElementById('cashpickupDenialReason');
			const transactionEl = document.getElementById('cashpickupDenyTransactionId');
			if(!modalEl || !formEl) return;

			document.addEventListener('click', function(event){
				const trigger = event.target && event.target.closest ? event.target.closest('[data-cashpickup-deny]') : null;
				if(!trigger || !window.bootstrap || !bootstrap.Modal) return;
				event.preventDefault();
				formEl.action = trigger.getAttribute('data-deny-url') || '';
				if(transactionEl) transactionEl.textContent = '#' + (trigger.getAttribute('data-transaction-id') || '');
				if(reasonEl) reasonEl.value = '';
				bootstrap.Modal.getOrCreateInstance(modalEl).show();
			});

			modalEl.addEventListener('shown.bs.modal', function(){
				if(reasonEl) reasonEl.focus();
			});
		})();
	</script>
<?php endif; ?>

<div class="row g-3">
	<div class="col-lg-8">
		<div class="border rounded p-3 shadow">
			<div class="row g-3">
				<div class="col-md-4">
					<div class="text-muted small">Source</div>
					<div class="fw-semibold"><?=esc((string)($row->source ?? ''))?></div>
				</div>
				<div class="col-md-4">
					<div class="text-muted small">Customer number</div>
					<div class="fw-semibold"><?=esc((string)($row->phone_number ?? ''))?></div>
				</div>
				<div class="col-md-4">
					<div class="text-muted small">Tracking ID</div>
					<div class="fw-semibold"><?=esc((string)($row->tracking_id ?? ''))?></div>
				</div>

				<div class="col-md-8">
					<div class="text-muted small">Customer full name</div>
					<div class="fw-semibold"><?=esc((string)($row->sender_details ?? ''))?></div>
				</div>
				<div class="col-md-4">
					<div class="text-muted small">Customer ID type</div>
					<div class="fw-semibold"><?=esc((string)($row->customer_id_type ?? ''))?></div>
				</div>
				<div class="col-md-4">
					<div class="text-muted small">Customer ID number</div>
					<div class="fw-semibold"><?=esc((string)($row->customer_id_number ?? ''))?></div>
				</div>
				<div class="col-md-8">
					<div class="text-muted small">Customer location</div>
					<div class="fw-semibold"><?=esc((string)($row->customer_location ?? ''))?></div>
				</div>
				<div class="col-md-4">
					<div class="text-muted small">Payment method</div>
					<div class="fw-semibold"><?=esc((string)($row->payment_method ?? ''))?></div>
				</div>

				<?php if(!empty($row->pickup_person_idcard) || !empty($row->pickup_person_phone)): ?>
					<div class="col-12"><hr class="my-1"></div>
					<div class="col-md-4">
						<div class="text-muted small">Pick-up person ID card</div>
						<div class="fw-semibold"><?=esc((string)($row->pickup_person_idcard ?? ''))?></div>
					</div>
					<div class="col-md-4">
						<div class="text-muted small">Pick-up person phone</div>
						<div class="fw-semibold"><?=esc((string)($row->pickup_person_phone ?? ''))?></div>
					</div>
				<?php endif; ?>

				<div class="col-12"><hr class="my-1"></div>
				<div class="col-md-6">
					<div class="text-muted small">Notes</div>
					<div class="fw-semibold"><?=esc((string)($row->notes ?? ''))?></div>
				</div>
				<div class="col-md-6">
					<div class="text-muted small">Confirmed by</div>
					<div class="fw-semibold"><?=esc((string)($row->confirmed_by ?? ''))?></div>
				</div>
			</div>
		</div>

		<?php if($side === 'receive'): ?>
			<div class="border rounded p-3 mt-3 shadow" id="transfer">
				<div class="d-flex justify-content-between align-items-center">
					<div>
						<div class="text-muted">Remaining balance</div>
						<div class="fs-4 fw-bold">GHS <?=number_format((float)$remaining_balance, 2)?></div>
					</div>
					<div class="text-end">
						<div class="text-muted">Total paid (parts)</div>
						<div class="fw-semibold">GHS <?=number_format((float)$alreadyPaid, 2)?><?php if(is_array($payouts)): ?> <span class="text-muted">(<?=number_format((float)count($payouts))?>)</span><?php endif; ?></div>
						<?php if(!empty($pendingParts) && (float)$pendingReserved > 0.00001): ?>
							<div class="small text-warning">Pending reserved: GHS <?=number_format((float)$pendingReserved, 2)?> <span class="text-muted">(<?=number_format((float)$pendingParts)?>)</span></div>
						<?php endif; ?>
						<?php if((float)$overage > 0.00001): ?>
							<div class="small text-danger">Overage: GHS <?=number_format((float)$overage, 2)?></div>
						<?php endif; ?>
					</div>
				</div>
				<?php 
					// Admin/GM can always assign/reassign approved cashpickups; regular users need remaining transferable amount
					$isPrivileged = (user_can('is_manager') || user_can('is_admin'));
					$canShowAssign = !$isPooledCustomerAssignment && $canTransfer
						&& $approvalStatus !== 'denied' 
						&& ($isPrivileged || (float)$remaining_transferable > 0.00001 || !empty($activeTransferSources));
				?>
				<?php if($isPooledCustomerAssignment && $isPrivileged): ?>
					<hr class="my-3">
					<div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2 mb-0">
						<span><i class="fa fa-users me-1"></i> This customer's payout assignments use their aggregate account balance, not this individual deposit.</span>
						<a class="btn btn-sm btn-primary" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/customer/<?=esc((string)$customerLedgerId)?>#withdraw-section">Manage assignments</a>
					</div>
				<?php endif; ?>
				<?php if($canShowAssign): ?>
					<hr class="my-3">
					<div class="fw-semibold mb-2">Assign</div>
					<div class="text-muted small mb-2">Only non-manager/admin users marked Present or Late today can be assigned.</div>
					<?php if((float)$remaining_transferable <= 0.00001 && !empty($activeTransferSources)): ?>
						<div class="alert alert-info py-2 small mb-2">No unassigned balance remains. Select a source allocation below to reassign existing balance.</div>
					<?php endif; ?>
					<form method="post" action="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/transfer/<?=$row->id?>" class="row g-2 align-items-end">
						<input type="hidden" id="transfer_remaining_max" value="<?=esc((string)number_format((float)$remaining_transferable, 2, '.', ''))?>">
						<div class="col-12 col-md-3">
							<label class="form-label">Source allocation</label>
							<select name="source_user_id" id="source_user_id" class="form-select">
								<option value="0" data-remaining="<?=esc((string)number_format((float)$remaining_transferable, 2, '.', ''))?>" <?=((int)($defaultSourceUserId ?? 0) === 0 ? 'selected' : '')?>>New allocation / unassigned balance</option>
								<?php foreach(($activeTransferSources ?? []) as $src): ?>
									<option value="<?=esc((string)$src['id'])?>" data-remaining="<?=esc((string)number_format((float)($src['remaining'] ?? 0), 2, '.', ''))?>" <?=((int)($defaultSourceUserId ?? 0) === (int)($src['id'] ?? 0) ? 'selected' : '')?>>
										<?=esc((string)($src['name'] ?? 'User'))?> — remaining GH₵ <?=number_format((float)($src['remaining'] ?? 0), 2)?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="col-12 col-md-4">
							<label class="form-label">Assign to</label>
							<select name="assigned_user_id" class="form-select" required>
								<option value="">Select user</option>
								<?php foreach((is_array($eligibleAgents ?? null) ? $eligibleAgents : []) as $u): $un = trim(($u->first_name ?? '').' '.($u->last_name ?? '')); ?>
									<option value="<?=esc($u->id)?>" <?=((int)($defaultSourceUserId ?? 0) !== (int)($row->assigned_user_id ?? 0) && (string)($row->assigned_user_id ?? '') === (string)$u->id) ? 'selected' : ''?>><?=esc($un)?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="col-12 col-md-2">
							<label class="form-label">Assign type</label>
							<select name="assignment_type" id="assignment_type" class="form-select">
								<option value="full">Full</option>
								<option value="partial">Partial</option>
							</select>
						</div>
						<div class="col-12 col-md-2">
							<label class="form-label">Assign amount</label>
							<input name="transfer_amount" id="transfer_amount" value="<?=esc((string)number_format((float)($defaultSourceRemaining ?? $remaining_transferable), 2, '.', ''))?>" type="number" step="0.01" class="form-control" placeholder="0.00">
						</div>
						<div class="col-12 col-md-2" id="transfer_charge_wrap">
							<label class="form-label">Assign charge</label>
							<input name="transfer_charge" id="transfer_charge" value="0.00" type="number" step="0.01" class="form-control" placeholder="0.00">
						</div>
						<div class="col-12 col-md-2">
							<label class="form-label d-block">&nbsp;</label>
							<button class="btn btn-primary w-100" type="submit">Assign</button>
						</div>
						<div class="col-12">
							<div class="text-muted small d-flex flex-wrap gap-3">
								<span>Current: <?=esc($assignedName !== '' ? $assignedName : ((string)($row->assigned_user_id ?? '')))?></span>
								<span>
									<?php if($assignedPayoutGross > 0.00001): ?>
										Allocation: <strong>GH₵ <?=number_format((float)$assignedPayoutGross, 2)?></strong> / Charge: <strong>GH₵ <?=number_format((float)$assignedPayoutCharge, 2)?></strong> / Payable: <strong id="transfer_payable_preview">GH₵ <?=number_format((float)$assignedPayoutPayable, 2)?></strong>
									<?php else: ?>
										Net payable preview: <strong id="transfer_payable_preview">GH₵ <?=number_format((float)$remaining_transferable, 2)?></strong>
									<?php endif; ?>
								</span>
								<span class="text-primary">Source remaining: <strong id="transfer_source_remaining_preview">GH₵ <?=number_format((float)($defaultSourceRemaining ?? $remaining_transferable), 2)?></strong></span>
							</div>
						</div>
					</form>
					<script>
						(function(){
							const typeEl = document.getElementById('assignment_type');
							const sourceEl = document.getElementById('source_user_id');
							const amountEl = document.getElementById('transfer_amount');
							const chargeEl = document.getElementById('transfer_charge');
							const chargeWrap = document.getElementById('transfer_charge_wrap');
							const remainingMaxEl = document.getElementById('transfer_remaining_max');
							const payablePreview = document.getElementById('transfer_payable_preview');
							const sourcePreview = document.getElementById('transfer_source_remaining_preview');
							if(!typeEl || !amountEl || !chargeEl || !remainingMaxEl || !payablePreview) return;
							const remainingMax = parseFloat(remainingMaxEl.value || '0') || 0;

							const getSourceRemaining = () => {
								if (!sourceEl) return remainingMax;
								const opt = sourceEl.selectedOptions && sourceEl.selectedOptions.length ? sourceEl.selectedOptions[0] : null;
								const raw = opt ? opt.getAttribute('data-remaining') : '';
								const v = parseFloat(raw || '0') || 0;
								return Math.max(0, v);
							};

							const sync = () => {
								const mode = String(typeEl.value || 'full').toLowerCase();
								const sourceRemaining = getSourceRemaining();
								if (mode === 'full') {
									amountEl.readOnly = true;
									amountEl.value = sourceRemaining.toFixed(2);
								} else {
									amountEl.readOnly = false;
									if (!amountEl.value || Number.isNaN(parseFloat(amountEl.value))) {
										amountEl.value = sourceRemaining.toFixed(2);
									}
								}
								chargeEl.readOnly = false;
								if (!chargeEl.value || Number.isNaN(parseFloat(chargeEl.value))) {
									chargeEl.value = '0.00';
								}
								if (chargeWrap) chargeWrap.style.display = '';
								if (sourcePreview) {
									sourcePreview.textContent = 'GH₵ ' + sourceRemaining.toFixed(2);
								}
								const amt = parseFloat(amountEl.value || '0') || 0;
								const ch = parseFloat(chargeEl.value || '0') || 0;
								const payable = Math.max(0, amt - ch);
								payablePreview.textContent = 'GH₵ ' + payable.toFixed(2);
							};
							if (sourceEl) {
								sourceEl.addEventListener('change', () => {
									amountEl.value = '';
									sync();
								});
							}
							amountEl.addEventListener('focus', () => {
								if (!amountEl.readOnly) {
									try { amountEl.select(); } catch (e) {}
								}
							});
							chargeEl.addEventListener('focus', () => {
								if (!chargeEl.readOnly) {
									try { chargeEl.select(); } catch (e) {}
								}
							});
							typeEl.addEventListener('change', sync);
							amountEl.addEventListener('input', sync);
							chargeEl.addEventListener('input', sync);
							sync();
						})();
					</script>
				<?php endif; ?>

				<?php if(!empty($receivedHistory) && is_array($receivedHistory)): ?>
					<hr class="my-3">
					<div class="fw-semibold mb-2">Received history</div>
					<div class="table-responsive">
						<table class="table table-sm table-hover align-middle mb-0 cashpickup-history-table">
							<thead>
								<tr>
									<th>Received transaction</th>
									<th>Amount &amp; status</th>
									<th>Recorded by / action</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach($receivedHistory as $rx): ?>
									<?php
										$rxApproval = strtolower(trim((string)($rx->approval_status ?? 'pending')));
										if ($rxApproval === '') $rxApproval = 'pending';
										$rxIsCreditPayout = strtolower(trim((string)($rx->credit_mode ?? ''))) === 'credit';
										$rxDisplayApproval = $rxApproval;
										$rxDisplayText = ucfirst($rxApproval);
										$rxPendingApprovalCount = 0;
										foreach (($payouts ?: []) as $relatedPayout) {
											if ((int)($relatedPayout->receive_id ?? 0) !== (int)($rx->id ?? 0)) {
												continue;
											}
											if (strtolower(trim((string)($relatedPayout->approval_status ?? ''))) === 'pending'
												&& strtolower(trim((string)($relatedPayout->transaction_status ?? ''))) === 'approved'
												&& trim((string)($relatedPayout->confirmed_by ?? '')) !== ''
												&& (float)($relatedPayout->amount_paid_out ?? 0) > 0) {
												$rxPendingApprovalCount++;
											}
										}
										if ($rxIsCreditPayout && in_array($rxApproval, ['pending', 'draft'], true)) {
											$rxDisplayApproval = 'pending';
											$rxDisplayText = 'Awaiting higher-role approval';
										} elseif ($rxIsCreditPayout && $rxApproval === 'acknowledged') {
											$rxDisplayApproval = 'pending';
											$rxDisplayText = $rxPendingApprovalCount > 0 ? 'Awaiting final approval' : 'Awaiting agent payout';
										}
										$rxSource = trim((string)($rx->source ?? ''));
										$rxBank = trim((string)($rx->account_paid_to ?? ''));
										if (strtolower($rxSource) === 'bank' && $rxBank !== '') {
											$rxSource .= ' - ' . $rxBank;
										}
										$rxCreatedBy = trim(((string)($rx->created_first_name ?? '')).' '.((string)($rx->created_last_name ?? '')));
										if ($rxCreatedBy === '') {
											$rxCreatedBy = (string)($rx->created_by ?? '');
										}
									?>
									<tr>
										<td>
											<div class="fw-semibold"><?=esc(get_date_time($rx->date_created ?? '') ?: (string)($rx->date_created ?? ''))?></div>
											<div class="small text-body-secondary mt-1">Source: <?=esc($rxSource !== '' ? $rxSource : '—')?></div>
										</td>
										<td class="cashpickup-history-amount">
											<div class="fw-bold">GH₵ <?=number_format((float)($rx->amount_involved ?? 0), 2)?></div>
											<?php if($rxDisplayApproval === 'approved'): ?>
												<span class="badge rounded-pill text-bg-success mt-1">Approved</span>
											<?php elseif($rxDisplayApproval === 'reversed'): ?>
												<span class="badge rounded-pill text-bg-secondary mt-1">Reversed</span>
											<?php elseif($rxDisplayApproval === 'denied'): ?>
												<span class="badge rounded-pill text-bg-danger mt-1">Denied</span>
											<?php else: ?>
												<span class="badge rounded-pill text-bg-warning mt-1"><?=esc($rxDisplayText !== '' ? $rxDisplayText : 'Pending')?></span>
											<?php endif; ?>
										</td>
										<td>
											<div class="small text-body-secondary mb-2">Created by</div>
											<div class="fw-semibold mb-2"><?=esc($rxCreatedBy !== '' ? $rxCreatedBy : 'Unknown user')?></div>
											<a class="btn btn-sm btn-outline-primary" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/view/<?=esc((string)($rx->id ?? 0))?>">
												<i class="fa fa-arrow-up-right-from-square me-1" aria-hidden="true"></i>Open transaction
											</a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>

				<?php if(!empty($transferHistory) && is_array($transferHistory)): ?>
					<hr class="my-3">
					<div class="fw-semibold mb-2">Transfer history</div>
					<div class="table-responsive">
						<table class="table table-sm table-hover align-middle mb-0 cashpickup-history-table">
							<thead>
								<tr>
									<th>Assignment</th>
									<th>Amount breakdown</th>
									<th>Status &amp; actions</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach($transferHistory as $tr): ?>
									<?php
										$sourceId = (int)($tr->source_user_id ?? 0);
										$targetId = (int)($tr->to_user_id ?? 0);
										$sourceName = trim(((string)($tr->source_first_name ?? '')).' '.((string)($tr->source_last_name ?? '')));
										$targetName = trim(((string)($tr->to_first_name ?? '')).' '.((string)($tr->to_last_name ?? '')));
										$assignedByName = trim(((string)($tr->assigner_first_name ?? '')).' '.((string)($tr->assigner_last_name ?? '')));
										$assignedById = (int)($tr->created_by ?? 0);
										if ($assignedByName === '' && $assignedById > 0) {
											$assignedByName = 'User #' . $assignedById;
										}
										$cancelledByName = trim(((string)($tr->cancelled_first_name ?? '')).' '.((string)($tr->cancelled_last_name ?? '')));
										$cancelledById = (int)($tr->cancelled_by ?? 0);
										if ($cancelledByName === '' && $cancelledById > 0) {
											$cancelledByName = 'User #' . $cancelledById;
										}
										if ($sourceName === '' && $sourceId > 0) {
											$sourceName = 'User #' . $sourceId;
										}
										if ($targetName === '' && $targetId > 0) {
											$targetName = 'User #' . $targetId;
										}
										$movementLabel = $sourceId > 0
											? ('Reassigned from ' . ($sourceName !== '' ? $sourceName : 'Unknown') . ' to ' . ($targetName !== '' ? $targetName : 'Unknown'))
											: ('Assigned to ' . ($targetName !== '' ? $targetName : 'Unknown'));
										$trStatus = strtolower(trim((string)($tr->approval_status ?? 'approved')));
										if ($trStatus === '') $trStatus = 'approved';
										$netAmount = max(0, (float)($tr->amount ?? 0) - (float)($tr->transfer_charge ?? 0));
									?>
									<tr>
										<td class="cashpickup-history-assignment">
											<div class="fw-semibold"><?=esc($movementLabel)?></div>
											<div class="small text-body-secondary mt-1"><?=esc((string)get_date_time($tr->date_created ?? ''))?></div>
											<div class="small text-body-secondary">Assigned by <?=esc($assignedByName !== '' ? $assignedByName : 'Unknown user')?></div>
										</td>
										<td class="cashpickup-history-amount">
											<div class="d-flex justify-content-between gap-3"><span class="small text-body-secondary">Gross</span><strong>GH₵ <?=number_format((float)($tr->amount ?? 0), 2)?></strong></div>
											<div class="d-flex justify-content-between gap-3"><span class="small text-body-secondary">Charge</span><span>GH₵ <?=number_format((float)($tr->transfer_charge ?? 0), 2)?></span></div>
											<div class="d-flex justify-content-between gap-3 border-top mt-1 pt-1"><span class="small fw-semibold">Net assigned</span><strong>GH₵ <?=number_format((float)$netAmount, 2)?></strong></div>
										</td>
										<td>
											<?php if($trStatus === 'approved'): ?>
												<span class="badge rounded-pill text-bg-success">Approved</span>
											<?php elseif($trStatus === 'pending'): ?>
												<span class="badge rounded-pill text-bg-warning">Pending</span>
											<?php else: ?>
												<span class="badge rounded-pill text-bg-secondary"><?=esc(ucfirst($trStatus))?></span>
											<?php endif; ?>
											<?php if($trStatus === 'cancelled'): ?>
												<div class="small text-body-secondary mt-1">Cancelled by: <?=esc($cancelledByName !== '' ? $cancelledByName : 'Unknown user')?></div>
												<?php $cancelledAt = get_date_time($tr->date_cancelled ?? ''); ?>
												<div class="small text-body-secondary"><?=esc($cancelledAt !== '' ? $cancelledAt : 'Date/time not recorded')?></div>
											<?php endif; ?>
											<?php if(user_can('is_admin')): ?>
												<div class="cashpickup-history-actions mt-2">
													<?php if(in_array($trStatus, ['approved', 'pending'], true)): ?>
														<form method="post" action="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/cancel-assignment/<?=esc((string)($tr->id ?? 0))?>" class="js-cashpickup-assignment-cancel" data-cancel-confirmation="Cancel this payout assignment? The deposit itself will remain unchanged.">
															<?=$cancelCsrfField?>
															<button class="btn btn-sm btn-outline-danger" type="submit" title="Cancel payout assignment">
																<i class="fa fa-user-xmark me-1" aria-hidden="true"></i> Cancel assignment
															</button>
														</form>
													<?php else: ?>
														<span class="text-muted">-</span>
													<?php endif; ?>
												</div>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>

				<?php if(!empty($payouts) && is_array($payouts)): ?>
					<hr class="my-3">
					<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
						<div>
							<h5 class="fw-bold mb-1">Payout history</h5>
							<div class="small text-body-secondary">Review each payout and complete its approval action here.</div>
						</div>
						<span class="badge rounded-pill text-bg-light border"><?=count($payouts)?> payout<?=count($payouts) === 1 ? '' : 's'?></span>
					</div>
					<div class="table-responsive border rounded-3">
						<table class="table table-hover align-middle mb-0 cashpickup-history-table cashpickup-payout-history">
							<thead>
								<tr>
									<th>Payout details</th>
									<th>Approval</th>
									<th>Actions</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach($payouts as $p): ?>
									<?php
										$pApproval = strtolower(trim((string)($p->approval_status ?? 'pending')));
										if ($pApproval === '') $pApproval = 'pending';
										$denyReason = trim((string)($p->denial_reason ?? ''));
										$shortfallLabel = '';
										if ($pApproval === 'denied' && $denyReason !== '' && preg_match('/Shortfall:\s*([^()]+)/i', $denyReason, $m)) {
											$shortfallLabel = trim((string)($m[1] ?? ''));
										}
									?>
									<tr>
										<td class="cashpickup-history-amount">
											<div class="small text-body-secondary"><?=esc(get_date_time($p->date_created ?? '') ?: (string)($p->date_created ?? ''))?></div>
											<div class="fw-bold">GH₵ <?=number_format((float)($p->amount_requested ?? 0), 2)?></div>
											<div class="small text-body-secondary"><?=esc(trim((string)($p->payment_method ?? '')) !== '' ? (string)$p->payment_method : 'Payment method pending')?></div>
											<div class="small text-body-secondary">Paid: GH₵ <?=number_format((float)($p->amount_paid_out ?? 0), 2)?> <span class="mx-1">·</span> Charge: GH₵ <?=number_format((float)($p->pickup_charge ?? 0), 2)?></div>
											<div class="small text-body-secondary">Confirmed by <?=esc(trim((string)($p->confirmed_by ?? '')) !== '' ? (string)$p->confirmed_by : '—')?></div>
										</td>
										<td>
											<?php if($pApproval === 'approved'): ?>
												<span class="badge rounded-pill text-bg-success"><i class="fa fa-check me-1" aria-hidden="true"></i>Approved</span>
											<?php elseif($pApproval === 'reversed'): ?>
												<span class="badge rounded-pill text-bg-secondary">Reversed</span>
											<?php elseif($pApproval === 'denied'): ?>
												<span class="badge rounded-pill text-bg-danger">Denied</span>
												<?php if($shortfallLabel !== ''): ?>
													<div class="small fw-semibold text-danger mt-1">Shortfall: <?=esc($shortfallLabel)?></div>
												<?php endif; ?>
												<?php if($denyReason !== ''): ?>
													<div class="small text-danger mt-1"><?=esc($denyReason)?></div>
												<?php endif; ?>
											<?php else: ?>
												<span class="badge rounded-pill text-bg-warning"><i class="fa fa-clock me-1" aria-hidden="true"></i>Awaiting approval</span>
											<?php endif; ?>
										</td>
										<td>
											<div class="cashpickup-history-actions">
												<button
													type="button"
													class="btn btn-sm btn-outline-primary"
													data-bs-toggle="modal"
													data-bs-target="#cashpickupPayoutViewModal"
													data-view-url="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/view/<?=esc($p->id)?>?modal=1"
													data-record-id="<?=esc((string)$p->id)?>"
													aria-label="View payout details"
												><i class="fa fa-eye me-1" aria-hidden="true"></i>Details</button>
												<?php
													$payoutApproverId = (int)($p->approval_assigned_to ?? 0);
													$canApprovePayout = !$isModal
														&& $canApproveDeny
														&& $pApproval === 'pending'
														&& $payoutApproverId > 0
														&& $payoutApproverId === $user_id;
												?>
												<?php if($canApprovePayout): ?>
													<button class="btn btn-sm btn-success" type="submit" form="cashpickupPayoutApproveForm-<?=esc((string)$p->id)?>" aria-label="Approve payout #<?=esc((string)$p->id)?>">
														<i class="fa fa-check me-1" aria-hidden="true"></i>Approve
													</button>
													<button class="btn btn-sm btn-outline-danger" type="button" data-cashpickup-payout-deny
														data-deny-url="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/deny/<?=esc($p->id)?>"
														data-transaction-id="<?=esc((string)$p->id)?>">
														<i class="fa fa-times me-1" aria-hidden="true"></i>Reject
													</button>
												<?php else: ?>
													<span class="text-body-secondary small">No action required</span>
												<?php endif; ?>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php foreach($payouts as $p): ?>
						<?php
							$formApproval = strtolower(trim((string)($p->approval_status ?? 'pending')));
							if ($formApproval === '') $formApproval = 'pending';
							$formApproverId = (int)($p->approval_assigned_to ?? 0);
						?>
						<?php if(!$isModal && $canApproveDeny && $formApproval === 'pending' && $formApproverId > 0 && $formApproverId === $user_id): ?>
							<form id="cashpickupPayoutApproveForm-<?=esc((string)$p->id)?>" class="js-payout-approve-form" method="post" action="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/approve/<?=esc($p->id)?>">
								<?=$csrfField?>
								<input type="hidden" name="return_to_parent" value="1">
								<input type="hidden" name="parent_receive_id" value="<?=esc((string)($row->id ?? 0))?>">
							</form>
						<?php endif; ?>
					<?php endforeach; ?>
					<?php if(!$isModal && $canApproveDeny): ?>
						<div class="modal fade" id="cashpickupPayoutDenyModal" tabindex="-1" aria-labelledby="cashpickupPayoutDenyTitle" aria-hidden="true">
							<div class="modal-dialog modal-dialog-centered">
								<div class="modal-content border-0 shadow">
									<div class="modal-header bg-body-tertiary">
										<div>
											<h5 class="modal-title fw-bold mb-1" id="cashpickupPayoutDenyTitle">Reject payout</h5>
											<div class="small text-body-secondary">Payout <span class="fw-semibold" id="cashpickupPayoutDenyId">—</span></div>
										</div>
										<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
									</div>
									<form method="post" id="cashpickupPayoutDenyForm" action="">
										<div class="modal-body">
											<?=$csrfField?>
											<input type="hidden" name="return_to_parent" value="1">
											<input type="hidden" name="parent_receive_id" value="<?=esc((string)($row->id ?? 0))?>">
											<label class="form-label fw-semibold" for="cashpickupPayoutDenyReason">Reason for rejection <span class="text-danger">*</span></label>
											<textarea class="form-control" id="cashpickupPayoutDenyReason" name="denial_reason" rows="3" maxlength="500" required placeholder="Add a short reason so the agent knows what to correct."></textarea>
										</div>
										<div class="modal-footer">
											<button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep payout</button>
											<button type="submit" class="btn btn-danger" id="cashpickupPayoutDenySubmit"><i class="fa fa-times me-1" aria-hidden="true"></i>Reject payout</button>
										</div>
									</form>
								</div>
							</div>
						</div>
						<script>
							(function(){
								const modalEl = document.getElementById('cashpickupPayoutDenyModal');
								const formEl = document.getElementById('cashpickupPayoutDenyForm');
								const reasonEl = document.getElementById('cashpickupPayoutDenyReason');
								const payoutIdEl = document.getElementById('cashpickupPayoutDenyId');
								const submitEl = document.getElementById('cashpickupPayoutDenySubmit');
								if(!modalEl || !formEl) return;
								document.addEventListener('click', function(event){
									const trigger = event.target instanceof Element ? event.target.closest('[data-cashpickup-payout-deny]') : null;
									if(!trigger) return;
									formEl.action = trigger.getAttribute('data-deny-url') || '';
									if(payoutIdEl) payoutIdEl.textContent = '#' + (trigger.getAttribute('data-transaction-id') || '');
									if(reasonEl) reasonEl.value = '';
									if(submitEl) submitEl.disabled = false;
									window.bootstrap?.Modal?.getOrCreateInstance(modalEl).show();
								});
								modalEl.addEventListener('shown.bs.modal', function(){ reasonEl?.focus(); });
								formEl.addEventListener('submit', function(){
									if(submitEl){
										submitEl.disabled = true;
										submitEl.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Submitting...';
									}
								});
								document.addEventListener('submit', function(event){
									const form = event.target;
									if(!(form instanceof HTMLFormElement) || !form.classList.contains('js-payout-approve-form')) return;
									const button = event.submitter instanceof HTMLButtonElement
										? event.submitter
										: document.querySelector('[form="' + form.id + '"]');
									if(button){
										button.disabled = true;
										button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Approving...';
									}
								});
							})();
						</script>
					<?php endif; ?>
				<?php else: ?>
					<div class="text-muted">No payouts yet.</div>
				<?php endif; ?>
				<div class="mt-3">
					<?php
						$currentUserAllocationRemaining = (float)($currentUserAllocationRemaining ?? 0.0);
						$canAddPayout = (!$fullyPaid && ($approvalStatus === 'approved' || ($isCreditPayout && $approvalStatus === 'acknowledged')))
							&& !(user_can('is_manager') || user_can('is_admin'))
							&& (
								$currentUserAllocationRemaining > 0.00001
								|| ($isCreditPayout && (int)($row->assigned_user_id ?? 0) === (int)$user_id)
							);
					?>
					<?php if($canAddPayout): ?>
						<?php if($approvalStatus === 'approved' || ($isCreditPayout && $approvalStatus === 'acknowledged')): ?>
							<a class="btn btn-warning" href="<?=$isCreditPayout || $customerLedgerId <= 0 ? ROOT.'/'.$admin_route.'/'.$plugin_route.'/payout/'.esc((string)($row->id ?? 0)) : ROOT.'/'.$admin_route.'/'.$plugin_route.'/customer/'.esc((string)$customerLedgerId).'#withdraw-section'?>"><i class="fa fa-money-bill-wave"></i> Add payout</a>
						<?php else: ?>
							<button class="btn btn-warning" type="button" disabled title="Cashpickup is not approved">
								<i class="fa fa-money-bill-wave"></i> Add payout
							</button>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>

		<?php if(!empty($approvalTimeline)): ?>
			<hr class="my-3">
			<section class="cashpickup-approval-timeline" aria-labelledby="cashpickupApprovalTimelineHeading">
				<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
					<div>
						<h5 id="cashpickupApprovalTimelineHeading" class="fw-bold mb-1"><?=$side === 'receive' ? 'Receive timeline' : 'Payout timeline'?></h5>
						<div class="small text-body-secondary"><?=$side === 'receive'
							? 'Track this receive record through its approval decision. Payouts have separate records and timelines.'
							: 'Track this standalone payout from submission through its approval decision.'?></div>
					</div>
					<span class="badge rounded-pill cashpickup-timeline__count-badge"><?=count($approvalTimeline)?> workflow step<?=count($approvalTimeline) === 1 ? '' : 's'?></span>
				</div>
				<?php if($approvalTimelineError !== ''): ?>
					<div class="alert alert-warning py-2 small" role="status"><?=esc($approvalTimelineError)?></div>
				<?php endif; ?>
				<ol class="list-unstyled mb-0">
					<?php foreach($approvalTimeline as $timelineIndex => $timelineStep): ?>
						<?php
							$timelineStatus = (string)($timelineStep['status'] ?? 'pending');
							$timelineStatusClass = in_array($timelineStatus, ['complete','pending','denied','cancelled','deleted','unavailable'], true)
								? $timelineStatus
								: 'neutral';
							$timelineBadgeClass = match ($timelineStatus) {
								'complete' => 'text-bg-success',
								'pending' => 'text-bg-warning text-dark',
								'denied' => 'text-bg-danger',
								'cancelled', 'deleted' => 'text-bg-secondary',
								default => 'cashpickup-timeline__badge--neutral',
							};
							$timelineIconClass = match ($timelineStatus) {
								'complete' => 'fa-check',
								'pending' => 'fa-clock',
								'denied' => 'fa-xmark',
								'cancelled' => 'fa-ban',
								'deleted' => 'fa-trash',
								'unavailable' => 'fa-triangle-exclamation',
								default => 'fa-circle-dot',
							};
							$timelineStatusLabel = [
								'complete' => 'Completed',
								'pending' => 'Pending',
								'denied' => 'Not approved',
								'cancelled' => 'Cancelled',
								'deleted' => 'Deleted',
								'unavailable' => 'Unavailable',
								'not-recorded' => 'Not recorded',
								'not-applicable' => 'Not reached',
							][$timelineStatus] ?? ucfirst($timelineStatus);
							$timelineTimestamp = trim((string)($timelineStep['timestamp'] ?? ''));
							$timelineTimeLabel = $timelineTimestamp !== ''
								? (get_date_time($timelineTimestamp) ?: $timelineTimestamp)
								: ($timelineStatus === 'pending' ? 'Awaiting action' : ($timelineStatus === 'not-applicable' ? 'Not required' : 'No timestamp recorded'));
						?>
						<li class="cashpickup-timeline__step cashpickup-timeline__step--<?=esc($timelineStatusClass)?>">
							<span class="cashpickup-timeline__marker" aria-hidden="true"><i class="fa <?=esc($timelineIconClass)?>"></i></span>
							<div class="cashpickup-timeline__card">
								<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
									<div class="fw-bold"><?=esc((string)($timelineStep['title'] ?? 'Workflow update'))?></div>
									<span class="badge rounded-pill <?=$timelineBadgeClass?>"><?=esc($timelineStatusLabel)?></span>
								</div>
								<div class="cashpickup-timeline__detail small text-body-secondary mt-2"><?=esc((string)($timelineStep['detail'] ?? ''))?></div>
								<div class="cashpickup-timeline__meta small text-body-secondary">
									<?php if(trim((string)($timelineStep['actor'] ?? '')) !== ''): ?>
										<span><i class="fa fa-user me-1" aria-hidden="true"></i><?=esc((string)$timelineStep['actor'])?></span>
									<?php else: ?>
										<span></span>
									<?php endif; ?>
									<span><i class="fa fa-clock me-1" aria-hidden="true"></i><?=esc($timelineTimeLabel)?></span>
								</div>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
			</section>
		<?php endif; ?>

		<div class="modal fade" id="cashpickupPayoutViewModal" tabindex="-1" aria-labelledby="cashpickupPayoutViewTitle" aria-hidden="true">
			<div class="modal-dialog modal-xl modal-dialog-scrollable cashpickup-payout-view-modal">
				<div class="modal-content">
					<div class="modal-header">
						<div class="d-flex align-items-center gap-3">
							<div class="modal-title-icon" aria-hidden="true"><i class="fa fa-receipt"></i></div>
							<div>
								<div class="small text-white-50 text-uppercase fw-semibold">Payout record</div>
								<h5 class="modal-title fw-bold mb-0" id="cashpickupPayoutViewTitle">Payout details</h5>
								<div class="small text-white-50" id="cashpickupPayoutViewSubtitle">Secure transaction overview</div>
							</div>
						</div>
						<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
					</div>
					<div class="modal-body cashpickup-payout-view-body" id="cashpickupPayoutViewBody" aria-live="polite">
						<div class="cashpickup-modal-loading" role="status">
							<div class="cashpickup-modal-loading-card">
								<div class="spinner-border text-primary mb-3" aria-hidden="true"></div>
								<div class="fw-semibold">Loading payout details</div>
								<div class="small text-body-secondary mt-1">Please wait while the transaction record is retrieved.</div>
							</div>
						</div>
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close details</button>
					</div>
				</div>
			</div>
		</div>

		<script>
			(function(){
				const modalEl = document.getElementById('cashpickupPayoutViewModal');
				const bodyEl = document.getElementById('cashpickupPayoutViewBody');
				const titleEl = document.getElementById('cashpickupPayoutViewTitle');
				const subtitleEl = document.getElementById('cashpickupPayoutViewSubtitle');
				if(!modalEl || !bodyEl) return;
				let requestController = null;
				let activeUrl = '';
				let activeRecordId = '';

				function extractMainFromHtml(html){
					try{
						const parser = new DOMParser();
						const doc = parser.parseFromString(html, 'text/html');
						const main = doc.querySelector('#mainBody');
						if(main){
							main.querySelectorAll('script, .modal, .cashpickup-view-actions').forEach(element => element.remove());
							return main.innerHTML;
						}
						const container = doc.querySelector('.container-fluid');
						if(container){
							container.querySelectorAll('script, .modal, .cashpickup-view-actions').forEach(element => element.remove());
							return container.innerHTML;
						}
						const body = doc.body;
						if(body){
							body.querySelectorAll('script, .modal, .cashpickup-view-actions').forEach(element => element.remove());
							return body.innerHTML;
						}
						return html;
					}catch{
						return '';
					}
				}

				function showLoading(){
					bodyEl.innerHTML = '<div class="cashpickup-modal-loading" role="status"><div class="cashpickup-modal-loading-card"><div class="spinner-border text-primary mb-3" aria-hidden="true"></div><div class="fw-semibold">Loading payout details</div><div class="small text-body-secondary mt-1">Please wait while the transaction record is retrieved.</div></div></div>';
				}

				async function loadDetails(url, recordId){
					if(requestController) requestController.abort();
					requestController = new AbortController();
					const controller = requestController;
					activeUrl = url;
					activeRecordId = recordId;
					if(titleEl) titleEl.textContent = recordId ? 'Payout #' + recordId : 'Payout details';
					if(subtitleEl) subtitleEl.textContent = 'Loading transaction overview...';
					showLoading();
					try{
						const response = await fetch(url, {headers: {'Accept': 'text/html'}, signal: controller.signal});
						if(!response.ok) throw new Error('Payout details request failed with status ' + response.status);
						const html = await response.text();
						if(controller.signal.aborted) return;
						const content = extractMainFromHtml(html);
						if(content === '') throw new Error('Payout details response did not contain a transaction view');
						bodyEl.innerHTML = content;
						if(subtitleEl) subtitleEl.textContent = 'Transaction overview - Record #' + recordId;
					}catch(error){
						if(controller.signal.aborted) return;
						console.error('[cashpickup] Unable to load payout details', error);
						bodyEl.innerHTML = '<div class="alert alert-warning cashpickup-modal-error text-center p-4"><div class="fs-3 mb-2"><i class="fa fa-triangle-exclamation" aria-hidden="true"></i></div><div class="fw-semibold">Payout details could not be loaded</div><div class="small mt-1">Check your connection or access, then try again.</div><button type="button" class="btn btn-sm btn-outline-primary mt-3" data-cashpickup-payout-retry><i class="fa fa-rotate-right me-1" aria-hidden="true"></i>Try again</button></div>';
						if(subtitleEl) subtitleEl.textContent = 'Unable to retrieve transaction overview';
					}
				}

				modalEl.addEventListener('show.bs.modal', function(event){
					const trigger = event.relatedTarget;
					const url = trigger ? trigger.getAttribute('data-view-url') : '';
					const recordId = trigger ? trigger.getAttribute('data-record-id') || '' : '';
					if(!url){
						if(titleEl) titleEl.textContent = 'Payout details';
						if(subtitleEl) subtitleEl.textContent = 'No transaction was selected';
						bodyEl.innerHTML = '<div class="alert alert-warning cashpickup-modal-error">Unable to identify the selected payout.</div>';
						return;
					}
					loadDetails(url, recordId);
				});
				bodyEl.addEventListener('click', function(event){
					const retryButton = event.target instanceof Element ? event.target.closest('[data-cashpickup-payout-retry]') : null;
					if(retryButton && activeUrl) loadDetails(activeUrl, activeRecordId);
				});
				modalEl.addEventListener('hidden.bs.modal', function(){
					if(requestController) requestController.abort();
					requestController = null;
					activeUrl = '';
					activeRecordId = '';
					bodyEl.textContent = '';
					if(titleEl) titleEl.textContent = 'Payout details';
					if(subtitleEl) subtitleEl.textContent = 'Secure transaction overview';
				});

				document.addEventListener('submit', function(e){
					const formEl = e.target;
					if(!formEl || !formEl.classList || !formEl.classList.contains('js-deny-form')) return;
					const reasonInput = formEl.querySelector('input[name="denial_reason"]');
					if(!reasonInput) return;
					const existing = String(reasonInput.value || '').trim();
					let reason = existing;
					if(reason === ''){
						reason = window.prompt('Enter denial reason:');
					}
					reason = String(reason || '').trim();
					if(reason === ''){
						e.preventDefault();
						return;
					}
					reasonInput.value = reason;
				});
			})();
		</script>

		<?php if(!empty($denos)): ?>
			<?php
				$approvalSummaryActorLabel = $displayApprovalStatus === 'pending' && $isCreditPayout
					? 'Assigned to'
					: ($displayApprovalStatus === 'reversed' ? 'Reversed by' : ($displayApprovalStatus === 'denied' ? 'Denied by' : 'Approved by'));
				$approvalSummaryActor = $displayApprovalStatus === 'pending' && $isCreditPayout
					? ($assignedName !== '' ? $assignedName : ((string)($row->approval_assigned_to ?? '---')))
					: ($approvedByName !== '' ? $approvedByName : ((string)($row->approved_by ?? '---')));
				$approvalSummaryDateLabel = $displayApprovalStatus === 'pending' ? 'Pending since' : 'Action date';
				$approvalSummaryDate = $displayApprovalStatus === 'pending' && $isCreditPayout
					? ($row->date_created ?? '---')
					: ($row->approved_at ?? $row->date_created ?? '---');
			?>
			<div class="border rounded p-3 mt-3 shadow">
				<div class="d-flex align-items-center justify-content-between mb-2">
					<div class="fw-semibold">Currency Denominations</div>
					<div class="text-muted small">Total: GHS <?=number_format((float)$denosTotal, 2)?></div>
				</div>
				<div class="table-responsive">
					<table class="table table-sm table-hover mb-0">
						<thead>
							<tr>
								<th>Currency</th>
								<th>Denomination</th>
								<th class="text-end">Count</th>
								<th class="text-end">Volume</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach($denos as $d): ?>
								<tr>
									<td><?=esc((string)($d['currency'] ?? 'GHS'))?></td>
									<td><?=number_format((float)($d['denomination'] ?? 0), ((float)($d['denomination'] ?? 0) < 1 ? 1 : 0))?></td>
									<td class="text-end"><?=number_format((float)($d['count'] ?? 0))?></td>
									<td class="text-end"><?=number_format((float)($d['volume'] ?? 0), 2)?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>
	</div>

	<div class="col-lg-4">
		<div class="border rounded p-3 shadow">
			<div class="fw-semibold mb-2">Amounts</div>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted">Amount involved</div>
				<div class="fw-bold">GHS <?=number_format((float)($row->amount_involved ?? 0),2)?></div>
			</div>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted">Charge</div>
				<div class="fw-bold">GHS <?=number_format((float)(($side === 'receive') ? $totalCharge : ($row->pickup_charge ?? 0)),2)?></div>
			</div>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted">Paid out</div>
				<div class="fw-bold">GHS <?=number_format((float)(($side === 'receive') ? $totalPaidOut : ($row->amount_paid_out ?? 0)),2)?></div>
			</div>
		</div>

		<div class="border rounded p-3 mt-3 shadow">
			<div class="fw-semibold mb-2">Details</div>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted">Approval status</div>
				<div class="fw-semibold text-end">
					<?php if($displayApprovalStatus === 'approved'): ?>
						<span class="badge bg-success">Approved</span>
					<?php elseif($displayApprovalStatus === 'reversed'): ?>
						<span class="badge bg-danger">Reversed</span>
					<?php elseif($displayApprovalStatus === 'denied'): ?>
						<span class="badge bg-danger">Denied</span>
					<?php else: ?>
						<span class="badge bg-warning text-dark"><?=esc($displayApprovalText)?></span>
					<?php endif; ?>
				</div>
			</div>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted"><?=esc($approvalSummaryActorLabel)?></div>
				<div class="fw-semibold text-end"><?=esc($approvalSummaryActor)?></div>
			</div>
			<?php if(in_array($displayApprovalStatus, ['denied', 'cancelled', 'canceled'], true) && trim((string)($row->denial_reason ?? '')) !== ''): ?>
				<div class="d-flex align-items-center justify-content-between py-1">
					<div class="text-muted"><?=in_array($displayApprovalStatus, ['cancelled', 'canceled'], true) ? 'Cancellation reason' : 'Denial reason'?></div>
					<div class="fw-semibold text-end text-danger"><?=esc((string)$row->denial_reason)?></div>
				</div>
			<?php endif; ?>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted"><?=esc($approvalSummaryDateLabel)?></div>
				<div class="fw-semibold text-end"><?=esc((string)$approvalSummaryDate)?></div>
			</div>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted">Created by</div>
				<div class="fw-semibold text-end"><?=esc($createdByName !== '' ? $createdByName : ((string)($row->created_by ?? '')))?></div>
			</div>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted">Assigned to</div>
				<div class="fw-semibold text-end"><?=esc($assignedName !== '' ? $assignedName : ((string)($row->assigned_user_id ?? '---')))?></div>
			</div>
			<?php if($approvalAssigneeName !== ''): ?>
				<div class="d-flex align-items-center justify-content-between py-1">
					<div class="text-muted">Approver</div>
					<div class="fw-semibold text-end"><?=esc($approvalAssigneeName)?></div>
				</div>
			<?php endif; ?>
			<div class="d-flex align-items-center justify-content-between py-1">
				<div class="text-muted">Original source</div>
				<div class="fw-semibold text-end"><?=esc($originalSourceLabel !== '' ? $originalSourceLabel : ((string)($row->source ?? '')))?></div>
			</div>
		</div>

		<?php $photoGallery = array_values($photoItems); ?>
		<?php if(!empty($photoGallery)): ?>
			<div class="border rounded p-3 mt-3 shadow">
				<div class="fw-semibold mb-2">Photos</div>
				<div class="row g-2">
					<?php foreach($photoGallery as $photo): ?>
						<?php $photoUrl = $imgUrl($photo['path'] ?? ''); ?>
						<?php if($photoUrl === '') continue; ?>
						<div class="col-12">
							<a href="<?=esc($photoUrl)?>" target="_blank" class="text-decoration-none">
								<img src="<?=esc($photoUrl)?>" loading="lazy" decoding="async" style="width:100%;max-height:220px;object-fit:cover;border-radius:12px;border:1px solid rgba(148,163,184,0.6);" />
								<div class="small text-muted mt-1">
									<div><?=esc((string)($photo['label'] ?? 'Photo'))?></div>
									<?php if(!empty($photo['record_id']) || !empty($photo['date_created'])): ?>
										<div>
											<?php if(!empty($photo['record_id'])): ?>
												<span>Transaction #<?=esc((string)$photo['record_id'])?></span>
											<?php endif; ?>
											<?php if(!empty($photo['record_id']) && !empty($photo['date_created'])): ?>
												<span> | </span>
											<?php endif; ?>
											<?php if(!empty($photo['date_created'])): ?>
												<span><?=esc((string)$photo['date_created'])?></span>
											<?php endif; ?>
										</div>
									<?php endif; ?>
								</div>
							</a>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>

	</div>
</div>

<?php endif; ?>
<?php endif; ?>
