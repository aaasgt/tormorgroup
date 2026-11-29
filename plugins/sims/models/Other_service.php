<?php

namespace Sims;
use \Model\Model;

defined('ROOT') or die("Direct script access denied");

class Other_service extends Model
{
	protected $table = 'sims_other_services';
	public $primary_key = 'id';

	public function recordOutcome(int $id, string $status, ?string $proofImage, int $updatedBy, string $updatedByName = 'System'): bool
	{
		$this->errors = [];
		if($id < 1 || $updatedBy < 1 || !in_array($status, ['complete', 'not_complete'], true)){
			$this->errors['status'] = 'Choose a valid service outcome.';
			return false;
		}
		if($status === 'complete' && !\sims_other_service_proof_available((string)$proofImage)){
			$this->errors['proof_image'] = 'Upload proof of completion before marking this request Complete.';
			return false;
		}
		if(!$this->beginTransaction()){
			error_log('[sims] Other-service outcome transaction could not start: ' . ($this->error ?: 'database transaction failed'));
			$this->errors['database'] = 'Could not update this request. Please try again.';
			return false;
		}

		$rows = $this->query(
			'SELECT status, service_type FROM sims_other_services WHERE id = :id LIMIT 1 FOR UPDATE',
			['id' => $id]
		) ?: [];
		if($this->has_error){
			$error = $this->error ?: 'Unable to load the service request.';
			$this->rollBack();
			error_log('[sims] Other-service outcome lookup failed: ' . $error);
			$this->errors['database'] = 'Could not update this request. Please try again.';
			return false;
		}
		if(empty($rows)){
			$this->rollBack();
			$this->errors['status'] = 'Other service request not found.';
			return false;
		}
		$serviceType = (string)($rows[0]->service_type ?? 'Other service');
		if(strtolower((string)($rows[0]->status ?? '')) === 'complete'){
			$this->rollBack();
			$this->errors['status'] = 'Completed requests cannot be changed.';
			return false;
		}

		$updatedAt = date('Y-m-d H:i:s');
		$this->query(
			"UPDATE sims_other_services
			 SET status = :status, proof_image = :proof_image, updated_by = :updated_by,
			     completed_at = :completed_at, date_updated = :date_updated
			 WHERE id = :id AND LOWER(status) <> 'complete'",
			[
				'status' => $status,
				'proof_image' => $proofImage !== '' ? $proofImage : null,
				'updated_by' => $updatedBy,
				'completed_at' => $status === 'complete' ? $updatedAt : null,
				'date_updated' => $updatedAt,
				'id' => $id,
			]
		);
		if($this->has_error){
			$error = $this->error ?: 'The request outcome could not be saved.';
			$this->rollBack();
			error_log('[sims] Other-service outcome save failed: ' . $error);
			$this->errors['database'] = 'Could not update this request. Please try again.';
			return false;
		}
		$activityLogged = \sims_log_other_service_activity(
			$this,
			$status === 'complete' ? 'completed' : 'not completed',
			$updatedBy,
			$updatedByName,
			sprintf(
				'%s marked Other Service Request #%d (%s) as %s',
				$updatedByName,
				$id,
				$serviceType,
				$status === 'complete' ? 'Complete' : 'Not Complete'
			),
			$updatedAt
		);
		if(!$activityLogged){
			$error = $this->error ?: 'activity log insert failed';
			$this->rollBack();
			error_log('[sims] Other-service outcome activity log insert failed: ' . $error);
			$this->errors['database'] = 'Could not update this request in the activity log. Please try again.';
			return false;
		}
		if(!$this->commit()){
			$error = $this->error ?: 'Could not finish saving the request outcome.';
			$this->rollBack();
			error_log('[sims] Other-service outcome commit failed: ' . $error);
			$this->errors['database'] = 'Could not update this request. Please try again.';
			return false;
		}

		return true;
	}
}
