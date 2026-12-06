<?php

set_value([

	'admin_route'	=>'admin',
	'plugin_route'	=>'tickets',
	'tables'		=>[
		'tickets_table' 				=> 'tickets',
	],

	'optional_tables'		=>[
	],
	

]);

/** check if all tables exist **/
$db = new \Core\Database;
$tables = get_value()['tables'];

if(!$db->table_exists($tables)){
	dd("Missing database tables in ".plugin_id() ." plugin: ". implode(",", $db->missing_tables));
	die;
}

require_once plugin_path('helpers/recipients.php');
require_once plugin_path('helpers/features.php');
tickets_ensure_recipient_schema($db);
tickets_ensure_feature_schema($db);

/** set ticket permissions for this plugin **/
add_filter('permissions',function($permissions){

	$permissions[] = 'view_tickets';
	$permissions[] = 'view_tickets_details';
	$permissions[] = 'add_tickets';
	$permissions[] = 'edit_tickets';
	$permissions[] = 'delete_tickets';

	return $permissions;
});

if(!function_exists('tickets_online_user_ids')){
	function tickets_online_user_ids(): array
	{
		$ids = [];
		$rows = get_online_users() ?: [];
		if(!is_array($rows)) {
			return [];
		}
		foreach($rows as $row){
			$id = (int)($row->user_id ?? 0);
			if($id > 0) {
				$ids[$id] = true;
			}
		}
		return array_keys($ids);
	}
}

if(!function_exists('tickets_users_with_cashdrawer_today')){
	function tickets_users_with_cashdrawer_today(int $excludeUserId = 0): array
	{
		try{
			$db = new \Core\Database;
			if(!$db->table_exists(['users', 'cashdrawers'])){
				return [];
			}
			$today = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Accra')))->format('Y-m-d');
			$params = ['today' => $today];
			$excludeSql = '';
			if($excludeUserId > 0){
				$excludeSql = ' AND u.id <> :exclude_user_id';
				$params['exclude_user_id'] = $excludeUserId;
			}
			$query = "
				SELECT DISTINCT u.*
				FROM users AS u
				INNER JOIN cashdrawers AS c ON c.user_id = u.id AND DATE(c.date_created) = :today
				WHERE u.deleted = 0 {$excludeSql}
				ORDER BY u.first_name ASC, u.last_name ASC, u.id ASC
			";
			$rows = $db->query($query, $params) ?: [];
			return is_array($rows) ? $rows : [];
		}catch(\Throwable $e){
			return [];
		}
	}
}

if(!function_exists('tickets_online_users')){
	function tickets_online_users(): array
	{
		$ids = tickets_online_user_ids();
		if(empty($ids)){
			return [];
		}
		try{
			$db = new \Core\Database;
			if(!$db->table_exists(['users'])){
				return [];
			}
			$in = implode(',', array_map('intval', $ids));
			$rows = $db->query("SELECT * FROM users WHERE deleted = 0 AND id IN ($in) ORDER BY first_name ASC, last_name ASC") ?: [];
			return is_array($rows) ? $rows : [];
		}catch(\Throwable $e){
			return [];
		}
	}
}

if(!function_exists('tickets_user_is_online')){
	function tickets_user_is_online(int $userId, array $onlineIds = []): bool
	{
		$userId = (int)$userId;
		if($userId <= 0){
			return false;
		}
		if(empty($onlineIds)){
			$onlineIds = tickets_online_user_ids();
		}
		return in_array($userId, array_map('intval', $onlineIds), true);
	}
}

if(!function_exists('tickets_online_indicator_html')){
	function tickets_online_indicator_html(int $userId, array $onlineIds = []): string
	{
		$isOnline = tickets_user_is_online($userId, $onlineIds);
		if(!$isOnline){
			return '';
		}

		return '<span class="d-inline-block rounded-circle bg-success ms-1 align-middle" title="Online" aria-label="Online" style="width:10px;height:10px;"></span>';
	}
}

if(!function_exists('tickets_online_users_strip_html')){
	function tickets_online_users_strip_html(array $onlineUsers): string
	{
		if(empty($onlineUsers)){
			return '<div class="small ticket-online-dots" data-ticket-online-users-strip="1"><strong>Online now:</strong> No users detected online.</div>';
		}
		$html = '<div class="p-0 m-0 ticket-online-dots d-flex flex-wrap gap-2" data-ticket-online-users-strip="1"><div class="fw-semibold mb-2">Online now</div><div class=" d-flex flex-wrap gap-2 text-muted">';
		foreach($onlineUsers as $user){
			$name = trim((string)($user->first_name ?? '') . ' ' . (string)($user->last_name ?? ''));
			$title = $name !== '' ? $name : ('User #' . (int)($user->id ?? 0));
			$html .= '<span class="d-inline-flex align-items-center gap-1 px-2 py-0 rounded-pill border" title="' . esc($title) . '" aria-label="' . esc($title) . ' online">';
			$html .= '<span class="d-inline-block rounded-circle bg-success" style="width:10px;height:10px;"></span>';
			$html .= '<span class="fw-semibold">' . esc($title) . '</span>';
			$html .= '</span>';
		}
		$html .= '</div></div>';
		return $html;
	}
}

if(!function_exists('tickets_user_can_view_all')){
	function tickets_user_can_view_all(): bool
	{
		return user_can('is_admin');
	}
}

if(!function_exists('tickets_unread_response_count')){
	function tickets_unread_response_count(int $userId): int
	{
		if($userId <= 0){
			return 0;
		}
		try{
			$db = new \Core\Database;
			if(!$db->table_exists(['tickets', 'ticket_responses'])){
				return 0;
			}
			$rows = $db->query(
				"SELECT COUNT(r.id) AS cnt
				 FROM ticket_responses AS r
				 INNER JOIN tickets AS t ON t.id = r.ticket_id
				 WHERE r.seen = 0
				 AND r.created_by != :uid
				 AND (t.created_by = :uid OR t.assigned = :uid
					OR EXISTS (
						SELECT 1 FROM ticket_recipients tr
						WHERE tr.ticket_id = t.id AND tr.user_id = :uid
					))",
				['uid' => $userId]
			) ?: [];
			$unreadResponses = (int)($rows[0]->cnt ?? 0);

			$rows = $db->query(
				"SELECT COUNT(t.id) AS cnt
				 FROM tickets AS t
				 WHERE (t.assigned = :uid OR EXISTS (
					SELECT 1 FROM ticket_recipients tr
					WHERE tr.ticket_id = t.id AND tr.user_id = :uid
				 ))
				 AND t.created_by != :uid
				 AND LOWER(COALESCE(t.status,'')) != 'closed'
				 AND NOT EXISTS (
					SELECT 1
					FROM ticket_responses AS r_any
					WHERE r_any.ticket_id = t.id
				 )",
				['uid' => $userId]
			) ?: [];
			$newAssignedTickets = (int)($rows[0]->cnt ?? 0);

			return $unreadResponses + $newAssignedTickets;
		}catch(\Throwable $e){
			return 0;
		}
	}
}

if(!function_exists('tickets_notification_script')){
	function tickets_notification_script(int $userId, string $adminRoute, string $pluginRoute): string
	{
		if($userId <= 0){
			return '';
		}
		ob_start();
		?>
		<script>
		(function(){
			const userId = <?=json_encode($userId)?>;
			const notifyUrl = <?=json_encode(ROOT . '/' . $adminRoute . '/' . $pluginRoute . '/notifications')?>;
			const onlineUrl = <?=json_encode(ROOT . '/' . $adminRoute . '/' . $pluginRoute . '/online-users')?>;
			const preferencesUrl = <?=json_encode(ROOT . '/' . $adminRoute . '/' . $pluginRoute . '/notification-preferences')?>;
			const storageKey = 'tickets.notify.last.' + userId;
			let notificationPreferences = {notify_new_ticket: 1, notify_new_reply: 1, sound_enabled: 1};
			let initialized = false;
			let last = {ticket_id: 0, response_id: 0};
			try {
				const saved = JSON.parse(localStorage.getItem(storageKey) || '{}');
				last.ticket_id = parseInt(saved.ticket_id || 0, 10) || 0;
				last.response_id = parseInt(saved.response_id || 0, 10) || 0;
			} catch(e) {}

			function beep(){
				if(window.tormorPlayAttentionSound){
					window.tormorPlayAttentionSound('tickets-live-' + Date.now());
					return;
				}
				try{
					const AudioCtx = window.AudioContext || window.webkitAudioContext;
					if(!AudioCtx) return;
					const ctx = new AudioCtx();
					const osc = ctx.createOscillator();
					const gain = ctx.createGain();
					osc.type = 'sine';
					osc.frequency.value = 880;
					gain.gain.setValueAtTime(0.001, ctx.currentTime);
					gain.gain.exponentialRampToValueAtTime(0.18, ctx.currentTime + 0.02);
					gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.28);
					osc.connect(gain);
					gain.connect(ctx.destination);
					osc.start();
					osc.stop(ctx.currentTime + 0.3);
				}catch(e){}
			}
			window.ticketsPlayNotificationBeep = function(kind){
				if(Number(notificationPreferences.sound_enabled) !== 1) return;
				if(kind === 'reply' && Number(notificationPreferences.notify_new_reply) !== 1) return;
				if(kind === 'ticket' && Number(notificationPreferences.notify_new_ticket) !== 1) return;
				beep();
			};
			function applyNotificationPreferences(){
				document.querySelectorAll('[data-ticket-notification-setting]').forEach(function(input){
					const key = input.getAttribute('data-ticket-notification-setting');
					if (Object.prototype.hasOwnProperty.call(notificationPreferences, key)) {
						input.checked = Number(notificationPreferences[key]) === 1;
					}
				});
			}
			window.__ticketsLoadNotificationPreferences = async function(){
				try{
					const res = await fetch(preferencesUrl, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
					const obj = await res.json();
					if(!res.ok || !obj || !obj.success || !obj.data) throw new Error((obj && obj.message) || 'Unable to load preferences.');
					notificationPreferences = obj.data;
					applyNotificationPreferences();
				}catch(error){
					console.error('Unable to load ticket notification preferences:', error);
				}
			};
			document.addEventListener('change', async function(event){
				if(!event.target.matches('[data-ticket-notification-setting]')) return;
				const settings = {};
				document.querySelectorAll('[data-ticket-notification-setting]').forEach(function(input){
					settings[input.getAttribute('data-ticket-notification-setting')] = input.checked ? '1' : '0';
				});
				const token = document.querySelector('.tickets-notification-settings input[name="csrf"]');
				if(token) settings.csrf = token.value;
				const feedback = document.querySelector('[data-ticket-notification-feedback]');
				if(feedback) feedback.textContent = 'Saving preferences…';
				try{
					const res = await fetch(preferencesUrl, {
						method: 'POST',
						headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
						body: new URLSearchParams(settings)
					});
					const obj = await res.json();
					if(!res.ok || !obj || !obj.success) throw new Error((obj && obj.message) || 'Unable to save preferences.');
					notificationPreferences = obj.data;
					if(feedback) feedback.textContent = 'Preferences saved.';
				}catch(error){
					console.error('Unable to save ticket notification preferences:', error);
					if(feedback) feedback.textContent = error.message || 'Unable to save preferences. Try again.';
				}
			});
			window.ticketsMarkNotificationSeen = function(ticketId, responseId){
				const tid = parseInt(ticketId || 0, 10) || 0;
				const rid = parseInt(responseId || 0, 10) || 0;
				if(tid > last.ticket_id) last.ticket_id = tid;
				if(rid > last.response_id) last.response_id = rid;
				try{ localStorage.setItem(storageKey, JSON.stringify(last)); }catch(e){}
			};
			function updateTicketsBadge(count){
				const n = parseInt(count || 0, 10) || 0;
				let badges = document.querySelectorAll('[data-notification-badge="view_tickets"]');
				if(!badges.length){
					const nav = document.querySelector('#navItem_Tickets a.nav-link');
					if(nav){
						const badge = document.createElement('span');
						badge.className = 'badge fw-bolder rounded-pill';
						badge.setAttribute('data-notification-badge', 'view_tickets');
						badge.setAttribute('data-notification-urgency', 'serious');
							nav.appendChild(badge);
							if(window && window.tormorApplyPillStyle){
								try{ window.tormorApplyPillStyle(badge); }catch(e){}
							}
							badges = [badge];
					}
				}
				badges.forEach(function(badge){
					if(n > 0){
						badge.textContent = String(n);
						badge.classList.remove('d-none');
					}else{
						badge.textContent = '';
						badge.classList.add('d-none');
					}
				});
			}
			async function refreshTicketNotifications(){
				try{
					const url = notifyUrl + '?ticket_after=' + encodeURIComponent(last.ticket_id) + '&response_after=' + encodeURIComponent(last.response_id);
					const res = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
					const obj = await res.json();
					if(!obj || !obj.success || !obj.data) return;
					const data = obj.data || {};
					updateTicketsBadge(data.unread_total || 0);
					const latestTicket = parseInt(data.latest_ticket_id || 0, 10) || 0;
					const latestResponse = parseInt(data.latest_response_id || 0, 10) || 0;
					const shouldNotifyTicket = latestTicket > last.ticket_id && Number(data.new_tickets || 0) > 0 && Number(notificationPreferences.notify_new_ticket) === 1;
					const shouldNotifyReply = latestResponse > last.response_id && Number(data.new_responses || 0) > 0 && Number(notificationPreferences.notify_new_reply) === 1;
					if(initialized && Number(notificationPreferences.sound_enabled) === 1 && (shouldNotifyTicket || shouldNotifyReply)){
						beep();
					}
					if(latestTicket > last.ticket_id) last.ticket_id = latestTicket;
					if(latestResponse > last.response_id) last.response_id = latestResponse;
					try{ localStorage.setItem(storageKey, JSON.stringify(last)); }catch(e){}
					initialized = true;
				}catch(e){}
			}
			async function refreshOnlineUsers(){
				try{
					const strips = document.querySelectorAll('[data-ticket-online-users-strip="1"]');
					if(!strips.length) return;
					const res = await fetch(onlineUrl, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
					const obj = await res.json();
					if(!obj || !obj.success || !obj.html) return;
					strips.forEach(function(strip){
						const tmp = document.createElement('div');
						tmp.innerHTML = obj.html;
						const next = tmp.firstElementChild;
						if(next) strip.replaceWith(next);
					});
				}catch(e){}
			}
			window.__ticketsLoadNotificationPreferences();
			refreshTicketNotifications();
			refreshOnlineUsers();
			setInterval(refreshTicketNotifications, 3000);
			setInterval(refreshOnlineUsers, 5000);
		})();
		</script>
		<?php
		return ob_get_clean();
	}
}


/** add to amin links **/
add_filter('basic-admin_before_admin_links', function($links) {

    $vars = get_value();
    $ticket = new \Tickets\Ticket;        
    $session = get_session();
    $user_id = $session->id;        

    $countBadge = '';
	try{
		$total_unseen = tickets_unread_response_count((int)$user_id);
		$countBadge = $total_unseen > 0 ? (string)$total_unseen : '';
	}catch(\Throwable $e){}

    $obj = (object)[];
    $obj->title = 'Tickets';
    $obj->id = 'view_tickets';
    $obj->link = ROOT . '/' . $vars['admin_route'] . '/' . $vars['plugin_route'];
    $obj->icon = 'fas fa-ticket-alt';
    $obj->parent = 0;
    $obj->count = $countBadge;

    $links[] = $obj;
    return $links;
});



/** run this after a form submit **/
add_action('controller',function(){

	$req = new \Core\Request;
	$vars = get_value();
	
	$admin_route = $vars['admin_route'];
	$plugin_route = $vars['plugin_route'];

	if(URL(1) == $vars['plugin_route'] && URL(2) == 'online-users')
	{
		$session = get_session();
		$user_id = (int)($session->id ?? 0);

		header('Content-Type: application/json');
		if(!$user_id){
			echo json_encode(['success'=>false,'html'=>'']);
			exit;
		}

		echo json_encode([
			'success' => true,
			'html' => tickets_online_users_strip_html(tickets_online_users()),
		]);
		exit;
	}

	if (URL(1) == $vars['plugin_route'] && URL(2) == 'notification-preferences') {
		$session = get_session();
		$userId = (int)($session->id ?? 0);
		header('Content-Type: application/json; charset=utf-8');
		if ($userId <= 0) {
			http_response_code(401);
			echo json_encode(['success' => false, 'message' => 'Please sign in again.']);
			exit;
		}
		$db = new \Core\Database;
		$preferences = [
			'notify_new_ticket' => 1,
			'notify_new_reply' => 1,
			'sound_enabled' => 1,
		];
		if ($req->posted()) {
			$postdata = $req->post();
			if (!csrf_verify($postdata)) {
				http_response_code(403);
				echo json_encode(['success' => false, 'message' => 'Your session expired. Reload the page and try again.']);
				exit;
			}
			foreach (array_keys($preferences) as $key) {
				$value = $postdata[$key] ?? null;
				if (!in_array((string)$value, ['0', '1'], true)) {
					http_response_code(422);
					echo json_encode(['success' => false, 'message' => 'Invalid notification preference.']);
					exit;
				}
				$preferences[$key] = (int)$value;
			}
			$db->query(
				"INSERT INTO ticket_notification_preferences (user_id, notify_new_ticket, notify_new_reply, sound_enabled)
				 VALUES (:user_id, :notify_new_ticket, :notify_new_reply, :sound_enabled)
				 ON DUPLICATE KEY UPDATE
				 notify_new_ticket = VALUES(notify_new_ticket),
				 notify_new_reply = VALUES(notify_new_reply),
				 sound_enabled = VALUES(sound_enabled)",
				['user_id' => $userId] + $preferences
			);
			if ($db->has_error) {
				http_response_code(500);
				echo json_encode(['success' => false, 'message' => 'Unable to save notification preferences.']);
				exit;
			}
		} else {
			$rows = $db->query(
				"SELECT notify_new_ticket, notify_new_reply, sound_enabled
				 FROM ticket_notification_preferences WHERE user_id = :user_id LIMIT 1",
				['user_id' => $userId]
			) ?: [];
			if ($db->has_error) {
				http_response_code(500);
				echo json_encode(['success' => false, 'message' => 'Unable to load notification preferences.']);
				exit;
			}
			if (!empty($rows[0])) {
				foreach (array_keys($preferences) as $key) {
					$preferences[$key] = (int)($rows[0]->$key ?? 1);
				}
			}
		}
		echo json_encode(['success' => true, 'data' => $preferences]);
		exit;
	}

	if(URL(1) == $vars['plugin_route'] && URL(2) == 'detail')
	{
		$session = get_session();
		$user_id = (int)($session->id ?? 0);
		$ticketId = (int)(URL(3) ?? 0);

		header('Content-Type: application/json');
		if(!$user_id || !$ticketId){
			echo json_encode(['success'=>false,'message'=>'Ticket not found.','data'=>[]]);
			exit;
		}

		$db = new \Core\Database;
		$ticketRows = $db->query(
			"SELECT
				m.*,
				u.first_name AS user_first_name,
				u.last_name AS user_last_name,
				u.image AS user_image,
				u_assigned.first_name AS assigned_first_name,
				u_assigned.last_name AS assigned_last_name,
				u_assigned.image AS assigned_image,
				ticket_recipient_summary.assigned_user_ids,
				ticket_recipient_summary.assigned_names,
				(SELECT MAX(activity_responses.date_created)
				 FROM ticket_responses AS activity_responses
				 WHERE activity_responses.ticket_id = m.id) AS last_response_date
			 FROM tickets AS m
			 LEFT JOIN users AS u ON m.created_by = u.id
			 LEFT JOIN users AS u_assigned ON m.assigned = u_assigned.id
			 " . tickets_recipient_summary_join('m') . "
			 WHERE m.id = :id
			 LIMIT 1",
			['id'=>$ticketId]
		) ?: [];
		$row = $ticketRows[0] ?? null;
		$createdBy = (int)($row->created_by ?? 0);
		$assignedTo = (int)($row->assigned ?? 0);
		$isRecipient = !empty($row) && tickets_user_is_ticket_recipient($ticketId, $user_id, $db);
		if(empty($row) || (!tickets_user_can_view_all() && $createdBy !== $user_id && $assignedTo !== $user_id && !$isRecipient)){
			echo json_encode(['success'=>false,'message'=>'Ticket not found or access denied.','data'=>[]]);
			exit;
		}

		$responseRows = $db->query(
			"SELECT r.*, u.first_name, u.last_name, u.image AS u_image
			 FROM ticket_responses AS r
			 LEFT JOIN users AS u ON r.created_by = u.id
			 WHERE r.ticket_id = :tid
			 ORDER BY r.id ASC",
			['tid'=>$ticketId]
		) ?: [];

		try{
			$db->query(
				"UPDATE ticket_responses SET seen = 1 WHERE ticket_id = :tid AND created_by != :uid AND seen = 0",
				['tid'=>$ticketId,'uid'=>$user_id]
			);
		}catch(\Throwable $e){}

		$responses = [];
		$activityDates = array_filter([
			(string)($row->date_created ?? ''),
			(string)($row->date_updated ?? ''),
			...array_map(static fn($response) => (string)($response->date_created ?? ''), $responseRows),
		], static fn($date) => $date !== '' && strtotime($date) !== false);
		$lastActivity = !empty($activityDates) ? max($activityDates) : '';
		foreach($responseRows as $r){
			if(!is_object($r)) continue;
			$fullname = trim((string)(($r->first_name ?? '').' '.($r->last_name ?? '')));
			$responses[] = [
				'id' => (int)($r->id ?? 0),
				'ticket_id' => (int)($r->ticket_id ?? 0),
				'response' => (string)($r->response ?? ''),
				'image' => !empty($r->image) ? get_image($r->image) : null,
				'sender_id' => (int)($r->sender_id ?? $r->created_by ?? 0),
				'sender_name' => $fullname,
				'user_image' => get_image($r->u_image ?? null),
				'date_created' => !empty($r->date_created) ? get_date_time($r->date_created) : '',
				'seen' => (int)($r->seen ?? 0),
			];
		}
		$activityRows = $db->query(
			"SELECT a.action, a.details, a.date_created, u.first_name, u.last_name
			 FROM ticket_activity a
			 LEFT JOIN users u ON u.id = a.actor_id
			 WHERE a.ticket_id = :ticket_id
			 ORDER BY a.id DESC LIMIT 50",
			['ticket_id' => $ticketId]
		) ?: [];
		$activities = array_map(static function($activity) {
			return [
				'action' => (string)($activity->action ?? ''),
				'details' => (string)($activity->details ?? ''),
				'actor' => trim((string)($activity->first_name ?? '') . ' ' . (string)($activity->last_name ?? '')),
				'date_created' => !empty($activity->date_created) ? get_date_time($activity->date_created) : '',
			];
		}, $activityRows);

		echo json_encode([
			'success'=>true,
			'data'=>[
				'ticket'=>[
					'id'=>(int)($row->id ?? 0),
					'subject'=>(string)($row->subject ?? ''),
					'description'=>(string)($row->description ?? ''),
					'status'=>(string)($row->status ?? ''),
					'priority'=>(string)($row->priority ?? 'normal'),
					'due_date'=>(string)($row->due_date ?? ''),
					'date_created'=>!empty($row->date_created) ? get_date_time($row->date_created) : '',
					'last_activity'=>!empty($lastActivity) ? get_date_time($lastActivity) : '',
					'created_by'=>$createdBy,
					'creator_name'=>trim((string)(($row->user_first_name ?? '').' '.($row->user_last_name ?? ''))),
					'creator_image'=>get_image($row->user_image ?? null),
					'assigned'=>$assignedTo,
					'assigned_user_ids'=>(string)($row->assigned_user_ids ?? ''),
					'assigned_names'=>(string)($row->assigned_names ?? ''),
				],
				'responses'=>$responses,
				'activities'=>$activities,
				'total_unseen'=>tickets_unread_response_count($user_id),
			],
		]);
		exit;
	}

	if(URL(1) == $vars['plugin_route'] && URL(2) == 'poll')
	{
		$session = get_session();
		$user_id = (int)($session->id ?? 0);
		$ticketId = (int)(URL(3) ?? 0);
		$after = (int)($_GET['after'] ?? 0);

		header('Content-Type: application/json');
		if(!$user_id || !$ticketId){
			echo json_encode(['success'=>false,'data'=>[]]);
			exit;
		}

		$ticket = new \Tickets\Ticket;
		$ticketRow = $ticket->first(['id'=>$ticketId]);
		$createdBy = (int)($ticketRow->created_by ?? 0);
		$assignedTo = (int)($ticketRow->assigned ?? 0);
		$isRecipient = !empty($ticketRow) && tickets_user_is_ticket_recipient($ticketId, $user_id);
		if(empty($ticketRow) || (!tickets_user_can_view_all() && $createdBy !== $user_id && $assignedTo !== $user_id && !$isRecipient)){
			echo json_encode(['success'=>false,'data'=>[]]);
			exit;
		}

		$db = new \Core\Database;
		$query = "
			SELECT r.*, u.first_name, u.last_name, u.image AS u_image
			FROM ticket_responses AS r
			LEFT JOIN users AS u ON r.created_by = u.id
			WHERE r.ticket_id = :tid AND r.id > :after
			ORDER BY r.id ASC
		";
		$rows = $db->query($query, ['tid'=>$ticketId,'after'=>$after]) ?? [];
		if(!is_array($rows)) $rows = [];

		$data = [];
		foreach($rows as $r){
			if(!is_object($r)) continue;
			$fullname = trim((string)(($r->first_name ?? '').' '.($r->last_name ?? '')));
			$data[] = [
				'id' => (int)($r->id ?? 0),
				'ticket_id' => (int)($r->ticket_id ?? 0),
				'response' => (string)($r->response ?? ''),
				'image' => !empty($r->image) ? get_image($r->image) : null,
				'sender_id' => (int)($r->sender_id ?? $r->created_by ?? 0),
				'sender_name' => $fullname,
				'user_image' => get_image($r->u_image ?? null),
				'date_created' => !empty($r->date_created) ? get_date_time($r->date_created) : '',
			];
		}

		try{
			$db->query(
				"UPDATE ticket_responses SET seen = 1 WHERE ticket_id = :tid AND created_by != :uid AND seen = 0",
				['tid'=>$ticketId,'uid'=>$user_id]
			);
		}catch(\Throwable $e){}

		echo json_encode(['success'=>true,'data'=>$data]);
		exit;
	}

	if(URL(1) == $vars['plugin_route'] && URL(2) == 'seen')
	{
		$session = get_session();
		$user_id = (int)($session->id ?? 0);
		$ticketId = (int)(URL(3) ?? 0);
		$upto = (int)($_GET['upto'] ?? 0);

		header('Content-Type: application/json');
		if(!$user_id || !$ticketId || !$upto){
			echo json_encode(['success'=>false]);
			exit;
		}

		$ticket = new \Tickets\Ticket;
		$ticketRow = $ticket->first(['id'=>$ticketId]);
		$createdBy = (int)($ticketRow->created_by ?? 0);
		$assignedTo = (int)($ticketRow->assigned ?? 0);
		$isRecipient = !empty($ticketRow) && tickets_user_is_ticket_recipient($ticketId, $user_id);
		if(empty($ticketRow) || (!tickets_user_can_view_all() && $createdBy !== $user_id && $assignedTo !== $user_id && !$isRecipient)){
			echo json_encode(['success'=>false]);
			exit;
		}

		$db = new \Core\Database;
		try{
			$db->query(
				"UPDATE ticket_responses SET seen = 1 WHERE ticket_id = :tid AND id <= :upto AND created_by != :uid",
				['tid'=>$ticketId,'upto'=>$upto,'uid'=>$user_id]
			);
		}catch(\Throwable $e){}

		echo json_encode(['success'=>true]);
		exit;
	}

	if(URL(1) == $vars['plugin_route'] && URL(2) == 'counts')
	{
		$session = get_session();
		$user_id = (int)($session->id ?? 0);
		$ticketId = (int)(URL(3) ?? 0);

		header('Content-Type: application/json');
		if(!$user_id || !$ticketId){
			echo json_encode(['success'=>false,'data'=>[]]);
			exit;
		}

		$ticket = new \Tickets\Ticket;
		$ticketRow = $ticket->first(['id'=>$ticketId]);
		$createdBy = (int)($ticketRow->created_by ?? 0);
		$assignedTo = (int)($ticketRow->assigned ?? 0);
		$isRecipient = !empty($ticketRow) && tickets_user_is_ticket_recipient($ticketId, $user_id);
		if(empty($ticketRow) || (!tickets_user_can_view_all() && $createdBy !== $user_id && $assignedTo !== $user_id && !$isRecipient)){
			echo json_encode(['success'=>false,'data'=>[]]);
			exit;
		}

		$db = new \Core\Database;
		$ticketUnseen = 0;
		$totalUnseen = 0;

		try{
			$r = $db->query(
				"SELECT COUNT(*) AS cnt FROM ticket_responses WHERE ticket_id = :tid AND seen = 0 AND created_by != :uid",
				['tid'=>$ticketId,'uid'=>$user_id]
			);
			$ticketUnseen = (int)($r[0]->cnt ?? 0);
		}catch(\Throwable $e){}

		try{
			$totalUnseen = tickets_unread_response_count((int)$user_id);
		}catch(\Throwable $e){}

		echo json_encode(['success'=>true,'data'=>['ticket_unseen'=>$ticketUnseen,'total_unseen'=>$totalUnseen]]);
		exit;
	}

	if(URL(1) == $vars['plugin_route'] && URL(2) == 'notifications')
	{
		$session = get_session();
		$user_id = (int)($session->id ?? 0);
		$ticketAfter = (int)($_GET['ticket_after'] ?? 0);
		$responseAfter = (int)($_GET['response_after'] ?? 0);

		header('Content-Type: application/json');
		if(!$user_id){
			echo json_encode(['success'=>false,'data'=>[]]);
			exit;
		}

		$db = new \Core\Database;
		$latestTicketId = 0;
		$latestResponseId = 0;
		$newTickets = 0;
		$newResponses = 0;
		$unreadTotal = tickets_unread_response_count($user_id);

		try{
			$rows = $db->query(
				"SELECT COALESCE(MAX(id), 0) AS latest_id,
				        SUM(CASE WHEN id > :after_id THEN 1 ELSE 0 END) AS new_count
				 FROM tickets
				 WHERE (assigned = :uid OR EXISTS (
					SELECT 1 FROM ticket_recipients tr
					WHERE tr.ticket_id = tickets.id AND tr.user_id = :uid
				 ))
				 AND created_by != :uid",
				['uid'=>$user_id, 'after_id'=>$ticketAfter]
			) ?: [];
			$latestTicketId = (int)($rows[0]->latest_id ?? 0);
			$newTickets = (int)($rows[0]->new_count ?? 0);
		}catch(\Throwable $e){}

		try{
			$rows = $db->query(
				"SELECT COALESCE(MAX(r.id), 0) AS latest_id,
				        SUM(CASE WHEN r.id > :after_id THEN 1 ELSE 0 END) AS new_count
				 FROM ticket_responses AS r
				 INNER JOIN tickets AS t ON t.id = r.ticket_id
				 WHERE r.created_by != :uid
				 AND (t.created_by = :uid OR t.assigned = :uid
					OR EXISTS (
						SELECT 1 FROM ticket_recipients tr
						WHERE tr.ticket_id = t.id AND tr.user_id = :uid
					))",
				['uid'=>$user_id, 'after_id'=>$responseAfter]
			) ?: [];
			$latestResponseId = (int)($rows[0]->latest_id ?? 0);
			$newResponses = (int)($rows[0]->new_count ?? 0);
		}catch(\Throwable $e){}

		echo json_encode([
			'success'=>true,
			'data'=>[
				'latest_ticket_id'=>$latestTicketId,
				'latest_response_id'=>$latestResponseId,
				'new_tickets'=>$newTickets,
				'new_responses'=>$newResponses,
				'unread_total'=>$unreadTotal,
			],
		]);
		exit;
	}

	if(URL(1) == $vars['plugin_route'] && $req->posted())
	{
		if(in_array(URL(2), ['view', 'add', 'edit', 'delete'], true)){
			header('Content-Type: application/json; charset=utf-8');
		}

		$ses = new \Core\Session;		
		$session = get_session();
		$user_id = (int)($session->id ?? 0);
		$ticket = new \Tickets\Ticket;
		$response = new \Tickets\Ticket_response;
		$user_roles_map = new \Tickets\User_roles_map;

		$id = URL(3) ?? null;
		if($id){
			$row = $ticket->first(['id'=>$id]);
			$createdBy = (int)($row->created_by ?? 0);
			$assignedTo = (int)($row->assigned ?? 0);
			$isRecipient = !empty($row) && tickets_user_is_ticket_recipient((int)$id, (int)$user_id);
			if(URL(2) == 'view' && !empty($row) && !tickets_user_can_view_all() && $createdBy !== (int)$user_id && $assignedTo !== (int)$user_id && !$isRecipient){
				$row = [];
			}
		}

		if(URL(2) == 'view'){
			require plugin_path('controllers/view-controller.php');
		}else
		if(URL(2) == 'add'){
			require plugin_path('controllers/add-controller.php');
		}else
		if(URL(2) == 'edit'){			
			require plugin_path('controllers/edit-controller.php');
		}else
		if(URL(2) == 'delete'){
			require plugin_path('controllers/delete-controller.php');
		}

	}
});


/** displays the view file **/
add_action('basic-admin_main_content',function(){
		
		$session = get_session();

		if(!empty($session->id)){
			$username = $session->first_name . ' '. $session->last_name;
			$user_id = $session->id;
		}

	$ses = new \Core\Session;
	$vars = get_value();

	$admin_route = $vars['admin_route'];
	$plugin_route = $vars['plugin_route'];
	
	$errors = $vars['errors'] ?? [];

	$ticket = new \Tickets\Ticket;
	$response = new \Tickets\Ticket_response;
	$user = new \Tickets\User;	

	if(URL(1) == $vars['plugin_route']){

		$id = URL(3) ?? null;

		if($id){
			
			$row = $ticket->first(['id'=>$id]);
		}
		
		$session = get_session();

		$onlineUsers = get_online_users();
		$onlineUserIds = tickets_online_user_ids();
		$onlineUserRows = tickets_online_users();

		$username = $session->first_name . ' '. $session->last_name;
		$user_id = $session->id;		
	
		$ticket::$query_id = 'get-user';
		$users = tickets_users_with_cashdrawer_today((int)$user_id);
		$eligibleTicketUserIds = array_map(
			static fn($eligibleUser) => (int)($eligibleUser->id ?? 0),
			$users
		);
		$ticketRecipientIds = [];
		if (URL(2) == 'edit' && !empty($id)) {
			try {
				$recipientDb = new \Core\Database;
				$recipientRows = $recipientDb->query(
					"SELECT user_id FROM ticket_recipients WHERE ticket_id = :ticket_id ORDER BY user_id ASC",
					['ticket_id' => (int)$id]
				) ?: [];
				$ticketRecipientIds = array_values(array_unique(array_filter(
					array_map(static fn($recipient) => (int)($recipient->user_id ?? 0), $recipientRows),
					static fn($recipientId) => $recipientId > 0
				)));
				$missingRecipientIds = array_values(array_diff(
					$ticketRecipientIds,
					$eligibleTicketUserIds
				));
				if (!empty($missingRecipientIds)) {
					$missingIdsSql = implode(',', array_map('intval', $missingRecipientIds));
					$existingRecipients = $recipientDb->query(
						"SELECT * FROM users WHERE id IN ($missingIdsSql) ORDER BY first_name ASC, last_name ASC"
					) ?: [];
					$users = array_merge($users, $existingRecipients);
					usort($users, static function($left, $right) {
						return strcasecmp(
							trim((string)($left->first_name ?? '') . ' ' . (string)($left->last_name ?? '')),
							trim((string)($right->first_name ?? '') . ' ' . (string)($right->last_name ?? ''))
						);
					});
				}
			} catch (\Throwable $e) {
				error_log('[Tickets] Unable to load current ticket recipients for editing: ' . $e->getMessage());
			}
		}

		$subjectOptions = [];
		try{
			$links = do_filter('basic-admin_before_admin_links', []);
			if(!empty($links) && is_array($links)){
				foreach($links as $link){
					if(!is_object($link)) continue;
					$title = trim((string)($link->title ?? ''));
					if($title !== ''){
						$lt = strtolower($title);
						if(!in_array($lt, ['tickets','dashboard','home','logout'], true))
							$subjectOptions[] = $title;
					}
					$sublinks = $link->sublinks ?? [];
					if(!empty($sublinks) && is_array($sublinks)){
						foreach($sublinks as $sub){
							if(!is_object($sub)) continue;
							$st = trim((string)($sub->title ?? ''));
							if($st !== '') $subjectOptions[] = $st;
						}
					}
				}
			}
		}catch(\Throwable $e){}

		if(empty($subjectOptions)){
			try{
				$dbMenu = new \Core\Database;
				$menuRows = $dbMenu->query("SELECT title FROM menus WHERE disabled = 0 ORDER BY list_order ASC, title ASC") ?? [];
				if(!is_array($menuRows)) $menuRows = [];
				foreach($menuRows as $mr){
					if(!is_object($mr)) continue;
					$t = trim((string)($mr->title ?? ''));
					if($t === '') continue;
					$lt = strtolower($t);
					if(in_array($lt, ['tickets','dashboard','home','logout'], true)) continue;
					$subjectOptions[] = $t;
				}
			}catch(\Throwable $e){}
		}

		$subjectOptions = array_values(array_unique(array_filter($subjectOptions)));
		sort($subjectOptions);

		if(URL(2) == 'add'){
			$ticket_role = new \Tickets\User_role;
			require plugin_path('views/admin/add.php');
		}else
		if(URL(2) == 'edit'){			
			$ticket_role = new \Tickets\User_role;
			require plugin_path('views/admin/edit.php');
		}else
		if(URL(2) == 'delete'){
			require plugin_path('views/admin/delete.php');
		}else
		if(URL(2) == 'view'){
						
			$query = "
			    SELECT 
			        m.*, 
			        u.first_name AS user_first_name, 
			        u.last_name AS user_last_name, 
			        u.image AS user_image,
			        u_updated.first_name AS updated_by_first_name, 
			        u_updated.last_name AS updated_by_last_name, 
			        u_updated.image AS updated_by_image,
			        u_assigned.first_name AS assigned_first_name, 
			        u_assigned.last_name AS assigned_last_name, 
			        u_assigned.image AS assigned_image,
			        ticket_recipient_summary.assigned_user_ids,
			        ticket_recipient_summary.assigned_names
			    FROM tickets AS m 
			    LEFT JOIN users AS u ON m.created_by = u.id 
			    LEFT JOIN users AS u_updated ON m.updated_by = u_updated.id 
			    LEFT JOIN users AS u_assigned ON m.assigned = u_assigned.id 
			    " . tickets_recipient_summary_join('m') . "
			    LEFT JOIN ticket_responses AS responses ON m.id = responses.ticket_id 
			    WHERE m.id = :id 
			    LIMIT 1";

				$params = ['id'=>$id];
				if(!tickets_user_can_view_all()){
					$query = str_replace(
						'WHERE m.id = :id',
						'WHERE m.id = :id AND (m.created_by = :user_id OR m.assigned = :user_id OR EXISTS (SELECT 1 FROM ticket_recipients tr WHERE tr.ticket_id = m.id AND tr.user_id = :user_id))',
						$query
					);
					$params['user_id'] = $user_id;
				}

				$res = $ticket->query($query, $params);
				$row = [];
				if (!empty($res)) {
					$row = $res[0];
					//dd($row);
				}


			$query = "
			    SELECT 
			        m.*, 
			        u.first_name AS user_first_name, 
			        u.last_name AS user_last_name, 
			        u.image AS user_image
			    FROM ticket_responses AS m 
			    LEFT JOIN users AS u ON m.created_by = u.id 
			    WHERE m.ticket_id = :id
			    ORDER BY m.id ASC";

				$responses = $response->query($query, ['id'=>$id]);
				$activityDb = new \Core\Database;
				$ticketActivity = $activityDb->query(
					"SELECT a.action, a.details, a.date_created, u.first_name, u.last_name
					 FROM ticket_activity a
					 LEFT JOIN users u ON u.id = a.actor_id
					 WHERE a.ticket_id = :ticket_id
					 ORDER BY a.id DESC LIMIT 50",
					['ticket_id' => (int)$id]
				) ?: [];

			require plugin_path('views/admin/view.php');
		}else
		{

			$ticket = new \Tickets\Ticket;
			$user_roles_map = new \Tickets\User_roles_map;
			$perPage = (int)($_GET['per_page'] ?? 10);
			$allowedPerPage = [10, 25, 50, 100];
			if (!in_array($perPage, $allowedPerPage, true)) {
				$perPage = 10;
			}
			$limit = $perPage;
			$pager = new \Core\Pager($limit);
			$offset = $pager->offset;

			$ticket->limit = $limit;
			$ticket->offset = $offset;
			$ticket::$query_id = 'get-user';

			$isAjax = (!empty($_GET['ajax']) && $_GET['ajax'] == '1') || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
			$find = !empty($_GET['find']) ? trim((string)$_GET['find']) : '';
			$statusFilter = !empty($_GET['status']) ? strtolower(trim((string)$_GET['status'])) : '';
			$dateFrom = !empty($_GET['date_from']) ? trim((string)$_GET['date_from']) : '';
			$dateTo = !empty($_GET['date_to']) ? trim((string)$_GET['date_to']) : '';
			$priorityFilter = strtolower(trim((string)($_GET['priority'] ?? 'all')));
			$assigneeFilter = filter_var($_GET['assignee'] ?? '', FILTER_VALIDATE_INT);

			$params = [];
			$permissionWhere = '';
			if (!tickets_user_can_view_all()) {
				$permissionWhere = ' WHERE (m.created_by = :user_id OR m.assigned = :user_id OR EXISTS (SELECT 1 FROM ticket_recipients tr WHERE tr.ticket_id = m.id AND tr.user_id = :user_id)) ';
				$params['user_id'] = $user_id;
			}

			$extraWhere = '';
			$extraPrefix = empty($permissionWhere) ? ' WHERE ' : ' AND ';
			if (!empty($find)) {
				$extraWhere .= $extraPrefix . ' (
					m.subject LIKE :find
					OR m.description LIKE :find
					OR m.date_created LIKE :find
					OR m.id LIKE :find
					OR m.status LIKE :find
					OR u.first_name LIKE :find
					OR u.last_name LIKE :find
					OR u_assigned.first_name LIKE :find
					OR u_assigned.last_name LIKE :find
					OR EXISTS (
						SELECT 1
						FROM ticket_recipients tr_search
						LEFT JOIN users u_search ON u_search.id = tr_search.user_id
						WHERE tr_search.ticket_id = m.id
						AND (u_search.first_name LIKE :find OR u_search.last_name LIKE :find)
					)
				) ';
				$extraPrefix = ' AND ';
				$params['find'] = '%' . $find . '%';
			}
			if (!empty($statusFilter) && $statusFilter !== 'all') {
				$extraWhere .= $extraPrefix . ' LOWER(COALESCE(m.status,\'\')) = :status_filter ';
				$extraPrefix = ' AND ';
				$params['status_filter'] = $statusFilter;
			}
			if (!empty($dateFrom)) {
				$extraWhere .= $extraPrefix . ' DATE(m.date_created) >= :date_from ';
				$extraPrefix = ' AND ';
				$params['date_from'] = $dateFrom;
			}
			if (!empty($dateTo)) {
				$extraWhere .= $extraPrefix . ' DATE(m.date_created) <= :date_to ';
				$extraPrefix = ' AND ';
				$params['date_to'] = $dateTo;
			}
			if (in_array($priorityFilter, ['low', 'normal', 'high', 'urgent'], true)) {
				$extraWhere .= $extraPrefix . ' LOWER(COALESCE(m.priority,\'normal\')) = :priority_filter ';
				$extraPrefix = ' AND ';
				$params['priority_filter'] = $priorityFilter;
			}
			if ($assigneeFilter !== false && $assigneeFilter > 0) {
				$extraWhere .= $extraPrefix . ' (m.assigned = :assignee_filter OR EXISTS (
					SELECT 1 FROM ticket_recipients tr_filter
					WHERE tr_filter.ticket_id = m.id AND tr_filter.user_id = :assignee_recipient_filter
				)) ';
				$params['assignee_filter'] = (int)$assigneeFilter;
				$params['assignee_recipient_filter'] = (int)$assigneeFilter;
			}

			$baseExtraWhere = $extraWhere;
			$currentUserId = (int)$user_id;
			$assignedToMeSql = "(m.assigned = {$currentUserId} OR EXISTS (
				SELECT 1 FROM ticket_recipients tr_quick_assigned
				WHERE tr_quick_assigned.ticket_id = m.id
				AND tr_quick_assigned.user_id = {$currentUserId}
			))";
			$needsMyReplySql = "(
				(m.created_by = {$currentUserId} OR {$assignedToMeSql})
				AND LOWER(COALESCE(m.status,'')) <> 'closed'
				AND (
					(
						NOT EXISTS (
							SELECT 1 FROM ticket_responses any_response
							WHERE any_response.ticket_id = m.id
						)
						AND m.created_by <> {$currentUserId}
					)
					OR EXISTS (
						SELECT 1 FROM ticket_responses latest_response
						WHERE latest_response.ticket_id = m.id
						AND latest_response.created_by <> {$currentUserId}
						AND NOT EXISTS (
							SELECT 1 FROM ticket_responses newer_response
							WHERE newer_response.ticket_id = m.id
							AND (
								newer_response.date_created > latest_response.date_created
								OR (
									newer_response.date_created = latest_response.date_created
									AND newer_response.id > latest_response.id
								)
							)
						)
					)
				)
			)";
			$unseenByMeSql = "(
				(m.created_by = {$currentUserId} OR {$assignedToMeSql})
				AND EXISTS (
					SELECT 1 FROM ticket_responses unseen_response
					WHERE unseen_response.ticket_id = m.id
					AND unseen_response.seen = 0
					AND unseen_response.created_by <> {$currentUserId}
				)
			)";
			$quickView = strtolower(trim((string)($_GET['view'] ?? 'all')));
			$allowedQuickViews = ['all', 'assigned', 'created', 'needs_reply', 'unseen'];
			if (!in_array($quickView, $allowedQuickViews, true)) {
				$quickView = 'all';
			}
			$viewCounts = [
				'all' => 0,
				'assigned' => 0,
				'created' => 0,
				'needs_reply' => 0,
				'unseen' => 0,
			];
			try {
				$ticket::$query_id = 'tickets-metrics';
				$viewCountRows = $ticket->query("
					SELECT
						COUNT(DISTINCT m.id) AS all_count,
						COUNT(DISTINCT CASE WHEN {$assignedToMeSql} THEN m.id END) AS assigned_count,
						COUNT(DISTINCT CASE WHEN m.created_by = {$currentUserId} THEN m.id END) AS created_count,
						COUNT(DISTINCT CASE WHEN {$needsMyReplySql} THEN m.id END) AS needs_reply_count,
						COUNT(DISTINCT CASE WHEN {$unseenByMeSql} THEN m.id END) AS unseen_count
					FROM tickets AS m
					LEFT JOIN users AS u ON m.created_by = u.id
					LEFT JOIN users AS u_assigned ON m.assigned = u_assigned.id
					$permissionWhere
					$baseExtraWhere
				", $params) ?: [];
				if (!empty($viewCountRows)) {
					$viewCounts = [
						'all' => (int)($viewCountRows[0]->all_count ?? 0),
						'assigned' => (int)($viewCountRows[0]->assigned_count ?? 0),
						'created' => (int)($viewCountRows[0]->created_count ?? 0),
						'needs_reply' => (int)($viewCountRows[0]->needs_reply_count ?? 0),
						'unseen' => (int)($viewCountRows[0]->unseen_count ?? 0),
					];
				}
				$ticket::$query_id = 'get-user';
			} catch (\Throwable $e) {
				$ticket::$query_id = 'get-user';
				error_log('[tickets] Unable to load inbox filter counts: ' . $e->getMessage());
			}

			$quickViewSql = match ($quickView) {
				'assigned' => $assignedToMeSql,
				'created' => "m.created_by = {$currentUserId}",
				'needs_reply' => $needsMyReplySql,
				'unseen' => $unseenByMeSql,
				default => '',
			};
			if ($quickViewSql !== '') {
				$extraWhere .= ($extraWhere === '' ? ' WHERE ' : ' AND ') . $quickViewSql;
			}

			$totalCount = 0;
			try {
				$ticket::$query_id = 'tickets-metrics';
				$totalCountQuery = "
					SELECT COUNT(DISTINCT m.id) AS total_count
					FROM tickets AS m
					LEFT JOIN users AS u ON m.created_by = u.id
					LEFT JOIN users AS u_assigned ON m.assigned = u_assigned.id
					$permissionWhere
					$extraWhere
				";
				$totalCountRows = $ticket->query($totalCountQuery, $params) ?: [];
				$ticket::$query_id = 'get-user';
				$totalCount = (int)($totalCountRows[0]->total_count ?? 0);
			} catch (\Throwable $e) {
				$ticket::$query_id = 'get-user';
			}

			$query = "
				SELECT
					m.*,
					u.first_name AS user_first_name,
					u.last_name AS user_last_name,
					u.image AS user_image,
					u_updated.first_name AS updated_by_first_name,
					u_updated.last_name AS updated_by_last_name,
					u_updated.image AS updated_by_image,
					u_assigned.first_name AS assigned_first_name,
					u_assigned.last_name AS assigned_last_name,
					u_assigned.image AS assigned_image,
					ticket_recipient_summary.assigned_user_ids,
					ticket_recipient_summary.assigned_names,
					COUNT(responses.id) AS total_responses,
					SUM(CASE WHEN responses.seen = 0 AND responses.created_by <> {$currentUserId} THEN 1 ELSE 0 END) AS unseen_responses,
					MAX(responses.date_created) AS last_response_date
				FROM tickets AS m
				LEFT JOIN users AS u ON m.created_by = u.id
				LEFT JOIN users AS u_updated ON m.updated_by = u_updated.id
				LEFT JOIN users AS u_assigned ON m.assigned = u_assigned.id
				" . tickets_recipient_summary_join('m') . "
				LEFT JOIN ticket_responses AS responses ON m.id = responses.ticket_id
				$permissionWhere
				$extraWhere
				GROUP BY m.id
				ORDER BY m.id DESC
				LIMIT $limit OFFSET $offset
			";

			$rows = $ticket->query($query, $params);
			$ticketFilterUsers = [];
			try {
				$filterDb = new \Core\Database;
				$ticketFilterUsers = $filterDb->query(
					"SELECT DISTINCT u.id, u.first_name, u.last_name
					 FROM users u
					 WHERE u.id IN (
						SELECT assigned FROM tickets WHERE assigned > 0
						UNION SELECT user_id FROM ticket_recipients
					 )
					 ORDER BY u.first_name ASC, u.last_name ASC"
				) ?: [];
				if ($filterDb->has_error) {
					throw new \RuntimeException('Unable to load ticket assignee filters.');
				}
			} catch (\Throwable $e) {
				error_log('[Tickets] Unable to load assignee filter options: ' . $e->getMessage());
			}

			//dd($rows);
			require plugin_path('views/admin/list.php');
		}

	}
});

/** for manipulating data after a query operation **/
add_filter('after_query',function($data){

	
	if(empty($data['result']))
		return $data;

	if($data['query_id'] == 'get-user')
	{
		$role_map = new \Tickets\User_roles_map;
		foreach ($data['result'] as $key => $row) {
			if (!is_object($row) || empty($row->created_by)) {
				continue;
			}
			
			$query = "select * from user_roles where disabled = 0 && id in (select role_id from user_roles_map where disabled = 0 && user_id = :user_id)";
			$roles = $role_map->query($query,['user_id'=>$row->created_by]);
			if($roles)
				$data['result'][$key]->roles = array_column($roles, 'role');
			
			/** get ticket's roles **/
			$user_roles_map = new \Tickets\User_roles_map;
				
			$role_ids = $user_roles_map->where(['user_id'=>$row->created_by,'disabled'=>0]);
			if($role_ids)
				$data['result'][$key]->role_ids = array_column($role_ids, 'role_id');

		}
	}

	return $data;
});
