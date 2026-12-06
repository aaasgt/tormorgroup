<?php

if (!function_exists('tickets_ensure_recipient_schema')) {
	function tickets_ensure_recipient_schema(?\Core\Database $db = null): void
	{
		static $ensured = false;
		if ($ensured) {
			return;
		}

		$db = $db ?? new \Core\Database;
		$db->query(
			"CREATE TABLE IF NOT EXISTS ticket_recipients (
				ticket_id INT UNSIGNED NOT NULL,
				user_id INT UNSIGNED NOT NULL,
				date_created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY (ticket_id, user_id),
				KEY idx_ticket_recipients_user (user_id, ticket_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		if ($db->has_error) {
			throw new \RuntimeException('Unable to prepare ticket recipients.');
		}

		$db->query(
			"INSERT IGNORE INTO ticket_recipients (ticket_id, user_id)
			 SELECT id, CAST(assigned AS UNSIGNED)
			 FROM tickets
			 WHERE TRIM(COALESCE(assigned,'')) REGEXP '^[0-9]+$'"
		);
		if ($db->has_error) {
			throw new \RuntimeException('Unable to migrate existing ticket recipients.');
		}

		$ensured = true;
	}
}

if (!function_exists('tickets_user_is_ticket_recipient')) {
	function tickets_user_is_ticket_recipient(int $ticketId, int $userId, ?\Core\Database $db = null): bool
	{
		if ($ticketId <= 0 || $userId <= 0) {
			return false;
		}

		$db = $db ?? new \Core\Database;
		tickets_ensure_recipient_schema($db);
		$rows = $db->query(
			"SELECT 1 AS is_recipient
			 FROM ticket_recipients
			 WHERE ticket_id = :ticket_id AND user_id = :user_id
			 LIMIT 1",
			['ticket_id' => $ticketId, 'user_id' => $userId]
		);
		if ($db->has_error) {
			throw new \RuntimeException('Unable to verify ticket recipient access.');
		}
		return !empty($rows);
	}
}

if (!function_exists('tickets_recipient_summary_join')) {
	function tickets_recipient_summary_join(string $ticketAlias = 'm'): string
	{
		if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $ticketAlias)) {
			throw new \InvalidArgumentException('Invalid ticket table alias.');
		}

		return "LEFT JOIN (
			SELECT tr.ticket_id,
			       GROUP_CONCAT(tr.user_id ORDER BY tr.user_id SEPARATOR ',') AS assigned_user_ids,
			       GROUP_CONCAT(
			           TRIM(CONCAT_WS(' ', NULLIF(u.first_name,''), NULLIF(u.last_name,'')))
			           ORDER BY u.first_name, u.last_name SEPARATOR ', '
			       ) AS assigned_names
			FROM ticket_recipients tr
			LEFT JOIN users u ON u.id = tr.user_id
			GROUP BY tr.ticket_id
		) AS ticket_recipient_summary ON ticket_recipient_summary.ticket_id = {$ticketAlias}.id";
	}
}

if (!function_exists('tickets_sync_ticket_recipients')) {
	function tickets_sync_ticket_recipients(int $ticketId, array $userIds, ?\Core\Database $db = null): void
	{
		if ($ticketId <= 0) {
			throw new \InvalidArgumentException('A valid ticket is required.');
		}

		$db = $db ?? new \Core\Database;
		tickets_ensure_recipient_schema($db);
		$db->query("DELETE FROM ticket_recipients WHERE ticket_id = :ticket_id", ['ticket_id' => $ticketId]);
		if ($db->has_error) {
			throw new \RuntimeException('Unable to update ticket recipients.');
		}

		$userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn($id) => $id > 0)));
		foreach ($userIds as $userId) {
			$db->query(
				"INSERT INTO ticket_recipients (ticket_id, user_id) VALUES (:ticket_id, :user_id)",
				['ticket_id' => $ticketId, 'user_id' => $userId]
			);
			if ($db->has_error) {
				throw new \RuntimeException('Unable to update ticket recipients.');
			}
		}
	}
}
