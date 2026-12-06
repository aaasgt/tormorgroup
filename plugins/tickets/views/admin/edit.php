<?php
/**
 * @var object $row
 * @var string $admin_route
 * @var string $plugin_route
 * @var array $vars
 */
?>
<?php if(user_can('edit_tickets')): ?>
	<?php
		$selectedRecipientIds = array_values(array_unique(array_filter(
			array_map('intval', $ticketRecipientIds ?? []),
			static fn($recipientId) => $recipientId > 0
		)));
		$eligibleRecipientIds = $eligibleTicketUserIds ?? [];
		if (empty($selectedRecipientIds) && (int)($row->assigned ?? 0) > 0) {
			$selectedRecipientIds = [(int)$row->assigned];
		}
		$currentStatus = strtolower(trim((string)old_value('status', (string)($row->status ?? 'Open'))));
		$ticketStatusOptions = [
			'Open' => ['fa-regular fa-folder-open', 'primary'],
			'In Progress' => ['fa-solid fa-spinner', 'success'],
			'Closed' => ['fa-solid fa-circle-check', 'secondary'],
		];
	?>
	<style>
		.ticket-edit-page {
			max-width:900px; margin:1.5rem auto; padding:clamp(1rem,3vw,2rem);
			border:1px solid var(--bs-border-color); border-radius:1rem;
			background:var(--bs-body-bg); box-shadow:0 .8rem 2rem rgba(20,35,60,.08);
		}
		.ticket-edit-heading {
			display:flex; align-items:center; gap:.9rem; margin:-.15rem 0 1.25rem;
			padding-bottom:1rem; border-bottom:1px solid var(--bs-border-color);
		}
		.ticket-edit-heading-icon {
			display:grid; width:3rem; height:3rem; flex:0 0 auto; place-items:center;
			border-radius:.9rem; color:#fff; background:var(--bs-primary);
			font-size:1.15rem; box-shadow:0 .45rem 1rem rgba(13,110,253,.2);
		}
		.ticket-edit-heading h1 { margin:0; font-size:1.35rem; font-weight:750; letter-spacing:-.03em; }
		.ticket-edit-heading p { margin:.2rem 0 0; color:var(--bs-secondary-color); font-size:.86rem; }
		.ticket-edit-section {
			padding:1rem; border:1px solid var(--bs-border-color);
			border-radius:.85rem; background:var(--bs-body-bg);
		}
		.ticket-edit-section + .ticket-edit-section { margin-top:1rem; }
		.ticket-edit-page .form-label {
			display:block; margin-bottom:.35rem; color:var(--bs-body-color);
			font-size:.875rem; font-weight:700;
		}
		.ticket-edit-help { margin:0 0 .75rem; color:var(--bs-secondary-color); font-size:.82rem; }
		.ticket-edit-page .form-control {
			min-height:2.8rem; border:1px solid var(--bs-border-color)!important;
			border-radius:.65rem!important; background:var(--bs-tertiary-bg);
		}
		.ticket-edit-page .form-control:focus {
			border-color:rgba(13,110,253,.65)!important;
			box-shadow:0 0 0 .2rem rgba(13,110,253,.13);
		}
		.ticket-edit-page .ticket-subject {
			display:inline-flex; align-items:center; gap:.45rem; padding:.45rem .75rem;
			border:1px solid rgba(13,110,253,.18); border-radius:999px;
			color:var(--bs-primary); background:rgba(13,110,253,.07);
			font-size:.86rem; font-weight:650;
		}
		.ticket-edit-page .ticket-badge-options { display:flex; flex-wrap:wrap; gap:.55rem; }
		.ticket-edit-page .ticket-option { position:relative; cursor:pointer; }
		.ticket-edit-page .ticket-option-input {
			position:absolute; width:1px; height:1px; opacity:0;
		}
		.ticket-edit-page .ticket-option-badge {
			display:inline-flex; min-height:2.55rem; align-items:center; gap:.5rem;
			padding:.55rem .85rem; border:1px solid var(--bs-border-color);
			border-radius:999px; color:var(--bs-body-color);
			background:var(--bs-body-bg); font-size:.85rem; font-weight:600;
			transition:transform .15s ease,border-color .15s ease,background-color .15s ease,box-shadow .15s ease;
		}
		.ticket-edit-page .ticket-option:hover .ticket-option-badge {
			transform:translateY(-1px); border-color:rgba(13,110,253,.45);
			box-shadow:0 .3rem .8rem rgba(20,35,60,.08);
		}
		.ticket-edit-page .ticket-option-input:checked + .ticket-option-badge {
			border-color:var(--bs-primary); color:var(--bs-primary);
			background:rgba(13,110,253,.09); box-shadow:inset 0 0 0 1px var(--bs-primary);
		}
		.ticket-edit-page .ticket-option-input:focus-visible + .ticket-option-badge {
			outline:3px solid rgba(13,110,253,.28); outline-offset:2px;
		}
		.ticket-edit-page .ticket-assignee-picker {
			padding:.85rem; border:1px solid var(--bs-border-color);
			border-radius:.75rem; background:var(--bs-tertiary-bg);
		}
		.ticket-edit-page .ticket-assignee-toolbar {
			display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; margin-bottom:.75rem;
		}
		.ticket-edit-page .ticket-assignee-search {
			min-height:2.5rem; flex:1 1 200px; padding:.5rem .7rem;
			border:1px solid var(--bs-border-color); border-radius:.6rem;
			background:var(--bs-body-bg); color:var(--bs-body-color);
		}
		.ticket-edit-page .ticket-assignee-list { display:flex; flex-wrap:wrap; gap:.5rem; }
		.ticket-edit-page .ticket-assignee-choice { position:relative; cursor:pointer; }
		.ticket-edit-page .ticket-assignee-input {
			position:absolute; width:1px; height:1px; opacity:0;
		}
		.ticket-edit-page .ticket-assignee-badge { min-height:2.65rem; padding:.45rem .75rem; }
		.ticket-edit-page .ticket-online-indicator {
			width:.55rem; height:.55rem; flex:0 0 auto; border-radius:50%;
			background:#98a2b3;
		}
		.ticket-edit-page .ticket-online-indicator.is-online {
			background:#198754; box-shadow:0 0 0 3px rgba(25,135,84,.12);
		}
		.ticket-edit-page .ticket-selected-assignees {
			display:flex; flex-wrap:wrap; gap:.4rem; margin:.75rem 0 0;
		}
		.ticket-edit-page .ticket-assignee-chip { font-size:.78rem; }
		.ticket-edit-page .ticket-form-actions {
			display:flex; justify-content:space-between; gap:.75rem;
			margin-top:1rem; padding-top:1rem; border-top:1px solid var(--bs-border-color);
		}
		.ticket-edit-page .progress { height:.55rem; border-radius:99px; }
		.ticket-edit-page .note-editor.note-frame,
		.ticket-edit-page .note-editor.note-airframe {
			overflow:hidden; border:1px solid var(--bs-border-color); border-radius:.65rem;
		}
		[data-bs-theme="dark"] .ticket-edit-page .ticket-option-badge { background:var(--bs-tertiary-bg); }
		@media (max-width:600px) {
			.ticket-edit-page { margin:.75rem auto; border-radius:.8rem; }
			.ticket-edit-page .ticket-form-actions .btn { flex:1 1 auto; }
		}
		@media (prefers-reduced-motion:reduce) {
			.ticket-edit-page .ticket-option-badge { transition:none; }
			.ticket-edit-page .ticket-option:hover .ticket-option-badge { transform:none; }
		}
	</style>
	<form onsubmit="page.submit(event)" method="post" enctype="multipart/form-data">		
		<div class="row g-3 ticket-edit-page">
			
			<?=csrf()?>

			<div class="ticket-edit-heading col-12">
				<span class="ticket-edit-heading-icon" aria-hidden="true"><i class="fa-solid fa-ticket"></i></span>
				<div>
					<h1>Update ticket</h1>
					<p>Adjust the request details, teammates, or status.</p>
				</div>
			</div>

			<div class="ticket-edit-section col-12">
				<label for="description" class="form-label">Description</label>
				<p class="ticket-edit-help">Add the details other teammates need to help.</p>
				<textarea rows="5" id="description" name="description" class="summernote form-control"><?=esc((string)old_value('description', $row->description ?? ''))?></textarea>
				<?php if(!empty($errors['description'])): ?>
					<small class="text-danger"><?=$errors['description']?></small>
				<?php endif ?>
			</div>
	 
			<div class="ticket-edit-section col-12">
				<label class="form-label">Ticket category</label>
				<div class="ticket-subject"><i class="fa-solid fa-tag" aria-hidden="true"></i><?=esc($row->subject ?? '')?></div>
				<input type="hidden" name="subject" id="subject" value="<?=esc((string)($row->subject ?? ''))?>">
			</div>

			<div class="ticket-edit-section col-12">
				<label class="form-label">Priority and due date</label>
				<p class="ticket-edit-help">Set a priority and optional target date to help everyone plan the work.</p>
				<div class="row g-3">
					<div class="col-sm-6">
						<div class="ticket-badge-options" role="radiogroup" aria-label="Ticket priority">
							<?php foreach(['low' => ['Low', 'fa-arrow-down'], 'normal' => ['Normal', 'fa-minus'], 'high' => ['High', 'fa-arrow-up'], 'urgent' => ['Urgent', 'fa-bolt']] as $priorityValue => [$priorityLabel, $priorityIcon]): ?>
								<label class="ticket-option">
									<input class="ticket-option-input" type="radio" name="priority" value="<?=$priorityValue?>" <?=strtolower((string)old_value('priority', $row->priority ?? 'normal')) === $priorityValue ? 'checked' : ''?> required>
									<span class="ticket-option-badge"><i class="fa-solid <?=$priorityIcon?>" aria-hidden="true"></i><?=esc($priorityLabel)?></span>
								</label>
							<?php endforeach ?>
						</div>
					</div>
					<div class="col-sm-6">
						<input class="form-control" type="date" name="due_date" aria-label="Ticket due date" value="<?=esc((string)old_value('due_date', $row->due_date ?? ''))?>">
					</div>
				</div>
			</div>

			<div class="ticket-edit-section col-12">
				<label class="form-label">Assigned teammates</label>
				<p class="ticket-edit-help">Select everyone who should receive and respond to this ticket. New assignees must have created a cashdrawer today; you can leave this empty to unassign it.</p>
				<div class="ticket-assignee-picker">
					<div class="ticket-assignee-toolbar">
						<span class="badge rounded-pill text-bg-primary" id="ticketAssigneeCount" role="status" aria-live="polite">0 selected</span>
						<input type="search" class="ticket-assignee-search" id="ticketAssigneeSearch" placeholder="Find a teammate..." aria-label="Search assignees">
						<button class="btn btn-sm btn-outline-primary rounded-pill" type="button" id="ticketSelectOnline">
							<i class="fa-solid fa-circle me-1" aria-hidden="true"></i>Select online (<?=count(array_filter($eligibleRecipientIds, static fn($recipientId) => tickets_user_is_online((int)$recipientId, $onlineUserIds ?? [])))?>)
						</button>
						<button class="btn btn-sm btn-outline-secondary rounded-pill" type="button" id="ticketClearAssignees">Clear</button>
					</div>
					<?php if(!empty($users)): ?>
						<div class="ticket-assignee-list" role="group" aria-label="Ticket assignees">
							<?php foreach($users as $user): ?>
								<?php
									$recipientId = (int)($user->id ?? 0);
									$name = trim((string)($user->first_name ?? '') . ' ' . (string)($user->last_name ?? ''));
									$name = $name !== '' ? $name : 'User #' . $recipientId;
									$isOnline = tickets_user_is_online($recipientId, $onlineUserIds ?? []);
									$isSelected = in_array($recipientId, $selectedRecipientIds, true);
									$isEligibleToday = in_array($recipientId, $eligibleRecipientIds, true);
								?>
								<label class="ticket-option ticket-assignee-choice" data-assignee-name="<?=esc(strtolower($name))?>" data-assignee-label="<?=esc($name)?>" data-online="<?=$isOnline ? '1' : '0'?>" data-eligible="<?=$isEligibleToday ? '1' : '0'?>">
									<input class="ticket-option-input ticket-assignee-input" type="checkbox" name="assigned[]" value="<?=$recipientId?>" <?=$isSelected ? 'checked' : ''?>>
									<span class="ticket-option-badge ticket-assignee-badge">
										<span class="ticket-online-indicator <?=$isOnline ? 'is-online' : ''?>" aria-hidden="true"></span>
										<?=esc($name)?>
										<?php if($isOnline): ?><span class="badge rounded-pill text-bg-success">Online</span><?php endif ?>
										<?php if(!$isEligibleToday): ?><span class="badge rounded-pill text-bg-secondary">Current assignee</span><?php endif ?>
									</span>
								</label>
							<?php endforeach ?>
						</div>
						<div class="ticket-selected-assignees" id="ticketSelectedAssignees" aria-label="Selected assignees"></div>
					<?php else: ?>
						<div class="alert alert-warning mb-0">No eligible teammates are available right now.</div>
					<?php endif ?>
				</div>
				<?php if(!empty($errors['assigned'])): ?>
					<small class="text-danger d-block mt-2"><?=$errors['assigned']?></small>
				<?php endif ?>
			</div>

			<div class="ticket-edit-section col-12">
				<label class="form-label">Status</label>
				<p class="ticket-edit-help">Choose the current stage of this request.</p>
				<div class="ticket-badge-options" role="radiogroup" aria-label="Ticket status">
					<?php foreach($ticketStatusOptions as $statusLabel => [$statusIcon, $statusColor]): ?>
						<label class="ticket-option">
							<input class="ticket-option-input" type="radio" name="status" value="<?=esc($statusLabel)?>" <?=$currentStatus === strtolower($statusLabel) ? 'checked' : ''?> required>
							<span class="ticket-option-badge"><i class="<?=$statusIcon?> ticket-status-icon text-<?=$statusColor?>" aria-hidden="true"></i><?=esc($statusLabel)?></span>
						</label>
					<?php endforeach ?>
				</div>
				<?php if(!empty($errors['status'])): ?>
					<small class="text-danger"><?=$errors['status']?></small>
				<?php endif ?>
			</div>

 
			<div class="progress my-1 d-none col-12">
	 			<div class="progress-bar" style="width:0%">0%</div>
	 		</div>
	 
			<div class="ticket-form-actions col-12">
				<a class="btn btn-outline-secondary" href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>">
					<i class="fa-solid fa-arrow-left me-1"></i>Back to tickets
				</a>
				<button class="btn btn-primary px-4" type="submit">
					<i class="fa-solid fa-check me-1"></i>Save changes
				</button>
			</div>
		</div>
	</form>

	<script type="text/javascript">
		function ticketSwal(title, message, icon) {
			if(window.basicAdminSwalAlert){
				return window.basicAdminSwalAlert(title, message, icon || 'info');
			}
			if(window.Swal && window.Swal.fire){
				return window.Swal.fire({title: title, text: message, icon: icon || 'info'});
			}
			console[(icon === 'error') ? 'error' : 'log']((title ? title + ': ' : '') + (message || ''));
			return Promise.resolve();
		}

		const initTicketEditPicker = function(){
			const form = document.querySelector('.ticket-edit-page')?.closest('form');
			if(!form) return;
			const inputs = Array.from(form.querySelectorAll('.ticket-assignee-input'));
			const count = document.getElementById('ticketAssigneeCount');
			const selectedWrap = document.getElementById('ticketSelectedAssignees');
			const updateSelected = function(){
				const selected = inputs.filter(input => input.checked);
				if(count) count.textContent = selected.length + (selected.length === 1 ? ' teammate selected' : ' teammates selected');
				if(!selectedWrap) return;
				selectedWrap.replaceChildren();
				selected.forEach(input => {
					const choice = input.closest('.ticket-assignee-choice');
					const name = choice?.dataset.assigneeLabel || 'Teammate';
					const chip = document.createElement('button');
					chip.type = 'button';
					chip.className = 'btn btn-sm btn-outline-primary rounded-pill ticket-assignee-chip';
					chip.textContent = name + ' ×';
					chip.setAttribute('aria-label', 'Remove ' + name);
					chip.addEventListener('click', function(){
						input.checked = false;
						input.dispatchEvent(new Event('change', {bubbles: true}));
					});
					selectedWrap.appendChild(chip);
				});
			};
			inputs.forEach(input => input.addEventListener('change', updateSelected));
			const search = document.getElementById('ticketAssigneeSearch');
			if(search) search.addEventListener('input', function(){
				const term = search.value.trim().toLowerCase();
				form.querySelectorAll('.ticket-assignee-choice').forEach(choice => {
					choice.classList.toggle('d-none', term !== '' && !String(choice.dataset.assigneeName || '').includes(term));
				});
			});
			const selectOnline = document.getElementById('ticketSelectOnline');
			if(selectOnline) selectOnline.addEventListener('click', function(){
				inputs.forEach(input => {
					const choice = input.closest('.ticket-assignee-choice');
					if(choice?.dataset.online === '1' && choice.dataset.eligible === '1') input.checked = true;
				});
				updateSelected();
			});
			const clear = document.getElementById('ticketClearAssignees');
			if(clear) clear.addEventListener('click', function(){
				inputs.forEach(input => { input.checked = false; });
				updateSelected();
			});
			updateSelected();
		};
		if(document.readyState === 'loading'){
			document.addEventListener('DOMContentLoaded', initTicketEditPicker, {once:true});
		}else{
			initTicketEditPicker();
		}

		var valid_image = true;
		var image_added = false;
		function display_image(e)
		{
			let allowed = ['image/jpeg','image/png','image/webp'];
			let file = e.currentTarget.files[0];

			if(!allowed.includes(file.type)){
				ticketSwal('Invalid File Type', "Only files of this type allowed: " + allowed.toString().replaceAll('image/',''), 'error');
				valid_image = false;
				image_added = false;
				return;
			}
			valid_image = true;
			image_added = true;
			e.currentTarget.parentNode.querySelector('img').src = URL.createObjectURL(file);
		}

		function submit_form(e)
		{
			if(!valid_image)
			{
				e.preventDefault()
				ticketSwal('Invalid Image', 'Please add a valid image', 'error');
				return;
			}
		}

		const page = {

			uploading: false,

			submit: function(e)
			{
				e.preventDefault();

				if(page.uploading){
					ticketSwal('Please Wait', 'Please wait while we upload', 'info');
					return;
				}
				if(!e.currentTarget.querySelector('input[name="status"]:checked')){
					ticketSwal('Choose a Status', 'Select a ticket status before saving.', 'error');
					return;
				}

				let inputs = e.currentTarget.querySelectorAll("input,select,textarea");

				const progress = e.currentTarget.querySelector('.progress');
				const progressBar = progress ? progress.querySelector('.progress-bar') : null;
				if (progress) progress.classList.remove('d-none');
				if (progressBar) {
					progressBar.style.width = '0%';
					progressBar.textContent = 'Saving... 0%';
				}

				let myform = new FormData();
				for (var i = 0; i < inputs.length; i++) {
					if(!inputs[i].name) continue;

					if(inputs[i].type == 'file'){
						if(image_added)
							myform.append(inputs[i].name,inputs[i].files[0]);
					}else if(inputs[i].type == 'checkbox' || inputs[i].type == 'radio'){
						if(inputs[i].checked)
							myform.append(inputs[i].name,inputs[i].value);
					}else{

						if(inputs[i].name == 'description' && inputs[i].value.trim() == ''){

							ticketSwal('Missing Description', 'A description is required!', 'error');
							return;
						}else
						if(inputs[i].name == 'subject' && inputs[i].value.trim() == ''){

							ticketSwal('Missing Subject', 'A subject is required!', 'error');
							return;
						}
						myform.append(inputs[i].name,inputs[i].value);
					}
				}

				page.uploading = true;
				let xhr = new XMLHttpRequest();

				xhr.addEventListener('readystatechange',function(e){

					if(xhr.readyState == 4)
					{
						page.uploading = false;
						if(progress) progress.classList.add('d-none');
						if(xhr.status == 200)
						{
							page.handleResult(xhr.responseText);
						}else{
							ticketSwal('Unable to Update Ticket', 'The update could not be saved. Please try again.', 'error');
						}
					}
				});

				xhr.upload.addEventListener('progress',function(e){

					let percent = Math.round((e.loaded / e.total) * 100);
					let prog = document.querySelector('.ticket-edit-page .progress-bar');
					if (prog) {
						prog.style.width = percent + '%';
						prog.textContent = 'Saving...' + percent + '%';
					}
				});
 
				xhr.open('post','',true);
				xhr.setRequestHeader('Accept', 'application/json');
				xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
				xhr.send(myform);
			},

			handleResult: function(result)
			{
				let obj;
				try {
					obj = JSON.parse(String(result || '').replace(/^\uFEFF/, '').trim());
				} catch(error) {
					ticketSwal('Unable to Update Ticket', 'The server returned an invalid response. Please try again.', 'error');
					console.error('Unable to parse ticket update response:', error);
					return;
				}
				if(obj && typeof obj == 'object')
				{
					if(obj.success)
					{
						ticketSwal('Ticket Updated', obj.message || 'Record updated successfully!', 'success').then(function(){
							window.location.href = '<?=ROOT?>/<?=$vars['admin_route']?>/<?=$vars['plugin_route']?>';
						});
					}else{
						const messages = [];
						for(key in obj.errors)
						{
							messages.push(obj.errors[key]);
						}
						ticketSwal('Unable to Update Ticket', messages.join("\n") || obj.message || 'Unable to update ticket.', 'error');
					}
				}else{
					ticketSwal('Unable to Update Ticket', obj.message || 'Please review the form and try again.', 'error');
				}
			},
 
		}

	</script>

	<!-- include libraries(jQuery, bootstrap) -->
	<script src="<?=plugin_http_path('assets/js/jquery-3.7.1.min.js')?>"></script>
	<!-- include summernote css/js -->
	<link href="<?=plugin_http_path('summernote-0.8.18-dist/summernote-lite.min.css')?>" rel="stylesheet">
	<script src="<?=plugin_http_path('summernote-0.8.18-dist/summernote-lite.min.js')?>"></script>

	<script type="text/javascript">
	    window.addEventListener('load', function () {
		    $(document).ready(function () {
		        $('.summernote').summernote({
		            placeholder: 'Your message content here ...',
		            tabsize: 2,
		            height: 150, // Adjust editor height
		            toolbar: [
		                ['style', ['style']], // Style dropdown
		                ['font', ['bold', 'italic', 'underline']], // Font styling
		                ['para', ['ul', 'ol', 'paragraph']], // List and paragraph options
		            ],
		            // Ensure content is correctly populated in the editor
		           callbacks: {
					    onInit: function() {
					        var descriptionContent = <?=json_encode(old_value('description', $row->description))?>;
					        $('.summernote').summernote('code', descriptionContent);
					    }
					}

		        });
		    });
		});

	</script>

<?php else: ?>
	<div class="alert alert-danger text-center">
		Access denied. You don’t have permission for this action.
	</div>
<?php endif ?>
