<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// One private channel per user: the server decides per event, with the same
// policies as the API, which users may hear it, and sends it to each of them.
// A user's role differs per project, so a shared project channel would not do.
Broadcast::channel('user.{id}', function (User $user, int $id) {
    return $user->id === $id;
});
