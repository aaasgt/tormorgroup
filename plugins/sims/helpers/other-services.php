<?php

if(!function_exists('sims_other_service_types')){
	function sims_other_service_types(): array
	{
		return [
			'Limit Expansion or Enhancement',
			'MoMo Registration',
			'MTN PIN change',
			'MTN PIN reset (Subscriber & Agent)',
			'MTN SIM swap',
			'MTN dormant activation (Subscriber & Agent)',
			'MTN statement',
		];
	}
}

if(!function_exists('sims_other_service_type_icon')){
	function sims_other_service_type_icon(string $serviceType): string
	{
		return match($serviceType){
			'Limit Expansion or Enhancement' => 'fa-up-right-and-down-left-from-center',
			'MoMo Registration', 'MTN MoMo Registration', 'Telecel MoMo Registration' => 'fa-user-plus',
			'MTN PIN change' => 'fa-key',
			'MTN PIN reset (Subscriber & Agent)' => 'fa-lock-open',
			'MTN SIM swap' => 'fa-right-left',
			'MTN dormant activation (Subscriber & Agent)' => 'fa-power-off',
			'MTN statement' => 'fa-file-lines',
			default => 'fa-mobile-screen-button',
		};
	}
}

if(!function_exists('sims_other_service_type_label')){
	function sims_other_service_type_label(string $serviceType): string
	{
		return in_array($serviceType, ['MTN MoMo Registration', 'Telecel MoMo Registration'], true)
			? 'MoMo Registration'
			: $serviceType;
	}
}

if(!function_exists('sims_log_other_service_activity')){
	function sims_log_other_service_activity(\Core\Database $db, string $action, int $userId, string $userName, string $description, string $dateCreated): bool
	{
		$db->query(
			'INSERT INTO logs (table_name, action, user_id, user_name, description, date_created)
			 VALUES (:table_name, :action, :user_id, :user_name, :description, :date_created)',
			[
				'table_name' => 'sims_other_services',
				'action' => $action,
				'user_id' => $userId,
				'user_name' => $userName,
				'description' => $description,
				'date_created' => $dateCreated,
			]
		);
		return !$db->has_error;
	}
}

if(!function_exists('sims_other_service_requires_account_amount')){
	function sims_other_service_requires_account_amount(string $serviceType): bool
	{
		return in_array($serviceType, [
			'MTN PIN reset (Subscriber & Agent)',
			'MTN dormant activation (Subscriber & Agent)',
		], true);
	}
}

if(!function_exists('sims_other_service_calculated_fee')){
	function sims_other_service_calculated_fee(string $serviceType, ?float $accountAmount, ?float $targetLimit): ?float
	{
		if(sims_other_service_requires_account_amount($serviceType)){
			if($accountAmount === null || $accountAmount < 0){
				return null;
			}
			return round($accountAmount <= 500 ? 50 : $accountAmount * 0.1, 2);
		}

		if($serviceType === 'Limit Expansion or Enhancement'){
			if($targetLimit === null || $targetLimit <= 0){
				return null;
			}
			if($targetLimit <= 10000) return 50.0;
			if($targetLimit <= 15000) return 70.0;
			return 100.0;
		}

		return null;
	}
}

if(!function_exists('sims_other_service_proof_available')){
	function sims_other_service_proof_available(string $path): bool
	{
		if(!str_starts_with($path, 'uploads/') || in_array('..', explode('/', $path), true)){
			return false;
		}
		$uploadsRoot = realpath(ROOTPATH . 'uploads');
		$absolutePath = realpath(ROOTPATH . $path);
		return $uploadsRoot !== false
			&& $absolutePath !== false
			&& str_starts_with($absolutePath, $uploadsRoot . DIRECTORY_SEPARATOR)
			&& is_file($absolutePath);
	}
}

if(!function_exists('sims_other_services_list_data')){
	function sims_other_services_list_data(\Core\Database $db, bool $canViewAll, int $userId, array $query): array
	{
		$filters = [];
		$params = [];
		if(!$canViewAll){
			$filters[] = 's.created_by = :scope_user_id';
			$params['scope_user_id'] = $userId;
		}

		$search = is_string($query['search'] ?? null) ? trim($query['search']) : '';
		if($search !== ''){
			$filters[] = '(s.customer_number LIKE :service_search_customer OR s.service_type LIKE :service_search_type OR creator.first_name LIKE :service_search_first OR creator.last_name LIKE :service_search_last)';
			foreach(['customer', 'type', 'first', 'last'] as $field){
				$params['service_search_' . $field] = '%' . $search . '%';
			}
		}

		$status = is_string($query['status'] ?? null) ? $query['status'] : '';
		if(in_array($status, ['pending', 'complete', 'not_complete'], true)){
			$filters[] = 's.status = :service_status';
			$params['service_status'] = $status;
		}else{
			$status = '';
		}

		$serviceType = is_string($query['service_type'] ?? null) ? $query['service_type'] : '';
		if(in_array($serviceType, sims_other_service_types(), true)){
			$filters[] = $serviceType === 'MoMo Registration'
				? "s.service_type IN ('MoMo Registration', 'MTN MoMo Registration', 'Telecel MoMo Registration')"
				: 's.service_type = :service_type';
			if($serviceType !== 'MoMo Registration'){
				$params['service_type'] = $serviceType;
			}
		}else{
			$serviceType = '';
		}

		$dateFrom = is_string($query['date_from'] ?? null) ? $query['date_from'] : '';
		if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) || !checkdate((int)substr($dateFrom, 5, 2), (int)substr($dateFrom, 8, 2), (int)substr($dateFrom, 0, 4))){
			$dateFrom = '';
		}else{
			$filters[] = 's.date_created >= :service_date_from';
			$params['service_date_from'] = $dateFrom . ' 00:00:00';
		}

		$dateTo = is_string($query['date_to'] ?? null) ? $query['date_to'] : '';
		if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) || !checkdate((int)substr($dateTo, 5, 2), (int)substr($dateTo, 8, 2), (int)substr($dateTo, 0, 4))){
			$dateTo = '';
		}else{
			$filters[] = 's.date_created < DATE_ADD(:service_date_to, INTERVAL 1 DAY)';
			$params['service_date_to'] = $dateTo;
		}

		$whereSql = $filters ? ' WHERE ' . implode(' AND ', $filters) : '';
		$pageSize = 25;
		$requestedPage = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);
		$page = max(1, $requestedPage === false ? 1 : $requestedPage);
		$metricsRows = $db->query(
			"SELECT COUNT(*) AS total_requests,
				COALESCE(SUM(s.service_fee), 0) AS total_fees,
				SUM(CASE WHEN s.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
				SUM(CASE WHEN s.status = 'complete' THEN 1 ELSE 0 END) AS complete_count
			 FROM sims_other_services s
			 LEFT JOIN users creator ON creator.id = s.created_by
			 {$whereSql}",
			$params
		) ?: [];
		if($db->has_error){
			return [];
		}
		$metrics = $metricsRows[0] ?? (object)['total_requests' => 0, 'total_fees' => 0, 'pending_count' => 0, 'complete_count' => 0];
		$totalRows = (int)($metrics->total_requests ?? 0);
		$totalPages = max(1, (int)ceil($totalRows / $pageSize));
		$page = min($page, $totalPages);
		$offset = ($page - 1) * $pageSize;
		$rows = $db->query(
			"SELECT s.id, s.customer_number, s.service_type, s.network, s.sim_type, s.service_fee, s.status, s.date_created,
				creator.first_name AS creator_first_name, creator.last_name AS creator_last_name
			 FROM sims_other_services s
			 LEFT JOIN users creator ON creator.id = s.created_by
			 {$whereSql}
			 ORDER BY s.id DESC LIMIT {$pageSize} OFFSET {$offset}",
			$params
		) ?: [];
		foreach($rows as $row){
			$row->service_type = sims_other_service_type_label((string)($row->service_type ?? ''));
		}

		return [
			'rows' => $rows,
			'metrics' => $metrics,
			'pagination' => [
				'page' => $page,
				'page_size' => $pageSize,
				'total_pages' => $totalPages,
				'total_rows' => $totalRows,
				'from' => $totalRows > 0 ? (($page - 1) * $pageSize + 1) : 0,
				'to' => min($page * $pageSize, $totalRows),
			],
			'filters' => [
				'search' => $search,
				'status' => $status,
				'service_type' => $serviceType,
				'date_from' => $dateFrom,
				'date_to' => $dateTo,
			],
		];
	}
}

if(!function_exists('sims_normalize_other_service_denominations')){
	function sims_normalize_other_service_denominations($raw, array $allowedCents): array
	{
		$invalid = ['denominations' => [], 'total_cents' => 0, 'error' => 'Enter valid GHS cash denominations.'];
		if(!is_string($raw)){
			return $invalid;
		}
		$rows = $raw !== '' ? json_decode($raw, true) : [];
		if(!is_array($rows) || ($raw !== '' && json_last_error() !== JSON_ERROR_NONE)){
			return $invalid;
		}

		$countsByValue = [];
		$totalCents = 0;
		foreach($rows as $row){
			if(!is_array($row)){
				$invalid['error'] = 'Choose valid GHS denominations and counts.';
				return $invalid;
			}
			$currency = strtoupper((string)($row['currency'] ?? 'GHS'));
			$denomination = $row['denomination'] ?? null;
			$count = filter_var($row['count'] ?? null, FILTER_VALIDATE_INT);
			$value = is_numeric($denomination) ? (float)$denomination : 0.0;
			$cents = is_finite($value) && abs(($value * 100) - round($value * 100)) < 0.00001
				? (int)round($value * 100)
				: 0;
			if($currency !== 'GHS' || !in_array($cents, $allowedCents, true) || $count === false || $count < 1 || $count > 100000){
				$invalid['error'] = 'Choose valid GHS denominations and counts.';
				return $invalid;
			}

			$key = (string)$cents;
			$countsByValue[$key] = ($countsByValue[$key] ?? 0) + $count;
			if($countsByValue[$key] > 100000){
				$invalid['error'] = 'Choose valid GHS denominations and counts.';
				return $invalid;
			}
			$totalCents += $cents * $count;
		}

		$denominations = [];
		foreach($countsByValue as $cents => $count){
			$denominations[] = [
				'currency' => 'GHS',
				'denomination' => (int)$cents / 100,
				'count' => $count,
				'volume' => round(((int)$cents * $count) / 100, 2),
			];
		}
		return ['denominations' => $denominations, 'total_cents' => $totalCents, 'error' => ''];
	}
}

if(!function_exists('sims_ensure_other_services_schema')){
	function sims_ensure_other_services_schema(): bool
	{
		static $ready = null;
		if($ready !== null) return $ready;

		try{
			$db = new \Core\Database;
			$db->query("
				CREATE TABLE IF NOT EXISTS sims_other_services (
					id INT UNSIGNED NOT NULL AUTO_INCREMENT,
					customer_number VARCHAR(32) NOT NULL,
					service_type VARCHAR(80) NOT NULL,
					network VARCHAR(20) DEFAULT NULL,
					sim_type VARCHAR(20) DEFAULT NULL,
					account_amount DECIMAL(12,2) DEFAULT NULL,
					current_limit DECIMAL(12,2) DEFAULT NULL,
					target_limit DECIMAL(12,2) DEFAULT NULL,
					service_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
					cash_received_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
					collected_denominations LONGTEXT DEFAULT NULL,
					change_required DECIMAL(12,2) NOT NULL DEFAULT 0.00,
					change_denominations LONGTEXT DEFAULT NULL,
					status VARCHAR(20) NOT NULL DEFAULT 'pending',
					proof_image VARCHAR(1024) DEFAULT NULL,
					created_by INT UNSIGNED DEFAULT NULL,
					updated_by INT UNSIGNED DEFAULT NULL,
					completed_at DATETIME DEFAULT NULL,
					date_created DATETIME NOT NULL,
					date_updated DATETIME DEFAULT NULL,
					PRIMARY KEY (id),
					KEY customer_number (customer_number),
					KEY service_type (service_type),
					KEY status (status),
					KEY created_by (created_by)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
			");
			if($db->has_error){
				throw new \RuntimeException($db->error ?: 'Unable to create the SIM other-services table.');
			}
			$requiredColumns = [
				'cash_received_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER service_fee',
				'collected_denominations' => 'LONGTEXT DEFAULT NULL AFTER cash_received_amount',
				'change_required' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER collected_denominations',
				'change_denominations' => 'LONGTEXT DEFAULT NULL AFTER change_required',
			];
			foreach($requiredColumns as $column => $definition){
				$existingColumn = $db->query(
					"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
					 WHERE TABLE_SCHEMA = :db AND TABLE_NAME = 'sims_other_services'
					   AND COLUMN_NAME = :column_name LIMIT 1",
					['db' => DB_NAME, 'column_name' => $column]
				);
				if($db->has_error){
					throw new \RuntimeException($db->error ?: 'Unable to check the SIM other-services schema.');
				}
				if(empty($existingColumn)){
					$db->query("ALTER TABLE sims_other_services ADD COLUMN {$column} {$definition}");
					if($db->has_error){
						throw new \RuntimeException($db->error ?: 'Unable to prepare cash and change tracking for SIM other-services.');
					}
				}
			}
			$ready = true;
		}catch(\Throwable $e){
			error_log('[sims] Other-services schema setup failed: ' . $e->getMessage());
			$ready = false;
		}

		return $ready;
	}
}
