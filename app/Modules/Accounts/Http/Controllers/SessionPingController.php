<?php

namespace App\Modules\Accounts\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Keeps the session of a member who is working on a page without server round trips
 * (typing a long text, reading a questionnaire). The page calls it only after real
 * keyboard, pointer or scroll activity, so an idle tab still expires on schedule.
 * Passing through the session middleware is the whole effect: it refreshes the
 * session's last activity and the cookie's expiry.
 */
class SessionPingController
{
    public function __invoke(): Response
    {
        return response()->noContent();
    }
}
