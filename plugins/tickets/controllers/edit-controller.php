<?php

	$info = [];
	$info['success'] = false;
	$info['message'] = "";
	$info['errors'] = [];

if(!empty($row))
{
	$postdata = $req->post();
	$filedata = $req->files();
	$postdata['id'] = $row->id;

	$csrf = csrf_verify($postdata);

	$files_ok = true;
	if(!empty($filedata)){
		$postdata['image'] = $req->upload_files('image');
		if(!empty($req->upload_errors))
			$files_ok = false;
	}

	$postdata = $req->post();
	$ticket = new \Tickets\Ticket;
	$session = get_session();
	$userId = (int)($session->id ?? 0);
	$eligibleRecipientIds = array_map(
		static fn($user) => (int)($user->id ?? 0),
		tickets_users_with_cashdrawer_today($userId)
	);
	$currentRecipientIds = [];
	$recipientIds = [];
	$invalidRecipient = false;
	$recipientLookupFailed = false;
	try {
		$db = new \Core\Database;
		$currentRecipients = $db->query(
			"SELECT user_id FROM ticket_recipients WHERE ticket_id = :ticket_id",
			['ticket_id' => (int)$row->id]
		) ?: [];
		if ($db->has_error) {
			throw new \RuntimeException('Unable to verify current ticket recipients.');
		}
		$currentRecipientIds = array_map(
			static fn($recipient) => (int)($recipient->user_id ?? 0),
			$currentRecipients
		);
	} catch (\Throwable $e) {
		error_log('[Tickets] Unable to verify ticket recipients before update: ' . $e->getMessage());
		$recipientLookupFailed = true;
	}

	$rawRecipientIds = $postdata['assigned'] ?? [];
	$rawRecipientIds = is_array($rawRecipientIds) ? $rawRecipientIds : [$rawRecipientIds];
	foreach ($rawRecipientIds as $rawRecipientId) {
		if (is_string($rawRecipientId) && trim($rawRecipientId) === '') {
			continue;
		}
		if (!is_scalar($rawRecipientId) || !ctype_digit((string)$rawRecipientId) || (int)$rawRecipientId <= 0) {
			$invalidRecipient = true;
			continue;
		}
		$recipientId = (int)$rawRecipientId;
		if (!in_array($recipientId, $eligibleRecipientIds, true)
			&& !in_array($recipientId, $currentRecipientIds, true)) {
			$invalidRecipient = true;
			continue;
		}
		$recipientIds[] = $recipientId;
	}
	$recipientIds = array_values(array_unique($recipientIds));
	$currentPrimaryAssignee = (int)($row->assigned ?? 0);
	$primaryAssignee = in_array($currentPrimaryAssignee, $recipientIds, true)
		? $currentPrimaryAssignee
		: (int)($recipientIds[0] ?? 0);
	$postdata['assigned'] = (string)$primaryAssignee;
	$ticket->validate_update($postdata);
	if ($recipientLookupFailed) {
		$ticket->errors['assigned'] = 'Unable to verify current assignees. Please try again.';
	} elseif ($invalidRecipient) {
		$ticket->errors['assigned'] = 'Select eligible users or keep current ticket assignees.';
	}

	if($csrf && $files_ok && empty($ticket->errors))
	{
		if(user_can('edit_tickets'))
		{
			$content = new \Tickets\Content;

			$postdata['date_updated'] = date("Y-m-d H:i:s");
			unset($postdata['id']);

			$session = get_session();

			if(!empty($session->id)){
				$username = $session->first_name . ' '. $session->last_name;
				$user_id = $session->id;
			}else{
				$username = $row->first_name . ' '. $row->last_name;
				$user_id = $row->id;
			}

			$postdata['updated_by'] = $user_id;
			$postdata['priority'] = strtolower(trim((string)($postdata['priority'] ?? 'normal')));
			$postdata['due_date'] = trim((string)($postdata['due_date'] ?? '')) ?: null;

			try {
				$db = new \Core\Database;
				if (!$db->beginTransaction()) {
					throw new \RuntimeException('Unable to start ticket update.');
				}
				$ticket->update($row->id, $postdata);
				if ($ticket->has_error) {
					throw new \RuntimeException('Unable to update ticket details.');
				}
				tickets_sync_ticket_recipients((int)$row->id, $recipientIds, $db);
				$activityDetails = [];
				if ((string)($row->status ?? '') !== (string)($postdata['status'] ?? '')) {
					$activityDetails[] = 'Status changed to ' . (string)$postdata['status'];
				}
				if (strtolower((string)($row->priority ?? 'normal')) !== (string)$postdata['priority']) {
					$activityDetails[] = 'Priority changed to ' . ucfirst((string)$postdata['priority']);
				}
				if ((string)($row->due_date ?? '') !== (string)($postdata['due_date'] ?? '')) {
					$activityDetails[] = !empty($postdata['due_date'])
						? 'Due date set to ' . (string)$postdata['due_date']
						: 'Due date cleared';
				}
				if ((string)($row->subject ?? '') !== (string)($postdata['subject'] ?? '')) {
					$activityDetails[] = 'Subject updated';
				}
				if ((string)($row->description ?? '') !== (string)($postdata['description'] ?? '')) {
					$activityDetails[] = 'Description updated';
				}
				$previousRecipientIds = $currentRecipientIds;
				sort($previousRecipientIds);
				$updatedRecipientIds = $recipientIds;
				sort($updatedRecipientIds);
				if ($previousRecipientIds !== $updatedRecipientIds) {
					$activityDetails[] = 'Assignees updated';
				}
				if (empty($activityDetails)) {
					$activityDetails[] = 'Ticket details saved';
				}
				tickets_record_activity(
					(int)$row->id,
					(int)$user_id,
					'updated',
					implode('; ', $activityDetails),
					$db
				);
				if (!$db->commit()) {
					throw new \RuntimeException('Unable to save ticket recipients.');
				}
			} catch (\Throwable $e) {
				if (isset($db) && $db->inTransaction()) {
					$db->rollBack();
				}
				error_log('[Tickets] Ticket update failed: ' . $e->getMessage());
				$ticket->errors['assigned'] = 'Unable to update the ticket. Please try again.';
			}

			if (empty($ticket->errors)) {
				$action = 'updated';
				$subject = $postdata['subject'];
				$transaction = " ticket #: $row->id with subject: " . $subject . " and status: " . $postdata['status'];
				$table = 'tickets';
				$description = "$username $action a $transaction to $table";
				$date_created = date("Y-m-d H:i:s");

				$log = new \Tickets\Log;
				$log->insert([
					'table_name' => $table,
					'action' => $action,
					'user_id' => $user_id,
					'user_name' => $username,
					'description' => $description,
					'date_created' => $date_created,
				]);

				$info['success'] = true;
				$info['message'] = "Ticket updated successfully!";
			}
		}
	}

	if(!$csrf)
		$ticket->errors['description'] = "Form expired!";

	 $info['errors'] = array_merge($ticket->errors,$req->upload_errors);
}else{

	$info['message'] = "Record not found";
}

echo json_encode($info);
die;