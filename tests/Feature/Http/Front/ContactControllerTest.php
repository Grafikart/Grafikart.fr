<?php

use App\Infrastructure\Notification\Mail\ContactMail;
use Illuminate\Support\Facades\Mail;

it('shows the contact form', function () {
    $this->get('/contact')->assertOk();
});

it('shows the Christmas garlands only in December', function (string $date, bool $visible) {
    $this->travelTo(now()->parse($date), function () use ($visible) {
        $response = $this->get('/contact')->assertOk();

        expect(substr_count($response->getContent(), 'class="christmas-garland-'))
            ->toBe($visible ? 3 : 0);
    });
})->with([
    'end of November' => ['2026-11-30 23:59', false],
    'start of December' => ['2026-12-01 00:00', true],
    'end of December' => ['2026-12-31 23:59', true],
    'start of January' => ['2027-01-01 00:00', false],
]);

it('validates the email field', function (string $email) {
    $this->post('/contact', [
        'name' => 'John Doe',
        'email' => $email,
        'content' => 'Bonjour je fais un test pour voir si cela fonctionne pour vérifier',
    ])->assertSessionHasErrors('email');
})->with([
    'empty' => '',
    'invalid format' => 'not-an-email',
    'missing domain' => 'john@',
]);

it('sends the contact mail and renders its content', function () {
    Mail::fake();

    $payload = [
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'content' => 'Bonjour je fais un test pour voir si cela fonctionne pour vérifier',
    ];

    $this->post('/contact', $payload)
        ->assertRedirect(route('contact'))
        ->assertSessionHas('success');

    Mail::assertSent(ContactMail::class, function (ContactMail $mail) use ($payload) {
        $mail->assertHasSubject("Grafikart::Contact : {$payload['name']}");
        $mail->assertHasReplyTo($payload['email']);
        $mail->assertSeeInText($payload['content']);

        return true;
    });
});
