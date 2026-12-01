<?php

use App\Domains\Comment\Comment;
use App\Domains\Forum\Topic;
use App\Domains\Forum\TopicMessage;
use App\Domains\History\Progress;
use App\Domains\Premium\Models\Subscription;
use App\Domains\Premium\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

describe('index', function () {
    it('paginates users', function () {
        User::factory()->count(20)->create();

        $this->actingAs($this->admin)
            ->get(route('cms.users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('users/index')
                ->has('pagination.data', 15)
                ->has('banned_filter')
            );
    });

    it('shows charts on first page without filters', function () {
        User::factory()->count(5)->create();

        $this->actingAs($this->admin)
            ->get(route('cms.users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('users/index')
                ->has('months')
                ->has('days')
            );
    });

    it('does not show charts with banned filter', function () {
        $this->actingAs($this->admin)
            ->get(route('cms.users.index', ['banned' => 1]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('users/index')
                ->where('banned_filter', true)
                ->missing('months')
                ->missing('days')
            );
    });

    it('filters banned users', function () {
        User::factory()->count(3)->create();
        User::factory()->count(2)->banned()->create();

        $this->actingAs($this->admin)
            ->get(route('cms.users.index', ['banned' => 1]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('users/index')
                ->has('pagination.data', 2)
                ->where('banned_filter', true)
            );
    });
});

describe('verify email', function () {
    it('verifies an unverified user email', function () {
        $user = User::factory()->unverified()->create();

        $this->actingAs($this->admin)
            ->patch(route('cms.users.verify-email', $user))
            ->assertRedirect();

        expect($user->fresh()->email_verified_at)->not->toBeNull();
    });

    it('does not change an already verified email date', function () {
        $user = User::factory()->create();
        $verifiedAt = $user->email_verified_at;

        $this->actingAs($this->admin)
            ->patch(route('cms.users.verify-email', $user))
            ->assertRedirect();

        expect($user->fresh()->email_verified_at->equalTo($verifiedAt))->toBeTrue();
    });

    it('forbids non administrators from verifying an email', function () {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->patch(route('cms.users.verify-email', $user))
            ->assertForbidden();

        expect($user->fresh()->email_verified_at)->toBeNull();
    });
});

describe('destroy (ban)', function () {
    it('bans a regular user', function () {
        $this->withoutExceptionHandling();
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->delete(route('cms.users.destroy', $user))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSoftDeleted('users', ['id' => $user->id]);
    });

    it('cannot ban a premium user', function () {
        $user = User::factory()->premium()->create();

        $this->actingAs($this->admin)
            ->delete(route('cms.users.destroy', $user))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'deleted_at' => null,
        ]);
    });
});

describe('force destroy', function () {
    it('permanently deletes a banned user and their data', function () {
        $user = User::factory()->banned()->create();
        $comment = Comment::factory()->for($user)->create();
        $subscription = Subscription::factory()->for($user)->create();
        $progress = Progress::factory()->for($user)->create();
        Password::createToken($user);

        $this->actingAs($this->admin)
            ->delete(route('cms.users.force-destroy', $user))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertModelMissing($user);
        $this->assertModelMissing($comment);
        $this->assertModelMissing($subscription);
        $this->assertModelMissing($progress);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    });

    it('advertises and enforces the deletion block even for a refunded transaction', function () {
        $user = User::factory()->create();
        $transaction = Transaction::factory()->refunded()->for($user)->create();
        $comment = Comment::factory()->for($user)->create();

        $this->actingAs($this->admin)
            ->get(route('cms.users.index', ['q' => $user->id]))
            ->assertInertia(fn ($page) => $page->where('pagination.data.0.hasTransactions', true));

        $this->delete(route('cms.users.force-destroy', $user))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertModelExists($user);
        $this->assertModelExists($transaction);
        $this->assertModelExists($comment);
    });

    it('updates the message count on other users’ topics', function () {
        $user = User::factory()->create();
        $topic = Topic::forceCreate([
            'user_id' => $this->admin->id,
            'name' => 'Discussion',
            'content' => 'Sujet de discussion',
            'solved' => false,
            'messages_count' => 2,
        ]);
        $message = TopicMessage::forceCreate([
            'topic_id' => $topic->id,
            'user_id' => $user->id,
            'content' => 'Réponse',
            'accepted' => false,
        ]);
        $otherMessage = $message->replicate()->forceFill(['user_id' => $this->admin->id]);
        $otherMessage->save();

        $this->actingAs($this->admin)
            ->delete(route('cms.users.force-destroy', $user))
            ->assertSessionHas('success');

        $this->assertModelMissing($message);
        $this->assertModelExists($otherMessage);
        expect($topic->refresh()->messages_count)->toBe(1);
    });
});
