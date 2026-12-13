<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class WorkflowSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            // Mode operasional default: solo (1 orang perintis usaha)
            ['key' => 'business_mode', 'value' => 'solo'],
            ['key' => 'solo_enable_production', 'value' => '1'],

            // Delegasi bertahap (+1 karyawan per area)
            ['key' => 'delegated_sales', 'value' => '0'],
            ['key' => 'delegated_warehouse', 'value' => '0'],
            ['key' => 'delegated_production', 'value' => '0'],
            ['key' => 'delegated_purchase', 'value' => '0'],
            ['key' => 'delegated_finance', 'value' => '0'],

            // Bawaan false (mati) agar sistem bersifat auto-approve saat baru instalasi
            ['key' => 'require_finance_approval', 'value' => 'false'],
            ['key' => 'require_inventory_approval', 'value' => 'false'],
            ['key' => 'require_purchase_approval', 'value' => 'false'],
        ];

        foreach ($settings as $setting) {
            Setting::firstOrCreate(['key' => $setting['key']], ['value' => $setting['value']]);
        }
    }
}
