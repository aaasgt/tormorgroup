<?php

if (!function_exists('tickets_ensure_feature_schema')) {
	function tickets_ensure_feature_schema(?\Core\Database $db = null): void
	{
		static $ensured = false;
		if ($ensured) {
			return;
		}

		$db = $db ?? new \Core\Database;
		$columns = $db->query("SHOW COLUMNS FROM tickets") ?: [];
		if ($db->has_error || !is_array($columns)) {
			throw new \RuntimeException('Unable to inspect ticket feature columns.');
		}
		$existing = [];
		foreach ($columns as $column) {
			if (is_object($column) && !empty($column->Field)) {
				$existing[strtolower((string)$column->Field)] = true;
			}
		}
		foreach ([
			'priority' => "ALTER TABLE tickets ADD COLUMN priority varchar(20) NOT NULL DEFAULT 'normal'",
			'due_date' => 'ALTER TABLE tickets ADD COLUMN due_date date DEFAULT NULL',
		] as $name => $sql) {
			if (empty($existing[$name])) {
				$db->query($sql);
				if ($db->has_error) {
					throw new \RuntimeException('Unable to prepare ticket priority and due-date fields.');
				}
			}
		}

		$responseColumns = $db->query("SHOW COLUMNS FROM ticket_responses") ?: [];
		if ($db->has_error || !is_array($responseColumns)) {
			throw new \RuntimeException('Unable to inspect ticket response columns.');
		}
		$hasIdempotencyKey = false;
		foreach ($responseColumns as $column) {
			if (is_object($column) && strtolower((string)($column->Field ?? '')) === 'idempotency_key') {
				$hasIdempotencyKey = true;
				break;
			}
		}
		if (!$hasIdempotencyKey) {
			$db->query('ALTER TABLE ticket_responses ADD COLUMN idempotency_key varchar(64) DEFAULT NULL');
			if ($db->has_error) {
				throw new \RuntimeException('Unable to prepare idempotent ticket responses.');
			}
		}
		$indexes = $db->query("SHOW INDEX FROM ticket_responses") ?: [];
		if ($db->has_error || !is_array($indexes)) {
			throw new \RuntimeException('Unable to inspect ticket response indexes.');
		}
		$hasIdempotencyIndex = false;
		foreach ($indexes as $index) {
			if (is_object($index) && (string)($index->Key_name ?? '') === 'uq_ticket_response_request') {
				$hasIdempotencyIndex = true;
				break;
			}
		}
		if (!$hasIdempotencyIndex) {
			$db->query('ALTER TABLE ticket_responses ADD UNIQUE KEY uq_ticket_response_request (ticket_id, created_by, idempotency_key)');
			if ($db->has_error) {
				throw new \RuntimeException('Unable to prepare ticket response retry protection.');
			}
		}

		$db->query(
			"CREATE TABLE IF NOT EXISTS ticket_activity (
				id int unsigned NOT NULL AUTO_INCREMENT,
				ticket_id int unsigned NOT NULL,
				actor_id int unsigned NOT NULL,
				action varchar(50) NOT NULL,
				details text DEFAULT NULL,
				date_created datetime NOT NULL,
				PRIMARY KEY (id),
				KEY idx_ticket_activity_ticket (ticket_id, id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		if ($db->has_error) {
			throw new \RuntimeException('Unable to prepare ticket activity history.');
		}

		$db->query(
			"CREATE TABLE IF NOT EXISTS ticket_notification_preferences (
				user_id int unsigned NOT NULL,
				notify_new_ticket tinyint(1) NOT NULL DEFAULT 1,
				notify_new_reply tinyint(1) NOT NULL DEFAULT 1,
				sound_enabled tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (user_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		if ($db->has_error) {
			throw new \RuntimeException('Unable to prepare ticket notification preferences.');
		}

		$ensured = true;
	}
}

if (!function_exists('tickets_record_activity')) {
	function tickets_record_activity(int $ticketId, int $actorId, string $action, string $details, ?\Core\Database $db = null): void
	{
		if ($ticketId <= 0 || $actorId <= 0 || trim($action) === '') {
			throw new \InvalidArgumentException('Ticket activity requires a ticket, actor, and action.');
		}
		$db = $db ?? new \Core\Database;
		tickets_ensure_feature_schema($db);
		$db->query(
			"INSERT INTO ticket_activity (ticket_id, actor_id, action, details, date_created)
			 VALUES (:ticket_id, :actor_id, :action, :details, :date_created)",
			[
				'ticket_id' => $ticketId,
				'actor_id' => $actorId,
				'action' => $action,
				'details' => $details,
				'date_created' => date('Y-m-d H:i:s'),
			]
		);
		if ($db->has_error) {
			throw new \RuntimeException('Unable to record ticket activity.');
		}
	}
}
