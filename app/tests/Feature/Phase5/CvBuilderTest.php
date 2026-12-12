<?php

use App\Enums\OrderSource;
use App\Models\Order;
use App\Models\Upload;
use Illuminate\Http\UploadedFile;

/*
| CV builder (Phase 5): the customer or the shop fills a form, the server makes the PDF,
| and it becomes a normal document order.
*/

beforeEach(function () {
    fakeStorage();
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    $this->shop = putOnPlan($this->shop, 'pro');
});

function cvData(array $over = []): array
{
    return array_replace([
        'template' => 'modern', 'language' => 'bn',
        'name' => 'মোঃ করিম উদ্দিন', 'title' => 'হিসাবরক্ষক', 'phone' => '01812345678', 'email' => 'karim@example.com',
        'address' => 'কলেজ রোড', 'father' => 'আব্দুল হক',
        'education' => [['exam' => 'এসএসসি', 'institute' => 'অন্নদা স্কুল', 'board' => 'কুমিল্লা', 'year' => '২০১৬', 'result' => 'জিপিএ ৫.০০']],
        'experience' => [['title' => 'সহকারী', 'org' => 'রহিম ট্রেডার্স', 'from' => '২০২০', 'to' => 'চলমান', 'details' => '']],
        'references' => [],
    ], $over);
}

function cvPost($test, string $route, array $cv, array $extra = [], array $params = [])
{
    return $test->post(route($route, $params), ['cv' => json_encode($cv)] + $extra, ['Accept' => 'application/json']);
}

test('the upload page links to the CV builder unless the shop turned it off', function () {
    $this->get(route('customer.shop', $this->shop))
        ->assertInertia(fn ($page) => $page->where('shop.cv_url', route('customer.cv', $this->shop)));
    $this->get(route('customer.cv', $this->shop))->assertOk()->assertInertia(fn ($page) => $page->component('customer/Cv'));

    $this->shop->forceFill(['settings' => array_merge($this->shop->settings, ['accept_cv' => false])])->save();
    $this->get(route('customer.shop', $this->shop))->assertInertia(fn ($page) => $page->where('shop.cv_url', null));
    $this->get(route('customer.cv', $this->shop))->assertNotFound();
});

test('the preview is a PDF with the person\'s name, in every template and language', function (string $template, string $language) {
    $res = cvPost($this, 'customer.cv.preview', cvData(['template' => $template, 'language' => $language, 'name' => 'Karim Uddin']), [], [$this->shop])
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect(substr($res->getContent(), 0, 4))->toBe('%PDF');
})->with(['classic', 'modern', 'compact'])->with(['bn', 'en']);

test('sending the CV makes an order with one PDF and no stored photo', function () {
    $res = cvPost($this, 'customer.cv.store', cvData(), [
        'photo' => UploadedFile::fake()->image('me.jpg', 600, 900),
        'copies' => 3, 'phone' => '01812345678', 'note' => 'দুই কপি রঙিন',
    ], [$this->shop])->assertOk();

    $order = Order::withoutGlobalScopes()->with('items')->where('public_id', $res->json('public_id'))->sole();
    expect($order->source)->toBe(OrderSource::Web)
        ->and($order->customer_name)->toBe('মোঃ করিম উদ্দিন')
        ->and($order->customer_phone)->toBe('01812345678')
        ->and($order->items)->toHaveCount(1)
        ->and($order->items[0]->type->value)->toBe('document')
        ->and($order->items[0]->copies)->toBe(3)
        ->and($order->items[0]->page_count)->toBeGreaterThanOrEqual(1)
        ->and($order->items[0]->original_name)->toStartWith('CV-');

    // Only the finished PDF is kept, no separate photo file.
    $upload = Upload::withoutGlobalScopes()->sole();
    expect($upload->source)->toBe('cv');
    expect(collect(Storage::disk('local')->allFiles())->filter(fn ($f) => str_contains($f, 'me.jpg')))->toBeEmpty();
});

test('the CV needs a name, and list rows need their title', function () {
    cvPost($this, 'customer.cv.store', cvData(['name' => '']), [], [$this->shop])->assertJsonValidationErrors('cv.name');
    cvPost($this, 'customer.cv.store', cvData(['education' => [['exam' => '', 'institute' => 'X']]]), [], [$this->shop])
        ->assertJsonValidationErrors('cv.education.0.exam');
    cvPost($this, 'customer.cv.store', cvData(['template' => 'fancy']), [], [$this->shop])->assertJsonValidationErrors('cv.template');
    $this->post(route('customer.cv.store', $this->shop), ['cv' => 'not json'], ['Accept' => 'application/json'])->assertJsonValidationErrors('cv');

    expect(Order::withoutGlobalScopes()->count())->toBe(0);
});

test('a shop that is not taking orders does not get CV orders', function () {
    $this->shop->forceFill(['suspended_at' => now()])->save();
    cvPost($this, 'customer.cv.store', cvData(), [], [$this->shop])->assertNotFound();
});

test('the shopkeeper makes a CV at the counter', function () {
    $this->actingAs($this->owner)->get(route('dashboard.cv'))->assertInertia(fn ($page) => $page->component('dashboard/Cv'));

    $this->actingAs($this->owner)->post(route('dashboard.cv.preview'), ['cv' => json_encode(cvData())])
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($this->owner)->post(route('dashboard.cv.store'), ['cv' => json_encode(cvData()), 'copies' => 2])
        ->assertRedirect(route('dashboard'));

    $order = Order::withoutGlobalScopes()->with('items')->sole();
    expect($order->source)->toBe(OrderSource::Counter)->and($order->items[0]->copies)->toBe(2);
});

test('staff can use the counter CV builder too', function () {
    $staff = makeStaff($this->shop);
    $this->actingAs($staff)->post(route('dashboard.cv.store'), ['cv' => json_encode(cvData())])->assertRedirect(route('dashboard'));
    expect(Order::withoutGlobalScopes()->count())->toBe(1);
});
