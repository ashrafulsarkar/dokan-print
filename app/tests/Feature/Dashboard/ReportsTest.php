<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop();
});

test('the owner sees today\'s orders, income, pages and the hourly chart; cancelled orders are left out', function () {
    $paid = quickOrder($this->shop);
    $paid->update(['total' => 5000, 'payment_status' => PaymentStatus::Paid]);
    $credit = quickOrder($this->shop);
    $credit->update(['total' => 2000, 'payment_status' => PaymentStatus::Credit]);
    quickOrder($this->shop)->update(['total' => 9900, 'status' => OrderStatus::Cancelled]);

    $this->actingAs($this->owner)->get(route('dashboard.reports'))->assertOk()
        ->assertInertia(fn ($p) => $p->component('dashboard/Reports')
            ->where('full', true)
            ->where('period', 'today')
            ->where('summary.orders', 2)
            ->where('summary.income', '৳৭০')
            ->where('summary.paid', '৳৫০')
            ->where('summary.credit', '৳২০')
            ->where('summary.bw_pages', 2)
            ->where('services.0.key', 'bw')
            ->where('services.0.count', 2)
            ->where('hours', fn ($h) => array_sum($h->all()) === 2));
});

test('a custom range and the CSV export come with the full report', function () {
    $order = quickOrder($this->shop);
    $order->update(['total' => 1234, 'customer_name' => 'রহিম']);
    $day = now()->toDateString();

    $this->actingAs($this->owner)
        ->get(route('dashboard.reports', ['period' => 'custom', 'from' => $day, 'to' => $day]))
        ->assertInertia(fn ($p) => $p->where('period', 'custom')->where('summary.orders', 1));

    $this->get(route('dashboard.reports', ['period' => 'custom', 'from' => now()->addDays(2)->toDateString(), 'to' => now()->addDays(3)->toDateString()]))
        ->assertInertia(fn ($p) => $p->where('summary.orders', 0));

    $csv = $this->get(route('dashboard.reports.csv', ['period' => 'today']))->assertOk()->streamedContent();
    expect($csv)->toContain('token,date,time')->toContain('রহিম')->toContain('12.34');
});

test('the basic report has only today, this week and this month totals', function () {
    putOnPlan($this->shop, 'starter');
    quickOrder($this->shop);

    $this->actingAs($this->owner)->get(route('dashboard.reports', ['period' => 'custom']))
        ->assertInertia(fn ($p) => $p->where('full', false)->where('period', 'today')
            ->where('summary.orders', 1)->where('services', null)->where('hours', null));

    $this->get(route('dashboard.reports.csv'))->assertForbidden();
});

test('staff cannot open reports', function () {
    $staff = makeStaff($this->shop);

    $this->actingAs($staff)->get(route('dashboard.reports'))->assertForbidden();
    $this->get(route('dashboard.reports.csv'))->assertForbidden();
});
