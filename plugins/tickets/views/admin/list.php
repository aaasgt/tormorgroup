<?php
/**
 * @var string $admin_route
 * @var string $plugin_route
 * @var int $user_id
 * @var array $rows
 * @var array $onlineUserRows
 * @var array $onlineUserIds
 */
?>
<?php if(user_can('view_tickets')):?>
	<?php
		$totalCount = (int)($totalCount ?? 0);
		$isAjax = $isAjax ?? false;
		$perPage = $perPage ?? 10;
		$statusVal = strtolower(trim((string)old_value('status','all','get')));
		$activeView = strtolower(trim((string)($quickView ?? old_value('view', 'all', 'get'))));
		$viewCounts = $viewCounts ?? [];
		$hasTicketFilters = !empty(old_value('find','','get'))
			|| ($statusVal !== '' && $statusVal !== 'all')
			|| ($activeView !== '' && $activeView !== 'all')
			|| !empty(old_value('date_from','','get'))
			|| !empty(old_value('date_to','','get'))
			|| !empty(old_value('priority','','get'))
			|| !empty(old_value('assignee','','get'));
		$hasAdvancedTicketFilters = !empty(old_value('date_from','','get'))
			|| !empty(old_value('date_to','','get'))
			|| in_array($priorityFilter, ['low', 'normal', 'high', 'urgent'], true)
			|| !empty($assigneeFilter);
	?>

	<?php if($isAjax): ?>
		<div id="tickets-ajax-root">
	<?php endif; ?>

<style>
    .tickets-page { --ticket-accent: #0d6efd; }
    .tickets-page-heading {
        display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between;
        gap:1rem; margin:0 0 1rem; padding:.25rem .15rem .9rem;
        border-bottom:1px solid var(--bs-border-color);
    }
    .tickets-page-heading h1 {
        margin:0; font-size:clamp(1.25rem,2.5vw,1.7rem); font-weight:750; letter-spacing:-.035em;
    }
    .tickets-page-heading p { margin:.2rem 0 0; color:var(--bs-secondary-color); }
    .tickets-page .reversal-toolbar {
        padding:1rem; border:1px solid var(--bs-border-color); border-radius:.9rem;
        background:var(--bs-tertiary-bg); box-shadow:0 .3rem 1rem rgba(20,35,60,.04);
    }
    .tickets-page #tickets-search-form { min-width:min(100%,320px); }
    .tickets-page .form-control,.tickets-page .form-select,.tickets-page .input-group-text {
        border-color:var(--bs-border-color); background-color:var(--bs-body-bg); color:var(--bs-body-color);
    }
    .tickets-page .form-control:focus,.tickets-page .form-select:focus {
        border-color:rgba(13,110,253,.65); box-shadow:0 0 0 .2rem rgba(13,110,253,.13);
    }
    .tickets-page .tickets-table-shell {
        overflow:hidden; border:1px solid var(--bs-border-color); border-radius:.9rem;
        background:var(--bs-body-bg); box-shadow:0 .45rem 1.4rem rgba(20,35,60,.055);
    }
    .tickets-page #tickets-table-container { margin:0; }
    .tickets-page table { margin:0; }
    .tickets-page .tickets-table-shell table {
        border-collapse:separate;
        border-spacing:0 .55rem;
        margin-top:-.55rem;
    }
    .tickets-page thead th {
        padding:.8rem .9rem; border:0; background:var(--bs-tertiary-bg)!important;
        color:var(--bs-secondary-color)!important; font-size:.72rem; font-weight:750;
        letter-spacing:.07em; text-transform:uppercase; white-space:nowrap;
    }
    .tickets-page tbody td {
        padding:.95rem; border-top:1px solid var(--bs-border-color);
        border-bottom:1px solid var(--bs-border-color); vertical-align:middle;
        background:var(--bs-body-bg); transition:background-color .15s ease,border-color .15s ease;
    }
    .tickets-page tbody td:first-child {
        border-left:1px solid var(--bs-border-color);
        border-radius:.8rem 0 0 .8rem;
    }
    .tickets-page tbody td:last-child {
        border-right:1px solid var(--bs-border-color);
        border-radius:0 .8rem .8rem 0;
    }
    .tickets-page tbody tr { filter:drop-shadow(0 .2rem .28rem rgba(20,35,60,.035)); }
    .tickets-page tbody tr:hover > td {
        border-color:rgba(13,110,253,.22);
        background:rgba(13,110,253,.035);
    }
    .tickets-page .ticket-id-link,.tickets-page .ticket-subject-link { color:var(--bs-body-color); font-weight:650; }
    .tickets-page .ticket-id-link { color:var(--ticket-accent); }
    .tickets-page .ticket-subject-link:hover,.tickets-page .ticket-id-link:hover { color:var(--bs-primary); }
    .tickets-page .ticket-row-id {
        display:inline-flex; min-width:2.5rem; justify-content:center;
        padding:.24rem .5rem; border:1px solid rgba(13,110,253,.16);
        border-radius:.55rem; background:rgba(13,110,253,.07);
        font-size:.8rem; font-weight:750;
    }
    .tickets-page .ticket-parties { display:grid; gap:.4rem; min-width:190px; }
    .tickets-page .ticket-party { display:flex; align-items:center; gap:.4rem; font-size:.8rem; }
    .tickets-page .ticket-party img { width:1.45rem; height:1.45rem; object-fit:cover; border-radius:50%; }
    .tickets-page .ticket-subject-line { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem; }
    .tickets-page .ticket-subject-link { font-size:.95rem; }
    .tickets-page .ticket-preview {
        display:-webkit-box; max-width:520px; margin-top:.4rem; overflow:hidden;
        color:var(--bs-secondary-color); font-size:.8rem; line-height:1.45;
        overflow-wrap:anywhere; -webkit-box-orient:vertical; -webkit-line-clamp:2;
    }
    .tickets-page .ticket-last-activity { color:var(--bs-secondary-color); font-size:.75rem; }
    .tickets-page .ticket-unseen-count { font-size:.72rem; }
    .tickets-page .tickets-table-shell[aria-busy="true"] #tickets-table-container { opacity:.55; }
    .tickets-page .ticket-action-label { margin-left:.25rem; }
    .tickets-page #tickets-filter-feedback:not(.visually-hidden) {
        padding:.5rem .9rem; color:var(--bs-secondary-color); font-size:.82rem;
    }
    .tickets-page .ticket-party-label { color:var(--bs-secondary-color); }
    .tickets-page .tickets-pager-wrap { padding:.9rem; border-top:1px solid var(--bs-border-color); }
    .tickets-page .pagination { gap:.25rem; }
    .tickets-page .page-link { border-radius:.45rem!important; }
    .tickets-page .ticket-mobile-details { white-space:normal; }
    .tickets-page .tickets-quick-views { display:flex; flex-wrap:nowrap; gap:.5rem; overflow-x:auto; padding:.1rem 0 .75rem; }
    .tickets-page .tickets-quick-views .btn { flex:0 0 auto; }
    .tickets-page .tickets-quick-views .btn[aria-pressed="true"] { border-color:var(--bs-primary); color:var(--bs-primary); background:rgba(13,110,253,.08); }
    .tickets-page .tickets-advanced-filters summary { cursor:pointer; }
    @media (max-width: 900px) {
        .tickets-page .large-screen { display:none; }
        .tickets-page .reversal-toolbar { align-items:stretch!important; }
        .tickets-page .reversal-toolbar > .d-flex:first-child { width:100%; }
        .tickets-page #tickets-search-form { flex:1 1 100%; }
        .tickets-page .tickets-table-shell { border-radius:.7rem; }
        .tickets-page .tickets-table-shell table { border-spacing:0 .45rem; margin-top:-.45rem; }
        .tickets-page tbody td { padding:.75rem .65rem; }
        .tickets-page tbody td:first-child { border-radius:.7rem 0 0 .7rem; }
        .tickets-page tbody td:last-child { border-radius:0 .7rem .7rem 0; }
        .tickets-page tbody td.d-lg-none:first-child { min-width:0; }
        .tickets-page tbody td.d-lg-none:first-child > .d-flex > a {
            min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;
        }
    }
</style>

<div class="tickets-page">
	<div class="tickets-page-heading">
		<div>
			<h1><i class="fa-solid fa-ticket text-primary me-2" aria-hidden="true"></i>Tickets</h1>
			<p>Track requests, follow up with colleagues, and keep work moving.</p>
		</div>
		<?php if(user_can('add_tickets')):?>
		<a class="btn btn-primary rounded-pill px-3 shadow-sm" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/add">
			<i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Create ticket
		</a>
		<?php endif?>
	</div>
	<nav class="tickets-quick-views" aria-label="Ticket filters">
		<?php
			$quickViews = [
				'all' => ['All tickets', (int)($viewCounts['all'] ?? 0)],
				'assigned' => ['Assigned to me', (int)($viewCounts['assigned'] ?? 0)],
				'created' => ['Created by me', (int)($viewCounts['created'] ?? 0)],
				'needs_reply' => ['Needs my reply', (int)($viewCounts['needs_reply'] ?? 0)],
				'unseen' => ['Unseen', (int)($viewCounts['unseen'] ?? 0)],
			];
		?>
		<?php foreach($quickViews as $viewKey => [$viewLabel, $viewCount]): ?>
			<button class="btn btn-sm btn-outline-secondary rounded-pill" type="button" data-ticket-view="<?=$viewKey?>"
				aria-pressed="<?=$activeView === $viewKey ? 'true' : 'false'?>">
				<?=$viewLabel?> <span class="badge rounded-pill text-bg-light"><?=$viewCount?></span>
			</button>
		<?php endforeach; ?>
	</nav>

	<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3 reversal-toolbar">
		<div class="d-flex flex-wrap gap-2 align-items-center">
			<form class="input-group" id="tickets-search-form">
				<input placeholder="Search by: ID, status, subject, description, created-by, assigned, date" type="text" class="form-control" value="<?=old_value('find','','get')?>" name="find">
				<button class="btn btn-outline-secondary" type="submit">Search</button>
			</form>
			<div class="input-group" style="width: 190px;">
				<span class="input-group-text">Status</span>
				<select class="form-select" id="tickets-filter-status" name="status">
					<option value="all" <?=$statusVal==='all'?'selected':''?>>All</option>
					<option value="open" <?=$statusVal==='open'?'selected':''?>>Open</option>
					<option value="in progress" <?=$statusVal==='in progress'?'selected':''?>>In progress</option>
					<option value="closed" <?=$statusVal==='closed'?'selected':''?>>Closed</option>
				</select>
			</div>
			<button class="btn btn-outline-secondary" type="button" id="tickets-reset-filters">Reset</button>
			<details class="tickets-advanced-filters" <?=$hasAdvancedTicketFilters ? 'open' : ''?>>
				<summary class="btn btn-outline-secondary">More filters</summary>
				<div class="d-flex flex-wrap gap-2 mt-2">
					<label class="input-group" style="width: 170px;">
						<span class="input-group-text">Priority</span>
						<select class="form-select" id="tickets-filter-priority" name="priority" aria-label="Filter by priority">
							<option value="all" <?=($priorityFilter ?? 'all')==='all'?'selected':''?>>All</option>
							<?php foreach(['low', 'normal', 'high', 'urgent'] as $priorityOption): ?>
								<option value="<?=$priorityOption?>" <?=($priorityFilter ?? 'all')===$priorityOption?'selected':''?>><?=ucfirst($priorityOption)?></option>
							<?php endforeach ?>
						</select>
					</label>
					<label class="input-group" style="width: 230px;">
						<span class="input-group-text">Assignee</span>
						<select class="form-select" id="tickets-filter-assignee" name="assignee" aria-label="Filter by assignee">
							<option value="">Anyone</option>
							<?php foreach(($ticketFilterUsers ?? []) as $filterUser): ?>
								<?php $filterUserId = (int)($filterUser->id ?? 0); ?>
								<option value="<?=$filterUserId?>" <?=((int)($assigneeFilter ?: 0)===$filterUserId)?'selected':''?>>
									<?=esc(trim((string)($filterUser->first_name ?? '') . ' ' . (string)($filterUser->last_name ?? '')) ?: 'User #' . $filterUserId)?>
								</option>
							<?php endforeach ?>
						</select>
					</label>
					<label class="input-group" style="width: 170px;">
						<span class="input-group-text">From</span>
						<input type="date" class="form-control" id="tickets-filter-date-from" name="date_from" value="<?=old_value('date_from','','get')?>" aria-label="From date">
					</label>
					<label class="input-group" style="width: 170px;">
						<span class="input-group-text">To</span>
						<input type="date" class="form-control" id="tickets-filter-date-to" name="date_to" value="<?=old_value('date_to','','get')?>" aria-label="To date">
					</label>
					<label class="input-group" style="width: 170px;">
						<span class="input-group-text">Show</span>
						<select class="form-select" id="tickets-per-page" name="per_page" aria-label="Tickets per page">
							<option value="10" <?=$perPage==10?'selected':''?>>10</option>
							<option value="25" <?=$perPage==25?'selected':''?>>25</option>
							<option value="50" <?=$perPage==50?'selected':''?>>50</option>
							<option value="100" <?=$perPage==100?'selected':''?>>100</option>
						</select>
					</label>
				</div>
			</details>
			<details class="tickets-notification-settings">
				<summary class="btn btn-outline-secondary"><i class="fa-regular fa-bell me-1" aria-hidden="true"></i>Notifications</summary>
				<div class="card card-body mt-2 p-3" style="min-width: min(90vw, 320px);">
					<?=csrf()?>
					<label class="form-check">
						<input class="form-check-input" type="checkbox" data-ticket-notification-setting="notify_new_ticket">
						<span class="form-check-label">Play sound for assigned tickets</span>
					</label>
					<label class="form-check">
						<input class="form-check-input" type="checkbox" data-ticket-notification-setting="notify_new_reply">
						<span class="form-check-label">Play sound for new replies</span>
					</label>
					<label class="form-check mb-0">
						<input class="form-check-input" type="checkbox" data-ticket-notification-setting="sound_enabled">
						<span class="form-check-label">Enable notification sounds</span>
					</label>
					<div class="small text-muted mt-2" data-ticket-notification-feedback role="status" aria-live="polite"></div>
				</div>
			</details>
		</div>
	</div>

<div class="tickets-table-shell">
<div id="tickets-filter-feedback" class="visually-hidden" role="status" aria-live="polite"></div>
<div class="table-responsive" id="tickets-table-container">
	<table class="table table-hover align-middle">
		<thead>
			<tr>
				<th class="d-lg-none">Details</th>
				<th class="d-lg-none">Status</th>
				<th class="d-lg-none text-end">Actions</th>

				<th class="d-none d-lg-table-cell">ID / Date</th>
				<th class="d-none d-lg-table-cell">Subject</th>
				<th class="d-none d-lg-table-cell">Parties involved</th>
				<th class="d-none d-lg-table-cell"></th>
			</tr>
		</thead>
			<tbody>
			<?php if(!empty($rows)): $id = 0; ?>
				<?php foreach($rows as $row): $id ++;?>
						<?php
							$ticketId = esc($row->id ?? '');
							$subject = esc($row->subject ?? '');
							$lastActivityRaw = (string)($row->date_created ?? '');
							foreach ([(string)($row->date_updated ?? ''), (string)($row->last_response_date ?? '')] as $activityDate) {
								if ($activityDate !== '' && strtotime($activityDate) !== false
									&& (strtotime($activityDate) > (strtotime($lastActivityRaw) ?: 0))) {
									$lastActivityRaw = $activityDate;
								}
							}
							$lastActivity = get_date_time($lastActivityRaw);
							$preview = trim(preg_replace('/\s+/', ' ', strip_tags((string)($row->description ?? ''))));
							$assignedNamesLabel = trim((string)($row->assigned_names ?? ''));
							if ($assignedNamesLabel === '') {
								$assignedName = trim(($row->assigned_first_name ?? '') . ' ' . ($row->assigned_last_name ?? ''));
								$assignedNamesLabel = $assignedName;
							}
							$assignedNamesLabel = $assignedNamesLabel !== '' ? $assignedNamesLabel : 'Unassigned';
						?>
						<tr>
							<td class="d-lg-none">
								<div class="d-flex align-items-center justify-content-between gap-2">
									<a class="ticket-id-link" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/view/<?=$row->id?>">
										#<?=$ticketId?> · <?=$subject?>
									</a>
									<?php if (($row->unseen_responses ?? 0) > 0): ?>
										<span class="badge fw-bolder rounded-pill ticket-unseen-count" data-notification-urgency="serious"><?= (int)$row->unseen_responses ?> new</span>
									<?php endif; ?>
								</div>
								<?php if ($preview !== ''): ?><div class="ticket-preview"><?=esc($preview)?></div><?php endif; ?>
								<div class="small text-muted">Sent by: <?=esc(trim(($row->user_first_name ?? '') . ' ' . ($row->user_last_name ?? '')))?> <?=tickets_online_indicator_html($row->created_by ?? 0, $onlineUserIds ?? [])?></div>
								<div class="small text-muted">Assigned to: <?=esc($assignedNamesLabel)?></div>
								<div class="small text-muted">Priority: <?=esc(ucfirst((string)($row->priority ?? 'normal')))?></div>
								<?php if (!empty($row->due_date)): ?><div class="small text-muted">Due: <?=esc(get_date_time($row->due_date))?></div><?php endif ?>
								<div class="ticket-last-activity">Last activity: <?=esc($lastActivity)?></div>
							</td>
							<td class="d-lg-none">
								<?php
									$status = strtolower(trim($row->status ?? ''));
									switch ($status) {
										case 'in progress':
											$badgeClass = 'badge bg-success';
											break;
										case 'open':
											$badgeClass = 'badge bg-primary';
											break;
										case 'closed':
											$badgeClass = 'badge bg-dark text-white';
											break;
										default:
											$badgeClass = 'badge bg-secondary';
											break;
									}
								?>
								<div>
									<span class="<?= $badgeClass ?>"><?= esc($row->status ?? 'Unknown') ?></span>
								</div>
							</td>
							<td class="d-lg-none text-end">
								<div class="d-flex justify-content-end gap-2 flex-wrap">
									<?php if(user_can("view_tickets")):?>
										<a class="btn btn-primary btn-sm" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/view/<?=$row->id?>" title="View">
											<i class="fa-solid fa-eye" aria-hidden="true"></i><span class="ticket-action-label">Open</span>
										</a>
									<?php endif;?>
									<?php if(user_can('edit_tickets') AND ($row->status !== 'Closed')):?>
										<a class="btn btn-warning btn-sm" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/edit/<?=$row->id?>" title="Update">
											<i class="fa-solid fa-pen-to-square"></i>
										</a>
									<?php endif;?>
								</div>
							</td>

							<td class="d-none d-lg-table-cell text-nowrap">
								<a class="ticket-id-link" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/view/<?=$row->id?>">
									<span class="ticket-row-id">#<?=esc($row->id ?? '')?></span>
								</a>
								<div class="small text-muted"><?=get_date_time($row->date_created ?? '')?></div>
							</td>

							<td class="d-none d-lg-table-cell">
							    <?php
							        // Determine badge class based on transaction status
							        $status = strtolower(trim($row->status ?? ''));
							        switch ($status) {
							            case 'in progress':
							                $badgeClass = 'badge bg-success';
							                break;
							            case 'open':
							                $badgeClass = 'badge bg-primary';
							                break;
							            case 'closed':
							                $badgeClass = 'badge bg-dark text-white';
							                break;
							            default:
							                $badgeClass = 'badge bg-secondary';
							                break;
							        }
							    ?>
								<div class="ticket-subject-line">
									<a class="ticket-subject-link" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/view/<?=$row->id?>">
										<?=esc($row->subject ?? '')?>
									</a>
									<span class="<?= $badgeClass ?>"><?= esc($row->status ?? 'Unknown') ?></span>
									<?php if (($row->unseen_responses ?? 0) > 0): ?>
										<span class="badge fw-bolder rounded-pill ticket-unseen-count" data-notification-urgency="serious"><?= (int)$row->unseen_responses ?> new replies</span>
									<?php endif ?>
									<?php
										$priorityClasses = ['low' => 'text-bg-light', 'normal' => 'text-bg-info', 'high' => 'text-bg-warning', 'urgent' => 'text-bg-danger'];
										$rowPriority = strtolower((string)($row->priority ?? 'normal'));
									?>
									<span class="badge rounded-pill <?=esc($priorityClasses[$rowPriority] ?? 'text-bg-info')?>"><?=esc(ucfirst($rowPriority))?></span>
								</div>
								<?php if ($preview !== ''): ?><div class="ticket-preview"><?=esc($preview)?></div><?php endif; ?>
								<?php if (!empty($row->due_date)): ?><div class="small text-muted mt-1"><i class="fa-regular fa-calendar me-1" aria-hidden="true"></i>Due <?=esc(get_date_time($row->due_date))?></div><?php endif ?>
							</td>
							<td class="large-screen d-none d-lg-table-cell">
								<div class="ticket-parties">
								<div class="ticket-party">
									<span><img src="<?=get_image($row->user_image)?>" alt=""></span>
									<span class="ticket-party-label">Sent by:</span>
									<?=esc(trim(($row->user_first_name ?? '') . ' ' . ($row->user_last_name ?? '')))?> <?=tickets_online_indicator_html($row->created_by ?? 0, $onlineUserIds ?? [])?>

								</div>
								<div class="ticket-party">
									<span><img src="<?=get_image($row->assigned_image)?>" alt=""></span>
									<span class="ticket-party-label">Assigned to:</span>
									<?=esc($assignedNamesLabel)?>
								</div>
								<div class="ticket-last-activity">Last activity: <?=esc($lastActivity)?></div>
								</div>

							</td>

							<td class="d-none d-lg-table-cell text-end">
								<div class="d-flex justify-content-end gap-2 flex-wrap">
									<?php if(user_can("view_tickets")):?>
										<a class="btn btn-primary btn-sm" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>/view/<?=$row->id?>" title="View">
											<i class="fa-solid fa-eye" aria-hidden="true"></i><span class="ticket-action-label">Open</span>
										</a>
									<?php endif;?>
								</div>
							</td>
						</tr>
					<?php endforeach?>
			<?php else:?>
				<tr>
					<td colspan="3" class="d-lg-none text-center text-muted py-5">
						<i class="fa-regular fa-folder-open d-block fs-3 mb-2" aria-hidden="true"></i>
						<strong class="d-block text-body"><?=$hasTicketFilters ? 'No tickets match these filters.' : 'No tickets yet.'?></strong>
						<span><?=$hasTicketFilters ? 'Try changing your search or filters to see more tickets.' : 'Tickets you create or receive will appear here.'?></span>
					</td>
					<td colspan="4" class="d-none d-lg-table-cell text-center text-muted py-5">
						<i class="fa-regular fa-folder-open d-block fs-3 mb-2" aria-hidden="true"></i>
						<strong class="d-block text-body"><?=$hasTicketFilters ? 'No tickets match these filters.' : 'No tickets yet.'?></strong>
						<span><?=$hasTicketFilters ? 'Try changing your search or filters to see more tickets.' : 'Tickets you create or receive will appear here.'?></span>
					</td>
				</tr>
			<?php endif?>
			</tbody>
			</table>
</div>
<div class="tickets-pager-wrap d-flex justify-content-end">
	<div id="tickets-pager"
		data-page="<?=$pager->page_number?>"
		data-per-page="<?=$perPage?>"
		data-total="<?=$totalCount?>"
		data-extras="2"
	></div>
</div>
</div>
</div>

	<?php if(!$isAjax): ?>
	<script>
		(function(){
			const buildUrl = (overrides) => {
				const u = new URL(window.location.href);
				u.searchParams.set('ajax', '1');
				if (overrides) {
					Object.keys(overrides).forEach((k) => {
						const v = overrides[k];
						if (v === null || v === undefined || v === '') {
							u.searchParams.delete(k);
						} else {
							u.searchParams.set(k, String(v));
						}
					});

					document.addEventListener('change', function(e){
						const filter = e.target.closest('#tickets-filter-priority, #tickets-filter-assignee');
						if (!filter) return;
						const priority = document.getElementById('tickets-filter-priority');
						const assignee = document.getElementById('tickets-filter-assignee');
						fetchAndReplace(buildUrl({
							priority: priority && priority.value !== 'all' ? priority.value : null,
							assignee: assignee ? assignee.value : null,
							page: 1
						}));
					});
				}
				return u;
			};

			const setHistory = (u) => {
				const h = new URL(u.toString());
				h.searchParams.delete('ajax');
				window.history.pushState({}, '', h.toString());
			};

			const renderPager = () => {
				const pager = document.getElementById('tickets-pager');
				if (!pager) return;
				const page = parseInt(pager.getAttribute('data-page') || '1', 10) || 1;
				const perPage = parseInt(pager.getAttribute('data-per-page') || '10', 10) || 10;
				const total = parseInt(pager.getAttribute('data-total') || '0', 10) || 0;
				const extras = parseInt(pager.getAttribute('data-extras') || '2', 10) || 2;
				const totalPages = Math.max(1, Math.ceil(total / Math.max(1, perPage)));
				const current = Math.min(Math.max(1, page), totalPages);

				let start = current - extras;
				let end = current + extras;
				if (start < 1) start = 1;
				if (end > totalPages) end = totalPages;

				const mkBtn = (label, targetPage, disabled, active) => {
					const li = document.createElement('li');
					li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');
					const a = document.createElement('a');
					a.className = 'page-link';
					a.href = '#';
					a.textContent = label;
					if (!disabled) a.setAttribute('data-page', String(targetPage));
					li.appendChild(a);
					return li;
				};

				const nav = document.createElement('nav');
				nav.setAttribute('aria-label', 'Tickets pages');
				const ul = document.createElement('ul');
				ul.className = 'pagination mb-0';

				ul.appendChild(mkBtn('First', 1, current === 1));
				ul.appendChild(mkBtn('Prev', Math.max(1, current - 1), current === 1));
				for (let p = start; p <= end; p++) {
					ul.appendChild(mkBtn(String(p), p, false, p === current));
				}
				ul.appendChild(mkBtn('Next', Math.min(totalPages, current + 1), current === totalPages));
				ul.appendChild(mkBtn('Last', totalPages, current === totalPages));
				nav.appendChild(ul);
				pager.innerHTML = '';
				pager.appendChild(nav);
			};

			const fetchAndReplace = async (u) => {
				const shell = document.querySelector('.tickets-table-shell');
				const feedback = document.getElementById('tickets-filter-feedback');
				if (shell) shell.setAttribute('aria-busy', 'true');
				if (feedback) {
					feedback.classList.remove('visually-hidden');
					feedback.textContent = 'Loading tickets…';
				}
				try {
					const res = await fetch(u.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					if (!res.ok) throw new Error('Ticket filter request failed with status ' + res.status);
					const html = await res.text();
					const tmp = document.createElement('div');
					tmp.innerHTML = html;
					const root = tmp.querySelector('#tickets-ajax-root');
					if (root) {
						const currentToolbar = document.querySelector('.reversal-toolbar');
						const currentQuickViews = document.querySelector('.tickets-quick-views');
						const currentTable = document.getElementById('tickets-table-container');
						const currentPager = document.getElementById('tickets-pager');
						const newToolbar = root.querySelector('.reversal-toolbar');
						const newQuickViews = root.querySelector('.tickets-quick-views');
						const newTable = root.querySelector('#tickets-table-container');
						const newPager = root.querySelector('#tickets-pager');
						if (currentToolbar && newToolbar) currentToolbar.replaceWith(newToolbar);
						if (currentQuickViews && newQuickViews) currentQuickViews.replaceWith(newQuickViews);
						if (currentTable && newTable) currentTable.replaceWith(newTable);
						if (currentPager && newPager) currentPager.replaceWith(newPager);
						setHistory(u);
						renderPager();
						if (shell) shell.removeAttribute('aria-busy');
						if (feedback) feedback.textContent = 'Ticket list updated.';
						if (typeof window.__ticketsLoadNotificationPreferences === 'function') window.__ticketsLoadNotificationPreferences();
						window.setTimeout(() => {
							if (feedback) {
								feedback.textContent = '';
								feedback.classList.add('visually-hidden');
							}
						}, 2500);
					} else {
						throw new Error('Ticket filter response did not contain the ticket list.');
					}
				} catch (error) {
					console.error('Unable to apply ticket filters:', error);
					if (feedback) feedback.textContent = 'Unable to refresh tickets. Reloading…';
					const h = new URL(u.toString());
					h.searchParams.delete('ajax');
					window.location.href = h.toString();
				}
			};

			document.addEventListener('click', function(e){
				const quickView = e.target.closest('[data-ticket-view]');
				if (quickView) {
					fetchAndReplace(buildUrl({ view: quickView.dataset.ticketView, page: 1 }));
					return;
				}
				const a = e.target.closest('#tickets-pager .page-link');
				if (!a) return;
				const page = a.getAttribute('data-page');
				if (!page) return;
				e.preventDefault();
				const u = buildUrl({ page: page });
				fetchAndReplace(u);
			});

			document.addEventListener('change', function(e){
				const sel = e.target.closest('#tickets-per-page');
				if (!sel) return;
				const u = buildUrl({ per_page: sel.value, page: 1 });
				fetchAndReplace(u);
			});

			document.addEventListener('change', function(e){
				const statusSel = e.target.closest('#tickets-filter-status');
				if (!statusSel) return;
				const u = buildUrl({ status: statusSel.value, page: 1 });
				fetchAndReplace(u);
			});

			document.addEventListener('change', function(e){
				const dateFrom = e.target.closest('#tickets-filter-date-from');
				const dateTo = e.target.closest('#tickets-filter-date-to');
				if (!dateFrom && !dateTo) return;
				const df = document.getElementById('tickets-filter-date-from');
				const dt = document.getElementById('tickets-filter-date-to');
				const u = buildUrl({ date_from: df ? df.value : null, date_to: dt ? dt.value : null, page: 1 });
				fetchAndReplace(u);
			});

			document.addEventListener('click', function(e){
				const btn = e.target.closest('#tickets-reset-filters');
				if (!btn) return;
				e.preventDefault();
				const u = buildUrl({ find: null, status: null, priority: null, assignee: null, date_from: null, date_to: null, view: 'all', page: 1 });
				fetchAndReplace(u);
			});

			document.addEventListener('submit', function(e){
				const f = e.target.closest('#tickets-search-form');
				if (!f) return;
				e.preventDefault();
				const data = new FormData(f);
				const find = data.get('find');
				const per = document.getElementById('tickets-per-page');
				const statusSel = document.getElementById('tickets-filter-status');
				const df = document.getElementById('tickets-filter-date-from');
				const dt = document.getElementById('tickets-filter-date-to');
				const priority = document.getElementById('tickets-filter-priority');
				const assignee = document.getElementById('tickets-filter-assignee');
				const u = buildUrl({
					find: find,
					page: 1,
					per_page: per ? per.value : null,
					status: statusSel ? statusSel.value : null,
					date_from: df ? df.value : null,
					date_to: dt ? dt.value : null,
					priority: priority && priority.value !== 'all' ? priority.value : null,
					assignee: assignee ? assignee.value : null,
				});
				fetchAndReplace(u);
			});

			window.addEventListener('popstate', function(){
				const u = new URL(window.location.href);
				u.searchParams.set('ajax','1');
				fetchAndReplace(u);
			});

			renderPager();
		})();
	</script>
	<?=tickets_notification_script((int)($user_id ?? 0), $admin_route, $plugin_route)?>
	<?php endif; ?>

	<?php if($isAjax): ?>
		</div>
		<?php die; ?>
	<?php endif; ?>
<?php else:?>
	<div class="alert alert-danger text-center">
		Access denied. You dont have permission for this action
	</div>
<?php endif?>
