<?php

namespace App\Modules\Messaging\Policies;

use App\Models\User;
use App\Modules\Messaging\Models\Conversation;

/** Only the two members of the introduction ever see a conversation. Staff included: no access. */
class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return $conversation->involves($user->id) && $user->isActive();
    }
}
