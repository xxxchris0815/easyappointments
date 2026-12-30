<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Allow providers to schedule appointments for other providers (peer booking).
 */
class Migration_Add_calendar_providers_can_book_for_peers_setting extends EA_Migration
{
    public function up(): void
    {
        if (!$this->db->get_where('settings', ['name' => 'calendar_providers_can_book_for_peers'])->num_rows()) {
            $this->db->insert('settings', [
                'name' => 'calendar_providers_can_book_for_peers',
                'value' => '0',
            ]);
        }
    }

    public function down(): void
    {
        $this->db->delete('settings', ['name' => 'calendar_providers_can_book_for_peers']);
    }
}
