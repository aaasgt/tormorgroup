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

	if($csrf && $files_ok && $ticket->validate_update($postdata))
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

			try {
				$db = new \Core\Database;
				if (!$db->beginTransaction()) {
					throw new \RuntimeException('Unable to start ticket update.');
				}
				$ticket->update($row->id, $postdata);
				if ($ticket->has_error) {
					throw new \RuntimeException('Unable to update ticket details.');
				}
				if (array_key_exists('assigned', $postdata) && (string)$postdata['assigned'] !== (string)($row->assigned ?? '')) {
					$recipientIds = (int)$postdata['assigned'] > 0 ? [(int)$postdata['assigned']] : [];
					tickets_sync_ticket_recipients((int)$row->id, $recipientIds, $db);
				}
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