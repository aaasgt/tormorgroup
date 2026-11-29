<?php

$vars = get_value();
$adminRoute = (string)($vars['admin_route'] ?? 'admin');
$pluginRoute = (string)($vars['plugin_route'] ?? 'sims');
$action = (string)(URL(3) ?? '');
$requestData = $req->post();
$db = new \Core\Database;

if(!sims_ensure_other_services_schema()){
	message_fail('Other services are temporarily unavailable because their database table could not be prepared.');
	redirect("{$adminRoute}/{$pluginRoute}");
	return;
}

if($action === 'add'){
	if(!user_can('add_sim')){
		message_fail('You do not have permission to create other-service requests.');
		redirect("{$adminRoute}/{$pluginRoute}/other-services");
		return;
	}
	if(!csrf_verify($requestData)){
		$serviceErrors = ['csrf' => 'Form expired. Refresh the page and try again.'];
		set_value('errors', $serviceErrors);
		return;
	}

	$customerNumber = trim((string)($requestData['customer_number'] ?? ''));
	$serviceType = sims_other_service_type_label(trim((string)($requestData['service_type'] ?? '')));
	$network = trim((string)($requestData['network'] ?? ''));
	$simType = trim((string)($requestData['sim_type'] ?? ''));
	$errors = [];

	if(!preg_match('/^(0\d{9}|\+233\d{9})$/', $customerNumber)){
		$errors['customer_number'] = 'Enter a valid Ghanaian customer number.';
	}
	if(!in_array($serviceType, sims_other_service_types(), true)){
		$errors['service_type'] = 'Select a valid service type.';
	}

	$accountAmount = null;
	$currentLimit = null;
	$targetLimit = null;
	$fee = null;
	if(sims_other_service_requires_account_amount($serviceType)){
		$rawAmount = trim((string)($requestData['account_amount'] ?? ''));
		if($rawAmount === '' || !is_numeric($rawAmount) || !is_finite((float)$rawAmount) || (float)$rawAmount < 0 || (float)$rawAmount > 9999999999.99){
			$errors['account_amount'] = 'Enter a valid non-negative amount in the account.';
		}else{
			$accountAmount = round((float)$rawAmount, 2);
		}
		if(!in_array($simType, ['Subscriber', 'Agent', 'Merchant'], true)){
			$errors['sim_type'] = 'Select Subscriber, Agent, or Merchant.';
		}
	}else{
		$simType = '';
	}

	if($serviceType === 'Limit Expansion or Enhancement'){
		$rawCurrentLimit = trim((string)($requestData['current_limit'] ?? ''));
		$rawTargetLimit = trim((string)($requestData['target_limit'] ?? ''));
		if($rawCurrentLimit === '' || !is_numeric($rawCurrentLimit) || !is_finite((float)$rawCurrentLimit) || (float)$rawCurrentLimit < 0 || (float)$rawCurrentLimit > 9999999999.99){
			$errors['current_limit'] = 'Enter the current limit.';
		}else{
			$currentLimit = round((float)$rawCurrentLimit, 2);
		}
		if($rawTargetLimit === '' || !is_numeric($rawTargetLimit) || !is_finite((float)$rawTargetLimit) || (float)$rawTargetLimit <= 0 || (float)$rawTargetLimit > 9999999999.99){
			$errors['target_limit'] = 'Enter a valid requested limit greater than zero.';
		}else{
			$targetLimit = round((float)$rawTargetLimit, 2);
			if($currentLimit !== null && $targetLimit <= $currentLimit){
				$errors['target_limit'] = 'The requested limit must be greater than the current limit.';
			}
		}
	}

	if($serviceType === 'MoMo Registration'){
		if(!in_array($network, ['MTN', 'Telecel', 'AT'], true)){
			$errors['network'] = 'Select MTN, Telecel, or AT for the MoMo registration.';
		}
	}else{
		$network = '';
	}

	$calculatedFee = sims_other_service_calculated_fee($serviceType, $accountAmount, $targetLimit);
	$rawFee = trim((string)($requestData['service_fee'] ?? ''));
	if($rawFee === '' && $calculatedFee !== null){
		$fee = $calculatedFee;
	}elseif($rawFee === '' || !is_numeric($rawFee) || !is_finite((float)$rawFee) || (float)$rawFee < 0 || (float)$rawFee > 9999999999.99){
		$errors['service_fee'] = 'Enter a valid service fee.';
	}else{
		$fee = round((float)$rawFee, 2);
	}

	$denominationOptions = [20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50, 20, 10, 5, 1];
	$receivedResult = sims_normalize_other_service_denominations($requestData['collected_denominations'] ?? '', $denominationOptions);
	$changeResult = sims_normalize_other_service_denominations($requestData['change_denominations'] ?? '[]', $denominationOptions);
	$collectedDenominations = $receivedResult['denominations'];
	$changeDenominations = $changeResult['denominations'];
	$receivedCents = (int)$receivedResult['total_cents'];
	$changeCents = (int)$changeResult['total_cents'];
	if($receivedResult['error'] !== ''){
		$errors['collected_denominations'] = $receivedResult['error'];
	}
	if($changeResult['error'] !== ''){
		$errors['change_denominations'] = $changeResult['error'];
	}
	if($fee !== null){
		$feeCents = (int)round($fee * 100);
		$computedChangeCents = max(0, $receivedCents - $feeCents);
		$cashReceivedAmount = $receivedCents / 100;
		$changeRequired = $computedChangeCents / 100;

		if($receivedCents < $feeCents && $receivedResult['error'] === ''){
			$errors['collected_denominations'] = 'Cash received must cover the service fee of GHS ' . number_format($fee, 2) . '.';
		}

		$postedCashReceived = $requestData['cash_received_amount'] ?? '';
		if($receivedResult['error'] === '' && $postedCashReceived !== '' && (!is_numeric($postedCashReceived) || !is_finite((float)$postedCashReceived) || (int)round((float)$postedCashReceived * 100) !== $receivedCents)){
			$errors['collected_denominations'] = 'Cash received amount does not match the captured denominations.';
		}

		$postedChangeRequired = $requestData['change_required'] ?? '';
		if($computedChangeCents > 0){
			if($postedChangeRequired === '' || !is_numeric($postedChangeRequired) || !is_finite((float)$postedChangeRequired) || (int)round((float)$postedChangeRequired * 100) !== $computedChangeCents){
				$errors['change_required'] = 'Change required does not match the excess cash received.';
			}
			if($changeResult['error'] === ''){
				if(!$changeDenominations){
					$errors['change_denominations'] = 'Select the denominations to give out as change.';
				}elseif($changeCents !== $computedChangeCents){
					$errors['change_denominations'] = 'Change denominations must total GHS ' . number_format($changeRequired, 2) . '.';
				}
			}
		}elseif($changeDenominations){
			$errors['change_denominations'] = 'No change is due for the captured cash.';
		}
	}

	if(!empty($errors)){
		set_value('errors', $errors);
		return;
	}

	$session = get_session();
	$userId = (int)($session->id ?? 0);
	$now = date('Y-m-d H:i:s');
	$drawerId = 0;
	$drawerUserId = $userId;
	$hasCashdrawers = $db->table_exists(['cashdrawers']);
	$hasDrawerDenominations = $db->table_exists(['drawer_denos']);
	$hasDrawerBalances = $db->table_exists(['drawer_balances']);
	if($hasCashdrawers && $cashReceivedAmount > 0){
		$today = date('Y-m-d');
		$drawerRows = $db->query(
			"SELECT id, user_id FROM cashdrawers
			 WHERE user_id = :user_id AND DATE(date_created) = :today
			 ORDER BY id DESC LIMIT 1",
			['user_id' => $userId, 'today' => $today]
		) ?: [];
		if(!$db->has_error && empty($drawerRows)){
			$drawerRows = $db->query(
				"SELECT id, user_id FROM cashdrawers
				 WHERE user_id = :user_id ORDER BY date_created DESC, id DESC LIMIT 1",
				['user_id' => $userId]
			) ?: [];
		}
		if($db->has_error){
			error_log('[sims] Other-service cashdrawer lookup failed: ' . ($db->error ?: 'database query failed'));
			set_value('errors', ['database' => 'Could not verify the cashdrawer. Please try again.']);
			return;
		}
		if(!empty($drawerRows)){
			$drawerId = (int)($drawerRows[0]->id ?? 0);
			$drawerUserId = (int)($drawerRows[0]->user_id ?? $userId);
		}
	}
	if($changeCents > 0 && $drawerId < 1){
		set_value('errors', ['change_denominations' => 'A cashdrawer is required to validate and issue change.']);
		return;
	}
	if($drawerId > 0 && $cashReceivedAmount > 0 && !$hasDrawerDenominations){
		set_value('errors', ['change_denominations' => 'Cashdrawer denomination inventory is unavailable. Please contact an administrator.']);
		return;
	}
	if(!$db->beginTransaction()){
		error_log('[sims] Other-service transaction could not start: ' . ($db->error ?: 'database transaction failed'));
		set_value('errors', ['database' => 'Could not save this request. Please try again.']);
		return;
	}
	if($drawerId > 0 && $cashReceivedAmount > 0 && $changeCents > 0){
		$drawerLockRows = $db->query('SELECT id FROM cashdrawers WHERE id = :drawer_id FOR UPDATE', ['drawer_id' => $drawerId]) ?: [];
		if($db->has_error || empty($drawerLockRows)){
			$databaseError = $db->error ?: 'cashdrawer lock failed';
			$db->rollBack();
			error_log('[sims] Other-service cashdrawer lock failed: ' . $databaseError);
			set_value('errors', ['change_denominations' => 'The cashdrawer is no longer available. Refresh and try again.']);
			return;
		}

		$inventoryRows = $db->query(
			"SELECT denomination, `count` FROM drawer_denos
			 WHERE drawer_id = :drawer_id AND user_id = :user_id FOR UPDATE",
			['drawer_id' => $drawerId, 'user_id' => $drawerUserId]
		) ?: [];
		if($db->has_error){
			$databaseError = $db->error ?: 'cashdrawer inventory query failed';
			$db->rollBack();
			error_log('[sims] Other-service cashdrawer inventory lookup failed: ' . $databaseError);
			set_value('errors', ['database' => 'Could not verify cashdrawer inventory. Please try again.']);
			return;
		}
		$availableByCents = [];
		foreach($inventoryRows as $inventoryRow){
			$inventoryValue = (float)($inventoryRow->denomination ?? 0);
			$inventoryCents = (int)round($inventoryValue * 100);
			$availableByCents[$inventoryCents] = ($availableByCents[$inventoryCents] ?? 0) + (int)($inventoryRow->count ?? 0);
		}
		foreach($collectedDenominations as $receivedRow){
			$receivedCentsKey = (int)round((float)$receivedRow['denomination'] * 100);
			$availableByCents[$receivedCentsKey] = ($availableByCents[$receivedCentsKey] ?? 0) + (int)$receivedRow['count'];
		}
		$insufficientDenominations = [];
		foreach($changeDenominations as $changeRow){
			$changeCentsKey = (int)round((float)$changeRow['denomination'] * 100);
			$neededCount = (int)$changeRow['count'];
			$availableCount = (int)($availableByCents[$changeCentsKey] ?? 0);
			if($neededCount > $availableCount){
				$insufficientDenominations[] = 'GHS ' . number_format($changeCentsKey / 100, 2) . ' (need ' . $neededCount . ', available ' . $availableCount . ')';
			}
		}
		if($insufficientDenominations){
			$db->rollBack();
			set_value('errors', ['change_denominations' => 'Insufficient cashdrawer denominations for change: ' . implode(' · ', $insufficientDenominations) . '.']);
			return;
		}
	}
	$db->query(
		"INSERT INTO sims_other_services
		 (customer_number, service_type, network, sim_type, account_amount, current_limit, target_limit, service_fee, cash_received_amount, collected_denominations, change_required, change_denominations, status, created_by, date_created)
		 VALUES
		 (:customer_number, :service_type, :network, :sim_type, :account_amount, :current_limit, :target_limit, :service_fee, :cash_received_amount, :collected_denominations, :change_required, :change_denominations, 'pending', :created_by, :date_created)",
		[
			'customer_number' => $customerNumber,
			'service_type' => $serviceType,
			'network' => $network !== '' ? $network : null,
			'sim_type' => $simType !== '' ? $simType : null,
			'account_amount' => $accountAmount,
			'current_limit' => $currentLimit,
			'target_limit' => $targetLimit,
			'service_fee' => $fee,
			'cash_received_amount' => $cashReceivedAmount,
			'collected_denominations' => $collectedDenominations ? json_encode($collectedDenominations, JSON_UNESCAPED_SLASHES) : null,
			'change_required' => $changeRequired,
			'change_denominations' => $changeDenominations ? json_encode($changeDenominations, JSON_UNESCAPED_SLASHES) : null,
			'created_by' => $userId,
			'date_created' => $now,
		]
	);
	$serviceId = (int)$db->insert_id;
	if($db->has_error || $serviceId < 1){
		$databaseError = $db->error ?: 'insert id was not returned';
		$db->rollBack();
		error_log('[sims] Other-service request insert failed: ' . $databaseError);
		set_value('errors', ['database' => 'Could not save this request. Please try again.']);
		return;
	}
	if((float)$fee > 0){
		$db->query(
			"INSERT INTO commissions
			 (date_received, colletion_period, network, commission_type, description, pay_to, assigned, amount, transaction_status, created_by, updated_by, disabled, deleted, date_created, date_updated, date_deleted)
			 VALUES
			 (:date_received, 'INSTANT', 'SIMS', 'SIM OTHER SERVICE FEE', :description, :pay_to, :assigned, :amount, 'Approved', :created_by, NULL, 0, 0, :date_created, NULL, NULL)",
			[
				'date_received' => $now,
				'description' => 'SIM OTHER SERVICE FEE | ' . $serviceType . ' | Customer: ' . $customerNumber . ' | Request: ' . $serviceId,
				'pay_to' => $userId,
				'assigned' => $userId,
				'amount' => $fee,
				'created_by' => $userId,
				'date_created' => $now,
			]
		);
		if($db->has_error){
			$databaseError = $db->error ?: 'database insert failed';
			$db->rollBack();
			error_log('[sims] Other-service instant commission insert failed: ' . $databaseError);
			set_value('errors', ['database' => 'The service request and fee commission could not be saved. Please try again.']);
			return;
		}
	}
	if($drawerId > 0 && $cashReceivedAmount > 0){
		$drawerEntries = [
			['rows' => $collectedDenominations, 'sign' => 1, 'status' => 'Other Service Fee Received'],
			['rows' => $changeDenominations, 'sign' => -1, 'status' => 'Other Service Change Returned'],
		];
		foreach($drawerEntries as $entry){
			foreach($entry['rows'] as $denominationRow){
				$count = (int)$denominationRow['count'];
				$volume = (float)$denominationRow['volume'];
				$db->query(
					"INSERT INTO drawer_denos
					 (drawer_id, user_id, denomination, `count`, volume, date_created, created_by, trans_id, trans_status)
					 VALUES
					 (:drawer_id, :user_id, :denomination, :count, :volume, :date_created, :created_by, :trans_id, :trans_status)",
					[
						'drawer_id' => $drawerId,
						'user_id' => $drawerUserId,
						'denomination' => $denominationRow['denomination'],
						'count' => (int)$entry['sign'] * $count,
						'volume' => (int)$entry['sign'] * $volume,
						'date_created' => $now,
						'created_by' => $userId,
						'trans_id' => $serviceId,
						'trans_status' => $entry['status'],
					]
				);
				if($db->has_error){
					$databaseError = $db->error ?: 'cashdrawer denomination insert failed';
					$db->rollBack();
					error_log('[sims] Other-service cashdrawer denomination update failed: ' . $databaseError);
					set_value('errors', ['database' => 'The service request, commission, and cashdrawer could not be saved. Please try again.']);
					return;
				}
			}
		}

		if($hasDrawerBalances){
			$totalsRows = $db->query(
				"SELECT COALESCE(SUM(volume), 0) AS total_volume
				 FROM drawer_denos WHERE drawer_id = :drawer_id AND user_id = :user_id",
				['drawer_id' => $drawerId, 'user_id' => $drawerUserId]
			) ?: [];
			if($db->has_error){
				$databaseError = $db->error ?: 'cashdrawer totals query failed';
				$db->rollBack();
				error_log('[sims] Other-service cashdrawer balance calculation failed: ' . $databaseError);
				set_value('errors', ['database' => 'The service request and cashdrawer balance could not be saved. Please try again.']);
				return;
			}
			$currentClosing = (float)($totalsRows[0]->total_volume ?? 0);
			$balanceRows = $db->query(
				"SELECT * FROM drawer_balances
				 WHERE drawer_id = :drawer_id AND user_id = :user_id
				   AND channel_type = 'cash' AND channel_key = 'CASH_DRAWER'
				 LIMIT 1 FOR UPDATE",
				['drawer_id' => $drawerId, 'user_id' => $drawerUserId]
			) ?: [];
			if($db->has_error){
				$databaseError = $db->error ?: 'cashdrawer balance lookup failed';
				$db->rollBack();
				error_log('[sims] Other-service cashdrawer balance lookup failed: ' . $databaseError);
				set_value('errors', ['database' => 'The service request and cashdrawer balance could not be saved. Please try again.']);
				return;
			}
			if(empty($balanceRows)){
				$openingRows = $db->query('SELECT amount FROM cashdrawers WHERE id = :drawer_id LIMIT 1', ['drawer_id' => $drawerId]) ?: [];
				if($db->has_error){
					$databaseError = $db->error ?: 'cashdrawer opening balance lookup failed';
					$db->rollBack();
					error_log('[sims] Other-service cashdrawer opening balance lookup failed: ' . $databaseError);
					set_value('errors', ['database' => 'The service request and cashdrawer balance could not be saved. Please try again.']);
					return;
				}
				$openingBalance = (float)($openingRows[0]->amount ?? 0);
				$delta = $currentClosing - $openingBalance;
				$db->query(
					"INSERT INTO drawer_balances
					 (drawer_id, user_id, channel_type, channel_key, opening_balance, credit, debit, closing_balance, date_created, trans_id, trans_status)
					 VALUES
					 (:drawer_id, :user_id, 'cash', 'CASH_DRAWER', :opening, :credit, :debit, :closing, :date_created, :trans_id, 'Approved')",
					[
						'drawer_id' => $drawerId,
						'user_id' => $drawerUserId,
						'opening' => $openingBalance,
						'credit' => max($delta, 0),
						'debit' => max(-$delta, 0),
						'closing' => $currentClosing,
						'date_created' => $now,
						'trans_id' => $serviceId,
					]
				);
			}else{
				$balanceRow = $balanceRows[0];
				$openingBalance = (float)($balanceRow->opening_balance ?? 0);
				$delta = $currentClosing - $openingBalance;
				$db->query(
					"UPDATE drawer_balances
					 SET credit = :credit, debit = :debit, closing_balance = :closing,
					     trans_id = :trans_id, trans_status = 'Approved'
					 WHERE id = :id",
					[
						'credit' => max($delta, 0),
						'debit' => max(-$delta, 0),
						'closing' => $currentClosing,
						'trans_id' => $serviceId,
						'id' => $balanceRow->id,
					]
				);
			}
			if($db->has_error){
				$databaseError = $db->error ?: 'cashdrawer balance update failed';
				$db->rollBack();
				error_log('[sims] Other-service cashdrawer balance update failed: ' . $databaseError);
				set_value('errors', ['database' => 'The service request and cashdrawer balance could not be saved. Please try again.']);
				return;
			}
		}
	}
	$username = trim((string)($session->first_name ?? '') . ' ' . (string)($session->last_name ?? '')) ?: 'System';
	$activityLogged = sims_log_other_service_activity(
		$db,
		'added',
		$userId,
		$username,
		sprintf(
			'%s created Other Service Request #%d (%s) | Fee: GHS %s | Cash received: GHS %s | Change: GHS %s',
			$username,
			$serviceId,
			$serviceType,
			number_format((float)$fee, 2),
			number_format((float)$cashReceivedAmount, 2),
			number_format((float)$changeRequired, 2)
		),
		$now
	);
	if(!$activityLogged){
		$databaseError = $db->error ?: 'activity log insert failed';
		$db->rollBack();
		error_log('[sims] Other-service activity log insert failed: ' . $databaseError);
		set_value('errors', ['database' => 'The service request could not be saved to the activity log. Please try again.']);
		return;
	}
	if(!$db->commit()){
		$databaseError = $db->error ?: 'database commit failed';
		$db->rollBack();
		error_log('[sims] Other-service transaction commit failed: ' . $databaseError);
		set_value('errors', ['database' => 'Could not save this request. Please try again.']);
		return;
	}

	message_success('Other service request saved as Pending.');
	redirect("{$adminRoute}/{$pluginRoute}/other-services/view/" . $serviceId);
	return;
}

if($action === 'view'){
	$serviceId = filter_var(URL(4) ?? '', FILTER_VALIDATE_INT);
	if(!$serviceId || !user_can('edit_sim')){
		message_fail('You do not have permission to update this service request.');
		redirect("{$adminRoute}/{$pluginRoute}/other-services");
		return;
	}
	if(!csrf_verify($requestData)){
		set_value('errors', ['csrf' => 'Form expired. Refresh the page and try again.']);
		return;
	}

	$rows = $db->query('SELECT * FROM sims_other_services WHERE id = :id LIMIT 1', ['id' => (int)$serviceId]) ?: [];
	if($db->has_error){
		error_log('[sims] Other-service update lookup failed: ' . ($db->error ?: 'database query failed'));
		set_value('errors', ['database' => 'Unable to load this request. Please try again.']);
		return;
	}
	$serviceRow = $rows[0] ?? null;
	if(!$serviceRow){
		message_fail('Other service request not found.');
		redirect("{$adminRoute}/{$pluginRoute}/other-services");
		return;
	}
	if(strtolower((string)($serviceRow->status ?? '')) === 'complete'){
		message_fail('Completed requests cannot be changed.');
		redirect("{$adminRoute}/{$pluginRoute}/other-services/view/" . (int)$serviceId);
		return;
	}

	$status = (string)($requestData['status'] ?? '');
	$errors = [];
	if(!in_array($status, ['complete', 'not_complete'], true)){
		$errors['status'] = 'Choose Complete or Not Complete.';
	}

	$proofImage = (string)($serviceRow->proof_image ?? '');
	$uploadedProof = '';
	$file = $req->files('proof_image');
	if(is_array($file) && !empty($file['name'])){
		$tmpPath = (string)($file['tmp_name'] ?? '');
		$fileType = '';
		if($tmpPath !== '' && is_uploaded_file($tmpPath) && class_exists('finfo')){
			$finfo = new \finfo(FILEINFO_MIME_TYPE);
			$fileType = (string)$finfo->file($tmpPath);
		}
		$allowedImageTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif'];
		if(!in_array($fileType, $allowedImageTypes, true)){
			$errors['proof_image'] = 'Choose a valid image from the customer.';
		}else{
			$uploaded = $req->upload_files('proof_image');
			if(!empty($req->upload_errors) || !is_string($uploaded) || $uploaded === ''){
				$errors['proof_image'] = implode(' ', array_values((array)$req->upload_errors)) ?: 'The proof image could not be uploaded.';
			}else{
				$uploadedProof = $uploaded;
				$proofImage = $uploaded;
			}
		}
	}
	if($status === 'complete' && !sims_other_service_proof_available($proofImage)){
		$errors['proof_image'] = 'Upload proof of completion before marking this request Complete.';
	}

	if(!empty($errors)){
		if($uploadedProof !== ''){
			$absolutePath = realpath(ROOTPATH . $uploadedProof);
			$uploadsRoot = realpath(ROOTPATH . 'uploads');
			if($absolutePath && $uploadsRoot && str_starts_with($absolutePath, $uploadsRoot . DIRECTORY_SEPARATOR)){
				@unlink($absolutePath);
			}
		}
		set_value('errors', $errors);
		return;
	}

	$session = get_session();
	$serviceModel = new \Sims\Other_service;
	$username = trim((string)($session->first_name ?? '') . ' ' . (string)($session->last_name ?? '')) ?: 'System';
	if(!$serviceModel->recordOutcome((int)$serviceId, $status, $proofImage !== '' ? $proofImage : null, (int)($session->id ?? 0), $username)){
		if($uploadedProof !== ''){
			$absolutePath = realpath(ROOTPATH . $uploadedProof);
			$uploadsRoot = realpath(ROOTPATH . 'uploads');
			if($absolutePath && $uploadsRoot && str_starts_with($absolutePath, $uploadsRoot . DIRECTORY_SEPARATOR)){
				@unlink($absolutePath);
			}
		}
		set_value('errors', $serviceModel->errors ?: ['database' => 'Could not update this request. Please try again.']);
		return;
	}

	if($uploadedProof !== '' && !empty($serviceRow->proof_image)){
		$oldPath = (string)$serviceRow->proof_image;
		$absolutePath = realpath(ROOTPATH . $oldPath);
		$uploadsRoot = realpath(ROOTPATH . 'uploads');
		if($absolutePath && $uploadsRoot && str_starts_with($absolutePath, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($absolutePath)){
			@unlink($absolutePath);
		}
	}

	message_success($status === 'complete' ? 'Request marked Complete.' : 'Request marked Not Complete.');
	redirect("{$adminRoute}/{$pluginRoute}/other-services/view/" . (int)$serviceId);
	return;
}

message_fail('Invalid other-services action.');
redirect("{$adminRoute}/{$pluginRoute}/other-services");
