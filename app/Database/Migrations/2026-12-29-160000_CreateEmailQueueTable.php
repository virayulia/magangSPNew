<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateEmailQueueTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'job_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'default'    => 'general',
            ],
            'dedup_key' => [
                'type'       => 'VARCHAR',
                'constraint' => 160,
                'null'       => true,
            ],
            'recipient' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'bcc' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'subject' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'body' => [
                'type' => 'MEDIUMTEXT',
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'pending',
            ],
            'attempts' => [
                'type'     => 'TINYINT',
                'unsigned' => true,
                'default'  => 0,
            ],
            'max_attempts' => [
                'type'     => 'TINYINT',
                'unsigned' => true,
                'default'  => 5,
            ],
            'available_at' => [
                'type' => 'DATETIME',
            ],
            'reserved_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'sent_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'last_error' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
            ],
            'updated_at' => [
                'type' => 'DATETIME',
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(['status', 'available_at', 'id'], false, false, 'idx_email_queue_poll');
        $this->forge->addKey('dedup_key', false, false, 'idx_email_queue_dedup');
        $this->forge->addKey(['job_name', 'created_at'], false, false, 'idx_email_queue_job');
        $this->forge->addKey(['status', 'sent_at'], false, false, 'idx_email_queue_sent');
        $this->forge->createTable('email_queue', true);
    }

    public function down()
    {
        $this->forge->dropTable('email_queue', true);
    }
}
