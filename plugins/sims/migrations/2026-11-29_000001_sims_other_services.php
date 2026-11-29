<?php

namespace Migration;

defined('FCPATH') or die("Direct script access denied");

class Sims_other_services extends Migration
{
	public function up()
	{
		$this->addColumn('id int unsigned auto_increment');
		$this->addColumn('customer_number varchar(32) NOT NULL');
		$this->addColumn('service_type varchar(80) NOT NULL');
		$this->addColumn('network varchar(20) null');
		$this->addColumn('sim_type varchar(20) null');
		$this->addColumn('account_amount DECIMAL(12,2) null');
		$this->addColumn('current_limit DECIMAL(12,2) null');
		$this->addColumn('target_limit DECIMAL(12,2) null');
		$this->addColumn('service_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00');
		$this->addColumn('cash_received_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00');
		$this->addColumn('collected_denominations LONGTEXT null');
		$this->addColumn('change_required DECIMAL(12,2) NOT NULL DEFAULT 0.00');
		$this->addColumn('change_denominations LONGTEXT null');
		$this->addColumn('status varchar(20) NOT NULL DEFAULT \'pending\'');
		$this->addColumn('proof_image varchar(1024) null');
		$this->addColumn('created_by int unsigned null');
		$this->addColumn('updated_by int unsigned null');
		$this->addColumn('completed_at datetime null');
		$this->addColumn('date_created datetime NOT NULL');
		$this->addColumn('date_updated datetime null');
		$this->addPrimaryKey('id');
		$this->addKey('customer_number');
		$this->addKey('service_type');
		$this->addKey('status');
		$this->addKey('created_by');
		$this->createTable('sims_other_services');
	}

	public function down()
	{
		$this->dropTable('sims_other_services');
	}
}
