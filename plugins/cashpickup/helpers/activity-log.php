<?php

namespace CashpickupActivity;

defined('ROOT') or die("Direct script access denied");

function user_display_name(int $userId): string
{
	if ($userId <= 0) {
		return 'System';
	}

	static $nameCache = [];
	if (array_key_exists($userId, $nameCache)) {
		return $nameCache[$userId];
	}

	$db = new \Core\Database;
	$rows = $db->query(
		"SELECT first_name, last_name FROM users WHERE id = :id LIMIT 1",
		['id' => $userId]
	) ?: [];
	if ($db->has_error) {
		error_log('[cashpickup] Unable to resolve activity user #' . $userId . ': ' . (string)($db->error ?? 'unknown database error'));
	}

	$userName = trim((string)($rows[0]->first_name ?? '') . ' ' . (string)($rows[0]->last_name ?? ''));
	if ($userName === '') {
		$session = get_session();
		if ((int)($session->id ?? 0) === $userId) {
			$userName = trim((string)($session->first_name ?? '') . ' ' . (string)($session->last_name ?? ''));
		}
	}

	$nameCache[$userId] = $userName !== '' ? $userName : 'User #' . $userId;
	return $nameCache[$userId];
}

function record(string $action, int $userId, string $description, string $tableName = 'cashpickups'): bool
{
	$userName = user_display_name($userId);

	$db = new \Core\Database;
	$db->query(
		"INSERT INTO logs (table_name, action, user_id, user_name, description, date_created)
		 VALUES (:table_name, :action, :user_id, :user_name, :description, :date_created)",
		[
			'table_name' => $tableName,
			'action' => $action,
			'user_id' => $userId > 0 ? $userId : null,
			'user_name' => $userName,
			'description' => $description,
			'date_created' => date('Y-m-d H:i:s'),
		]
	);

	if ($db->has_error || $db->affected_rows !== 1) {
		error_log('[cashpickup] Activity log insert failed: ' . (string)($db->error ?? 'unknown database error'));
		return false;
	}
	return true;
}
