<?php

namespace App\Domains\Account;

use App\Domains\Account\Data\UserDeletionRequestData;
use App\Domains\Account\Events\UserDeletedEvent;
use App\Domains\Account\Exceptions\PasswordMismatchException;
use App\Domains\Comment\Comment;
use App\Domains\Forum\Topic;
use App\Domains\Forum\TopicMessage;
use App\Domains\Premium\Models\Subscription;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use RuntimeException;

class AccountService
{
    public function __construct(private readonly StatefulGuard $auth) {}

    public function deleteUser(User $user, UserDeletionRequestData $data): void
    {
        if (! Hash::check($data->password, $user->password)) {
            throw new PasswordMismatchException;
        }

        $user->delete();
        event(new UserDeletedEvent($user, $data->reason));
        $this->auth->logout();
    }

    // Delete an user and all linked data from the site
    public function permanentlyDeleteUser(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            $user = User::withTrashed()->lockForUpdate()->findOrFail($user->id);

            if ($user->transactions()->exists()) {
                return false;
            }

            Comment::whereBelongsTo($user)->delete();
            Subscription::whereBelongsTo($user)->delete();

            Topic::whereBelongsTo($user)->delete();
            $messages = TopicMessage::whereBelongsTo($user);
            $topicIds = (clone $messages)->distinct()->pluck('topic_id');
            $messages->delete();
            Topic::whereKey($topicIds->all())->update([
                'messages_count' => TopicMessage::query()
                    ->selectRaw('count(*)')
                    ->whereColumn('forum_messages.topic_id', 'forum_topics.id'),
            ]);

            Password::deleteToken($user);

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table'))
                    ->where('user_id', $user->id)
                    ->delete();
            }

            if (! $user->forceDelete()) {
                throw new RuntimeException('Failed to permanently delete the user.');
            }

            return true;
        });
    }
}
