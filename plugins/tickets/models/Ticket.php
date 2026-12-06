<?php

namespace Tickets;
use \Model\Model;

defined('ROOT') or die("Direct script access denied");

/**
 * Ticket class
 */
class Ticket extends Model
{

	protected $table = 'tickets';
	public $primary_key = 'id';

	protected $allowedColumns = [
		'id',
		'user_id',
		'subject',
		'description',
		'status',
		'assigned',
		'priority',
		'due_date',
		'created_by',
		'date_created',
];
	
	protected $allowedUpdateColumns = [
		'user_id',
		'subject',
		'description',
		'status',
		'assigned',
		'priority',
		'due_date',
		'updated_by',
		'date_updated',
	];


	public function validate_insert(array $data):bool
	{
		$this->errors = [];

 		if(empty($data['subject']))
 		{
 			$this->errors['subject'] = 'Ticket subject is required';
 		}

 		if(empty($data['description']))
 		{
 			$this->errors['description'] = 'Description is required';
 		}

		$this->validatePlanningFields($data);
 		return empty($this->errors);
	}

	public function validate_update(array $data):bool
	{
		$this->errors = [];

 		if(empty($data['subject']))
 		{
 			$this->errors['subject'] = 'Ticket subject is required';
 		}

 		if(empty($data['description']))
 		{
 			$this->errors['description'] = 'Description is required';
 		}

		$allowedStatuses = ['Open', 'In Progress', 'Closed'];
		if(empty($data['status']) || !in_array($data['status'], $allowedStatuses, true))
		{
			$this->errors['status'] = 'Select a valid ticket status';
		}

		$this->validatePlanningFields($data);
		return empty($this->errors);
	}

	private function validatePlanningFields(array $data): void
	{
		$priority = strtolower(trim((string)($data['priority'] ?? 'normal')));
		if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
			$this->errors['priority'] = 'Select a valid ticket priority';
		}
		$dueDate = trim((string)($data['due_date'] ?? ''));
		if ($dueDate !== '') {
			$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
			if (!$date || $date->format('Y-m-d') !== $dueDate) {
				$this->errors['due_date'] = 'Enter a valid due date';
			}
		}
	}
}