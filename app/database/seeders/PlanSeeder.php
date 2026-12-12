<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Starting plans (§10.2) and global settings. Prices in paisa; all editable by the admin. */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Setting::DEFAULTS as $key => $value) {
            if ($value !== null && ! Setting::query()->whereKey($key)->exists()) {
                Setting::put($key, $value);
            }
        }

        $plans = [
            'starter' => [
                'name' => ['bn' => 'স্টার্টার', 'en' => 'Starter'], 'monthly_price' => 29900, 'sort_order' => 1, 'is_popular' => false,
                'features' => ['orders_per_month' => 500, 'sms_per_month' => 50, 'devices' => 1, 'staff' => 1, 'file_size_mb' => 10, 'photo_tool' => 'true', 'nid_tool' => 'false', 'manual_services' => 'false', 'online_payment' => 'false', 'reports' => 'basic', 'counter_display' => 'false', 'branding' => 'false', 'counter_folder' => 'true', 'credit_ledger' => 'false', 'saved_photos' => 'false', 'directory' => 'true', 'featured' => 'false', 'branches' => 'false'],
            ],
            'pro' => [
                'name' => ['bn' => 'প্রো', 'en' => 'Pro'], 'monthly_price' => 59900, 'sort_order' => 2, 'is_popular' => true,
                'features' => ['orders_per_month' => 2000, 'sms_per_month' => 300, 'devices' => 2, 'staff' => 3, 'file_size_mb' => 20, 'photo_tool' => 'true', 'nid_tool' => 'true', 'manual_services' => 'true', 'online_payment' => 'true', 'reports' => 'full', 'counter_display' => 'true', 'branding' => 'false', 'counter_folder' => 'true', 'credit_ledger' => 'true', 'saved_photos' => 'true', 'directory' => 'true', 'featured' => 'false', 'branches' => 'false'],
            ],
            'business' => [
                'name' => ['bn' => 'বিজনেস', 'en' => 'Business'], 'monthly_price' => 99900, 'sort_order' => 3, 'is_popular' => false,
                'features' => ['orders_per_month' => -1, 'sms_per_month' => 1000, 'devices' => 5, 'staff' => 10, 'file_size_mb' => 50, 'photo_tool' => 'true', 'nid_tool' => 'true', 'manual_services' => 'true', 'online_payment' => 'true', 'reports' => 'full', 'counter_display' => 'true', 'branding' => 'true', 'counter_folder' => 'true', 'credit_ledger' => 'true', 'saved_photos' => 'true', 'directory' => 'true', 'featured' => 'true', 'branches' => 'true'],
            ],
        ];

        foreach ($plans as $slug => $data) {
            $features = $data['features'];
            unset($data['features']);

            $plan = Plan::query()->updateOrCreate(['slug' => $slug], $data + ['trial_days' => 14, 'is_visible' => true, 'is_active' => true]);

            foreach ($features as $key => $value) {
                $plan->features()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
            }
        }
    }
}
