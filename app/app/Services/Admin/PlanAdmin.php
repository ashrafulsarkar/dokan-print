<?php

namespace App\Services\Admin;

use App\Models\Plan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Entitlements;
use Illuminate\Support\Facades\DB;

/**
 * Plan editing for the super admin (§11.2). Every change is written to the audit log
 * with the values before and after. Existing subscribers keep the price they paid.
 */
class PlanAdmin
{
    public function __construct(private AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data  validated form data (prices in paisa) */
    public function save(?Plan $plan, array $data, User $admin): Plan
    {
        return DB::transaction(function () use ($plan, $data, $admin) {
            $features = $data['features'] ?? [];
            unset($data['features']);

            $before = $plan ? $this->snapshot($plan) : null;
            $plan ??= new Plan;
            $plan->fill($data)->save();

            foreach ($features as $key => $value) {
                if (! in_array($key, [...Entitlements::FEATURES, ...Entitlements::LIMITS, 'reports'], true)) {
                    continue;
                }

                $plan->features()->updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value]);
            }

            $after = $this->snapshot($plan->fresh('features'));

            if ($before === null) {
                $this->audit->log('plan.created', $plan, null, $after, $admin);
            } else {
                [$was, $now] = $this->audit->diff($before, $after);

                if ($now !== []) {
                    $this->audit->log('plan.updated', $plan, $was, $now, $admin);
                }
            }

            return $plan;
        });
    }

    /** @param  list<int>  $ids  plan ids in the new order */
    public function reorder(array $ids, User $admin): void
    {
        foreach (array_values($ids) as $i => $id) {
            Plan::query()->whereKey($id)->update(['sort_order' => $i + 1]);
        }

        $this->audit->log('plan.reordered', null, null, ['order' => array_values($ids)], $admin);
    }

    /** Archive: nobody can buy or renew it; current subscribers run until their end date. */
    public function archive(Plan $plan, User $admin): void
    {
        $this->save($plan, ['is_active' => false, 'is_visible' => false], $admin);
    }

    /** @return array<string, mixed> */
    private function snapshot(Plan $plan): array
    {
        $plan->loadMissing('features');

        return $plan->only([
            'slug', 'name', 'description', 'monthly_price', 'yearly_discount_percent', 'yearly_price_override',
            'six_month_discount_percent', 'six_month_price_override',
            'trial_days', 'sort_order', 'is_popular', 'is_visible', 'is_active',
        ]) + $plan->features->mapWithKeys(fn ($f) => ['feature.'.$f->key => $f->value])->all();
    }
}
