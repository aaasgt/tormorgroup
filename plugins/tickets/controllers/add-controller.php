<?php
	header('Content-Type: application/json; charset=utf-8');
	
	// Set timezone to Accra (Africa/Accra)
	date_default_timezone_set('Africa/Accra');

	$info = [];
	$info['success'] = false;
	$info['message'] = "";
	$info['errors'] = [];

	$postdata = $req->post();
	$filedata = $req->files();

	$files_ok = true;
	$ticketUploadErrors = [];
	if(!empty($filedata)){
		$postdata['image'] = $req->upload_files('image');
		if(!empty($req->upload_errors)){
			$files_ok = false;
			$ticketUploadErrors = $req->upload_errors;
		}
	}

	$ticket = new \Tickets\Ticket;
	$csrf = csrf_verify($postdata);
	$validTicket = $ticket->validate_insert($postdata);
	$session = get_session();
	$user_id = (int)($session->id ?? 0);
	if($user_id <= 0){
		$ticket->errors['subject'] = 'Your session has expired. Please sign in again.';
		$validTicket = false;
	}
	$eligibleUsers = function_exists('tickets_users_with_cashdrawer_today') ? tickets_users_with_cashdrawer_today($user_id) : [];
	$eligibleRecipientIds = array_map(function($user){
		return (int)($user->id ?? 0);
	}, $eligibleUsers);
	$rawRecipientIds = $postdata['assigned'] ?? [];
	$rawRecipientIds = is_array($rawRecipientIds) ? $rawRecipientIds : [$rawRecipientIds];
	$recipientIds = [];
	$invalidRecipient = false;
	foreach($rawRecipientIds as $rawRecipientId){
		if(!is_scalar($rawRecipientId) || !ctype_digit((string)$rawRecipientId) || (int)$rawRecipientId <= 0){
			$invalidRecipient = true;
			continue;
		}
		$recipientId = (int)$rawRecipientId;
		if(!in_array($recipientId, $eligibleRecipientIds, true)){
			$invalidRecipient = true;
			continue;
		}
		$recipientIds[] = $recipientId;
	}
	$recipientIds = array_values(array_unique($recipientIds));
	if(empty($recipientIds) || $invalidRecipient){
		$ticket->errors['assigned'] = 'Select one or more eligible users who have created a cashdrawer today.';
		$validTicket = false;
	}
	$postdata['assigned'] = (string)($recipientIds[0] ?? '');
	if($csrf && $files_ok && $validTicket)
	{
		if(user_can('add_tickets'))
		{
			$postdata['date_created'] = date("Y-m-d H:i:s");	
			$postdata['id'] = time();
			$postdata['priority'] = strtolower(trim((string)($postdata['priority'] ?? 'normal')));
			$postdata['due_date'] = trim((string)($postdata['due_date'] ?? '')) ?: null;

			$username = trim((string)($session->first_name ?? '') . ' ' . (string)($session->last_name ?? ''));
			$username = $username !== '' ? $username : 'User #' . $user_id;

			$postdata['user_id'] = $user_id;
			$postdata['created_by'] = $user_id;

           //dd($postdata); die;

			$db = new \Core\Database;
			try{
				if(!$db->beginTransaction()){
					throw new \RuntimeException('Unable to start ticket creation.');
				}
				$ticket->insert($postdata);
				if($ticket->has_error || $ticket->affected_rows < 1){
					throw new \RuntimeException('Unable to create the ticket.');
				}
				tickets_sync_ticket_recipients((int)$postdata['id'], $recipientIds, $db);
				tickets_record_activity((int)$postdata['id'], $user_id, 'created', 'Ticket created', $db);
				if(!$db->commit()){
					throw new \RuntimeException('Unable to save ticket recipients.');
				}
			}catch(\Throwable $e){
				if($db->inTransaction()){
					$db->rollBack();
				}
				error_log('[Tickets] Ticket creation failed: ' . $e->getMessage());
				$ticket->errors['assigned'] = 'Unable to create the ticket and notify its recipients. Please try again.';
			}

			if(empty($ticket->errors)){
				//log changes in the log table
				$action 							= 'added';
				$subject 							= $postdata['subject'];
				$status 							= $postdata['status'];
				$transaction 					= "new ticket with subject: :". $subject ." and status : ". $postdata['status'];
				$table 								= 'tickets';
				$recipientNames = [];
				foreach($eligibleRecipientIds as $eligibleRecipientId){
					if(in_array($eligibleRecipientId, $recipientIds, true)){
						foreach($eligibleUsers as $eligibleUser){
							if((int)($eligibleUser->id ?? 0) === $eligibleRecipientId){
								$recipientNames[] = trim((string)($eligibleUser->first_name ?? '') . ' ' . (string)($eligibleUser->last_name ?? ''));
								break;
							}
						}
					}
				}
				$description 					= "$username $action a $transaction to " . implode(', ', $recipientNames);
				$date_created 					= date("Y-m-d H:i:s");

				$log = new \Tickets\Log;
				$log_activity = $log->insert([
					'table_name'=>$table,
					'action'=>$action,
					'user_id'=>$user_id,
					'user_name'=>$username,
					'description'=>$description,
					'date_created'=>$date_created,
				]);

				$info['success'] = true;
				$info['message'] = "Record added successfully!";
			}

		}else{
        				
			$ticket->errors['subject'] = "You do not have permission to add tickets!";	}
			set_value('errors',$ticket->errors);		
		}

	if(!$csrf)
		$ticket->errors['subject'] = "Form expired!";
	if(!$files_ok && $ticketUploadErrors){
		$ticket->errors['image'] = implode(' ', array_map('strval', $ticketUploadErrors));
	}
	
	$info['errors'] = $ticket->errors;

	echo json_encode($info, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
	return;
	
