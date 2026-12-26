<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    /**
     * Back to where the person was, unless that is the given page. For actions that
     * reopening the page would undo, such as marking its message as unread.
     */
    protected function awayFrom(string $page, string $instead): RedirectResponse
    {
        return strtok(url()->previous($instead), '?') === $page ? redirect($instead) : back();
    }
}
