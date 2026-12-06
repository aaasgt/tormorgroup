<?php

if (!function_exists('operations_account_cashdrawer_pdf_is_restricted')) {
	function operations_account_cashdrawer_pdf_is_restricted(): bool
	{
		$session = get_session();
		$roles = $session->roles ?? [];
		if (!is_array($roles)) {
			$roles = [$roles];
		}
		$roles = array_map(static function ($role): string {
			return strtolower(trim((string)$role));
		}, $roles);

		$isManager = user_can('is_admin')
			|| user_can('is_manager')
			|| user_can('is_general_manager')
			|| user_can('is_operations_manager')
			|| in_array('admin', $roles, true)
			|| in_array('administrator', $roles, true)
			|| in_array('is_administrator', $roles, true);
		foreach ($roles as $role) {
			if ($role === 'gm' || strpos($role, 'manager') !== false) {
				$isManager = true;
				break;
			}
		}

		return !$isManager && (user_can('add_cashpickup') || in_array('agent', $roles, true));
	}
}
