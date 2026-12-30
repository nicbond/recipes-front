<?php

namespace App\Model\User;

enum EmailChangeConfirmationResult
{
    /** The API confirmed the change. */
    case Confirmed;

    /** The link is invalid, incomplete, expired or already used: a new request is needed. */
    case Invalid;

    /** Technical failure: API unreachable or unexpected response. */
    case Failed;
}
