<?php
/**
 * @var string $admin_route
 * @var string $plugin_route
 * @var int $user_id
 * @var array $errors
 * @var array $users
 * @var array $onlineUserIds
 * @var array $onlineUserRows
 * @var array $subjectOptions
 */
?>
<?php if(user_can('add_tickets')): ?>
	<style>
		.ticket-create-wrap {
			max-width: 920px;
			margin: 1.5rem auto;
		}
		.ticket-create-card {
			overflow: hidden;
			border: 1px solid var(--bs-border-color);
			border-radius: 1rem;
			background: var(--bs-body-bg);
			box-shadow: 0 1rem 2.5rem rgba(20, 35, 60, .08);
		}
		.ticket-create-heading {
			display: flex;
			align-items: center;
			gap: 1rem;
			padding: clamp(1.25rem, 4vw, 2rem);
			border-bottom: 1px solid var(--bs-border-color);
			background: linear-gradient(120deg, rgba(13, 110, 253, .1), rgba(111, 66, 193, .06));
		}
		.ticket-create-heading-icon {
			display: grid;
			width: 3.25rem;
			height: 3.25rem;
			flex: 0 0 auto;
			place-items: center;
			border-radius: 1rem;
			background: var(--bs-primary);
			color: #fff;
			font-size: 1.3rem;
			box-shadow: 0 .5rem 1.25rem rgba(13, 110, 253, .22);
		}
		.ticket-create-heading h1 {
			margin: 0 0 .25rem;
			font-size: clamp(1.25rem, 3vw, 1.65rem);
			font-weight: 700;
			letter-spacing: -.025em;
		}
		.ticket-create-heading p {
			margin: 0;
			color: var(--bs-secondary-color);
		}
		.ticket-create-body {
			padding: clamp(1rem, 4vw, 2rem);
		}
		.ticket-create-form .form-label {
			margin-bottom: .45rem;
			font-size: .875rem;
			font-weight: 650;
			color: var(--bs-body-color);
		}
		.ticket-create-form .form-control,
		.ticket-create-form .form-select {
			min-height: 2.8rem;
			border-color: var(--bs-border-color);
			border-radius: .65rem;
			background-color: var(--bs-tertiary-bg);
		}
		.ticket-create-form .form-control:focus,
		.ticket-create-form .form-select:focus,
		.ticket-create-form .ticket-recipient-search:focus {
			border-color: rgba(13, 110, 253, .65);
			box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .13);
		}
		.ticket-choice-group {
			display: flex;
			flex-wrap: wrap;
			gap: .55rem;
		}
		.ticket-choice {
			position: relative;
			cursor: pointer;
		}
		.ticket-choice-input {
			position: absolute;
			width: 1px;
			height: 1px;
			opacity: 0;
		}
		.ticket-choice-badge {
			display: inline-flex;
			min-height: 2.45rem;
			align-items: center;
			gap: .5rem;
			padding: .55rem .85rem;
			border: 1px solid var(--bs-border-color);
			border-radius: 999px;
			background: var(--bs-body-bg);
			color: var(--bs-body-color);
			font-size: .875rem;
			font-weight: 600;
			transition: color .15s ease, background-color .15s ease, border-color .15s ease, box-shadow .15s ease, transform .15s ease;
		}
		.ticket-choice:hover .ticket-choice-badge {
			transform: translateY(-1px);
			border-color: rgba(13, 110, 253, .45);
			box-shadow: 0 .3rem .8rem rgba(20, 35, 60, .08);
		}
		.ticket-choice-input:checked + .ticket-choice-badge {
			border-color: var(--bs-primary);
			background: rgba(13, 110, 253, .1);
			color: var(--bs-primary);
			box-shadow: inset 0 0 0 1px var(--bs-primary);
		}
		.ticket-choice-input:focus-visible + .ticket-choice-badge {
			outline: 3px solid rgba(13, 110, 253, .28);
			outline-offset: 2px;
		}
		.ticket-subject-picker {
			display: grid;
			gap: .75rem;
			padding: 1rem;
			border: 1px solid var(--bs-border-color);
			border-radius: .85rem;
			background: var(--bs-tertiary-bg);
		}
		.ticket-subject-toolbar {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			gap: .5rem .75rem;
		}
		.ticket-subject-search {
			min-height: 2.65rem;
			border-color: var(--bs-border-color);
			border-radius: .65rem !important;
			background: var(--bs-body-bg);
		}
		.ticket-subject-search-count {
			flex: 0 0 auto;
			color: var(--bs-secondary-color);
			font-size: .78rem;
		}
		.ticket-subject-selected {
			min-height: 1.2rem;
			color: var(--bs-secondary-color);
			font-size: .8rem;
		}
		.ticket-recipient-picker {
			padding: 1rem;
			border: 1px solid var(--bs-border-color);
			border-radius: .85rem;
			background: var(--bs-tertiary-bg);
		}
		.ticket-recipient-toolbar {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			gap: .55rem;
			margin-bottom: .85rem;
		}
		.ticket-recipient-selection {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			gap: .5rem;
			margin-right: .25rem;
		}
		.ticket-selected-recipients {
			display: flex;
			flex-wrap: wrap;
			gap: .4rem;
			margin: 0 0 .85rem;
		}
		.ticket-recipient-search {
			min-height: 2.55rem;
			flex: 1 1 210px;
			border: 1px solid var(--bs-border-color);
			border-radius: .65rem;
			background: var(--bs-body-bg);
			color: var(--bs-body-color);
			padding: .55rem .75rem;
		}
		.ticket-recipient-list {
			display: flex;
			flex-wrap: wrap;
			gap: .55rem;
		}
		.ticket-recipient-choice { display: inline-flex; }
		.ticket-recipient-badge {
			min-height: 2.7rem;
			padding: .45rem .8rem .45rem .5rem;
		}
		.ticket-recipient-indicator {
			display: inline-block;
			width: .55rem;
			height: .55rem;
			flex: 0 0 auto;
			border-radius: 50%;
			background: #98a2b3;
		}
		.ticket-recipient-indicator.is-online {
			background: #198754;
			box-shadow: 0 0 0 3px rgba(25, 135, 84, .12);
		}
		.ticket-create-section-title {
			margin: 0 0 .55rem;
			font-size: .9rem;
			font-weight: 700;
		}
		.ticket-create-section-help {
			margin: 0 0 .75rem;
			color: var(--bs-secondary-color);
			font-size: .82rem;
		}
		[data-bs-theme="dark"] .ticket-choice-badge {
			background: var(--bs-tertiary-bg);
		}
		@media (prefers-reduced-motion: reduce) {
			.ticket-choice-badge { transition: none; }
			.ticket-choice:hover .ticket-choice-badge { transform: none; }
		}
		.ticket-create-online {
			padding: .8rem 1rem;
			border: 1px solid rgba(13, 110, 253, .14);
			border-radius: .75rem;
			background: rgba(13, 110, 253, .045);
		}
		.ticket-create-actions {
			display: flex;
			justify-content: space-between;
			gap: .75rem;
			padding-top: 1rem;
			border-top: 1px solid var(--bs-border-color);
		}
		.ticket-online-dot{
			display:inline-block;
			width:8px;
			height:8px;
			border-radius:50%;
			background:#198754;
			margin-right:4px;
		}
		.ticket-create-wrap .note-editor.note-frame,
		.ticket-create-wrap .note-editor.note-airframe {
			background: var(--bs-body-bg, #fff);
			color: var(--bs-body-color, #212529);
			border: 1px solid var(--bs-border-color, #dee2e6);
			border-radius: .65rem;
			overflow: hidden;
		}
		.ticket-create-wrap .note-editor .note-editing-area,
		.ticket-create-wrap .note-editor .note-editing-area .note-editable {
			background: var(--bs-body-bg, #fff) !important;
			color: var(--bs-body-color, #212529) !important;
		}
		.ticket-create-wrap .note-editor .note-editing-area .note-editable *,
		.ticket-create-wrap .note-editor .note-editing-area .note-editable p,
		.ticket-create-wrap .note-editor .note-editing-area .note-editable div {
			color: inherit !important;
		}
		.ticket-create-wrap .note-editor .note-placeholder {
			color: var(--bs-secondary-color, #6c757d) !important;
		}
		[data-bs-theme="dark"] .ticket-create-wrap .note-editor.note-frame,
		[data-bs-theme="dark"] .ticket-create-wrap .note-editor.note-airframe,
		body.dark .ticket-create-wrap .note-editor.note-frame,
		body.dark .ticket-create-wrap .note-editor.note-airframe,
		.dark-mode .ticket-create-wrap .note-editor.note-frame,
		.dark-mode .ticket-create-wrap .note-editor.note-airframe {
			background: #212529;
			color: #f8f9fa;
			border-color: #495057;
		}
		[data-bs-theme="dark"] .ticket-create-wrap .note-editor .note-editing-area,
		[data-bs-theme="dark"] .ticket-create-wrap .note-editor .note-editing-area .note-editable,
		body.dark .ticket-create-wrap .note-editor .note-editing-area,
		body.dark .ticket-create-wrap .note-editor .note-editing-area .note-editable,
		.dark-mode .ticket-create-wrap .note-editor .note-editing-area,
		.dark-mode .ticket-create-wrap .note-editor .note-editing-area .note-editable {
			background: #212529 !important;
			color: #f8f9fa !important;
		}
		[data-bs-theme="dark"] .ticket-create-wrap .note-editor .note-placeholder,
		body.dark .ticket-create-wrap .note-editor .note-placeholder,
		.dark-mode .ticket-create-wrap .note-editor .note-placeholder {
			color: #adb5bd !important;
		}
	</style>
	<div class="ticket-create-wrap">
	<form class="ticket-create-form" onsubmit="page.submit(event)" method="post" enctype="multipart/form-data">
		<div class="ticket-create-card">
			<?=csrf()?>
			<input type="hidden" name="status" value="Open">
			<div class="ticket-create-heading">
				<span class="ticket-create-heading-icon" aria-hidden="true"><i class="fa-solid fa-ticket"></i></span>
				<div>
					<h1>Create a ticket</h1>
					<p>Tell the right person what you need help with.</p>
				</div>
			</div>
			<div class="ticket-create-body">
				<div class="ticket-create-online mb-4">
					<?=tickets_online_users_strip_html($onlineUserRows ?? [])?>
				</div>
	 
			<div class="mb-4">
				<div class="form-label">Subject</div>
				<p class="ticket-create-section-help">Choose the category that best fits your request.</p>
				<?php $subjectOptions = $subjectOptions ?? []; $oldSubject = old_value('subject'); ?>
				<div class="ticket-subject-picker">
					<?php if(!empty($subjectOptions)):?>
						<div class="ticket-subject-toolbar">
							<div class="input-group">
								<span class="input-group-text bg-body"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
								<input type="search" class="form-control ticket-subject-search" id="ticketSubjectSearch"
									placeholder="Search categories (e.g. Cash pickup)" aria-label="Search ticket subjects"
									aria-controls="ticketSubjectChoices" autocomplete="off">
								<button class="btn btn-outline-secondary" type="button" id="ticketSubjectSearchClear"
									aria-label="Clear subject search" title="Clear search" hidden>
									<i class="fa-solid fa-xmark" aria-hidden="true"></i>
								</button>
							</div>
							<span class="ticket-subject-search-count" id="ticketSubjectSearchCount" role="status" aria-live="polite"></span>
						</div>
						<div class="ticket-subject-selected" id="ticketSelectedSubject" aria-live="polite">No category selected</div>
						<div class="ticket-choice-group" id="ticketSubjectChoices" role="radiogroup" aria-label="Ticket subject">
							<?php foreach($subjectOptions as $opt): $opt = (string)$opt; $isSelected = $oldSubject === $opt;?>
								<label class="ticket-choice ticket-subject-choice" data-subject-name="<?=esc(strtolower($opt))?>">
									<input class="ticket-choice-input" type="radio" name="subject" value="<?=esc($opt)?>" <?=$isSelected?'checked':''?>>
									<span class="ticket-choice-badge"><i class="fa-solid fa-tag" aria-hidden="true"></i><?=esc($opt)?></span>
								</label>
							<?php endforeach;?>
						</div>
						<div class="alert alert-light border small mb-0 d-none" id="ticketSubjectNoResults" role="status">
							No matching categories. Try a different search.
						</div>
					<?php else: ?>
						<div class="text-warning small">No ticket subjects are currently available.</div>
					<?php endif;?>
				</div>
				<?php if(!empty($errors['subject'])): ?>
				  <small class="text-danger"><?=esc((string)$errors['subject'])?></small>
				<?php endif ?>
			</div>

			<div class="mb-4">
				<div class="form-label">Send to</div>
				<p class="ticket-create-section-help">Select one or more teammates to receive and respond to this ticket.</p>
				<div class="ticket-recipient-picker">
					<div class="ticket-recipient-toolbar">
						<div class="ticket-recipient-selection">
							<span id="ticketRecipientCount" class="badge rounded-pill text-bg-primary" role="status" aria-live="polite">No recipients selected</span>
						</div>
						<input type="search" class="ticket-recipient-search" id="ticketRecipientSearch" placeholder="Find a teammate..." aria-label="Search ticket recipients">
						<button class="btn btn-sm btn-outline-primary rounded-pill" type="button" id="ticketSelectOnline" <?=empty($users)?'disabled':''?>>
							<i class="fa-solid fa-circle me-1" aria-hidden="true"></i>Select online (<?=count(array_filter($users ?? [], static fn($user) => tickets_user_is_online((int)($user->id ?? 0), $onlineUserIds ?? [])))?>)
						</button>
						<button class="btn btn-sm btn-outline-secondary rounded-pill" type="button" id="ticketClearRecipients">Clear</button>
					</div>
					<?php if(!empty($users)):?>
						<div class="ticket-recipient-list" role="group" aria-label="Ticket recipients">
							<?php foreach ($users as $user): ?>
								<?php
									$recipientId = (int)($user->id ?? 0);
									$isOnline = tickets_user_is_online($recipientId, $onlineUserIds ?? []);
									$name = trim((string)($user->first_name ?? '') . ' ' . (string)($user->last_name ?? ''));
									$name = $name !== '' ? $name : 'User #' . $recipientId;
								?>
								<label class="ticket-choice ticket-recipient-choice" data-recipient-name="<?=esc(strtolower($name))?>" data-recipient-label="<?=esc($name)?>" data-online="<?=$isOnline?'1':'0'?>">
									<input class="ticket-choice-input ticket-recipient-input" type="checkbox" name="assigned[]" value="<?=$recipientId?>">
									<span class="ticket-choice-badge ticket-recipient-badge">
										<span class="ticket-recipient-indicator <?=$isOnline?'is-online':''?>" aria-hidden="true"></span>
										<span><?=esc($name)?></span>
										<?php if($isOnline): ?><span class="badge rounded-pill text-bg-success">Online</span><?php endif; ?>
									</span>
								</label>
							<?php endforeach;?>
						</div>
						<div class="ticket-selected-recipients" id="ticketSelectedRecipients" aria-label="Selected recipients">
							<span class="small text-muted">Selected recipients will appear here.</span>
						</div>
						<p class="small text-muted mb-0">Recipients need a cashdrawer created today.</p>
					<?php else: ?>
						<div class="alert alert-warning mb-0">No users have created a cashdrawer today.</div>
					<?php endif; ?>
				</div>
                <?php if(!empty($errors['assigned'])): ?>
                    <small class="text-danger"><?=esc((string)$errors['assigned'])?></small>
                <?php endif ?>
            </div>

			<div class="mb-4">
			  <label for="description" class="form-label">Description:</label>
			  <textarea rows="5" id="description" name="description" class="summernote form-control"><?=esc((string)old_value('description'))?></textarea>
				<?php if(!empty($errors['description'])): ?>
				  <small class="text-danger"><?=esc((string)$errors['description'])?></small>
				<?php endif ?>
			</div>

			<?php if(!empty($errors['status'])): ?>
				<div class="alert alert-danger" role="alert"><?=esc((string)$errors['status'])?></div>
			<?php endif ?>
 
	 		<div class="progress my-3 d-none" aria-label="Saving ticket">
	 			<div class="progress-bar" style="width:0%">0%</div>
	 		</div>
	 
			<div class="ticket-create-actions">
				<a href="<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>">
					<span class="btn btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back to tickets</span>
				</a>
				<button class="btn btn-primary px-4" type="submit">
					<i class="fa-solid fa-paper-plane me-1"></i>Create ticket
				</button>
			</div>
			</div>
		</div>
	</form>
	</div>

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
				const form = e.currentTarget;
				const progress = form.querySelector('.progress');
				const progressBar = form.querySelector('.progress-bar');

				if(page.uploading){
					ticketSwal('Please Wait', 'Please wait while we upload', 'info');
					return;
				}

				if(!form.querySelector('input[name="subject"]:checked')){
					ticketSwal('Choose a Subject', 'Select a ticket subject before continuing.', 'error');
					return;
				}
				if(!form.querySelector('input[name="assigned[]"]:checked')){
					ticketSwal('Choose Recipients', 'Select at least one teammate to receive this ticket.', 'error');
					return;
				}

				let inputs = form.querySelectorAll("input,select,textarea");

				if(progress && progressBar){
					progressBar.style.width = '0%';
					progressBar.textContent = 'Saving...0%';
					progress.classList.remove('d-none');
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

						if(inputs[i].name == 'title' && inputs[i].value.trim() == ''){

							ticketSwal('Missing Title', 'A title is required!', 'error');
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
						if(progress){
							progress.classList.add('d-none');
						}
						page.handleResult(xhr.responseText, xhr.status);
					}
				});

				xhr.upload.addEventListener('progress',function(e){

					let percent = Math.round((e.loaded / e.total) * 100);
					if(progressBar){
						progressBar.style.width = percent + '%';
						progressBar.textContent = 'Saving...' + percent + '%';
					}
				});
 
				xhr.open('post','',true);
				xhr.setRequestHeader('Accept', 'application/json');
				xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
				xhr.send(myform);
			},

			handleResult: function(result, status)
			{
				let obj;
				const responseText = String(result || '').replace(/^\uFEFF/, '').trim();
				try{
					obj = JSON.parse(responseText);
				}catch(error){
					obj = null;
					const start = responseText.indexOf('{');
					const last = responseText.lastIndexOf('}');
					if(start !== -1 && last > start){
						try{
							obj = JSON.parse(responseText.slice(start, last + 1));
						}catch(parseError){}
					}
				}
				if(!obj || typeof obj !== 'object'){
					const plainText = responseText.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
					const detail = plainText && !plainText.startsWith('{')
						? plainText.slice(0, 300)
						: '';
					const message = detail || (status && status !== 200
						? 'The server could not add the ticket. Please try again.'
						: 'The server returned an invalid response. Please try again.');
					ticketSwal('Unable to Add Ticket', message, 'error');
					return;
				}
				if(obj.success){
						const done = function(){
							window.location.href = '<?=ROOT?>/<?=$admin_route?>/<?=$plugin_route?>';
						};
						if(window.basicAdminSwalAlert){
							window.basicAdminSwalAlert('Ticket Added', obj.message || 'Record added successfully!', 'success').then(done);
						}else if(window.Swal && window.Swal.fire){
							window.Swal.fire({icon: 'success', title: 'Ticket Added', text: obj.message || 'Record added successfully!'}).then(done);
						}else{
							done();
						}
					}else{
						const errors = [];
						for(const key in (obj.errors || {})) errors.push(obj.errors[key]);
						const message = errors.join("\n") || obj.message || 'Unable to add ticket.';
						if(window.basicAdminSwalAlert){
							window.basicAdminSwalAlert('Unable to Add Ticket', message, 'error');
						}else if(window.Swal && window.Swal.fire){
							window.Swal.fire({icon: 'error', title: 'Unable to Add Ticket', text: message});
						}else{
							ticketSwal('Unable to Add Ticket', message, 'error');
						}
					}
			},
 
		}

		const initTicketRecipientPicker = function(){
			const form = document.querySelector('.ticket-create-form');
			if(!form) return;
			const subjectSearch = document.getElementById('ticketSubjectSearch');
			const subjectChoices = Array.from(form.querySelectorAll('.ticket-subject-choice'));
			const subjectCount = document.getElementById('ticketSubjectSearchCount');
			const subjectEmpty = document.getElementById('ticketSubjectNoResults');
			const clearSubjectSearch = document.getElementById('ticketSubjectSearchClear');
			const selectedSubject = document.getElementById('ticketSelectedSubject');
			const updateSubjectPicker = function(){
				const term = subjectSearch ? subjectSearch.value.trim().toLowerCase() : '';
				let visibleCount = 0;
				subjectChoices.forEach(choice => {
					const matches = term === '' || String(choice.dataset.subjectName || '').includes(term);
					choice.classList.toggle('d-none', !matches);
					if(matches) visibleCount++;
				});
				if(subjectCount) {
					subjectCount.textContent = visibleCount + (visibleCount === 1 ? ' category' : ' categories');
				}
				if(subjectEmpty) subjectEmpty.classList.toggle('d-none', visibleCount > 0);
				if(clearSubjectSearch && subjectSearch) clearSubjectSearch.hidden = subjectSearch.value.trim() === '';
				if(selectedSubject) {
					const selectedInput = form.querySelector('input[name="subject"]:checked');
					selectedSubject.textContent = selectedInput
						? 'Selected category: ' + selectedInput.value
						: 'No category selected';
				}
			};
			if(subjectSearch) subjectSearch.addEventListener('input', updateSubjectPicker);
			if(clearSubjectSearch && subjectSearch) {
				clearSubjectSearch.addEventListener('click', function(){
					subjectSearch.value = '';
					updateSubjectPicker();
					subjectSearch.focus();
				});
			}
			form.querySelectorAll('input[name="subject"]').forEach(input => {
				input.addEventListener('change', updateSubjectPicker);
			});
			updateSubjectPicker();

			const countLabel = document.getElementById('ticketRecipientCount');
			const selectedRecipients = document.getElementById('ticketSelectedRecipients');
			const recipientInputs = Array.from(form.querySelectorAll('.ticket-recipient-input'));
			const updateRecipientCount = function(){
				const selected = recipientInputs.filter(input => input.checked);
				const count = selected.length;
				if(countLabel) {
					countLabel.textContent = count === 0
						? '0 selected'
						: count + (count === 1 ? ' recipient selected' : ' recipients selected');
				}
				if(!selectedRecipients) return;
				selectedRecipients.replaceChildren();
				if(count === 0) {
					const empty = document.createElement('span');
					empty.className = 'small text-muted';
					empty.textContent = 'Selected recipients will appear here.';
					selectedRecipients.appendChild(empty);
					return;
				}
				selected.forEach(input => {
					const choice = input.closest('.ticket-recipient-choice');
					const name = choice?.dataset.recipientLabel || 'Recipient';
					const chip = document.createElement('button');
					chip.type = 'button';
					chip.className = 'btn btn-sm btn-outline-primary rounded-pill';
					chip.textContent = name + ' ×';
					chip.setAttribute('aria-label', 'Remove ' + name);
					chip.addEventListener('click', function(){
						input.checked = false;
						input.dispatchEvent(new Event('change', {bubbles: true}));
					});
					selectedRecipients.appendChild(chip);
				});
			};
			recipientInputs.forEach(input => input.addEventListener('change', updateRecipientCount));
			const search = document.getElementById('ticketRecipientSearch');
			if(search){
				search.addEventListener('input', function(){
					const term = search.value.trim().toLowerCase();
					form.querySelectorAll('.ticket-recipient-choice').forEach(choice => {
						choice.classList.toggle('d-none', term !== '' && !String(choice.dataset.recipientName || '').includes(term));
					});
				});
			}
			const selectOnline = document.getElementById('ticketSelectOnline');
			if(selectOnline){
				selectOnline.addEventListener('click', function(){
					recipientInputs.forEach(input => {
						if(input.closest('.ticket-recipient-choice')?.dataset.online === '1') input.checked = true;
					});
					updateRecipientCount();
				});
			}
			const clearRecipients = document.getElementById('ticketClearRecipients');
			if(clearRecipients){
				clearRecipients.addEventListener('click', function(){
					recipientInputs.forEach(input => { input.checked = false; });
					updateRecipientCount();
				});
			}
			updateRecipientCount();
		};
		if(document.readyState === 'loading'){
			document.addEventListener('DOMContentLoaded', initTicketRecipientPicker, {once: true});
		}else{
			initTicketRecipientPicker();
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
	                    // Define specific toolbars to include
	                    ['style', ['style']], // Style dropdown
	                    ['font', ['bold', 'italic', 'underline']], // Font styling
	                    ['para', ['ul', 'ol', 'paragraph']], // List and paragraph options
	                ],
	            });
	        });
	    });
	</script>
	<?=tickets_notification_script((int)($user_id ?? 0), $admin_route, $plugin_route)?>

<?php else: ?>
	<div class="alert alert-danger text-center">
		Access denied. You don’t have permission for this action.
	</div>
<?php endif ?>

<div class="row g-3 mb-4">
	<div class="col-sm-6">
		<div class="form-label">Priority</div>
		<div class="ticket-choice-group" role="radiogroup" aria-label="Ticket priority">
			<?php foreach(['low' => ['Low', 'fa-arrow-down'], 'normal' => ['Normal', 'fa-minus'], 'high' => ['High', 'fa-arrow-up'], 'urgent' => ['Urgent', 'fa-bolt']] as $priorityValue => [$priorityLabel, $priorityIcon]): ?>
				<label class="ticket-choice">
					<input class="ticket-choice-input" type="radio" name="priority" value="<?=$priorityValue?>" <?=old_value('priority', 'normal') === $priorityValue ? 'checked' : ''?> required>
					<span class="ticket-choice-badge"><i class="fa-solid <?=$priorityIcon?>" aria-hidden="true"></i><?=$priorityLabel?></span>
				</label>
			<?php endforeach ?>
		</div>
	</div>
	<div class="col-sm-6">
		<label class="form-label" for="ticketDueDate">Due date <span class="text-muted fw-normal">(optional)</span></label>
		<input class="form-control" type="date" id="ticketDueDate" name="due_date" value="<?=esc((string)old_value('due_date', ''))?>">
	</div>
</div>
