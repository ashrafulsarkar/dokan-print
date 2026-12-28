<?php

use App\Enums\TicketStatus;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SupportTicketUpdated;
use App\Services\Billing\Entitlements;
use App\Services\Maintenance\FilePruner;
use App\Support\CurrentShop;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    fakeStorage();
    Notification::fake();
    [$this->shop, $this->owner] = makeShop(['name' => 'Rahim Print']);
    $this->admin = User::factory()->create(['is_super_admin' => true]);
});

function reportProblem(User $by, array $data = []): SupportTicket
{
    test()->actingAs($by)->post(route('support.store'), $data + [
        'category' => 'printing', 'body' => "Photos come out half\nDocuments are fine", 'page' => '/dashboard',
    ])->assertSessionHasNoErrors();

    return SupportTicket::withoutGlobalScopes()->latest('id')->first();
}

/** Each test request is its own visit: the shop bound by the last one must not leak in. */
function visitAs(User $user)
{
    app(CurrentShop::class)->set(null);

    return test()->actingAs($user);
}

test('a shop reports a problem and every super admin gets an email', function () {
    $ticket = reportProblem($this->owner, ['image' => UploadedFile::fake()->image('screen.jpg', 400, 300)]);

    expect($ticket->shop_id)->toBe($this->shop->id)
        ->and($ticket->subject)->toBe('Photos come out half')
        ->and($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->page)->toBe('/dashboard');
    Storage::disk('local')->assertExists($ticket->messages()->first()->image_path);

    Notification::assertSentTo($this->admin, SupportTicketUpdated::class, function ($n) use ($ticket) {
        $mail = $n->toMail($this->admin);

        return str_contains($mail->subject, 'Rahim Print') && $mail->actionUrl === route('admin.support.show', $ticket);
    });
    Notification::assertNotSentTo($this->owner, SupportTicketUpdated::class);
});

test('the admin answers in the same ticket, the shop gets an email and sees it as new', function () {
    $ticket = reportProblem($this->owner);

    visitAs($this->admin)->get(route('admin.support'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/Support')->has('tickets', 1)
            ->where('tickets.0.shop', 'Rahim Print')->where('supportWaiting', 1));
    visitAs($this->admin)->post(route('admin.support.reply', $ticket), ['body' => 'Set the paper to 4R'])->assertRedirect();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Answered);
    Notification::assertSentTo($this->owner, SupportTicketUpdated::class,
        fn ($n) => $n->toMail($this->owner)->actionUrl === route('support.show', $ticket));

    visitAs($this->owner)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('supportWaiting', 1));
    // The super admin's own name stays out of the shop's page.
    visitAs($this->owner)->get(route('support.show', $ticket))->assertDontSee($this->admin->name)
        ->assertInertia(fn (Assert $page) => $page->component('dashboard/SupportTicket')->has('messages', 2)
            ->where('messages.0.mine', true)->where('messages.1.mine', false)->where('messages.1.author', null)
            ->where('messages.1.body', 'Set the paper to 4R')->where('supportWaiting', 0));
});

test('a staff member who asked gets the answer, and so does the owner', function () {
    $staff = makeStaff($this->shop);
    $ticket = reportProblem($staff);
    visitAs($this->admin)->post(route('admin.support.reply', $ticket), ['body' => 'Done']);

    Notification::assertSentTo([$staff, $this->owner], SupportTicketUpdated::class);
});

test('answer and close, then the shop writing again reopens the ticket', function () {
    $ticket = reportProblem($this->owner);
    visitAs($this->admin)->post(route('admin.support.reply', $ticket), ['body' => 'Fixed', 'close' => '1']);
    expect($ticket->fresh()->status)->toBe(TicketStatus::Closed);

    visitAs($this->owner)->post(route('support.reply', $ticket), ['body' => 'Happened again'])->assertRedirect();
    expect($ticket->fresh()->status)->toBe(TicketStatus::Open)->and($ticket->fresh()->closed_at)->toBeNull();
    Notification::assertSentToTimes($this->admin, SupportTicketUpdated::class, 2);

    visitAs($this->owner)->post(route('support.close', $ticket));
    expect($ticket->fresh()->status)->toBe(TicketStatus::Closed);
});

test('another shop cannot read, answer or close a ticket or see its picture', function () {
    $ticket = reportProblem($this->owner, ['image' => UploadedFile::fake()->image('screen.jpg')]);
    $message = $ticket->messages()->first();
    [, $other] = makeShop();

    visitAs($other)->get(route('support'))->assertInertia(fn (Assert $page) => $page->has('tickets', 0));
    visitAs($other)->get(route('support.show', $ticket))->assertNotFound();
    visitAs($other)->post(route('support.reply', $ticket), ['body' => 'x'])->assertNotFound();
    visitAs($other)->post(route('support.close', $ticket))->assertNotFound();
    visitAs($other)->get(route('support.image', [$ticket, $message]))->assertNotFound();
    visitAs($other)->get(route('admin.support.show', $ticket))->assertNotFound();

    // Nor through a ticket of its own.
    $own = reportProblem($other);
    visitAs($other)->get(route('support.image', [$own, $message]))->assertNotFound();

    visitAs($this->owner)->get(route('support.image', [$ticket, $message]))->assertOk();
    visitAs($this->admin)->get(route('admin.support.image', [$ticket, $message]))->assertOk();
});

test('a shop whose plan has expired can still ask for help', function () {
    $this->shop->subscription->forceFill(['trial_ends_at' => now()->subMonths(3), 'current_period_end' => now()->subMonths(3), 'status' => 'expired'])->save();
    expect(app(Entitlements::class)->isLocked($this->shop->fresh()))->toBeTrue();

    visitAs($this->owner)->get(route('dashboard'))->assertRedirect(route('billing'));
    visitAs($this->owner)->get(route('support'))->assertOk();
    expect(reportProblem($this->owner, ['category' => 'billing'])->category->value)->toBe('billing');
});

test('looking in as the shop does not mark the answer as read', function () {
    $ticket = reportProblem($this->owner);
    visitAs($this->admin)->post(route('admin.support.reply', $ticket), ['body' => 'Done']);

    visitAs($this->owner)->withSession(['impersonator_id' => $this->admin->id])->get(route('support.show', $ticket))->assertOk();
    expect($ticket->fresh()->shop_unread)->toBeTrue();
});

test('the email shows the text as typed, without HTML or links made from it', function () {
    $ticket = reportProblem($this->owner, ['body' => "<b>Help</b> [click](https://evil.test)\n\n# Second line"]);
    $html = (string) (new SupportTicketUpdated($ticket->messages()->first()))->toMail($this->admin)->render();

    expect($html)->toContain('&lt;b&gt;Help&lt;/b&gt; [click](https://evil.test)')
        ->not->toContain('href="https://evil.test"')->not->toContain('<h1>Second');
});

test('a broken mail server does not lose the ticket', function () {
    Notification::swap(new ChannelManager(app()));
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    Exceptions::fake();

    expect(reportProblem($this->owner)->messages()->count())->toBe(1);
    Exceptions::assertReported(TransportException::class);
});

test('wrong files and empty messages are refused', function () {
    $this->actingAs($this->owner)->post(route('support.store'), [
        'category' => 'nope', 'body' => '', 'image' => UploadedFile::fake()->create('virus.exe', 10),
    ])->assertSessionHasErrors(['body', 'image']);
    $this->post(route('support.store'), ['category' => 'nope', 'body' => 'x'])->assertSessionHasErrors('category');
    expect(SupportTicket::withoutGlobalScopes()->count())->toBe(0);
});

test('pictures of long closed tickets are deleted, the text stays', function () {
    $closed = reportProblem($this->owner, ['image' => UploadedFile::fake()->image('a.jpg')]);
    $open = reportProblem($this->owner, ['image' => UploadedFile::fake()->image('b.jpg')]);
    $closed->update(['status' => TicketStatus::Closed, 'closed_at' => now()->subDays(31)]);
    $path = $closed->messages()->first()->image_path;

    expect(app(FilePruner::class)->run()['support_images'])->toBe(1);
    Storage::disk('local')->assertMissing($path);
    expect($closed->messages()->first()->image_path)->toBeNull()
        ->and($open->messages()->first()->image_path)->not->toBeNull()
        ->and(SupportMessage::query()->count())->toBe(2);
});
