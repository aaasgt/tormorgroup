<?php
if (!empty($row)) {
    // Set timezone to Accra
    date_default_timezone_set('Africa/Accra');

    // Initialize response structure
    $info = [
        'success' => false,
        'message' => "",
        'errors' => [],
        'data' => []
    ];

    // Initialize classes
    $ticket = new \Tickets\Ticket;
    $response = new \Tickets\Ticket_response;
    $canViewAllTickets = function_exists('tickets_user_can_view_all') ? tickets_user_can_view_all() : user_can('is_admin');

    // Retrieve session details
    $session = get_session();
    $username = $session->first_name . ' ' . $session->last_name ?? '';
    $user_id = $session->id ?? 0;
    $currentUserId = (int)$user_id;

    // Get the list of online users (ensure it's always an array)
    $onlineUsers = get_online_users() ?: [];

    // Check if request is POST for search or response submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $postdata = $req->post();
        $filedata = $req->files();

        $files_ok = true;
        if(!empty($filedata)){
            $postdata['image'] = $req->upload_files('image');
            if(!empty($req->upload_errors))
                $files_ok = false;
        }

        // Handle ticket search
        if (isset($postdata['find'])) {
            $find = $postdata['find'] ?? '';
            $tickets = [];

            if (!empty($find)) {
                // Search-specific query
                $searchTerm = '%' . trim($find) . '%';
                $params = ['find' => $searchTerm];
                $scopeSql = '';
                if (!$canViewAllTickets) {
                    $scopeSql = ' AND (m.created_by = :user_id OR m.assigned = :user_id OR EXISTS (SELECT 1 FROM ticket_recipients tr WHERE tr.ticket_id = m.id AND tr.user_id = :user_id)) ';
                    $params['user_id'] = $user_id;
                }
                $query = "
                    SELECT m.*, 
                    u.first_name AS user_first_name, 
                    u.last_name AS user_last_name, 
                    u.image AS user_image, 
                    COUNT(responses.id) AS total_responses,
                    SUM(CASE WHEN responses.seen = 0 AND responses.created_by <> {$currentUserId} THEN 1 ELSE 0 END) AS unseen_responses
                    FROM tickets AS m 
                    LEFT JOIN users AS u ON m.created_by = u.id 
                    LEFT JOIN ticket_responses AS responses ON m.id = responses.ticket_id 
                    WHERE (
                        m.subject LIKE :find 
                        OR m.description LIKE :find 
                        OR u.first_name LIKE :find 
                        OR u.last_name LIKE :find 
                        OR m.id LIKE :find
                    )
                    $scopeSql
                    GROUP BY m.id
                    ORDER BY m.date_created DESC";
                $tickets = $ticket->query($query, $params);
            } else {
                // Default query to fetch all tickets
                $params = [];
                $scopeSql = '';
                if (!$canViewAllTickets) {
                    $scopeSql = 'WHERE (m.created_by = :user_id OR m.assigned = :user_id OR EXISTS (SELECT 1 FROM ticket_recipients tr WHERE tr.ticket_id = m.id AND tr.user_id = :user_id))';
                    $params['user_id'] = $user_id;
                }
                $query = "
                    SELECT m.*, 
                    u.first_name AS user_first_name, 
                    u.last_name AS user_last_name, 
                    u.image AS user_image, 
                    COUNT(responses.id) AS total_responses,
                    SUM(CASE WHEN responses.seen = 0 AND responses.created_by <> {$currentUserId} THEN 1 ELSE 0 END) AS unseen_responses
                    FROM tickets AS m 
                    LEFT JOIN users AS u ON m.created_by = u.id 
                    LEFT JOIN ticket_responses AS responses ON m.id = responses.ticket_id 
                    $scopeSql
                    GROUP BY m.id
                    ORDER BY m.date_created DESC";
                $tickets = $ticket->query($query, $params);
            }

            if (!empty($tickets)) {
                foreach ($tickets as $ticket) {
                    
                    $fullname = $ticket->user_first_name . ' ' . $ticket->user_last_name;

                    $info['data'][] = [
                        'id' => $ticket->id,
                        'subject' => $ticket->subject,
                        'description' => $ticket->description,
                        'date_created' => $ticket->date_created,
                        'user_first_name' => $ticket->user_first_name,
                        'user_last_name' => $ticket->user_last_name,
                        'user_full_name' => $fullname,
                        'user_full_name_short' => substr($fullname, 0, 18),
                        'user_image' => get_image($ticket->user_image),
                        'total_responses' => $ticket->total_responses,
                        'unseen_responses' => $ticket->unseen_responses,
                    ];
                }
                $info['success'] = true;
            } else {
                $info['message'] = "No tickets found.";
            }

            echo json_encode($info);
            die;
        }

        // Handle response and or image submission
        if (isset($postdata['image']) || isset($postdata['response'])) {
            $csrf = csrf_verify($postdata);
            if ($csrf && $files_ok && $response->validate_insert($postdata)) {
                if (user_can('add_tickets')) {
                    $postdata['sender_id'] = $user_id;
                    $postdata['created_by'] = $user_id;
                    $idempotencyKey = trim((string)($postdata['idempotency_key'] ?? ''));
                    if ($idempotencyKey === '') {
                        $idempotencyKey = bin2hex(random_bytes(16));
                    }
                    if (!preg_match('/^[a-zA-Z0-9-]{16,64}$/', $idempotencyKey)) {
                        http_response_code(422);
                        echo json_encode([
                            'success' => false,
                            'message' => 'Unable to verify this reply attempt. Please try again.',
                            'errors' => [],
                        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
                        die;
                    }
                    $postdata['idempotency_key'] = $idempotencyKey;

                    $existingRows = $response->query(
                        "SELECT id, ticket_id, response, image, seen, date_created
                         FROM ticket_responses
                         WHERE ticket_id = :ticket_id AND created_by = :created_by AND idempotency_key = :idempotency_key
                         LIMIT 1",
                        ['ticket_id' => (int)$postdata['ticket_id'], 'created_by' => $user_id, 'idempotency_key' => $idempotencyKey]
                    ) ?: [];
                    if ($response->has_error) {
                        error_log('[Tickets] Unable to check reply retry key: ' . $response->error);
                        http_response_code(500);
                        echo json_encode([
                            'success' => false,
                            'message' => 'Unable to verify whether your reply was already saved.',
                            'errors' => [],
                        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
                        die;
                    }
                    $existingResponse = $existingRows[0] ?? null;
                    $useExistingResponse = static function(object $savedResponse) use (&$postdata): void {
                        $postdata['id'] = (int)$savedResponse->id;
                        $postdata['ticket_id'] = (int)$savedResponse->ticket_id;
                        $postdata['response'] = (string)($savedResponse->response ?? '');
                        $postdata['image'] = $savedResponse->image ?? '';
                        $postdata['seen'] = (int)($savedResponse->seen ?? 0);
                        $postdata['date_created'] = (string)($savedResponse->date_created ?? '');
                    };
                    if ($existingResponse) {
                        $useExistingResponse($existingResponse);
                    } else {
                        $postdata['date_created'] = date("Y-m-d H:i:s");
                        $maxResponseRows = $response->query(
                            "SELECT COALESCE(MAX(id), 0) AS max_id FROM ticket_responses"
                        ) ?: [];
                        $postdata['id'] = max(
                            time(),
                            ((int)($maxResponseRows[0]->max_id ?? 0)) + 1
                        );
                        $postdata['seen'] = 0;

                        $response->insert($postdata);
                        if ($response->has_error && stripos($response->error, 'duplicate') !== false) {
                            $maxResponseRows = $response->query(
                                "SELECT COALESCE(MAX(id), 0) AS max_id FROM ticket_responses"
                            ) ?: [];
                            $postdata['id'] = ((int)($maxResponseRows[0]->max_id ?? 0)) + 1;
                            $response->insert($postdata);
                            if ($response->has_error && stripos($response->error, 'duplicate') !== false) {
                                $insertError = $response->error;
                                $savedRows = $response->query(
                                    "SELECT id, ticket_id, response, image, seen, date_created
                                     FROM ticket_responses
                                     WHERE ticket_id = :ticket_id AND created_by = :created_by AND idempotency_key = :idempotency_key
                                     LIMIT 1",
                                    ['ticket_id' => (int)$postdata['ticket_id'], 'created_by' => $user_id, 'idempotency_key' => $idempotencyKey]
                                ) ?: [];
                                if (!empty($savedRows[0])) {
                                    $useExistingResponse($savedRows[0]);
                                } else {
                                    $response->has_error = true;
                                    $response->error = $insertError;
                                }
                            }
                        }
                        if ($response->has_error) {
                            error_log('[Tickets] Unable to save response: ' . $response->error);
                            http_response_code(500);
                            echo json_encode([
                                'success' => false,
                                'message' => 'Unable to save your response. Please try again.',
                                'errors' => [],
                            ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
                            die;
                        }
                    }
                    $responseId = (int)$postdata['id'];
                    if ($responseId <= 0) {
                        error_log('[Tickets] Response was saved without a generated response ID.');
                        http_response_code(500);
                        echo json_encode([
                            'success' => false,
                            'message' => 'Unable to confirm that your response was saved. Please refresh the ticket.',
                            'errors' => [],
                        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
                        die;
                    }

                    $info['success'] = true;
                    $info['message'] = "Response added successfully!";
                    $info['data'] = [
                        'id' => $responseId,
                        'ticket_id' => (int)$postdata['ticket_id'],
                        'response' => (string)($postdata['response'] ?? ''),
                        'image' => !empty($postdata['image']) ? get_image($postdata['image']) : null,
                        'seen' => (int)$postdata['seen'],
                        'sender_id' => (int)$user_id,
                        'sender_name' => $username,
                        'user_image' => get_image($session->image ?? null),
                        'date_created' => get_date_time($postdata['date_created']),
                    ];

                } else {
                    $info['errors'][] = "You do not have permission to add responses.";
                }
            } else {
                $info['errors'][] = $csrf ? "Response message or image cannot be empty." : "CSRF token verification failed.";
            }

            header('Content-Type: application/json; charset=utf-8');
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            echo json_encode($info, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
            die;
        }
    }

    // Handle initial page load to display all tickets
    $params = [];
    $scopeSql = '';
    if (!$canViewAllTickets) {
        $scopeSql = 'WHERE (m.created_by = :user_id OR m.assigned = :user_id OR EXISTS (SELECT 1 FROM ticket_recipients tr WHERE tr.ticket_id = m.id AND tr.user_id = :user_id))';
        $params['user_id'] = $user_id;
    }
    $query = "
        SELECT 
            m.*, 
            u.first_name AS user_first_name, 
            u.last_name AS user_last_name, 
            u.image AS user_image, 
            COUNT(responses.id) AS total_responses,
            SUM(CASE WHEN responses.seen = 0 AND responses.created_by <> {$currentUserId} THEN 1 ELSE 0 END) AS unseen_responses
        FROM tickets AS m 
        LEFT JOIN users AS u ON m.created_by = u.id 
        LEFT JOIN ticket_responses AS responses ON m.id = responses.ticket_id 
        $scopeSql
        GROUP BY m.id
        ORDER BY m.date_created DESC";

    $tickets = $ticket->query($query, $params);


    if (!empty($tickets)) {
        foreach ($tickets as $ticket) {
            $fullname = $ticket->user_first_name . ' ' . $ticket->user_last_name;

            $info['data'][] = [
                'id' => $ticket->id,
                'subject' => $ticket->subject,
                'description' => $ticket->description,
                'date_created' => $ticket->date_created,
                'user_first_name' => $ticket->user_first_name,
                'user_last_name' => $ticket->user_last_name,
                'user_full_name' => $fullname,
                'user_full_name_short' => substr($fullname, 0, 18),
                'user_image' => get_image($ticket->user_image),
                'total_responses' => $ticket->total_responses,
                'unseen_responses' => $ticket->unseen_responses,
            ];
        }


        $info['success'] = true;
    }

    echo json_encode($info);
    die;
} else {
    echo json_encode(['success' => false, 'message' => "Record not found."]);
}
